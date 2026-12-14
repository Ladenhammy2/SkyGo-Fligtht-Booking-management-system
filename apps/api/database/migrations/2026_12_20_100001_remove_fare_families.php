<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fare families fold into booking classes: the class carries the
     * customer-facing rules bundle, and every fare_family_id reference
     * becomes a booking_class_id reference. Idempotent — each step is
     * guarded so environments that partially applied it can re-run.
     */
    public function up(): void
    {
        // booking classes take over the rules JSON
        if (! Schema::hasColumn('booking_classes', 'rules')) {
            Schema::table('booking_classes', function (Blueprint $table): void {
                $table->json('rules')->nullable()->after('is_primary');
            });
        }

        // copy each family's rules onto its bound booking class (first wins)
        if (Schema::hasTable('fare_families')) {
            DB::table('fare_families')->whereNotNull('booking_class_id')
                ->orderBy('id')->get()
                ->each(function (object $family): void {
                    DB::table('booking_classes')
                        ->where('id', $family->booking_class_id)
                        ->whereNull('rules')
                        ->update(['rules' => $family->rules]);
                });
        }

        // fares: re-dedupe on booking class instead of family
        if (Schema::hasColumn('fares', 'fare_family_id')) {
            Schema::table('fares', function (Blueprint $table): void {
                $table->dropUnique('fares_dedupe_unique');
            });
            Schema::table('fares', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('fare_family_id');
                $table->unique(
                    ['route_id', 'booking_class_id', 'pax_type', 'trip_type', 'travel_from'],
                    'fares_dedupe_unique'
                );
            });
        }

        // booking segments: family → class
        if (! Schema::hasColumn('booking_segments', 'booking_class_id')) {
            Schema::table('booking_segments', function (Blueprint $table): void {
                $table->foreignId('booking_class_id')->nullable()->after('flight_id')
                    ->constrained('booking_classes')->nullOnDelete();
            });
        }
        if (Schema::hasColumn('booking_segments', 'fare_family_id')) {
            DB::table('booking_segments')->whereNotNull('fare_family_id')->update([
                'booking_class_id' => DB::raw(
                    '(SELECT booking_class_id FROM fare_families WHERE fare_families.id = booking_segments.fare_family_id)'
                ),
            ]);
            Schema::table('booking_segments', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('fare_family_id');
            });
        }

        // ancillary prices: family scope → class scope
        if (! Schema::hasColumn('ancillary_prices', 'booking_class_id')) {
            Schema::table('ancillary_prices', function (Blueprint $table): void {
                $table->foreignId('booking_class_id')->nullable()->after('seat_type')
                    ->constrained('booking_classes')->nullOnDelete();
            });
        }
        if (Schema::hasColumn('ancillary_prices', 'fare_family_id')) {
            DB::table('ancillary_prices')->whereNotNull('fare_family_id')->update([
                'booking_class_id' => DB::raw(
                    '(SELECT booking_class_id FROM fare_families WHERE fare_families.id = ancillary_prices.fare_family_id)'
                ),
            ]);
            Schema::table('ancillary_prices', function (Blueprint $table): void {
                $table->dropUnique('ancillary_prices_dedupe_unique');
            });
            Schema::table('ancillary_prices', function (Blueprint $table): void {
                $table->dropColumn('family_scope');
                $table->dropConstrainedForeignId('fare_family_id');
            });
        }
        if (! Schema::hasColumn('ancillary_prices', 'class_scope')) {
            Schema::table('ancillary_prices', function (Blueprint $table): void {
                $table->unsignedBigInteger('class_scope')
                    ->storedAs('IFNULL(booking_class_id,0)')->after('booking_class_id');
                $table->unique(
                    ['ancillary_id', 'route_scope', 'seat_scope', 'class_scope'],
                    'ancillary_prices_dedupe_unique'
                );
            });
        }

        Schema::dropIfExists('fare_families');
    }

    public function down(): void
    {
        Schema::create('fare_families', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->string('cabin', 20);
            $table->foreignId('booking_class_id')->nullable()
                ->constrained('booking_classes')->nullOnDelete();
            $table->json('rules')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'fare_families_code_unique');
            $table->index(['company_id', 'cabin', 'status'], 'fare_families_scope_idx');
        });

        // one family per booking class that carries rules
        DB::table('booking_classes')->whereNotNull('rules')->orderBy('id')->get()
            ->each(function (object $class): void {
                DB::table('fare_families')->insert([
                    'company_id' => $class->company_id,
                    'code' => $class->code,
                    'name' => $class->name,
                    'cabin' => $class->cabin,
                    'booking_class_id' => $class->id,
                    'rules' => $class->rules,
                    'sort_order' => $class->sort_order,
                    'status' => 'active',
                    'created_at' => now('UTC'),
                    'updated_at' => now('UTC'),
                ]);
            });

        $familyFor = fn (string $table): string => sprintf(
            '(SELECT id FROM fare_families WHERE fare_families.booking_class_id = %s.booking_class_id LIMIT 1)',
            $table
        );

        Schema::table('booking_segments', function (Blueprint $table): void {
            $table->foreignId('fare_family_id')->nullable()->after('flight_id')
                ->constrained('fare_families')->nullOnDelete();
        });
        DB::table('booking_segments')->whereNotNull('booking_class_id')->update([
            'fare_family_id' => DB::raw($familyFor('booking_segments')),
        ]);

        Schema::table('ancillary_prices', function (Blueprint $table): void {
            $table->dropUnique('ancillary_prices_dedupe_unique');
        });
        Schema::table('ancillary_prices', function (Blueprint $table): void {
            $table->dropColumn('class_scope');
            $table->foreignId('fare_family_id')->nullable()->after('seat_type')
                ->constrained('fare_families')->nullOnDelete();
        });
        DB::table('ancillary_prices')->whereNotNull('booking_class_id')->update([
            'fare_family_id' => DB::raw($familyFor('ancillary_prices')),
        ]);
        Schema::table('ancillary_prices', function (Blueprint $table): void {
            $table->unsignedBigInteger('family_scope')
                ->storedAs('IFNULL(fare_family_id,0)')->after('fare_family_id');
            $table->unique(
                ['ancillary_id', 'route_scope', 'seat_scope', 'family_scope'],
                'ancillary_prices_dedupe_unique'
            );
        });

        Schema::table('fares', function (Blueprint $table): void {
            $table->dropUnique('fares_dedupe_unique');
            $table->foreignId('fare_family_id')->nullable()->after('route_id')
                ->constrained('fare_families')->nullOnDelete();
        });
        DB::table('fares')->whereNotNull('booking_class_id')->update([
            'fare_family_id' => DB::raw($familyFor('fares')),
        ]);
        Schema::table('fares', function (Blueprint $table): void {
            $table->unique(
                ['route_id', 'fare_family_id', 'pax_type', 'trip_type', 'travel_from'],
                'fares_dedupe_unique'
            );
        });

        Schema::table('booking_classes', function (Blueprint $table): void {
            $table->dropColumn('rules');
        });
    }
};
