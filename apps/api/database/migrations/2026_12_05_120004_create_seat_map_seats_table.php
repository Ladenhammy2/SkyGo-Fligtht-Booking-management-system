<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seat_map_seats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seat_map_template_id')
                ->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('row_number');
            $table->unsignedTinyInteger('column_index');
            $table->char('seat_letter', 1)->nullable();
            $table->string('kind', 8)->default('seat');
            $table->string('cabin', 16)->nullable();
            $table->string('seat_type', 16)->nullable();
            $table->boolean('is_exit')->default(false);
            $table->boolean('is_accessible')->default(false);
            $table->boolean('is_bassinet')->default(false);
            $table->boolean('is_unavailable')->default(false);
            $table->string('block_label', 8)->nullable();
            $table->timestamps();

            $table->unique(['seat_map_template_id', 'row_number', 'column_index'], 'seat_map_seats_cell_unique');
            $table->index(['seat_map_template_id', 'cabin']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seat_map_seats');
    }
};
