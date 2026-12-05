<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('origin_airport_id')->constrained('airports')->restrictOnDelete();
            $table->foreignId('destination_airport_id')->constrained('airports')->restrictOnDelete();
            $table->foreignId('airline_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('distance_nm')->nullable();
            $table->string('status', 16)->default('active')->index();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'origin_airport_id', 'destination_airport_id'], 'routes_company_od_unique');
            $table->index(['origin_airport_id', 'destination_airport_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('routes');
    }
};
