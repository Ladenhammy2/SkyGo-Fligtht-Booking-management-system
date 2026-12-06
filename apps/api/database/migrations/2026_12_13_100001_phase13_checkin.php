<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 13 — check-in & boarding (DCS).
 *
 * flight_checkins : one session row per flight (open → closed), drives the
 *                   desk's "Check-in in progress" chip + closure reconciliation.
 * pax_checkins    : one row per passenger per segment — the desk pax table.
 *                   Status machine: to_process → checked_in → boarded, with
 *                   docs_incomplete / offloaded / no_show side states.
 * boarding_passes : issued pass per checked pax (pass_no + BCBP payload).
 * boarding_scans  : gate scan journal — every scan recorded with its result;
 *                   client_event_id dedupes the PWA's offline queue replays.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flight_checkins', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('flight_id')->unique()->constrained('flights')->cascadeOnDelete();
            $table->string('status', 12)->default('open'); // open | closed
            $table->timestamp('opened_at');
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('pax_checkins', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('flight_checkin_id')->constrained('flight_checkins')->cascadeOnDelete();
            $table->foreignId('booking_segment_id')->constrained('booking_segments')->cascadeOnDelete();
            $table->foreignId('booking_passenger_id')->constrained('booking_passengers')->cascadeOnDelete();
            $table->foreignId('flight_seat_id')->nullable()->constrained('flight_seats')->nullOnDelete();
            // INF rows check in on their accompanying adult — no seat of their own.
            $table->foreignId('linked_adult_id')->nullable()
                ->constrained('booking_passengers')->nullOnDelete();
            $table->string('status', 16)->default('checked_in');
            $table->unsignedSmallInteger('baggage_count')->default(0);
            $table->boolean('id_verified')->default(false);
            $table->boolean('bag_added')->default(false);
            $table->string('seat_override_reason', 200)->nullable();
            $table->foreignId('override_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('boarded_at')->nullable();
            $table->timestamps();

            $table->unique(['booking_segment_id', 'booking_passenger_id'], 'pax_checkins_pax_segment_unique');
            $table->index(['flight_checkin_id', 'status'], 'pax_checkins_session_status');
        });

        Schema::create('boarding_passes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('pax_checkin_id')->unique()->constrained('pax_checkins')->cascadeOnDelete();
            $table->string('pass_no', 20)->unique();
            $table->string('bcbp', 120);
            $table->timestamp('issued_at');
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('boarding_scans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('boarding_pass_id')->nullable()->constrained('boarding_passes')->cascadeOnDelete();
            $table->string('code', 140)->nullable(); // raw scanned payload
            $table->foreignId('flight_id')->constrained('flights')->cascadeOnDelete();
            $table->string('gate', 12)->nullable();
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('result', 14); // ok | dup | invalid | offloaded | wrong_flight
            // Idempotency key for the gate PWA's offline queue replays.
            $table->string('client_event_id', 64)->nullable();
            $table->timestamp('scanned_at');
            $table->timestamps();

            $table->unique(['boarding_pass_id', 'client_event_id'], 'boarding_scans_event_unique');
            $table->index(['flight_id', 'result'], 'boarding_scans_flight_result');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('boarding_scans');
        Schema::dropIfExists('boarding_passes');
        Schema::dropIfExists('pax_checkins');
        Schema::dropIfExists('flight_checkins');
    }
};
