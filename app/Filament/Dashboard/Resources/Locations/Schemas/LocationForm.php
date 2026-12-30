<?php

namespace App\Filament\Dashboard\Resources\Locations\Schemas;

use App\Actions\Locations\SearchPlaces;
use App\Actions\Traccar\ListTraccarDevices;
use App\Actions\Weather\ResolveTimezoneFromCoordinates;
use App\Enums\LocationType;
use App\Enums\MobileSource;
use App\Models\Location;
use App\Support\Filament\AddressPinpoint;
use App\Support\Timezones;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Exists;
use Tapp\FilamentTimezoneField\Forms\Components\TimezoneSelect;

class LocationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components(self::fields());
    }

    /**
     * @return array<Component>
     */
    public static function fields(): array
    {
        $isStationary = fn (Get $get): bool => $get('type') === LocationType::Stationary->value;

        return [
            TextInput::make('label')
                ->label('Name this location')
                ->placeholder("Home, Work, Mom's house…")
                ->required()
                ->maxLength(255),
            Radio::make('type')
                ->label('Location type')
                ->options([
                    LocationType::Stationary->value => 'Stationary',
                    LocationType::Mobile->value => 'Mobile (tracked live)',
                ])
                ->default(LocationType::Stationary)
                ->required()
                ->live(),
            ...self::stationaryFields(),
            ...self::mobileFields(),
            TimezoneSelect::make('timezone')
                ->label('Timezone')
                ->searchable()
                ->default(fn (): ?string => Timezones::forUser(auth()->user()))
                ->getTimezoneFromBrowser()
                ->required()
                ->visible($isStationary)
                ->helperText('Starts as your profile timezone when you\'ve set one, otherwise your browser\'s detected timezone — change it if this location is somewhere else (e.g. a relative\'s house). Used for alert schedules at this location.'),
        ];
    }

    /**
     * @return array<Component>
     */
    private static function stationaryFields(): array
    {
        $visible = fn (Get $get): bool => $get('type') === LocationType::Stationary->value;

        return [
            ...self::searchFields($visible),
            AddressPinpoint::make('coordinates')
                ->label('Location')
                ->provider('leaflet')
                ->latField('lat')
                ->lngField('lng')
                ->addressField('address')
                ->searchable(false)
                ->dehydrated(false)
                ->visible($visible),
            Hidden::make('lat')
                ->live()
                ->afterStateUpdated(fn (Set $set, Get $get) => self::seedTimezoneFallback($set, $get))
                ->required($visible)
                ->visible($visible),
            Hidden::make('lng')
                ->live()
                ->afterStateUpdated(fn (Set $set, Get $get) => self::seedTimezoneFallback($set, $get))
                ->required($visible)
                ->visible($visible),
            TextInput::make('address')
                ->label('Address')
                ->maxLength(255)
                ->visible($visible)
                ->helperText('Filled in from the map above. You can edit it, for example to add a unit number; moving the marker looks it up again.'),
        ];
    }

    /**
     * Address search with a button: nothing is sent while typing. These fields only drive the
     * map and the saved fields below, and are never saved themselves.
     *
     * @return array<Component>
     */
    private static function searchFields(Closure $visible): array
    {
        return [
            TextInput::make('place_search')
                ->label('Search for an address or place')
                ->maxLength(200)
                ->dehydrated(false)
                ->visible($visible)
                // Enter would otherwise submit the whole form.
                ->extraInputAttributes(['x-on:keydown.enter.prevent' => "\$el.closest('.fi-input-wrp').querySelector('button')?.click()"])
                ->suffixAction(Action::make('searchPlaces')
                    ->label('Search')
                    ->button()
                    ->action(fn (Set $set, Get $get, SearchPlaces $search) => self::searchPlaces($set, $get, $search))),
            Hidden::make('place_results')
                ->dehydrated(false)
                ->visible($visible),
            Radio::make('place_choice')
                ->label('Choose a match')
                ->options(fn (Get $get): array => array_column($get('place_results') ?? [], 'label'))
                ->live()
                ->afterStateUpdated(fn (mixed $state, Set $set, Get $get, Component $component) => self::choosePlace($state, $set, $get, $component->getLivewire()))
                ->dehydrated(false)
                ->visible(fn (Get $get): bool => $visible($get) && filled($get('place_results'))),
        ];
    }

    private static function searchPlaces(Set $set, Get $get, SearchPlaces $search): void
    {
        $query = trim((string) $get('place_search'));
        $set('place_results', []);
        $set('place_choice', null);

        if (mb_strlen($query) < 3) {
            Notification::make()->warning()->title('Type at least three characters to search.')->send();

            return;
        }

        $result = RateLimiter::attempt('web-place-search:'.auth()->id(), 10, fn (): bool => true)
            ? $search($query)
            : ['status' => 'throttled', 'places' => []];

        match ($result['status']) {
            'found' => $set('place_results', $result['places']),
            'none' => Notification::make()->warning()->title('No places found. Try a fuller address.')->send(),
            default => Notification::make()->warning()->title('Search is busy or unavailable. Try again in a moment.')->send(),
        };
    }

    private static function choosePlace(mixed $index, Set $set, Get $get, HasSchemas $livewire): void
    {
        $place = is_numeric($index) ? ($get('place_results')[(int) $index] ?? null) : null;

        if ($place === null) {
            return;
        }

        $set('lat', $place['lat']);
        $set('lng', $place['lng']);
        $set('address', $place['label']);
        $set('place_results', []);
        $set('place_choice', null);
        self::seedTimezoneFallback($set, $get);

        // The map ignores Livewire re-renders, so it is told where to go.
        $livewire->dispatch('pinpoint-address-chosen', lat: $place['lat'], lng: $place['lng']);
    }

    /**
     * @return array<Component>
     */
    private static function mobileFields(): array
    {
        $visible = fn (Get $get): bool => $get('type') === LocationType::Mobile->value;
        $isApp = fn (Get $get): bool => $get('mobile_source') === MobileSource::App->value;
        $traccarVisible = fn (Get $get): bool => $visible($get) && ! $isApp($get);
        $appVisible = fn (Get $get): bool => $visible($get) && $isApp($get);

        return [
            Hidden::make('mobile_source')
                ->default(MobileSource::Traccar)
                ->visible($visible),
            Select::make('traccar_server_id')
                ->label('Traccar server')
                ->options(fn (): array => auth()->user()->traccarServers()->pluck('label', 'id')->all())
                ->exists('traccar_servers', 'id', fn (Exists $rule): Exists => $rule->where('user_id', auth()->id()))
                ->required($traccarVisible)
                ->live()
                ->afterStateUpdated(fn (Set $set) => $set('traccar_device_id', null))
                ->visible($traccarVisible)
                ->helperText(fn (): ?string => auth()->user()->traccarServers()->exists()
                    ? null
                    : 'No Traccar servers yet — add one under Tools → Traccar Servers first.'),
            Callout::make('This location\'s device is missing')
                ->key('traccar_device_missing_notice')
                ->color('warning')
                ->icon('heroicon-o-exclamation-triangle')
                ->description(fn (?Location $record): string => 'The device linked here no longer exists on the Traccar server'
                    .($record?->traccar_device_missing_at !== null ? ' (first noticed '.$record->traccar_device_missing_at->diffForHumans().')' : '')
                    .', so this location is not being updated. Pick its device again below.')
                ->visible(fn (?Location $record, Get $get): bool => $traccarVisible($get)
                    && $record?->hasMissingDevice() === true
                    && (int) $get('traccar_device_id') === (int) $record->traccar_device_id
                    && (int) $get('traccar_server_id') === (int) $record->traccar_server_id)
                ->columnSpanFull(),
            Select::make('traccar_device_id')
                ->label('Device')
                ->options(fn (Get $get): array => self::deviceOptions($get('traccar_server_id')))
                ->required($traccarVisible)
                ->live()
                ->afterStateUpdated(function (Set $set, Get $get): void {
                    $devices = self::deviceOptions($get('traccar_server_id'));
                    $set('traccar_device_name', $devices[$get('traccar_device_id')] ?? null);
                })
                ->visible($traccarVisible)
                ->helperText(fn (Get $get): ?string => $get('traccar_server_id') !== null && self::deviceOptions($get('traccar_server_id')) === []
                    ? 'Couldn\'t reach this server, or it has no devices — check its URL and token under Tools → Traccar Servers.'
                    : null),
            Hidden::make('traccar_device_name')
                ->visible($traccarVisible),
            Placeholder::make('mobile_app_source')
                ->label('Source')
                ->content(fn (?Location $record): string => $record?->appToken !== null
                    ? 'WxNotify app — '.$record->appToken->name
                    : 'WxNotify app — not linked to a phone. Turn on location sharing in the app to link a phone again.')
                ->visible($appVisible),
            Select::make('mobile_update_interval_minutes')
                ->label('Update every')
                ->options([
                    5 => '5 minutes',
                    10 => '10 minutes',
                    15 => '15 minutes',
                    20 => '20 minutes',
                    25 => '25 minutes',
                    30 => '30 minutes',
                ])
                ->default(15)
                ->required($visible)
                ->visible($visible)
                ->helperText(fn (Get $get): string => $isApp($get)
                    ? 'The app re-reads this each time it opens; tighter intervals sharpen how current this location is at the cost of the phone\'s battery.'
                    : 'Tighter intervals sharpen how current this location is, at the cost of more Traccar/device battery use.'),
            Placeholder::make('mobile_last_known_address')
                ->label('Last known address')
                ->content(fn (?Location $record): string => filled($record?->address) ? (string) $record->address : 'Not looked up yet — it appears after the next position update.')
                ->visible(fn (Get $get, ?Location $record): bool => $visible($get) && $record !== null),
            Placeholder::make('mobile_schedule_note')
                ->label('')
                ->content('Mobile locations don\'t have a fixed timezone, so schedules on alerts for this location use the timezone on your Profile page. Until you set one there, they won\'t take effect.')
                ->visible($visible),
        ];
    }

    /**
     * @return array<int, string>
     */
    private static function deviceOptions(?int $traccarServerId): array
    {
        if ($traccarServerId === null) {
            return [];
        }

        $server = auth()->user()->traccarServers()->find($traccarServerId);

        if ($server === null) {
            return [];
        }

        $devices = Cache::remember(
            "traccar-devices:{$server->id}",
            now()->addSeconds(30),
            fn (): ?array => app(ListTraccarDevices::class)($server),
        );

        if ($devices === null) {
            return [];
        }

        return collect($devices)->pluck('name', 'id')->all();
    }

    /**
     * Fallback for when the browser-JS auto-detect on the timezone field
     * (TimezoneSelect::getTimezoneFromBrowser()) hasn't run — e.g. JS
     * disabled or blocked — leaving the required field blank. Derives a
     * best-guess timezone from the coordinates the subscriber actually
     * placed on the map instead, via ResolveTimezoneFromCoordinates. Only
     * fires when the field is still blank, so it never overwrites a value
     * the browser or the subscriber already set.
     */
    private static function seedTimezoneFallback(Set $set, Get $get): void
    {
        if (! blank($get('timezone'))) {
            return;
        }

        $lat = $get('lat');
        $lng = $get('lng');

        if (blank($lat) || blank($lng)) {
            return;
        }

        $timezone = app(ResolveTimezoneFromCoordinates::class)((float) $lat, (float) $lng);

        if ($timezone !== null) {
            $set('timezone', $timezone);
        }
    }
}
