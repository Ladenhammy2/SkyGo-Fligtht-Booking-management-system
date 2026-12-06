<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase-15 EXPLAIN review: report + dashboard scans hit (company_id,
 * date-range) predicates that existing single-column or FK indexes
 * can't cover. Composite (company_id, date) indexes make the range
 * scan index-driven instead of a full table scan as data grows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->index(['company_id', 'created_at'], 'bookings_company_created_idx');
        });
        Schema::table('payments', function (Blueprint $table): void {
            $table->index(['company_id', 'created_at'], 'payments_company_created_idx');
        });
        Schema::table('flights', function (Blueprint $table): void {
            $table->index(['company_id', 'dep_at_utc'], 'flights_company_dep_idx');
        });
        Schema::table('ledger_entries', function (Blueprint $table): void {
            $table->index(['account_id', 'created_at'], 'ledger_entries_account_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('ledger_entries', function (Blueprint $table): void {
            $table->dropIndex('ledger_entries_account_created_idx');
        });
        Schema::table('flights', function (Blueprint $table): void {
            $table->dropIndex('flights_company_dep_idx');
        });
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex('payments_company_created_idx');
        });
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropIndex('bookings_company_created_idx');
        });
    }
};
