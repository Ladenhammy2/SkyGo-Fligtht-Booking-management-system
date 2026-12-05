<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('flight_inventory', function (Blueprint $table) {
            $table->index('flight_id', 'flight_inventory_flight_fk');
            $table->dropUnique('flight_inventory_cabin_unique');
            $table->dropColumn('available');
        });
        Schema::table('flight_inventory', function (Blueprint $table) {
            $table->renameColumn('capacity', 'authorized');
        });
        Schema::table('flight_inventory', function (Blueprint $table) {
            $table->foreignId('booking_class_id')->nullable()->after('flight_id')
                ->constrained('booking_classes')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->boolean('overbooking_allowed')->default(false);
            $table->unsignedSmallInteger('available')
                ->virtualAs('`authorized` - `sold` - `held`')->stored();

            $table->unique(['flight_id', 'booking_class_id'], 'flight_inventory_class_unique');
        });
        // §6 CHECK constraints — enforced on MariaDB 10.4.
        DB::statement('ALTER TABLE flight_inventory ADD CONSTRAINT flight_inventory_nonneg CHECK (sold >= 0 AND held >= 0)');
        DB::statement('ALTER TABLE flight_inventory ADD CONSTRAINT flight_inventory_cap CHECK (sold + held <= authorized)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE flight_inventory DROP CONSTRAINT flight_inventory_nonneg');
        DB::statement('ALTER TABLE flight_inventory DROP CONSTRAINT flight_inventory_cap');
        Schema::table('flight_inventory', function (Blueprint $table) {
            $table->dropUnique('flight_inventory_class_unique');
            $table->dropConstrainedForeignId('booking_class_id');
            $table->dropColumn(['version', 'overbooking_allowed', 'available']);
            $table->renameColumn('authorized', 'capacity');
            $table->unsignedSmallInteger('available')->virtualAs('`capacity` - `sold` - `held`');
            $table->unique(['flight_id', 'cabin'], 'flight_inventory_cabin_unique');
        });
    }
};
