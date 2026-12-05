<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->string('flight_number', 8);
            $table->foreignId('aircraft_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('aircraft_id')->nullable()->constrained('aircraft')->nullOnDelete();
            $table->json('days_of_week');
            $table->date('valid_from');
            $table->date('valid_to');
            $table->time('dep_time_local');
            $table->time('arr_time_local');
            $table->unsignedTinyInteger('arr_day_offset')->default(0);
            $table->unsignedSmallInteger('turnaround_minutes')->default(45);
            $table->string('status', 16)->default('draft')->index();
            $table->timestamps();

            $table->unique(['company_id', 'flight_number'], 'schedules_company_flightno_unique');
            $table->index(['status', 'valid_from', 'valid_to']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedules');
    }
};
