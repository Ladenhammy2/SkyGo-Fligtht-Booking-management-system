<?php

namespace App\Support\Audit;

use Illuminate\Database\Eloquent\Model;

/**
 * Writes audit_logs rows on created/updated/deleted. updated events record
 * only the dirty attributes. Declare `protected array $auditExclude = [...]`
 * on the model to redact additional attributes.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model): void {
            AuditWriter::record('created', $model, null, $model->getAttributes());
        });

        static::updated(function (Model $model): void {
            $changes = $model->getChanges();

            // Skip touch()-only writes and pure timestamp updates.
            $updatedAtColumn = $model->getUpdatedAtColumn();
            if ($updatedAtColumn !== null) {
                unset($changes[$updatedAtColumn]);
            }

            // Models may declare auditIgnoredAttributes() for attributes
            // whose changes alone never warrant an audit row.
            /** @var list<string> $ignored */
            $ignored = method_exists($model, 'auditIgnoredAttributes')
                ? $model->auditIgnoredAttributes()
                : [];
            $changes = array_diff_key($changes, array_flip($ignored));

            if ($changes === []) {
                return;
            }

            $old = [];
            foreach (array_keys($changes) as $key) {
                $old[$key] = $model->getOriginal($key);
            }

            AuditWriter::record('updated', $model, $old, $changes);
        });

        static::deleted(function (Model $model): void {
            AuditWriter::record('deleted', $model, $model->getOriginal(), null);
        });
    }
}
