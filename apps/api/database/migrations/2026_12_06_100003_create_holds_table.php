<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('flight_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 64)->nullable();
            $table->string('status', 16)->default('active')->index();
            $table->dateTime('expires_at', 6)->index();
            $table->string('claimed_by', 64)->nullable();
            $table->dateTime('claimed_at', 6)->nullable();
            $table->json('meta')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'reference'], 'holds_reference_unique');
            $table->index(['status', 'expires_at'], 'holds_expiry_index');
        });

        Schema::create('hold_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hold_id')->constrained()->cascadeOnDelete();
            $table->foreignId('flight_inventory_id')->constrained('flight_inventory')->cascadeOnDelete();
            $table->unsignedSmallInteger('qty');
            $table->timestamps();

            $table->unique(['hold_id', 'flight_inventory_id'], 'hold_items_unique');
        });

        Schema::create('hold_seats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hold_id')->constrained()->cascadeOnDelete();
            $table->foreignId('flight_seat_id')->constrained('flight_seats')->cascadeOnDelete();
            $table->timestamps();

            $table->index('flight_seat_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hold_seats');
        Schema::dropIfExists('hold_items');
        Schema::dropIfExists('holds');
    }
};
