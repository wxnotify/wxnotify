<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outlook_graphics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ingested_product_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->string('status');
            $table->string('path')->nullable();
            $table->string('mime')->nullable();
            $table->timestampTz('issued_at');
            $table->timestampTz('alerts_wait_until');
            $table->timestampTz('check_until');
            $table->timestamps();

            $table->index(['status', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outlook_graphics');
    }
};
