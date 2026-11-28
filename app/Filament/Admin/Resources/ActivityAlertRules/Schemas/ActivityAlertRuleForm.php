<?php

namespace App\Filament\Admin\Resources\ActivityAlertRules\Schemas;

use App\Actions\Visibility\SendTestActivityAlert;
use App\Enums\ActivityAlertScope;
use App\Enums\ActivityAlertType;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ActivityAlertRuleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('name')
                    ->maxLength(255)
                    ->helperText('An admin-facing label for this rule.'),
                Select::make('scope')
                    ->options(collect(ActivityAlertScope::cases())->mapWithKeys(fn (ActivityAlertScope $s) => [$s->value => $s->label()]))
                    ->required()
                    ->live(),
                Select::make('users')
                    ->relationship('users', 'email')
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->visible(fn (Get $get): bool => $get('scope') === ActivityAlertScope::SpecificUsers->value)
                    ->required(fn (Get $get): bool => $get('scope') === ActivityAlertScope::SpecificUsers->value),
                CheckboxList::make('activity_types')
                    ->options(collect(ActivityAlertType::cases())->mapWithKeys(fn (ActivityAlertType $t) => [$t->value => $t->label()]))
                    ->columns(2)
                    ->required(),
                TextInput::make('apprise_target')
                    ->label('Apprise target')
                    ->required()
                    ->helperText('An Apprise URL, e.g. slack://token/botname/channel.')
                    ->suffixAction(self::sendTestMessageAction()),
                Toggle::make('is_active')
                    ->default(true),
            ]);
    }

    /**
     * Always enabled: the field is not live, so a button disabled while empty would stay disabled after typing.
     */
    private static function sendTestMessageAction(): Action
    {
        return Action::make('sendTestMessage')
            ->label('Send test message')
            ->tooltip('Sends a real message to the target typed here. The rule is not saved.')
            ->icon(Heroicon::PaperAirplane)
            ->action(function (Get $get): void {
                $target = trim((string) $get('apprise_target'));

                $result = $target === ''
                    ? ['ok' => false, 'message' => 'Enter an Apprise target first.']
                    : app(SendTestActivityAlert::class)($target);

                Notification::make()
                    ->title($result['ok'] ? 'Test message sent' : 'Test message failed')
                    ->body($result['message'])
                    ->status($result['ok'] ? 'success' : 'danger')
                    ->send();
            });
    }
}
