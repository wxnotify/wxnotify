<?php

namespace App\Filament\Dashboard\Resources\AlertSchedules\Pages;

use App\Actions\Schedules\SaveAlertSchedule;
use App\Filament\Dashboard\Resources\AlertSchedules\AlertScheduleResource;
use App\Filament\Dashboard\Resources\AlertSchedules\Schemas\AlertScheduleForm;
use App\Filament\Dashboard\Resources\Concerns\DescribesListPage;
use App\Models\AlertSchedule;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAlertSchedules extends ListRecords
{
    use DescribesListPage;

    protected static string $resource = AlertScheduleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->using(fn (array $data): AlertSchedule => AlertScheduleForm::saveForForm(fn (): AlertSchedule => app(SaveAlertSchedule::class)(auth()->user(), $data)))
                ->createAnother(false)
                ->disabled(fn (): bool => auth()->user()->alertSchedules()->count() >= AlertSchedule::MAX_PER_USER)
                ->tooltip(fn (): ?string => auth()->user()->alertSchedules()->count() >= AlertSchedule::MAX_PER_USER
                    ? 'You can have up to '.AlertSchedule::MAX_PER_USER.' schedules.'
                    : null),
        ];
    }

    protected function pageDescription(): string
    {
        return 'When your alerts may notify you. Make a schedule here, then choose it on an alert. Daily Weather Summary and Outlook Report alerts have their own send time.';
    }
}
