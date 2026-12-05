<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            // NULL = global default; MariaDB unique() treats NULLs as
            // distinct, so `scope` is the real unique key (AI_CONTEXT §6).
            $table->foreignId('company_id')->nullable()->cascadeOnDelete();
            $table->string('key');
            $table->json('value');
            $table->bigInteger('scope')->virtualAs('IFNULL(company_id, 0)');
            $table->timestamps();

            $table->unique(['scope', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
