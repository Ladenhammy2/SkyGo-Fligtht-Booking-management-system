<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('route_id')->constrained()->restrictOnDelete();
            $table->foreignId('schedule_id')->nullable()->constrained()->nullOnDelete();
            $table->string('flight_number', 8);
            $table->date('flight_date');
            $table->dateTime('dep_at_utc')->index();
            $table->dateTime('arr_at_utc')->index();
            $table->string('dep_terminal', 8)->nullable();
            $table->string('dep_gate', 8)->nullable();
            $table->string('arr_terminal', 8)->nullable();
            $table->string('arr_gate', 8)->nullable();
            $table->foreignId('aircraft_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('aircraft_id')->nullable()->constrained('aircraft')->nullOnDelete();
            $table->foreignId('seat_map_template_id')->nullable()
                ->constrained('seat_map_templates')->nullOnDelete();
            $table->string('status', 16)->default('scheduled')->index();
            $table->timestamp('published_at')->nullable();
            $table->boolean('is_manual')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'flight_number', 'flight_date'], 'flights_company_flightno_date_unique');
            $table->index(['company_id', 'flight_date', 'status']);
            $table->index(['aircraft_id', 'dep_at_utc']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flights');
    }
};
