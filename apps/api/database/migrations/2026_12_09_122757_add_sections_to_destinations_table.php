<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('destinations', function (Blueprint $table) {
            // Curated editorial blocks: [{type: hotels|culture|nature,
            // items: [{name, text, image}] }] — image paths are relative
            // under public/images/destinations/{slug}/.
            $table->json('sections')->nullable()->after('summary');
        });
    }

    public function down(): void
    {
        Schema::table('destinations', function (Blueprint $table) {
            $table->dropColumn('sections');
        });
    }
};
