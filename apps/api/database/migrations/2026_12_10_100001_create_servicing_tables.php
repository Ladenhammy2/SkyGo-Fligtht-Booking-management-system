<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 10 — servicing: manage-access OTP challenges, refund requests
 * (maker-checker + provider/manual/voucher rails), vouchers, staff notes,
 * post-confirm assistance, cumulative refund tracking, manage sessions.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bookings', 'manage_token_hash')) {
            Schema::table('bookings', function (Blueprint $table) {
                // verified manage session — sha256 of the bearer manage_token
                $table->string('manage_token_hash', 64)->nullable();
            });
        }
        if (! Schema::hasColumn('bookings', 'manage_token_expires_at')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->dateTime('manage_token_expires_at')->nullable();
            });
        }

        if (! Schema::hasColumn('booking_passengers', 'assistance')) {
            Schema::table('booking_passengers', function (Blueprint $table) {
                $table->string('assistance', 200)->nullable(); // wheelchair, meal, unaccompanied minor…
            });
        }

        if (! Schema::hasColumn('payments', 'refunded_minor')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->unsignedBigInteger('refunded_minor')->default(0);
            });
        }

        if (! Schema::hasTable('booking_otps')) {
            Schema::create('booking_otps', function (Blueprint $table) {
                $table->id();
                $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
                $table->string('code_hash', 64);
                $table->dateTime('expires_at')->index();
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->dateTime('consumed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('vouchers')) {
            Schema::create('vouchers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
                $table->string('code', 24);
                $table->unsignedBigInteger('amount_minor');
                $table->unsignedBigInteger('remaining_minor');
                $table->char('currency_code', 3);
                $table->string('status', 12)->default('active')->index(); // active | redeemed | void | expired
                $table->date('expires_at')->nullable();
                $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'code'], 'vouchers_code_unique');
            });
        }

        if (! Schema::hasTable('refund_requests')) {
            Schema::create('refund_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
                $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
                $table->string('reference', 20)->unique(); // RF-xxxx
                $table->string('kind', 10); // full | partial
                $table->string('method', 12); // provider | manual | voucher
                $table->string('status', 16)->default('pending')->index(); // pending | approved | rejected | processed | failed | cancelled
                $table->unsignedBigInteger('amount_minor');
                $table->unsignedBigInteger('fee_minor')->default(0);
                $table->char('currency_code', 3);
                $table->string('reason', 200)->nullable();
                $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('approval_request_id')->nullable()->constrained('approval_requests')->nullOnDelete();
                $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
                $table->dateTime('processed_at')->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'status'], 'refunds_status_idx');
            });
        }

        if (! Schema::hasTable('booking_notes')) {
            Schema::create('booking_notes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('kind', 12)->default('note'); // note | system
                $table->string('body', 500);
                $table->timestamps();

                $table->index(['booking_id', 'created_at'], 'booking_notes_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_notes');
        Schema::dropIfExists('vouchers');
        Schema::dropIfExists('refund_requests');
        Schema::dropIfExists('booking_otps');
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('refunded_minor');
        });
        Schema::table('booking_passengers', function (Blueprint $table) {
            $table->dropColumn('assistance');
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['manage_token_hash', 'manage_token_expires_at']);
        });
    }
};
