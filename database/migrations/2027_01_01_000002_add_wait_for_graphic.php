<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alert_rule_product', function (Blueprint $table): void {
            $table->boolean('wait_for_graphic')->default(false);
        });

        Schema::create('outlook_graphic_holds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('outlook_graphic_id')->constrained()->cascadeOnDelete();
            $table->foreignId('alert_rule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('notification_channel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['outlook_graphic_id', 'alert_rule_id', 'notification_channel_id'], 'outlook_graphic_holds_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outlook_graphic_holds');

        Schema::table('alert_rule_product', function (Blueprint $table): void {
            $table->dropColumn('wait_for_graphic');
        });
    }
};
