<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seat_map_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aircraft_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('status', 16)->default('draft')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Version uniqueness per (type, company-scope): NULL company must
            // dedupe too, so a generated scope key (same trick as settings).
            $table->unsignedBigInteger('scope_key')
                ->virtualAs('IFNULL(`company_id`, 0)');
            $table->unique(['scope_key', 'aircraft_type_id', 'version'], 'seat_map_templates_scope_version_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seat_map_templates');
    }
};
