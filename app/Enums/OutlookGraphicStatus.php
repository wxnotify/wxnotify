<?php

namespace App\Enums;

enum OutlookGraphicStatus: string
{
    case Waiting = 'waiting';
    case Ready = 'ready';
    case GaveUp = 'gave_up';
}
