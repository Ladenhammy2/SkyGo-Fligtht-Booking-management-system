<?php

declare(strict_types=1);

namespace App\Domain\Operations\Services;

use App\Domain\Operations\Events\AlertRaised;
use App\Domain\Payments\Enums\PaymentRecordStatus;
use App\Models\Alert;
use App\Models\Flight;
use Illuminate\Support\Facades\DB;

/**
 * Ops alerts — the `ops:check-alerts` sweep raises deduped `alerts`
 * rows: one open alert per fingerprint, so repeated sweeps never
 * stack duplicates. Fingerprints carry the natural key (hour bucket,
 * flight id) — a resolved occurrence may re-raise a fresh row.
 */
class AlertService
{
    /**
     * Raise an alert unless the same fingerprint already has an open row.
     *
     * @param  array<string, mixed>  $detail
     */
    public function raise(int $companyId, string $kind, string $severity, string $fingerprint, array $detail = []): ?Alert
    {
        $exists = Alert::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('fingerprint', $fingerprint)
            ->where('status', 'open')
            ->exists();
        if ($exists) {
            return null;
        }

        $alert = Alert::query()->create([
            'company_id' => $companyId,
            'kind' => $kind,
            'fingerprint' => $fingerprint,
            'severity' => $severity,
            'detail' => $detail,
            'status' => 'open',
        ]);
        AlertRaised::dispatch($alert->id, $companyId, $kind, $severity);

        return $alert;
    }

    /** Run every check for a company; returns newly raised count. */
    public function sweep(int $companyId): int
    {
        return $this->payfailSpike($companyId)
            + $this->queueBacklog($companyId)
            + $this->holdExpiryBacklog($companyId)
            + $this->noAircraft($companyId);
    }

    /** Payment failure spike — fail rate in the window over threshold. */
    private function payfailSpike(int $companyId): int
    {
        $window = (int) config('operations.alert.payfail_window_min', 60);
        $minFailed = (int) config('operations.alert.payfail_min_failed', 5);
        $rate = (float) config('operations.alert.payfail_rate', 0.30);

        $stats = DB::table('payments')
            ->where('company_id', $companyId)
            ->where('created_at', '>=', now('UTC')->subMinutes($window))
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as failed', [PaymentRecordStatus::Failed->value])
            ->first();

        $failed = (int) ($stats->failed ?? 0);
        $total = (int) ($stats->total ?? 0);
        if ($failed < $minFailed || $total === 0 || ($failed / $total) < $rate) {
            return 0;
        }

        $hour = now('UTC')->format('YmdH');

        return $this->raise($companyId, 'payment_failure_spike', 'critical', "payfail:{$companyId}:{$hour}", [
            'failed' => $failed, 'total' => $total, 'window_min' => $window,
        ]) !== null ? 1 : 0;
    }

    /** Jobs-table backlog over threshold (queue driver dependent). */
    private function queueBacklog(int $companyId): int
    {
        if (config('queue.default') !== 'database') {
            return 0;
        }
        $threshold = (int) config('operations.alert.queue_backlog', 100);
        $depth = (int) DB::table('jobs')->count();
        if ($depth < $threshold) {
            return 0;
        }

        return $this->raise($companyId, 'queue_backlog', 'warn', "queue_backlog:{$companyId}", [
            'depth' => $depth, 'threshold' => $threshold,
        ]) !== null ? 1 : 0;
    }

    /** Expired-but-unreleased holds — the expiry worker may be behind. */
    private function holdExpiryBacklog(int $companyId): int
    {
        $threshold = (int) config('operations.alert.hold_expiry_backlog', 20);
        $stuck = (int) DB::table('holds')
            ->where('company_id', $companyId)
            ->where('status', 'active')
            ->where('expires_at', '<', now('UTC'))
            ->count();
        if ($stuck < $threshold) {
            return 0;
        }

        return $this->raise($companyId, 'hold_expiry_backlog', 'warn', "hold_expiry:{$companyId}", [
            'stuck' => $stuck, 'threshold' => $threshold,
        ]) !== null ? 1 : 0;
    }

    /** Published flights departing within N days with no aircraft. */
    private function noAircraft(int $companyId): int
    {
        $days = (int) config('operations.alert.no_aircraft_days', 7);
        $flights = Flight::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->whereNotNull('published_at')
            ->whereNull('aircraft_id')
            ->whereIn('status', ['scheduled', 'delayed'])
            ->where('dep_at_utc', '>=', now('UTC'))
            ->where('dep_at_utc', '<=', now('UTC')->addDays($days))
            ->get(['id', 'flight_number', 'dep_at_utc']);

        $raised = 0;
        foreach ($flights as $f) {
            $raised += $this->raise($companyId, 'no_aircraft', 'warn', "noair:{$f->id}", [
                'flight_id' => $f->id,
                'flight_number' => $f->flight_number,
                'dep_at_utc' => $f->dep_at_utc->toIso8601String(),
            ]) !== null ? 1 : 0;
        }

        return $raised;
    }
}
