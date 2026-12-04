<?php

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('updates', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('update_check_enabled', true);
            $blueprint->add('latest_release_version', null);
            $blueprint->add('latest_release_url', null);
        });
    }

    public function down(): void
    {
        $this->migrator->inGroup('updates', function (SettingsBlueprint $blueprint): void {
            $blueprint->delete('update_check_enabled');
            $blueprint->delete('latest_release_version');
            $blueprint->delete('latest_release_url');
        });
    }
};
