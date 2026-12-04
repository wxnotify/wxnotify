<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class UpdateSettings extends Settings
{
    public bool $update_check_enabled;

    public ?string $latest_release_version;

    public ?string $latest_release_url;

    public static function group(): string
    {
        return 'updates';
    }
}
