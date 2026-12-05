<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('type', 20)->default('customer')->index()->after('id');
            $table->foreignId('company_id')->nullable()->after('type')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->after('company_id')->nullOnDelete();
            $table->string('status', 20)->default('active')->index()->after('branch_id');
            $table->string('locale', 10)->default('en')->after('remember_token');
            $table->string('phone', 40)->nullable()->after('locale');
            $table->timestamp('password_changed_at')->nullable()->after('password');
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->unsignedSmallInteger('failed_login_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('company_id');
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn([
                'type', 'status', 'locale', 'phone', 'password_changed_at',
                'last_login_at', 'last_login_ip', 'failed_login_attempts',
                'locked_until',
            ]);
        });
    }
};
