<?php

namespace App\Support\Audit;

use App\Models\AuditLog;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/**
 * Single entry point for every audit row. Used by the Auditable trait for
 * model events and directly for non-model events (logins, approvals,
 * context switches) with a null auditable.
 */
final class AuditWriter
{
    /** Attributes never written to the log regardless of model config. */
    private const REDACTED = [
        'password', 'remember_token', 'token',
        'two_factor_secret', 'two_factor_recovery_codes',
        'access_token', 'document_no', 'document_expiry',
    ];

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public static function record(
        string $event,
        ?Model $auditable = null,
        ?array $old = null,
        ?array $new = null,
        ?int $companyId = null,
        ?int $branchId = null,
    ): AuditLog {
        $context = app(CompanyContext::class);

        return AuditLog::query()->create([
            'company_id' => $companyId
                ?? $auditable?->getAttribute('company_id')
                ?? $context->companyId(),
            'branch_id' => $branchId
                ?? $auditable?->getAttribute('branch_id')
                ?? $context->branchId(),
            'user_id' => Auth::id(),
            'event' => $event,
            'auditable_type' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable !== null ? (string) $auditable->getKey() : null,
            'old_values' => $old === null ? null : self::redact($auditable, $old),
            'new_values' => $new === null ? null : self::redact($auditable, $new),
            'ip' => self::requestValue('ip'),
            'user_agent' => self::requestValue('userAgent'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function redact(?Model $model, array $values): array
    {
        /** @var list<string> $extra */
        $extra = $model !== null && method_exists($model, 'auditExcludedAttributes')
            ? $model->auditExcludedAttributes()
            : [];

        foreach (array_keys($values) as $key) {
            if (in_array($key, self::REDACTED, true) || in_array($key, $extra, true)) {
                $values[$key] = '[redacted]';
            }
        }

        return $values;
    }

    private static function requestValue(string $method): ?string
    {
        if (app()->runningInConsole()) {
            return null;
        }

        $value = Request::{$method}();

        return $value === null ? null : mb_substr((string) $value, 0, $method === 'userAgent' ? 65535 : 45);
    }
}
