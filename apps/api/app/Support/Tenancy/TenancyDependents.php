<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Illuminate\Support\Facades\DB;

/**
 * Cross-schema reference check run before deleting a tenant node
 * (company/branch). Any table carrying the FK column with rows for the
 * record counts as "data" — the delete is refused with the list so the
 * admin can clear or move it first. New scoped tables are picked up
 * automatically via information_schema.
 */
final class TenancyDependents
{
    /** @return array<string, int> table name => referencing row count */
    public static function forColumn(string $column, int $id, string $exceptTable): array
    {
        $tables = DB::select(
            'SELECT TABLE_NAME FROM information_schema.COLUMNS'
            .' WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = ? AND TABLE_NAME <> ?',
            [$column, $exceptTable],
        );

        $counts = [];
        foreach ($tables as $t) {
            $table = $t->TABLE_NAME;
            $count = DB::table($table)->where($column, $id)->count();
            if ($count > 0) {
                $counts[$table] = $count;
            }
        }

        return $counts;
    }

    /** @param  array<string, int>  $deps */
    public static function describe(array $deps, int $max = 4): string
    {
        $shown = collect($deps)->map(fn ($n, $t) => "{$t} ({$n})")->take($max)->all();
        $rest = count($deps) - count($shown);

        return implode(', ', $shown).($rest > 0 ? " +{$rest} more" : '');
    }
}
