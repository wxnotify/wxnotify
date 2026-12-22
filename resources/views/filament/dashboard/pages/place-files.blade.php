<x-filament-panels::page>
    <x-filament::section heading="Public files" description="Add any of these to GR2Analyst, GRLevel3 or Supercell-Wx as a placefile. They are the same for everyone and update on their own.">
        <p class="mb-4 text-sm">
            Radar programs:
            <a href="https://www.grlevelx.com/gr2analyst/" target="_blank" rel="noopener noreferrer" class="font-medium text-primary-600 hover:underline dark:text-primary-400">GR2Analyst</a>,
            <a href="https://www.grlevelx.com/grlevel3/" target="_blank" rel="noopener noreferrer" class="font-medium text-primary-600 hover:underline dark:text-primary-400">GRLevel3</a>,
            <a href="https://supercell-wx.readthedocs.io/" target="_blank" rel="noopener noreferrer" class="font-medium text-primary-600 hover:underline dark:text-primary-400">Supercell Wx</a>.
        </p>

        <ul class="space-y-3">
            @foreach ($this->publicFiles() as $label => $url)
                <li x-data="{ copied: false }">
                    <div class="text-sm font-medium">{{ $label }}</div>
                    <div class="flex items-center gap-3">
                        <code x-ref="url" class="break-all text-xs">{{ $url }}</code>
                        <button type="button" class="shrink-0 text-sm font-medium text-primary-600 hover:underline dark:text-primary-400"
                            x-on:click="navigator.clipboard.writeText($refs.url.innerText).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                            <span x-show="!copied">Copy</span>
                            <span x-show="copied" x-cloak>Copied</span>
                        </button>
                    </div>
                </li>
            @endforeach
        </ul>
    </x-filament::section>

    <x-filament::section heading="Your places" description="Your saved places as markers on the radar. Anyone with this link can see them, so keep it to yourself.">
        @if ($placesUrl)
            <div x-data="{ copied: false }" class="space-y-2">
                <p class="text-sm">Copy this link now. It is shown only once; if you lose it, regenerate it and update your radar program.</p>
                <code x-ref="url" class="block break-all text-xs">{{ $placesUrl }}</code>
                <button type="button" class="text-sm font-medium text-primary-600 hover:underline dark:text-primary-400"
                    x-on:click="navigator.clipboard.writeText($refs.url.innerText).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                    <span x-show="!copied">Copy link</span>
                    <span x-show="copied" x-cloak>Copied</span>
                </button>
            </div>
        @elseif ($this->placesActive())
            <p class="mb-3 text-sm">Your link is active. For safety it cannot be shown again. Regenerating makes a new link and stops the old one working.</p>
            <x-filament::button color="gray" wire:click="regeneratePlacesLink" wire:confirm="Regenerate your Places link? The old link stops working.">Regenerate link</x-filament::button>
        @else
            <x-filament::button wire:click="createPlacesLink">Create my link</x-filament::button>
        @endif
    </x-filament::section>

    <x-filament::section heading="Your live position" description="Your phone and Traccar devices as markers, with the time of their last position. Off until you turn it on. Anyone with this link can follow where you are, so turn it off when you are not using it.">
        @if ($liveUrl)
            <div x-data="{ copied: false }" class="space-y-2">
                <p class="text-sm">Copy this link now. It is shown only once; if you lose it, regenerate it and update your radar program.</p>
                <code x-ref="url" class="block break-all text-xs">{{ $liveUrl }}</code>
                <button type="button" class="text-sm font-medium text-primary-600 hover:underline dark:text-primary-400"
                    x-on:click="navigator.clipboard.writeText($refs.url.innerText).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                    <span x-show="!copied">Copy link</span>
                    <span x-show="copied" x-cloak>Copied</span>
                </button>
            </div>
        @elseif ($this->liveActive())
            <p class="mb-3 text-sm">Live position is on. For safety the link cannot be shown again.</p>
            <div class="flex gap-3">
                <x-filament::button color="gray" wire:click="regenerateLiveLink" wire:confirm="Regenerate your live position link? The old link stops working.">Regenerate link</x-filament::button>
                <x-filament::button color="danger" wire:click="disableLiveLink" wire:confirm="Turn off live position? Your link stops working.">Turn off</x-filament::button>
            </div>
        @else
            <x-filament::button wire:click="enableLiveLink">Turn on and create my link</x-filament::button>
        @endif
    </x-filament::section>
</x-filament-panels::page>
