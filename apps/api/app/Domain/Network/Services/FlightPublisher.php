<?php

declare(strict_types=1);

namespace App\Domain\Network\Services;

use App\Domain\Fleet\Enums\SeatKind;
use App\Domain\Fleet\Enums\SeatMapTemplateStatus;
use App\Domain\Network\Enums\FlightSeatStatus;
use App\Domain\Network\Enums\FlightStatus;
use App\Models\Aircraft;
use App\Models\BookingClass;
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

        $warnings = DB::transaction(function () use ($flight, $userId): array {
            // §6 serialize-then-check: lock the flight row AND the aircraft
            // row, then re-verify everything under the locks. A second
            // publish waits at the lock and re-checks published_at; two
            // publishes sharing an aircraft serialize on the aircraft row —
            // the loser sees the committed overlap and aborts.
            $locked = $flight->newQuery()->whereKey($flight->id)->lockForUpdate()->firstOrFail();
            if ($locked->published_at !== null) {
                throw ValidationException::withMessages([
                    'flight' => ['Flight is already published.'],
                ]);
            }
            if ($flight->aircraft_id !== null) {
                Aircraft::query()->whereKey($flight->aircraft_id)
                    ->lockForUpdate()->firstOrFail();
            }

            $conflicts = app(ConflictDetector::class)->check($flight);
            $errors = array_filter($conflicts, fn ($c) => $c['severity'] === 'error');
            if ($errors !== []) {
                throw ValidationException::withMessages([
                    'conflicts' => array_column($errors, 'message'),
                ]);
            }

            $template = $this->resolveTemplate($flight);
            if ($template === null) {
                throw ValidationException::withMessages([
                    'aircraft_id' => ['Assign an aircraft with a seat map template (or a template directly) before publishing.'],
                ]);
            }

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
                $this->allocate($flight, (string) $cabin, (int) $capacity);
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

            return array_values(array_filter($conflicts, fn ($c) => $c['severity'] === 'warning'));
        });

        return $warnings;
    }

    /**
     * Per-cabin allocation across the company's booking classes: the primary
     * class takes the whole pool, others start at zero — admins reallocate
     * via the audited adjust endpoint.
     */
    private function allocate(Flight $flight, string $cabin, int $capacity): void
    {
        $classes = BookingClass::query()
            ->withoutGlobalScopes()
            ->where('company_id', $flight->company_id)
            ->where('cabin', $cabin)
            ->where('status', 'active')
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->get();

        if ($classes->isEmpty()) {
            $classes = collect([$this->defaultClass($flight, $cabin)]);
        }

        $first = true;
        foreach ($classes as $bc) {
            $flight->inventory()->create([
                'booking_class_id' => $bc->id,
                'cabin' => $cabin,
                'authorized' => $first ? $capacity : 0,
                'sold' => 0,
                'held' => 0,
            ]);
            $first = false;
        }
    }

    private function defaultClass(Flight $flight, string $cabin): BookingClass
    {
        $candidates = match ($cabin) {
            'first' => ['F', 'F1'],
            'business' => ['J', 'B1'],
            'premium_economy' => ['W', 'W1'],
            default => ['Y', 'E1'],
        };

        foreach ($candidates as $code) {
            $existing = BookingClass::query()->withoutGlobalScopes()
                ->where('company_id', $flight->company_id)
                ->where('code', $code)
                ->first();
            if ($existing === null) {
                return BookingClass::query()->create([
                    'company_id' => $flight->company_id,
                    'code' => $code,
                    'name' => ucfirst(str_replace('_', ' ', $cabin)),
                    'cabin' => $cabin,
                    'sort_order' => 1,
                    'is_primary' => true,
                    'status' => 'active',
                ]);
            }
            if ($existing->cabin->value === $cabin) {
                return $existing;
            }
        }

        throw ValidationException::withMessages([
            'cabin' => ["No usable booking-class code left for cabin {$cabin} — create one first."],
        ]);
    }

    private function resolveTemplate(Flight $flight): ?SeatMapTemplate
    {
        if ($flight->seat_map_template_id !== null) {
            return SeatMapTemplate::query()->find($flight->seat_map_template_id);
        }
        $flight->loadMissing('aircraft.seatMapTemplate');
        if (($template = $flight->aircraft?->seatMapTemplate) !== null) {
            return $template;
        }

        // An aircraft needn't pin a template — fall back to the newest
        // active version for the flight's aircraft type. The company's own
        // rows win over unowned system templates (TracksCompany).
        return SeatMapTemplate::query()
            ->where('aircraft_type_id', $flight->aircraft_type_id)
            ->where('status', SeatMapTemplateStatus::Active)
            ->where(fn ($q) => $q->where('company_id', $flight->company_id)->orWhereNull('company_id'))
            ->orderByRaw('company_id IS NULL')
            ->orderByDesc('version')
            ->first();
    }
}
