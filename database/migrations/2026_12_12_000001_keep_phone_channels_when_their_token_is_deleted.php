<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A phone's channel now outlives its app token (sign-out, expiry, revoke), so it stays on its alerts and
     * the phone can take it back.
     */
    public function up(): void
    {
        Schema::table('notification_channels', function (Blueprint $table): void {
            $table->dropForeign(['personal_access_token_id']);
            $table->foreign('personal_access_token_id')->references('id')->on('personal_access_tokens')->nullOnDelete();
        });
    }

    /**
     * Signed-out phones are deleted first, as the cascade would have done: the older code this returns to has no
     * dormant check and would send to them.
     */
    public function down(): void
    {
        DB::table('notification_channels')->where('channel_type', 'mobile_push')->whereNull('personal_access_token_id')->delete();

        Schema::table('notification_channels', function (Blueprint $table): void {
            $table->dropForeign(['personal_access_token_id']);
            $table->foreign('personal_access_token_id')->references('id')->on('personal_access_tokens')->cascadeOnDelete();
        });
    }
};
