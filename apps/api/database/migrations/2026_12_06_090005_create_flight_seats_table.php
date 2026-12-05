<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flight_seats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flight_id')->constrained()->cascadeOnDelete();
            $table->foreignId('seat_map_seat_id')->nullable()
                ->constrained('seat_map_seats')->nullOnDelete();
            $table->unsignedSmallInteger('row_number');
            $table->unsignedTinyInteger('column_index');
            $table->char('seat_letter', 1)->nullable();
            $table->string('kind', 8)->default('seat');
            $table->string('cabin', 16)->nullable();
            $table->string('seat_type', 16)->nullable();
            $table->boolean('is_exit')->default(false);
            $table->boolean('is_accessible')->default(false);
            $table->boolean('is_bassinet')->default(false);
            $table->string('status', 12)->default('available')->index();
            $table->string('block_label', 8)->nullable();
            $table->timestamps();

            $table->unique(['flight_id', 'row_number', 'column_index'], 'flight_seats_cell_unique');
            $table->index(['flight_id', 'cabin', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flight_seats');
    }
};
