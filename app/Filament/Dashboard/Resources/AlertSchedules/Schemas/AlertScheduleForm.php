<?php

namespace App\Filament\Dashboard\Resources\AlertSchedules\Schemas;

use App\Enums\ScheduleType;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

class AlertScheduleForm
{
    private const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    /**
     * Runs a SaveAlertSchedule call for the dashboard's modal, re-keying its validation errors to the mounted
     * action's fields so they show (the API keeps the bare keys).
     *
     * @template T
     *
     * @param  callable(): T  $save
     * @return T
     */
    public static function saveForForm(callable $save): mixed
    {
        try {
            return $save();
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn (array $messages, string $key): array => ["mountedActions.0.data.{$key}" => $messages])->all(),
            );
        }
    }

    public static function configure(Schema $schema): Schema
    {
        $days = [];

        foreach (self::WEEKDAYS as $day => $weekday) {
            $hours = fn (Get $get): bool => $get("days.{$day}.mode") === 'hours';

            $days[] = Grid::make(3)->schema([
                Select::make("days.{$day}.mode")
                    ->label($weekday)
                    ->options(['off' => 'Off', 'all_day' => 'All day', 'hours' => 'Set hours'])
                    ->default('off')
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live(),
                TimePicker::make("days.{$day}.start")->label('From')->seconds(false)->required()->visible($hours),
                TimePicker::make("days.{$day}.end")->label('To')->seconds(false)->required()->visible($hours),
            ]);
        }

        return $schema->columns(1)->components([
            TextInput::make('name')->required()->maxLength(100),
            Radio::make('type')
                ->options(collect(ScheduleType::cases())->mapWithKeys(fn (ScheduleType $type): array => [$type->value => $type->label()])->all())
                ->default(ScheduleType::Quiet->value)
                ->required()
                ->helperText('A range that ends earlier than it starts runs past midnight.'),
            ...$days,
            Checkbox::make('send_tornado_warnings')
                ->label('Still send Tornado Warnings when this schedule holds alerts')
                ->default(true),
        ]);
    }
}
