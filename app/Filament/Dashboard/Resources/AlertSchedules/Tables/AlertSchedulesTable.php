<?php

namespace App\Filament\Dashboard\Resources\AlertSchedules\Tables;

use App\Actions\Schedules\DeleteAlertSchedule;
use App\Actions\Schedules\SaveAlertSchedule;
use App\Enums\ScheduleType;
use App\Exceptions\ScheduleInUse;
use App\Filament\Dashboard\Resources\AlertSchedules\Schemas\AlertScheduleForm;
use App\Models\AlertSchedule;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AlertSchedulesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('type')->badge()->formatStateUsing(fn (ScheduleType $state): string => ucfirst($state->value)),
                TextColumn::make('alert_rules_count')->counts('alertRules')->label('Alerts'),
                IconColumn::make('send_tornado_warnings')->label('Tornado Warnings')->boolean(),
            ])
            ->defaultSort('name')
            ->emptyStateHeading('No schedules yet')
            ->emptyStateDescription('Alerts without a schedule can notify you at any time.')
            ->recordActions([
                EditAction::make()
                    ->using(fn (AlertSchedule $record, array $data): AlertSchedule => AlertScheduleForm::saveForForm(fn (): AlertSchedule => app(SaveAlertSchedule::class)(auth()->user(), $data, $record))),
                DeleteAction::make()
                    ->using(function (DeleteAction $action, AlertSchedule $record): bool {
                        try {
                            app(DeleteAlertSchedule::class)(auth()->user(), $record);
                        } catch (ScheduleInUse $e) {
                            Notification::make()
                                ->danger()
                                ->persistent()
                                ->title("Can't delete {$record->name}")
                                ->body('It\'s used by: '.implode(', ', $e->alertNames).'. Change those alerts first.')
                                ->send();

                            $action->halt();
                        }

                        return true;
                    }),
            ]);
    }
}
