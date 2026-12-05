<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aircraft_types', function (Blueprint $table) {
            $table->id();
            $table->char('iata_code', 3)->unique();
            $table->char('icao_code', 4)->nullable()->unique();
            $table->string('manufacturer');
            $table->string('name');
            $table->unsignedSmallInteger('typical_seats')->nullable();
            $table->unsignedInteger('mtow_kg')->nullable();
            $table->unsignedInteger('range_km')->nullable();
            $table->unsignedSmallInteger('cruise_speed_kmh')->nullable();
            $table->string('status', 16)->default('active')->index();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aircraft_types');
    }
};
