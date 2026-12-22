<?php

namespace App\Filament\Dashboard\Resources\NotificationChannels\Pages;

use App\Enums\OutlookCategory;
use App\Filament\Dashboard\Pages\ConnectChannel;
use App\Filament\Dashboard\Resources\Concerns\DescribesListPage;
use App\Filament\Dashboard\Resources\NotificationChannels\NotificationChannelResource;
use App\Settings\GeneralSettings;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Carbon;

class ListNotificationChannels extends ListRecords
{
    use DescribesListPage;

    protected static string $resource = NotificationChannelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('monthlyTestSettings')
                ->label('Monthly test settings')
                ->color('gray')
                ->modalDescription(fn (): string => 'Tests go out on the first '.Carbon::getDays()[app(GeneralSettings::class)->monthly_test_weekday % 7].' of each month, in your profile\'s timezone, to the channels you turn them on for.')
                ->fillForm(fn (): array => [
                    'monthly_test_time' => auth()->user()->refresh()->monthly_test_time,
                    'monthly_test_risk' => auth()->user()->monthly_test_risk,
                ])
                ->schema([
                    TimePicker::make('monthly_test_time')
                        ->label('Time of day')
                        ->seconds(false)
                        ->format('H:i')
                        ->required(),
                    Select::make('monthly_test_risk')
                        ->label('Skip the test when any of your places has a risk of at least')
                        ->options(collect([OutlookCategory::Marginal, OutlookCategory::Slight, OutlookCategory::Enhanced, OutlookCategory::Moderate, OutlookCategory::High])
                            ->mapWithKeys(fn (OutlookCategory $category): array => [$category->value => $category->label()])
                            ->all())
                        ->selectablePlaceholder(false)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $user = auth()->user();
                    $user->forceFill(['monthly_test_time' => substr((string) $data['monthly_test_time'], 0, 5), 'monthly_test_risk' => $data['monthly_test_risk']]);

                    if ($user->isDirty(['monthly_test_time', 'monthly_test_risk'])) {
                        $user->forceFill(['monthly_test_settings_changed_at' => now()])->save();
                    }

                    Notification::make()->success()->title('Monthly test settings saved')->send();
                }),
            Action::make('connect')
                ->label('New channel')
                ->url(ConnectChannel::getUrl()),
        ];
    }

    protected function pageDescription(): string
    {
        return 'Where your alerts actually get delivered — email, Discord, SMS, and more. Add and verify a channel here, then choose it when creating an alert.';
    }
}
