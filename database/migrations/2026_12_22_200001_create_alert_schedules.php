<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('type');
            $table->json('days');
            $table->boolean('send_tornado_warnings')->default(true);
            $table->timestamps();
        });

        // Nulled on delete so removing an account never trips over its own rules; DeleteAlertSchedule refuses in-use ones.
        Schema::table('alert_rules', function (Blueprint $table) {
            $table->foreignId('alert_schedule_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('alert_rules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('alert_schedule_id');
        });

        Schema::dropIfExists('alert_schedules');
    }
};
