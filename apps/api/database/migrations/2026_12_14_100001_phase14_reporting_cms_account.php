<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 14 — reporting aggregates, CMS, customer account.
 *
 * dashboard_snapshots: one row per company per stat_date, refreshed by the
 * metrics:refresh job — the dashboard reads precomputed counters, never
 * scans fact tables (the <500 ms gate).
 *
 * cms_contents: single-content-type table for banner/offer/faq/page with
 * draft→published lifecycle + scheduling window (publish_at/unpublish_at).
 * cms_content_revisions is an append-only history — every save snapshots
 * the row so editors can diff and revert.
 *
 * customer_travellers + privacy_requests complete the customer account:
 * saved travellers reuse the pax shape, privacy requests queue GDPR-style
 * export/erasure for staff processing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->date('stat_date');
            $table->unsignedInteger('bookings')->default(0);
            $table->unsignedBigInteger('revenue_minor')->default(0); // net settled
            $table->unsignedInteger('pax')->default(0);
            $table->unsignedInteger('seats_sold')->default(0); // coupons issued
            $table->unsignedInteger('capacity')->default(0); // authorized seats departing
            $table->unsignedInteger('departures')->default(0);
            $table->unsignedInteger('delayed')->default(0); // departed >15m late
            $table->unsignedInteger('avg_delay_min')->default(0);
            $table->unsignedInteger('payments_pending')->default(0);
            $table->unsignedInteger('payments_failed')->default(0);
            $table->json('top_routes')->nullable(); // [{route, revenue_minor, bookings}]
            $table->timestamps();

            $table->unique(['company_id', 'stat_date']);
            $table->index('stat_date');
        });

        Schema::create('cms_contents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // banner | offer | faq | page
            $table->string('slug')->nullable(); // pages + offers
            $table->string('title');
            $table->json('payload')->nullable(); // body/cta/media/pricing per type
            $table->string('status', 20)->default('draft')->index(); // draft|published|archived
            $table->timestamp('publish_at')->nullable();
            $table->timestamp('unpublish_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('locale', 10)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'type', 'slug']);
            $table->index(['type', 'status', 'sort_order']);
        });

        Schema::create('cms_content_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cms_content_id')->constrained('cms_contents')->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->string('title');
            $table->string('slug')->nullable();
            $table->json('payload')->nullable();
            $table->string('status', 20);
            $table->foreignId('saved_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['cms_content_id', 'revision']);
        });

        Schema::create('customer_travellers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10)->default('ADT');
            $table->string('title', 10)->nullable();
            $table->string('first_name');
            $table->string('last_name');
            $table->date('dob')->nullable();
            $table->string('gender', 10)->nullable();
            $table->string('document_no', 40)->nullable();
            $table->date('document_expiry')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'last_name']);
        });

        Schema::create('privacy_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // export | erasure
            $table->string('status', 20)->default('pending')->index(); // pending|processing|completed|rejected
            $table->json('payload')->nullable(); // export manifest / erasure scope
            $table->text('note')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->foreignId('processed_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('destinations', function (Blueprint $table) {
            $table->timestamp('visible_from')->nullable()->after('published');
            $table->timestamp('visible_until')->nullable()->after('visible_from');
            $table->index(['published', 'visible_from', 'visible_until'], 'destinations_schedule_idx');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->json('notification_prefs')->nullable()->after('locale');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('notification_prefs');
        });
        Schema::table('destinations', function (Blueprint $table) {
            $table->dropIndex('destinations_schedule_idx');
            $table->dropColumn(['visible_from', 'visible_until']);
        });
        Schema::dropIfExists('privacy_requests');
        Schema::dropIfExists('customer_travellers');
        Schema::dropIfExists('cms_content_revisions');
        Schema::dropIfExists('cms_contents');
        Schema::dropIfExists('dashboard_snapshots');
    }
};
