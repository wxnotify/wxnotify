<?php

use App\Models\AlertSchedule;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        AlertSchedule::fromQuietWindows();

        Schema::table('alert_rules', function (Blueprint $table) {
            $table->dropColumn(['quiet_hours_start', 'quiet_hours_end']);
        });
    }

    public function down(): void
    {
        // The columns come back empty; the schedules keep the hours.
        Schema::table('alert_rules', function (Blueprint $table) {
            $table->time('quiet_hours_start')->nullable();
            $table->time('quiet_hours_end')->nullable();
        });
    }
};
