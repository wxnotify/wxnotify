<?php

namespace App\Filament\Dashboard\Pages;

use App\Actions\PlaceFiles\ManagePlaceFileLinks;
use App\Enums\PlaceFileKind;
use App\Http\Controllers\PlaceFileController;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;
use UnitEnum;

/**
 * The subscriber's radar place files: the six public links to copy, and the two private ones (saved Places, and
 * Live position, which is off until turned on). A private link is shown once, in the property below, right after it is
 * issued: only its hash is stored, so a later visit can only regenerate it. Every action works on the signed-in
 * subscriber alone, through ManagePlaceFileLinks.
 */
class PlaceFiles extends Page
{
    protected string $view = 'filament.dashboard.pages.place-files';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::MapPin;

    protected static string|UnitEnum|null $navigationGroup = 'Live Weather';

    protected static ?string $navigationLabel = 'Place Files';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Radar Place Files';

    #[Locked]
    public ?string $placesUrl = null;

    #[Locked]
    public ?string $liveUrl = null;

    public function createPlacesLink(): void
    {
        $this->placesUrl = $this->issue(PlaceFileKind::Places);
    }

    public function regeneratePlacesLink(): void
    {
        $this->placesUrl = $this->issue(PlaceFileKind::Places);
    }

    public function enableLiveLink(): void
    {
        $this->liveUrl = $this->issue(PlaceFileKind::Live);
    }

    public function regenerateLiveLink(): void
    {
        $this->liveUrl = $this->issue(PlaceFileKind::Live);
    }

    public function disableLiveLink(): void
    {
        app(ManagePlaceFileLinks::class)->revoke(auth()->user(), PlaceFileKind::Live);

        $this->liveUrl = null;
    }

    public function placesActive(): bool
    {
        return app(ManagePlaceFileLinks::class)->isActive(auth()->user()->fresh(), PlaceFileKind::Places);
    }

    public function liveActive(): bool
    {
        return app(ManagePlaceFileLinks::class)->isActive(auth()->user()->fresh(), PlaceFileKind::Live);
    }

    /**
     * @return array<string, string> label => URL
     */
    public function publicFiles(): array
    {
        $labels = [
            'spc-day1' => 'SPC convective outlook, Day 1',
            'spc-day2' => 'SPC convective outlook, Day 2',
            'spc-day3' => 'SPC convective outlook, Day 3',
            'spc-day48' => 'SPC convective outlook, Days 4-8',
            'spc-md' => 'SPC Mesoscale Discussions',
            'spc-watches' => 'SPC Tornado and Severe Thunderstorm Watches',
        ];

        return collect(PlaceFileController::PUBLIC_NAMES)
            ->mapWithKeys(fn (string $name): array => [$labels[$name] => route('place-files.public', $name)])
            ->all();
    }

    private function issue(PlaceFileKind $kind): string
    {
        $token = app(ManagePlaceFileLinks::class)->issue(auth()->user(), $kind);

        return route('place-files.private', ['token' => $token, 'file' => $kind->value]);
    }
}
