<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fare_families', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->string('cabin', 20); // first|business|premium_economy|economy
            $table->foreignId('booking_class_id')->nullable()
                ->constrained('booking_classes')->nullOnDelete();
            // validated customer-facing rule bundle, e.g.
            // {refundable:false, change_fee_minor:5000, baggage_pieces:1,
            //  baggage_weight_kg:23, seat_selection:'free|paid|none',
            //  mileage_pct:100, priority_boarding:false}
            $table->json('rules')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'fare_families_code_unique');
            $table->index(['company_id', 'cabin', 'status'], 'fare_families_scope_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fare_families');
    }
};
