<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('name');
            $table->string('type', 10); // percent|fixed
            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->unsignedInteger('rate_bp')->nullable(); // basis points
            $table->char('currency_code', 3)->nullable();
            // what the discount eats: base subtotal only | base+taxes total
            $table->string('applies_to', 10)->default('base');
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'discounts_code_unique');
            $table->foreign('currency_code', 'discounts_currency_fk')
                ->references('code')->on('currencies');
        });

        DB::statement('ALTER TABLE discounts ADD CONSTRAINT discounts_amount_check CHECK '
            ."((type='fixed' AND amount_minor IS NOT NULL AND rate_bp IS NULL)"
            ." OR (type='percent' AND rate_bp IS NOT NULL AND amount_minor IS NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('discounts');
    }
};
