<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name');
            // per_booking once | per_pax × passengers | per_segment × legs × pax
            $table->string('scope', 20);
            $table->string('type', 10); // fixed|percent
            $table->unsignedBigInteger('amount_minor')->nullable();
            $table->unsignedInteger('rate_bp')->nullable(); // basis points (1250 = 12.5%)
            $table->char('currency_code', 3)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'tax_rules_code_unique');
            $table->foreign('currency_code', 'tax_rules_currency_fk')
                ->references('code')->on('currencies');
        });

        DB::statement('ALTER TABLE tax_rules ADD CONSTRAINT tax_rules_amount_check CHECK '
            ."((type='fixed' AND amount_minor IS NOT NULL AND rate_bp IS NULL)"
            ." OR (type='percent' AND rate_bp IS NOT NULL AND amount_minor IS NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_rules');
    }
};
