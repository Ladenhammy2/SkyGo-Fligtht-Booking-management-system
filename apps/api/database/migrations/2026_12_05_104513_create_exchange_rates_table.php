<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->char('base_code', 3);
            $table->char('quote_code', 3);
            $table->decimal('rate', 18, 8);
            $table->timestamp('effective_from');
            $table->timestamp('effective_to')->nullable();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->foreign('base_code')->references('code')->on('currencies')->cascadeOnUpdate();
            $table->foreign('quote_code')->references('code')->on('currencies')->cascadeOnUpdate();
            $table->unique(['base_code', 'quote_code', 'effective_from']);
            $table->index(['quote_code', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
    }
};
