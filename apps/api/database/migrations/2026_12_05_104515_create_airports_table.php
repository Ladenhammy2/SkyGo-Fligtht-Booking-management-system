<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('airports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            // Municipality is denormalized for FULLTEXT search (§6 — the
            // booking widget's autocomplete cannot join mid-MATCH).
            $table->string('municipality')->nullable()->index();
            $table->char('iata_code', 3)->nullable()->unique();
            $table->char('icao_code', 4)->nullable()->unique();
            $table->string('name');
            $table->string('timezone', 64)->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->smallInteger('elevation_ft')->nullable();
            $table->unsignedTinyInteger('terminals')->nullable();
            $table->json('gates')->nullable();
            $table->string('status', 16)->default('active')->index();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->fullText(['name', 'municipality', 'iata_code', 'icao_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('airports');
    }
};
