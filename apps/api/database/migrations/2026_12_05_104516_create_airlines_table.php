<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('airlines', function (Blueprint $table) {
            $table->id();
            $table->char('iata_code', 2)->nullable()->unique();
            $table->char('icao_code', 3)->nullable()->unique();
            $table->string('name');
            $table->foreignId('logo_media_id')->nullable()
                ->constrained('media_files')->nullOnDelete();
            $table->string('status', 16)->default('active')->index();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('airlines');
    }
};
