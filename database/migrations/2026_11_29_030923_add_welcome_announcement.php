<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Adds the default welcome for people who sign up from now on. It is added once; staff may
     * edit or delete it afterwards. Inserted without the model, so later model changes cannot
     * break this migration.
     */
    public function up(): void
    {
        DB::table('announcements')->insert([
            'title' => 'Welcome to '.config('app.name').', {name}!',
            'body' => <<<'MARKDOWN'
                Thanks for signing up. Here is how to start getting alerts:

                1. [Add a location](/dashboard/locations/create)
                2. [Connect a notification channel](/dashboard/connect-channel)
                3. [Create your first alert](/dashboard/alert-rules/create)
                MARKDOWN,
            'type' => 'success',
            'scope' => 'new_subscribers',
            'is_active' => true,
            'is_dismissible' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Deletes every New subscribers announcement, including ones staff wrote: the earlier code
     * cannot read that audience.
     */
    public function down(): void
    {
        DB::table('announcements')->where('scope', 'new_subscribers')->delete();
    }
};
