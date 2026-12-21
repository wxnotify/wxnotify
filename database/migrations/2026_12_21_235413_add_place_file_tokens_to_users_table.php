<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // SHA-256 of the private place file links; the plain link is shown once and never stored.
            $table->char('place_file_places_token_hash', 64)->nullable()->unique();
            $table->char('place_file_live_token_hash', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['place_file_places_token_hash', 'place_file_live_token_hash']);
        });
    }
};
