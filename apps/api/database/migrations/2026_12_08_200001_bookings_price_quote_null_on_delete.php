<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Expired PriceQuotes are deleted on reissue (immutability rule). A
 * booking that referenced one must not block that — the booking keeps
 * its own persisted totals + meta.quote_ids as the audit trail.
 */
return new class extends Migration
{
    private function constraintExists(string $name): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'bookings')
            ->where('CONSTRAINT_NAME', $name)
            ->exists();
    }

    private function indexExists(string $name): bool
    {
        return DB::table('information_schema.STATISTICS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'bookings')
            ->where('INDEX_NAME', $name)
            ->exists();
    }

    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $fk = 'bookings_price_quote_id_foreign';
            if ($this->constraintExists($fk)) {
                $table->dropForeign(['price_quote_id']);
            }
            if ($this->indexExists($fk)) {
                $table->dropIndex($fk);
            }
            $table->unsignedBigInteger('price_quote_id')->nullable()->change();
            $table->foreign('price_quote_id')
                ->references('id')->on('price_quotes')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropForeign(['price_quote_id']);
            $table->foreign('price_quote_id')
                ->references('id')->on('price_quotes')
                ->restrictOnDelete();
        });
    }
};
