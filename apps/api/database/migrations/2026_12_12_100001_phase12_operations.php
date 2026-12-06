<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 12 — operations & disruptions: revised times on flights, one
 * disruption case per flight with per-booking resolution rows, and the
 * deduped ops alerts feed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('flights', function (Blueprint $table): void {
            if (! Schema::hasColumn('flights', 'est_dep_at_utc')) {
                $table->dateTime('est_dep_at_utc')->nullable()->after('dep_at_utc');
                $table->dateTime('est_arr_at_utc')->nullable()->after('arr_at_utc');
            }
        });

        if (! Schema::hasTable('disruptions')) {
            Schema::create('disruptions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('flight_id')->constrained()->cascadeOnDelete();
                $table->string('kind', 12); // delay | cancel
                $table->string('reason')->nullable();
                $table->unsignedSmallInteger('delay_minutes')->nullable();
                $table->string('status', 12)->default('open'); // open | resolved
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique('flight_id'); // one case per flight — kind escalates
            });
        }

        if (! Schema::hasTable('disruption_bookings')) {
            Schema::create('disruption_bookings', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('disruption_id')->constrained()->cascadeOnDelete();
                $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
                // pending → notified → rebooked | refunded
                $table->string('status', 12)->default('pending');
                $table->dateTime('notified_at')->nullable();
                $table->dateTime('resolved_at')->nullable();
                $table->json('resolution')->nullable(); // {flight_id} | {refund_id, voucher_code}
                $table->timestamps();
                $table->unique(['disruption_id', 'booking_id']);
            });
        }

        if (! Schema::hasTable('alerts')) {
            Schema::create('alerts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->string('kind', 40);
                $table->string('fingerprint', 120); // dedupe key — one open alert per fingerprint
                $table->string('severity', 12)->default('warn'); // info | warn | critical
                $table->json('detail')->nullable();
                $table->string('status', 12)->default('open'); // open | acked
                $table->foreignId('acked_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('acked_at')->nullable();
                $table->timestamps();
                $table->index(['company_id', 'status', 'created_at']);
                $table->index(['fingerprint', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
        Schema::dropIfExists('disruption_bookings');
        Schema::dropIfExists('disruptions');
        Schema::table('flights', function (Blueprint $table): void {
            $table->dropColumn(['est_dep_at_utc', 'est_arr_at_utc']);
        });
    }
};
