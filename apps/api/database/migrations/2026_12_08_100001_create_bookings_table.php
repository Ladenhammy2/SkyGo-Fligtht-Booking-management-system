<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // branch-attributed when staff create on behalf; null for web
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->char('pnr', 6);
            // guest-recovery token — knowledge of pnr+token reads the booking
            $table->string('access_token', 64);
            // client idempotency key — same reference, same draft (or held) booking
            $table->string('reference', 64)->nullable();
            $table->foreignId('price_quote_id')->constrained('price_quotes')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            // state machines: booking + payment (holds carry their own)
            $table->string('status', 20)->default('draft')->index();
            $table->string('payment_status', 20)->default('unpaid')->index();
            $table->string('payment_method', 40)->nullable();

            $table->string('contact_email')->index();
            $table->string('contact_phone', 32)->nullable();
            $table->json('pax'); // {ADT:n,CHD:n,INF:n}
            $table->char('currency_code', 3);
            $table->unsignedBigInteger('total_minor');
            $table->dateTime('hold_expires_at', 6)->nullable()->index();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'pnr'], 'bookings_pnr_unique');
            $table->unique(['company_id', 'reference'], 'bookings_reference_unique');
            $table->index(['status', 'hold_expires_at'], 'bookings_expiry_idx');
        });

        Schema::create('booking_passengers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('seq');
            $table->string('type', 3); // ADT|CHD|INF — INF rides on an ADT seat line
            $table->string('title', 8)->nullable();
            $table->string('first_name');
            $table->string('last_name');
            $table->date('dob')->nullable();
            $table->string('document_no', 40)->nullable();
            $table->timestamps();

            $table->unique(['booking_id', 'seq'], 'booking_passengers_seq_unique');
        });

        Schema::create('booking_segments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('leg'); // 0 outbound, 1 inbound
            $table->foreignId('flight_id')->constrained()->restrictOnDelete();
            $table->foreignId('fare_family_id')->constrained('fare_families')->restrictOnDelete();
            $table->foreignId('hold_id')->nullable()->constrained('holds')->nullOnDelete();
            $table->unsignedBigInteger('fare_minor'); // this segment's share of the quote
            $table->timestamps();

            $table->unique(['booking_id', 'leg'], 'booking_segments_leg_unique');
        });

        Schema::create('booking_ancillaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ancillary_id')->constrained('ancillaries')->restrictOnDelete();
            $table->foreignId('booking_segment_id')->nullable()
                ->constrained('booking_segments')->nullOnDelete();
            $table->unsignedTinyInteger('qty')->default(1);
            $table->unsignedBigInteger('unit_minor');
            $table->unsignedBigInteger('total_minor');
            $table->json('meta')->nullable(); // seat refs, pax refs
            $table->timestamps();
        });

        Schema::create('booking_status_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason')->nullable();
            $table->timestamps();

            $table->index(['booking_id', 'created_at'], 'booking_events_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_status_events');
        Schema::dropIfExists('booking_ancillaries');
        Schema::dropIfExists('booking_segments');
        Schema::dropIfExists('booking_passengers');
        Schema::dropIfExists('bookings');
    }
};
