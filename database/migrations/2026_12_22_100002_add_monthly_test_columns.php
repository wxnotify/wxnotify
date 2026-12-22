<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_channels', function (Blueprint $table) {
            $table->boolean('monthly_test_enabled')->default(false);
            $table->timestamp('monthly_test_enabled_at')->nullable();
            $table->string('monthly_test_period', 7)->nullable();
            $table->string('monthly_test_result')->nullable();
            $table->string('monthly_test_detail')->nullable();
            $table->timestamp('monthly_test_result_at')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('monthly_test_time', 5)->default('10:00');
            $table->string('monthly_test_risk')->default('slight');
            $table->timestamp('monthly_test_settings_changed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('notification_channels', function (Blueprint $table) {
            $table->dropColumn(['monthly_test_enabled', 'monthly_test_enabled_at', 'monthly_test_period', 'monthly_test_result', 'monthly_test_detail', 'monthly_test_result_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['monthly_test_time', 'monthly_test_risk', 'monthly_test_settings_changed_at']);
        });
    }
};
