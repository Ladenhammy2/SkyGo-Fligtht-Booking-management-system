<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('ancillaries', 'per')) {
            Schema::table('ancillaries', function (Blueprint $table): void {
                // booking|passenger|segment|pax_segment — what one unit attaches to
                $table->string('per', 20)->default('booking')->after('category');
                $table->unsignedTinyInteger('max_per_booking')->nullable()->after('per');
                $table->unsignedTinyInteger('max_per_pax')->nullable()->after('max_per_booking');
                $table->unsignedTinyInteger('max_per_segment')->nullable()->after('max_per_pax');
                // sales window, hours before departure (null = unbounded)
                $table->unsignedSmallInteger('window_open_hours')->nullable()->after('max_per_segment');
                $table->unsignedSmallInteger('window_close_hours')->nullable()->after('window_open_hours');
                $table->boolean('priced')->default(true)->after('window_close_hours');
                $table->boolean('refundable')->default(true)->after('priced');
                $table->unsignedSmallInteger('void_hours')->default(24)->after('refundable');
                $table->string('description')->nullable()->after('void_hours');
            });
        }

        if (! Schema::hasColumn('ancillary_prices', 'fare_family_id')) {
            Schema::table('ancillary_prices', function (Blueprint $table): void {
                $table->foreignId('fare_family_id')->nullable()->after('seat_type')
                    ->constrained('fare_families')->nullOnDelete();
            });
        }
        if (! Schema::hasColumn('ancillary_prices', 'family_scope')) {
            Schema::table('ancillary_prices', function (Blueprint $table): void {
                $table->unsignedBigInteger('family_scope')->storedAs('IFNULL(fare_family_id,0)')->after('fare_family_id');
            });
        }
        // grow the dedupe unique to 4 cols. MariaDB checks FK-index needs
        // per statement, so give ancillary_id its own backing index first.
        $indexes = collect(Schema::getIndexes('ancillary_prices'))->keyBy('name');
        if (! $indexes->has('ancillary_prices_anc_fk_idx')) {
            Schema::table('ancillary_prices', function (Blueprint $table): void {
                $table->index('ancillary_id', 'ancillary_prices_anc_fk_idx');
            });
        }
        $indexes = collect(Schema::getIndexes('ancillary_prices'))->keyBy('name');
        $v4 = ['ancillary_id', 'route_scope', 'seat_scope', 'family_scope'];
        if ($indexes->has('ancillary_prices_dedupe_v2')) {
            Schema::table('ancillary_prices', function (Blueprint $table): void {
                $table->dropUnique('ancillary_prices_dedupe_v2');
            });
        }
        $current = $indexes->get('ancillary_prices_dedupe_unique');
        if ($current !== null && $current['columns'] !== $v4) {
            Schema::table('ancillary_prices', function (Blueprint $table): void {
                $table->dropUnique('ancillary_prices_dedupe_unique');
            });
            $current = null;
        }
        if ($current === null) {
            Schema::table('ancillary_prices', function (Blueprint $table) use ($v4): void {
                $table->unique($v4, 'ancillary_prices_dedupe_unique');
            });
        }

        if (! Schema::hasColumn('booking_ancillaries', 'booking_passenger_id')) {
            Schema::table('booking_ancillaries', function (Blueprint $table): void {
                $table->foreignId('booking_passenger_id')->nullable()->after('booking_segment_id')
                    ->constrained('booking_passengers')->nullOnDelete();
                // pending → issued (EMD) → voided|refunded
                $table->string('status', 20)->default('pending')->after('qty');
                $table->string('emd_number', 40)->nullable()->after('status');
                $table->timestamp('issued_at')->nullable()->after('emd_number');
                $table->foreignId('payment_id')->nullable()->after('issued_at')
                    ->constrained('payments')->nullOnDelete();

                $table->index(['booking_id', 'status'], 'booking_ancillaries_status_idx');
                $table->index('emd_number', 'booking_ancillaries_emd_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::table('booking_ancillaries', function (Blueprint $table): void {
            $table->dropIndex('booking_ancillaries_status_idx');
            $table->dropIndex('booking_ancillaries_emd_idx');
            $table->dropConstrainedForeignId('payment_id');
            $table->dropColumn(['booking_passenger_id', 'status', 'emd_number', 'issued_at']);
        });
        Schema::table('ancillary_prices', function (Blueprint $table): void {
            $table->dropUnique('ancillary_prices_dedupe_unique');
            $table->unique(['ancillary_id', 'route_scope', 'seat_scope'], 'ancillary_prices_dedupe_unique');
            $table->dropColumn('family_scope');
            $table->dropConstrainedForeignId('fare_family_id');
        });
        Schema::table('ancillaries', function (Blueprint $table): void {
            $table->dropColumn([
                'per', 'max_per_booking', 'max_per_pax', 'max_per_segment',
                'window_open_hours', 'window_close_hours',
                'priced', 'refundable', 'void_hours', 'description',
            ]);
        });
    }
};
