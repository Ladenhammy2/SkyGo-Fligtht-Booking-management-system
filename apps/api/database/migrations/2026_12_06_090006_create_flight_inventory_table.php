<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flight_inventory', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flight_id')->constrained()->cascadeOnDelete();
            $table->string('cabin', 16);
            $table->unsignedSmallInteger('capacity')->default(0);
            $table->unsignedSmallInteger('sold')->default(0);
            $table->unsignedSmallInteger('held')->default(0);
            $table->unsignedSmallInteger('available')
                ->virtualAs('`capacity` - `sold` - `held`');
            $table->timestamps();

            $table->unique(['flight_id', 'cabin'], 'flight_inventory_cabin_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flight_inventory');
    }
};
