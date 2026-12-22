<?php

namespace App\Enums;

/**
 * Whether any of an account's places is in a severe-weather risk area today. Unknown is not Clear.
 */
enum SevereWeatherRisk
{
    case Clear;
    case Severe;
    case Unknown;
}
