<x-filament-widgets::widget>
    {{-- Checked again so that the notice goes away as soon as it is dismissed. --}}
    @if (static::canView())
        <x-filament::section>
            <div class="flex items-center gap-4">
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-medium text-gray-950 dark:text-white">
                        WxNotify v{{ $latest }} is available. You have v{{ $current }}.
                    </p>

                    @if ($url)
                        <x-filament::link :href="$url" target="_blank" rel="noopener noreferrer">
                            See what changed
                        </x-filament::link>
                    @endif
                </div>

                <x-filament::icon-button
                    color="gray"
                    icon="heroicon-o-x-mark"
                    label="Dismiss"
                    wire:click="dismiss"
                />
            </div>
        </x-filament::section>
    @endif
</x-filament-widgets::widget>
