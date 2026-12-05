<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aircraft', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('aircraft_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('seat_map_template_id')->nullable()
                ->constrained('seat_map_templates')->nullOnDelete();
            $table->string('registration', 12)->unique();
            $table->string('name')->nullable();
            $table->string('operator')->nullable();
            $table->foreignId('base_airport_id')->nullable()
                ->constrained('airports')->nullOnDelete();
            $table->string('status', 16)->default('active')->index();
            $table->unsignedInteger('flight_hours_total')->default(0);
            $table->unsignedInteger('flight_cycles_total')->default(0);
            $table->string('serial_number')->nullable();
            $table->unsignedSmallInteger('manufacture_year')->nullable();
            $table->text('maintenance_notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aircraft');
    }
};
