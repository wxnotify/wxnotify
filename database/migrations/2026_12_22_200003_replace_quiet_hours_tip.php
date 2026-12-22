<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The "Did You Know?" tip about quiet hours is no longer true: schedules hold Nationwide, office and forecast
 * discussion alerts too. Rewritten in place so staff's choice to hide it is kept.
 */
return new class extends Migration
{
    private const OLD = 'Setting up Quiet Hours on an alert rule doesn\'t block life-safety alerts for Nationwide, WFO, or Forecast Discussion rules — those always deliver, day or night.';

    private const NEW = 'A schedule can hold an alert outside the hours you choose, such as for your office. New schedules still send Tornado Warnings, and you can turn that off.';

    public function up(): void
    {
        DB::table('did_you_knows')->where('body', self::OLD)->update(['body' => self::NEW]);
    }

    public function down(): void
    {
        DB::table('did_you_knows')->where('body', self::NEW)->update(['body' => self::OLD]);
    }
};
