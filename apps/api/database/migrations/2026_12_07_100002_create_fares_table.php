<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fares', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fare_family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_class_id')->constrained()->cascadeOnDelete();
            $table->string('pax_type', 10); // ADT|CHD|INF
            $table->string('trip_type', 12); // one_way|round_trip
            $table->char('currency_code', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->date('travel_from');
            $table->date('travel_to');
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->foreign('currency_code', 'fares_currency_fk')
                ->references('code')->on('currencies');
            $table->unique(
                ['route_id', 'fare_family_id', 'pax_type', 'trip_type', 'travel_from'],
                'fares_dedupe_unique'
            );
            $table->index(['route_id', 'status', 'travel_to'], 'fares_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fares');
    }
};
