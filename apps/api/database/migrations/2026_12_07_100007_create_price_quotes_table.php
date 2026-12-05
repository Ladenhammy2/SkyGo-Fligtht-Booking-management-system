<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_quotes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // sha256 of canonical inputs — same inputs, same quote (idempotent)
            $table->char('quote_key', 64);
            $table->char('currency_code', 3);
            $table->unsignedBigInteger('base_minor');
            $table->unsignedBigInteger('taxes_minor');
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('total_minor');
            // {ADT:2,CHD:1,INF:0}
            $table->json('pax');
            // [{flight_id, route_id, trip_type, fare_ids:{ADT:n}}]
            $table->json('legs');
            // full breakdown + fare-rule snapshot — bookings consume this verbatim
            $table->json('lines');
            $table->foreignId('promo_code_id')->nullable()
                ->constrained('promo_codes')->nullOnDelete();
            $table->dateTime('expires_at', 6);
            $table->timestamps();

            $table->unique(['company_id', 'quote_key'], 'price_quotes_key_unique');
            $table->index(['expires_at'], 'price_quotes_expiry_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_quotes');
    }
};
