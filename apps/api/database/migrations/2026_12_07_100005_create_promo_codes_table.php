<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40);
            $table->foreignId('discount_id')->constrained()->cascadeOnDelete();
            $table->date('valid_from');
            $table->date('valid_to');
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('uses')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'promo_codes_code_unique');
            $table->index(['company_id', 'status', 'valid_to'], 'promo_codes_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promo_codes');
    }
};
