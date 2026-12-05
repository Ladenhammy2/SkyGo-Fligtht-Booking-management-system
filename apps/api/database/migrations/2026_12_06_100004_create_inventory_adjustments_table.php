<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flight_inventory_id')->constrained('flight_inventory')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('delta');
            $table->unsignedSmallInteger('authorized_before');
            $table->unsignedSmallInteger('authorized_after');
            $table->boolean('overbooking_allowed')->default(false);
            $table->string('reason');
            $table->timestamps();

            $table->index(['flight_inventory_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_adjustments');
    }
};
