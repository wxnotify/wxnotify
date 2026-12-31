<?php

namespace App\Filament\Dashboard\Pages;

use App\Actions\Channels\BeginChannelConnection;
use App\Actions\Channels\VerifyChannelConfirmationCode;
use App\Exceptions\ChannelCodeNotSent;
use App\Exceptions\ChannelCodeThrottled;
use App\Models\NotificationChannel;
use App\Support\ChannelTypes\ChannelTypeRegistry;
use App\Support\ChannelTypes\Contracts\ByoChannelType;
use App\Support\ChannelTypes\Contracts\ChannelType;
use BackedEnum;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Guava\FilamentKnowledgeBase\Contracts\HasKnowledgeBase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use ToneGabes\BetterOptions\Forms\Components\RadioCards;
use UnitEnum;

class ConnectChannel extends Page implements HasForms, HasKnowledgeBase
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static string|UnitEnum|null $navigationGroup = 'Alerting';

    protected static ?string $navigationLabel = 'New Channel';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.dashboard.pages.connect-channel';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        $registry = app(ChannelTypeRegistry::class);
        $picker = $registry->forPicker();

        return $schema
            ->statePath('data')
            ->components([
                Wizard::make([
                    Step::make('Choose a channel')
                        ->schema([
                            RadioCards::make('channel_type')
                                ->hiddenLabel()
                                ->options($picker->mapWithKeys(fn (array $row) => [$row['type']->slug() => $row['type']->label()]))
                                ->icons($picker->mapWithKeys(fn (array $row) => [$row['type']->slug() => $row['type']->icon()]))
                                ->disableOptionWhen(fn (string $value): bool => ! auth()->user()->canAddChannel($value))
                                // tonegabes/filament-better-options v1.4's Heroicons fallback for the
                                // radio idle indicator is 'heroicon-o-circle', which doesn't exist in
                                // Heroicons (confirmed: no outline or solid "circle" icon ships in the
                                // installed heroicons set) — every unselected card throws
                                // Svg by name "o-circle" from set "heroicons" not found. Hiding the
                                // indicator sidesteps the broken default entirely; the channel icon
                                // itself plus the card's selected-state styling already communicate
                                // selection without it.
                                ->hiddenIndicator()
                                ->columns(3)
                                ->required()
                                ->live()
                                ->afterStateUpdated(fn (?string $state, Set $set) => $this->resetSetupStep($state, $set)),
                        ]),
                    Step::make('Set it up')
                        ->schema(fn (Get $get) => $get('channel_type')
                            ? $registry->find($get('channel_type'))?->formSchema() ?? []
                            : [])
                        ->afterValidation(function (Get $get, Set $set) {
                            $pending = $this->wizardPendingChannel((string) $get('channel_type'), $get('channel_id'));
                            $type = $this->availableTypeOrHalt((string) $get('channel_type'), $pending);

                            try {
                                $channel = app(BeginChannelConnection::class)(auth()->user(), $type, $get(), pending: $pending);
                            } catch (\InvalidArgumentException $e) {
                                Notification::make()->title($e->getMessage())->danger()->send();

                                throw new Halt;
                            } catch (ChannelCodeThrottled $e) {
                                Notification::make()->title(ChannelCodeThrottled::TITLE)->body($e->hint())->danger()->send();

                                throw new Halt;
                            } catch (ChannelCodeNotSent) {
                                Notification::make()
                                    ->title('Couldn\'t send your confirmation code')
                                    ->body($type instanceof ByoChannelType
                                        ? $type->codeNotSentHint()
                                        : 'The notification service is temporarily unavailable. Please try again in a moment.')
                                    ->danger()
                                    ->send();

                                throw new Halt;
                            }

                            $set('channel_id', $channel->id);
                        }),
                    Step::make('Confirm')
                        ->schema([
                            Hidden::make('channel_id'),
                            TextInput::make('confirmation_code')
                                ->label('Confirmation code')
                                ->required()
                                // The signing secret is shown on step 2 now, so the
                                // only thing left to say here is where the code went.
                                ->helperText(fn (Get $get): string => $this->confirmStepHint($get('channel_type'), $get('channel_id'))),
                        ]),
                ])
                    ->submitAction(new HtmlString(Blade::render(<<<'BLADE'
                        <x-filament::button type="submit">
                            Confirm &amp; connect
                        </x-filament::button>
                    BLADE))),
            ]);
    }

    /**
     * The picked type, re-checked on the server: the step index of Wizard::nextStep() comes from
     * the client, so step 2 can be submitted without step 1's option validation ever running.
     * Only a type the picker offers (enabled in the catalog and available) that the subscriber's
     * plan can add gets past here. Re-submitting for the wizard's own pending channel refreshes
     * it rather than adding one, so it is only held to the type's tier: that channel already
     * fills the free slot it would otherwise be refused for.
     *
     * @throws Halt
     */
    private function availableTypeOrHalt(string $slug, ?NotificationChannel $pending): ChannelType
    {
        $type = app(ChannelTypeRegistry::class)->forPicker()
            ->first(fn (array $row): bool => $row['type']->slug() === $slug)['type'] ?? null;

        if ($type === null) {
            Notification::make()->title('That channel type isn\'t available.')->danger()->send();

            throw new Halt;
        }

        $allowed = $pending !== null
            ? auth()->user()->meetsChannelTier($slug)
            : auth()->user()->canAddChannel($slug);

        if (! $allowed) {
            Notification::make()
                ->title('Your plan can\'t add that channel')
                ->body('Remove a channel, or upgrade, to add another.')
                ->danger()
                ->send();

            throw new Halt;
        }

        return $type;
    }

    /**
     * The channel an earlier submit of this wizard run created, so stepping back and submitting
     * step 2 again refreshes it instead of adding a second channel (or being refused one).
     * `channel_id` is client state, so only the subscriber's own, still unverified channel of the
     * picked type counts; BeginChannelConnection also keeps a phone channel to the same number.
     */
    private function wizardPendingChannel(string $slug, mixed $channelId): ?NotificationChannel
    {
        if (blank($channelId)) {
            return null;
        }

        return NotificationChannel::query()
            ->whereKey($channelId)
            ->where('user_id', auth()->id())
            ->where('channel_type', $slug)
            ->whereNull('verified_at')
            ->first();
    }

    /**
     * Where the code went: a bring-your-own type (phone or messaging) says it from the subscriber's
     * own pending channel; a webhook points at the payload's "code" field.
     */
    private function confirmStepHint(?string $slug, mixed $channelId): string
    {
        $type = app(ChannelTypeRegistry::class)->find((string) $slug);

        if ($type instanceof ByoChannelType && filled($channelId)) {
            $channel = NotificationChannel::query()
                ->whereKey($channelId)
                ->where('user_id', auth()->id())
                ->first();

            if ($channel !== null) {
                return $type->confirmationHint($channel);
            }
        }

        return $slug === 'webhook'
            ? 'We just sent a confirmation message to your endpoint; enter the 6-digit code from its "code" field.'
            : 'We just sent a 6-digit code to the channel you configured.';
    }

    /**
     * Point step 2 at the newly-chosen channel type.
     *
     * Step 2's schema is built from the picked type, so its fields only come
     * into existence after this request — and Schema::fill() (the only thing
     * that applies a field's ->default()) ran back at mount(), when the step
     * was still empty. Wizard::nextStep() fills the arriving step's paths with
     * NULL, not with defaults. So the defaults are seeded here instead,
     * otherwise every option would open blank and save as null.
     *
     * Every other type's setup fields are cleared first: stepping back and
     * connecting a different type in the same wizard must not leave the
     * previous type's URL or signing secret sitting in the form state.
     */
    private function resetSetupStep(?string $slug, Set $set): void
    {
        $registry = app(ChannelTypeRegistry::class);

        foreach ($registry->all() as $type) {
            foreach ($type->formSchema() as $component) {
                if ($component instanceof Field) {
                    $set($component->getName(), null);
                }
            }
        }

        foreach ($registry->find((string) $slug)?->formSchema() ?? [] as $component) {
            if ($component instanceof Field) {
                $set($component->getName(), $component->getDefaultState());
            }
        }
    }

    public function connect(): void
    {
        // Deliberately not $this->form->getState(): that re-validates every
        // step, including step 1's channel_type — which by now legitimately
        // fails its own disableOptionWhen() check, since the pending channel
        // created after step 2 counts against the very slot that selection
        // used. Steps 1 and 2 already ran their own validation when the
        // subscriber advanced past them; only the confirmation code itself
        // needs validating here.
        $channelId = $this->data['channel_id'] ?? null;
        $code = trim((string) ($this->data['confirmation_code'] ?? ''));

        if (blank($channelId) || blank($code)) {
            Notification::make()
                ->title('Enter the confirmation code')
                ->danger()
                ->send();

            return;
        }

        $channel = NotificationChannel::findOrFail($channelId);

        if ($channel->user_id !== auth()->id()) {
            abort(403);
        }

        $verified = app(VerifyChannelConfirmationCode::class)($channel, $code);

        if (! $verified) {
            Notification::make()
                ->title('That code didn\'t match')
                ->body('Double-check the code and try again — codes expire after 15 minutes.')
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title('Channel connected')
            ->success()
            ->send();

        $this->redirect(route('filament.dashboard.resources.notification-channels.index'));
    }

    public static function getDocumentation(): array
    {
        return ['adding-a-channel'];
    }
}
