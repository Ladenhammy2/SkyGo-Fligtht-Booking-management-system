<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('destinations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('airport_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('summary')->nullable();
            $table->foreignId('hero_media_id')->nullable()
                ->constrained('media_files')->nullOnDelete();
            $table->string('seo_title')->nullable();
            $table->string('seo_description', 300)->nullable();
            $table->boolean('published')->default(false)->index();
            $table->unsignedSmallInteger('featured_order')->default(0);
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['published', 'featured_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('destinations');
    }
};
