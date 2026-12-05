<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 30);                    // offline|fake|momo|hosted_card
            $table->string('method', 40);
            $table->string('reference', 60);                   // our ref → provider
            $table->string('idempotency_key', 80)->nullable(); // client retry safety
            $table->string('status', 24)->default('initiated'); // initiated|pending|succeeded|failed|cancelled|refunded
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency_code', 3);
            $table->string('provider_ref', 80)->nullable();
            $table->string('return_url', 500)->nullable();
            $table->string('failure_reason', 200)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('initiated_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'provider', 'reference'], 'payments_ref_unique');
            $table->unique(['company_id', 'idempotency_key'], 'payments_idem_unique');
            $table->index(['booking_id', 'status']);
        });

        // Webhook inbox — signature-verified raw payloads; unique per provider event.
        Schema::create('payment_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 30);
            $table->string('event_id', 100);
            $table->string('payment_reference', 60)->nullable();
            $table->string('event_type', 50)->nullable();
            $table->boolean('signature_ok')->default(false);
            $table->longText('payload');
            $table->string('status', 16)->default('received');  // received|processing|processed|ignored|failed
            $table->text('process_error')->nullable();
            $table->timestamp('received_at')->useCurrent();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'event_id'], 'payment_events_unique');
        });

        Schema::create('ticket_sequences', function (Blueprint $table): void {
            $table->foreignId('company_id')->primary();
            $table->unsignedBigInteger('next_value')->default(1);
            $table->timestamps();
        });

        Schema::create('tickets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_passenger_id')->constrained()->cascadeOnDelete();
            $table->string('ticket_number', 30);               // internal ref (IATA deferred)
            $table->string('status', 16)->default('issued');   // issued|void|refunded
            $table->timestamp('issued_at');
            $table->timestamps();

            $table->unique(['company_id', 'ticket_number'], 'tickets_number_unique');
            $table->unique(['booking_id', 'booking_passenger_id'], 'tickets_pax_unique'); // exactly one per pax
        });

        Schema::create('ticket_coupons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_segment_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('coupon_no');
            $table->string('status', 16)->default('open');     // open|flown|void|refunded
            $table->timestamps();

            $table->unique(['ticket_id', 'booking_segment_id'], 'coupons_segment_unique');
        });

        Schema::create('documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);                        // itinerary|eticket|receipt
            $table->string('disk', 20)->default('local');
            $table->string('path', 300);
            $table->unsignedBigInteger('bytes')->default(0);
            $table->timestamp('generated_at');
            $table->timestamps();

            $table->unique(['booking_id', 'kind'], 'documents_kind_unique');
        });

        Schema::create('notification_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete(); // null = global default
            $table->string('key', 60);
            $table->string('channel', 10);                     // email|sms
            $table->string('locale', 8)->default('en');
            $table->string('subject', 200)->nullable();
            $table->text('body');
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'key', 'channel', 'locale'], 'tpl_unique');
        });

        // Outbox: a row IS the durable intent — claim-then-send.
        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 10);
            $table->string('recipient', 200);
            $table->string('template_key', 60)->nullable();
            $table->string('subject', 200)->nullable();
            $table->text('body');
            $table->json('payload')->nullable();
            $table->string('status', 12)->default('queued');   // queued|claimed|sent|failed
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('claimed_by', 40)->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'id'], 'notifications_outbox_idx');
        });

        Schema::create('ledger_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 10);
            $table->string('name', 80);
            $table->string('type', 12);                        // asset|liability|equity|revenue|expense
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'ledger_accounts_unique');
        });

        Schema::create('ledger_journals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 20);                      // payment|offline|recon|manual
            $table->string('memo', 200)->nullable();
            $table->timestamp('booked_at')->useCurrent();
            $table->timestamps();

            $table->index(['company_id', 'booked_at']);
        });

        Schema::create('ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('ledger_journals')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->unsignedBigInteger('debit_minor')->default(0);
            $table->unsignedBigInteger('credit_minor')->default(0);
            $table->string('memo', 200)->nullable();
            $table->timestamps();
        });

        Schema::create('reconciliation_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->bigInteger('expected_minor')->default(0);
            $table->bigInteger('posted_minor')->default(0);
            $table->bigInteger('diff_minor')->default(0);
            $table->string('status', 12);                      // matched|mismatch
            $table->json('detail')->nullable();
            $table->timestamp('ran_at');
            $table->timestamps();

            $table->unique(['company_id', 'day'], 'recon_unique');
        });

        Schema::create('fraud_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->string('rule', 40);
            $table->json('detail')->nullable();
            $table->string('status', 12)->default('open');     // open|cleared|confirmed
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fraud_reviews');
        Schema::dropIfExists('reconciliation_runs');
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('ledger_journals');
        Schema::dropIfExists('ledger_accounts');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('notification_templates');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('ticket_coupons');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('ticket_sequences');
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('payments');
    }
};
