<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 4);
            $table->string('name');
            $table->string('cabin', 24);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_primary')->default(false);
            $table->string('status', 16)->default('active')->index();
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'booking_classes_code_unique');
            $table->index(['company_id', 'cabin']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_classes');
    }
};
