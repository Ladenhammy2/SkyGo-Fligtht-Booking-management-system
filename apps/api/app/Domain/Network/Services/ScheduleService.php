<?php

declare(strict_types=1);

namespace App\Domain\Network\Services;

use App\Domain\Network\Enums\FlightStatus;
use App\Domain\Network\Enums\ScheduleStatus;
use App\Models\Flight;
use App\Models\Schedule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;

/**
 * Idempotent flight generation from active schedules.
 *
 * Generates dated Flight rows over a rolling horizon (default 330 days).
 * An existing row on (company, flight_number, flight_date) — generated or
 * manual — is never duplicated or clobbered: generation only fills gaps.
 */
final class ScheduleService
{
    public function __construct(private readonly FlightTimeCalculator $times) {}

    public const DEFAULT_HORIZON_DAYS = 330;

    /**
     * Generate flights for one schedule inside its validity ∩ horizon.
     *
     * @return array{created: int, skipped: int, dates: list<string>}
     */
    public function generate(
        Schedule $schedule,
        ?CarbonImmutable $today = null,
        int $horizonDays = self::DEFAULT_HORIZON_DAYS,
        ?CarbonImmutable $from = null,
        ?CarbonImmutable $to = null,
    ): array {
        $today ??= CarbonImmutable::now('UTC')->startOfDay();
        $days = array_map('intval', $schedule->days_of_week ?? []);

        $windowFrom = $from ?? $today;
        $windowTo = $to ?? $today->addDays($horizonDays);

        $from = $schedule->valid_from->startOfDay()->greaterThan($windowFrom)
            ? $schedule->valid_from->startOfDay()
            : $windowFrom->startOfDay();
        $to = $schedule->valid_to->endOfDay()->lessThan($windowTo->endOfDay())
            ? $schedule->valid_to->endOfDay()
            : $windowTo->endOfDay();

        $created = 0;
        $skipped = 0;
        $dates = [];

        for ($d = $from; $d->lessThanOrEqualTo($to); $d = $d->addDay()) {
            // Carbon dayOfWeekIso: 1=Mon … 7=Sun.
            if (! in_array($d->dayOfWeekIso, $days, true)) {
                continue;
            }
            $dates[] = $d->toDateString();
        }

        // One lookup for the whole window — gap-fill only.
        $existing = Flight::query()
            ->withoutGlobalScopes()
            ->where('company_id', $schedule->company_id)
            ->where('flight_number', $schedule->flight_number)
            ->whereIn('flight_date', $dates)
            ->pluck('flight_date')
            ->mapWithKeys(fn ($date) => [$date instanceof CarbonInterface ? $date->toDateString() : (string) $date => true])
            ->all();

        foreach ($dates as $date) {
            if (isset($existing[$date])) {
                $skipped++;

                continue;
            }
            $times = $this->times->resolve($schedule, $date);
            try {
                Flight::query()->create([
                    'company_id' => $schedule->company_id,
                    'route_id' => $schedule->route_id,
                    'schedule_id' => $schedule->id,
                    'flight_number' => $schedule->flight_number,
                    'flight_date' => $date,
                    'dep_at_utc' => $times['dep_at_utc'],
                    'arr_at_utc' => $times['arr_at_utc'],
                    'aircraft_type_id' => $schedule->aircraft_type_id,
                    'aircraft_id' => $schedule->aircraft_id,
                    'status' => FlightStatus::Scheduled,
                    'is_manual' => false,
                    'created_by' => $schedule->created_by ?? null,
                ]);
                $created++;
            } catch (QueryException $e) {
                // Concurrent generator already inserted this date — idempotent.
                if (! str_contains($e->getMessage(), '1062')) {
                    throw $e;
                }
                $skipped++;
            }
        }

        return ['created' => $created, 'skipped' => $skipped, 'dates' => $dates];
    }

    /**
     * Generate for every active schedule in scope.
     *
     * @return array{schedules: int, created: int, skipped: int}
     */
    public function generateAll(int $companyId, int $horizonDays = self::DEFAULT_HORIZON_DAYS, ?CarbonImmutable $today = null): array
    {
        $schedules = Schedule::query()
            ->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('status', ScheduleStatus::Active)
            ->with('route')
            ->get();

        $created = 0;
        $skipped = 0;
        foreach ($schedules as $schedule) {
            $result = $this->generate($schedule, $today, $horizonDays);
            $created += $result['created'];
            $skipped += $result['skipped'];
        }

        return ['schedules' => $schedules->count(), 'created' => $created, 'skipped' => $skipped];
    }

    /**
     * Preview what a regenerate would do after schedule changes:
     * flights it would create, and generated (non-manual, unpublished)
     * flights that would be removed because their date is no longer served.
     *
     * @return array{to_create: list<string>, to_remove: list<int>, protected: list<int>}
     */
    public function previewRegenerate(Schedule $schedule, ?CarbonImmutable $today = null, int $horizonDays = self::DEFAULT_HORIZON_DAYS): array
    {
        $today ??= CarbonImmutable::now('UTC')->startOfDay();
        $days = array_map('intval', $schedule->days_of_week ?? []);

        $from = $schedule->valid_from->startOfDay()->greaterThan($today)
            ? $schedule->valid_from->startOfDay()
            : $today;
        $to = $schedule->valid_to->endOfDay()->lessThan($today->addDays($horizonDays))
            ? $schedule->valid_to->endOfDay()
            : $today->addDays($horizonDays)->endOfDay();

        $planned = [];
        for ($d = $from; $d->lessThanOrEqualTo($to); $d = $d->addDay()) {
            if (in_array($d->dayOfWeekIso, $days, true)) {
                $planned[] = $d->toDateString();
            }
        }

        $existing = Flight::query()
            ->withoutGlobalScopes()
            ->where('schedule_id', $schedule->id)
            ->get(['id', 'flight_date', 'is_manual', 'published_at', 'status']);

        $existingDates = $existing->mapWithKeys(
            fn ($f) => [$f->flight_date->toDateString() => $f],
        );

        $toCreate = array_values(array_diff($planned, $existingDates->keys()->all()));
        $plannedSet = array_flip($planned);

        $toRemove = [];
        $protected = [];
        foreach ($existing as $flight) {
            $date = $flight->flight_date->toDateString();
            $past = $flight->dep_at_utc->lessThanOrEqualTo(CarbonImmutable::now('UTC'));
            if (! isset($plannedSet[$date]) && ! $past) {
                if ($flight->is_manual || $flight->published_at !== null) {
                    $protected[] = $flight->id;
                } else {
                    $toRemove[] = $flight->id;
                }
            }
        }

        return ['to_create' => $toCreate, 'to_remove' => $toRemove, 'protected' => $protected];
    }

    /**
     * Apply a schedule regeneration: delete only generated, unpublished,
     * non-manual flights no longer served; then fill gaps. Booked or
     * manually edited flights are untouched (Phase 12 handles them).
     *
     * @return array{created: int, skipped: int, removed: int}
     */
    public function applyRegenerate(Schedule $schedule, ?CarbonImmutable $today = null, int $horizonDays = self::DEFAULT_HORIZON_DAYS): array
    {
        $preview = $this->previewRegenerate($schedule, $today, $horizonDays);

        $removed = 0;
        if ($preview['to_remove'] !== []) {
            $removed = Flight::query()
                ->withoutGlobalScopes()
                ->whereIn('id', $preview['to_remove'])
                ->where('is_manual', false)
                ->whereNull('published_at')
                ->delete();
        }

        $gen = $this->generate($schedule, $today, $horizonDays);

        return ['created' => $gen['created'], 'skipped' => $gen['skipped'], 'removed' => $removed];
    }
}
