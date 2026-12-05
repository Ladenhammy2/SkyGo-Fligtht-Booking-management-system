<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ancillaries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name');
            // seat_fee|baggage|meal|other
            $table->string('category', 20);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'ancillaries_code_unique');
        });

        Schema::create('ancillary_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ancillary_id')->constrained()->cascadeOnDelete();
            // null route = network-wide price; null seat_type = non-seat item
            $table->foreignId('route_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('seat_type', 30)->nullable();
            $table->char('currency_code', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->string('status', 20)->default('active');
            // generated NOT NULL scopes so NULL participates in the unique key
            $table->unsignedBigInteger('route_scope')->storedAs('IFNULL(route_id,0)');
            $table->string('seat_scope', 30)->storedAs("IFNULL(seat_type,'')");
            $table->timestamps();

            $table->foreign('currency_code', 'ancillary_prices_currency_fk')
                ->references('code')->on('currencies');
            $table->unique(['ancillary_id', 'route_scope', 'seat_scope'], 'ancillary_prices_dedupe_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ancillary_prices');
        Schema::dropIfExists('ancillaries');
    }
};
