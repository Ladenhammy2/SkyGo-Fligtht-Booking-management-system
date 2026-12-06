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
            + $this->noAircraft($companyId)
            + $this->queueLag($companyId)
            + $this->webhookLag($companyId)
            + $this->jobFailures($companyId)
            + $this->diskSpace($companyId);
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

    /** Oldest unreserved job waiting longer than the lag threshold. */
    private function queueLag(int $companyId): int
    {
        if (config('queue.default') !== 'database') {
            return 0;
        }
        $lagSeconds = (int) config('operations.alert.queue_lag_seconds', 300);
        $oldest = DB::table('jobs')
            ->whereNull('reserved_at')
            ->where('available_at', '<=', now('UTC')->getTimestamp())
            ->min('available_at');
        if ($oldest === null || ($lag = now('UTC')->getTimestamp() - (int) $oldest) < $lagSeconds) {
            return 0;
        }

        return $this->raise($companyId, 'queue_lag', 'warn', "queue_lag:{$companyId}", [
            'lag_seconds' => $lag, 'threshold' => $lagSeconds,
        ]) !== null ? 1 : 0;
    }

    /** Provider webhooks received but not processed past the lag window. */
    private function webhookLag(int $companyId): int
    {
        $lagMin = (int) config('operations.alert.webhook_lag_minutes', 5);
        $stuck = (int) DB::table('payment_events')
            ->whereNull('processed_at')
            ->where('received_at', '<', now('UTC')->subMinutes($lagMin))
            ->count();
        if ($stuck === 0) {
            return 0;
        }

        return $this->raise($companyId, 'webhook_lag', 'warn', "webhook_lag:{$companyId}", [
            'stuck' => $stuck, 'lag_minutes' => $lagMin,
        ]) !== null ? 1 : 0;
    }

    /** failed_jobs landed in the last hour — error-rate proxy. */
    private function jobFailures(int $companyId): int
    {
        if (config('queue.default') !== 'database') {
            return 0;
        }
        $max = (int) config('operations.alert.job_failures_per_hour', 5);
        $failed = (int) DB::table('failed_jobs')
            ->where('failed_at', '>=', now('UTC')->subHour())
            ->count();
        if ($failed < $max) {
            return 0;
        }

        $hour = now('UTC')->format('YmdH');

        return $this->raise($companyId, 'job_failures', 'warn', "jobfails:{$companyId}:{$hour}", [
            'failed' => $failed, 'window' => '1h', 'threshold' => $max,
        ]) !== null ? 1 : 0;
    }

    /** Free bytes on the app disk below threshold — host-scoped check. */
    private function diskSpace(int $companyId): int
    {
        $minFree = (int) config('operations.alert.disk_free_bytes', 2 * 1024 * 1024 * 1024);
        $free = @disk_free_space(base_path());
        if ($free === false || $free >= $minFree) {
            return 0;
        }

        return $this->raise($companyId, 'disk_space', 'critical', "disk:{$companyId}", [
            'free_bytes' => (int) $free, 'threshold' => $minFree,
        ]) !== null ? 1 : 0;
    }
}
