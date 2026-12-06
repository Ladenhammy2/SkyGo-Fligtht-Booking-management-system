<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase-15 PII hardening: travel-document numbers are the highest-
 * sensitivity PII in the schema — encrypt at rest. `document_no` is
 * read/written as a whole attribute only (never filtered on), so an
 * `encrypted` cast is safe. Columns widen to TEXT because Laravel's
 * encrypted payloads are ~10× the plaintext.
 *
 * Existing rows are re-encrypted in place (dev-scale volume). For a
 * high-traffic table the expand/contract pattern is: widen + shadow
 * column dual-write → backfill → cast on (see docs/runbooks/deploy.md).
 */
return new class extends Migration
{
    private const TABLES = ['booking_passengers', 'customer_travellers'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t): void {
                $t->text('document_no')->nullable()->change();
            });
        }

        foreach (self::TABLES as $table) {
            DB::table($table)->whereNotNull('document_no')
                ->orderBy('id')
                ->chunkById(200, function ($rows) use ($table): void {
                    foreach ($rows as $row) {
                        // Skip rows already migrated (idempotent re-run).
                        if (is_string($row->document_no) && str_starts_with($row->document_no, 'eyJ')) {
                            continue;
                        }
                        DB::table($table)->where('id', $row->id)->update([
                            'document_no' => Crypt::encryptString((string) $row->document_no),
                        ]);
                    }
                });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            DB::table($table)->whereNotNull('document_no')
                ->orderBy('id')
                ->chunkById(200, function ($rows) use ($table): void {
                    foreach ($rows as $row) {
                        DB::table($table)->where('id', $row->id)->update([
                            'document_no' => Crypt::decryptString((string) $row->document_no),
                        ]);
                    }
                });

            Schema::table($table, function (Blueprint $t): void {
                $t->string('document_no', 40)->nullable()->change();
            });
        }
    }
};
