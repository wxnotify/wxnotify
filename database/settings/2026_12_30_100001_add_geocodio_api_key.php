<?php

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('secrets', function (SettingsBlueprint $blueprint): void {
            $blueprint->addEncrypted('geocodio_api_key', null);
        });
    }

    public function down(): void
    {
        $this->migrator->inGroup('secrets', function (SettingsBlueprint $blueprint): void {
            $blueprint->delete('geocodio_api_key');
        });
    }
};
