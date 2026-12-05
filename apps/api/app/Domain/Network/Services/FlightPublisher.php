<?php

declare(strict_types=1);

namespace App\Domain\Network\Services;

use App\Domain\Fleet\Enums\SeatKind;
use App\Domain\Network\Enums\FlightSeatStatus;
use App\Domain\Network\Enums\FlightStatus;
use App\Models\Flight;
use App\Models\FlightStatusEvent;
use App\Models\SeatMapTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Publishing a flight snapshots the aircraft's seat map into flight_seats
 * and builds flight_inventory capacity counters per cabin. The snapshot is
 * immutable — later reconfigurations produce a NEW template version that
 * only unsold future flights pick up (Phase 12 handles booked-flights).
 */
final class FlightPublisher
{
    /**
     * @return list<array{code: string, severity: string, message: string}>
     *                                                                      remaining warnings (errors abort via ValidationException)
     */
    public function publish(Flight $flight, ?int $userId = null): array
    {
        if ($flight->published_at !== null) {
            throw ValidationException::withMessages([
                'flight' => ['Flight is already published.'],
            ]);
        }

        $template = $this->resolveTemplate($flight);
        if ($template === null) {
            throw ValidationException::withMessages([
                'aircraft_id' => ['Assign an aircraft with a seat map template (or a template directly) before publishing.'],
            ]);
        }

        $conflicts = app(ConflictDetector::class)->check($flight);
        $errors = array_filter($conflicts, fn ($c) => $c['severity'] === 'error');
        if ($errors !== []) {
            throw ValidationException::withMessages([
                'conflicts' => array_column($errors, 'message'),
            ]);
        }

        DB::transaction(function () use ($flight, $template, $userId): void {
            // Lock the flight row for this publish — double-publish is a no-op
            // guarded above; the lock makes it atomic vs. seat writes.
            $flight->newQuery()->whereKey($flight->id)->lockForUpdate()->firstOrFail();

            $template->load('seats');
            $flight->seats()->createMany(
                $template->seats->map(fn ($s) => [
                    'seat_map_seat_id' => $s->id,
                    'row_number' => $s->row_number,
                    'column_index' => $s->column_index,
                    'seat_letter' => $s->seat_letter,
                    'kind' => $s->kind->value,
                    'cabin' => $s->cabin?->value,
                    'seat_type' => $s->seat_type?->value,
                    'is_exit' => $s->is_exit,
                    'is_accessible' => $s->is_accessible,
                    'is_bassinet' => $s->is_bassinet,
                    'status' => $s->kind === SeatKind::Seat
                        ? FlightSeatStatus::Available->value
                        : FlightSeatStatus::Blocked->value,
                    'block_label' => $s->block_label,
                ])->all(),
            );

            $capacities = $template->seats
                ->where('kind', SeatKind::Seat)
                ->groupBy(fn ($s) => $s->cabin->value ?? 'economy')
                ->map->count();

            foreach ($capacities as $cabin => $capacity) {
                $flight->inventory()->create([
                    'cabin' => $cabin,
                    'capacity' => $capacity,
                    'sold' => 0,
                    'held' => 0,
                ]);
            }

            $flight->forceFill([
                'seat_map_template_id' => $template->id,
                'published_at' => now(),
            ])->save();

            FlightStatusEvent::query()->create([
                'flight_id' => $flight->id,
                'from_status' => null,
                'to_status' => FlightStatus::Scheduled->value,
                'reason' => 'published',
                'user_id' => $userId,
            ]);
        });

        return array_values(array_filter($conflicts, fn ($c) => $c['severity'] === 'warning'));
    }

    private function resolveTemplate(Flight $flight): ?SeatMapTemplate
    {
        if ($flight->seat_map_template_id !== null) {
            return SeatMapTemplate::query()->find($flight->seat_map_template_id);
        }
        $flight->loadMissing('aircraft.seatMapTemplate');

        return $flight->aircraft?->seatMapTemplate;
    }
}
