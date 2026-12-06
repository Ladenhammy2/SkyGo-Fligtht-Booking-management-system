<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// `delayed` is a reserved word in MariaDB/MySQL (INSERT DELAYED) — the
// column must be renamed or every aggregate over it needs quoting.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dashboard_snapshots', function (Blueprint $table) {
            $table->renameColumn('delayed', 'delayed_deps');
        });
    }

    public function down(): void
    {
        Schema::table('dashboard_snapshots', function (Blueprint $table) {
            $table->renameColumn('delayed_deps', 'delayed');
        });
    }
};
