<?php

namespace App\Filament\Dashboard\Resources\AlertSchedules;

use App\Filament\Dashboard\Resources\AlertSchedules\Pages\ListAlertSchedules;
use App\Filament\Dashboard\Resources\AlertSchedules\Schemas\AlertScheduleForm;
use App\Filament\Dashboard\Resources\AlertSchedules\Tables\AlertSchedulesTable;
use App\Models\AlertSchedule;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class AlertScheduleResource extends Resource
{
    protected static ?string $model = AlertSchedule::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Alerting';

    protected static ?string $navigationLabel = 'Schedules';

    protected static ?string $modelLabel = 'schedule';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereBelongsTo(auth()->user());
    }

    public static function form(Schema $schema): Schema
    {
        return AlertScheduleForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AlertSchedulesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAlertSchedules::route('/'),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getEloquentQuery()->count();
    }
}
