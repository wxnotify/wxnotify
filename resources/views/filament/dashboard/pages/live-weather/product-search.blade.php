@php
    $fieldClasses = 'block min-h-10 rounded-lg border-gray-300 bg-white py-1.5 text-sm text-gray-950 shadow-sm dark:border-white/10 dark:bg-gray-900 dark:text-white';
    $buttonClasses = 'inline-flex min-h-10 items-center rounded-lg bg-white px-3 text-sm font-medium text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-50 dark:bg-gray-900 dark:text-gray-300 dark:ring-white/20 dark:hover:bg-white/5';
@endphp

<div
    class="mb-4 space-y-3"
    data-product-search
    x-data="wxProductRecents(@js(auth()->id()))"
    x-on:product-search-ran.window="remember($event.detail)"
    x-on:product-search-showing.window="if (! $event.detail.showing) { lastSaved = null }"
>
    <div
        class="relative"
        x-on:focusout="if (! $el.contains($event.relatedTarget)) { open = false }"
        x-on:keydown.escape="open = false"
    >
    <form wire:submit="search" x-on:submit="open = false" role="search" class="flex flex-wrap items-center gap-2">
        <input
            type="search"
            wire:model="query"
            maxlength="100"
            aria-label="Search products"
            placeholder="Name or ID, such as AFD or AFDMOB"
            data-product-search-box
            x-on:focus="open = true"
            x-on:click="open = true"
            class="{{ $fieldClasses }} min-w-0 flex-1 basis-56 px-3"
        >
        <button type="submit" class="inline-flex min-h-10 items-center rounded-lg bg-primary-600 px-4 text-sm font-medium text-white hover:bg-primary-500">Search</button>
        {{-- A filter narrows the search whether or not the panel is open, so the button says how many are set. --}}
        @php
            $activeFilters = count(array_filter([$type, $wfo, $period]));
        @endphp
        <button type="button" wire:click="$toggle('filtersOpen')" x-on:click="open = false" data-filters-active="{{ $activeFilters }}" aria-expanded="{{ $filtersOpen ? 'true' : 'false' }}" @class([$buttonClasses, 'text-primary-600! ring-primary-600! dark:text-primary-400!' => $activeFilters > 0])>Filters{{ $activeFilters > 0 ? " ({$activeFilters})" : '' }}</button>
    </form>

        {{-- mousedown is held back so the box keeps focus (and this stays open) until the click lands. --}}
        <div
            wire:ignore
            data-product-recents
            hidden
            x-bind:hidden="! (open && ! $wire.showing && recents.length)"
            x-on:mousedown.prevent
            class="absolute inset-x-0 top-full z-20 mt-1 rounded-lg bg-white py-1 shadow-lg ring-1 ring-gray-950/10 dark:bg-gray-900 dark:ring-white/10"
        >
            <div class="flex items-center justify-between px-3 py-1">
                <span class="text-xs font-semibold text-gray-500 dark:text-gray-400">Recent searches</span>
                <button type="button" x-on:click="clear()" class="min-h-8 px-2 text-xs font-medium text-primary-600 dark:text-primary-400">Clear</button>
            </div>
            <ul>
                <template x-for="entry in recents" x-bind:key="keyOf(entry)">
                    <li><button type="button" x-on:click="run(entry)" x-text="entry.label" class="block min-h-10 w-full px-3 text-left text-sm text-gray-950 hover:bg-gray-50 dark:text-white dark:hover:bg-white/5"></button></li>
                </template>
            </ul>
        </div>
    </div>

    @if ($filtersOpen)
        <div class="flex flex-wrap gap-2" data-product-filters>
            <select wire:model.live="type" aria-label="Product type" class="{{ $fieldClasses }} max-w-full">
                <option value="">Any type</option>
                @foreach ($typeGroups as $group)
                    @php
                        $names = array_count_values(array_column($group['products'], 'name'));
                    @endphp
                    <optgroup label="{{ $group['label'] }}">
                        @foreach ($group['products'] as $product)
                            <option value="{{ $product['id'] }}">{{ $product['name'] }}{{ $names[$product['name']] > 1 ? " ({$product['code']})" : '' }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
            <select wire:model.live="wfo" aria-label="Issuing office" class="{{ $fieldClasses }} max-w-full">
                <option value="">Any office</option>
                @foreach ($offices as $office)
                    <option value="{{ $office['code'] }}">{{ $office['label'] }}</option>
                @endforeach
            </select>
            <select wire:model.live="period" aria-label="Period" class="{{ $fieldClasses }}">
                @foreach (\App\Filament\Dashboard\Pages\LiveWeather\ProductSearch::PERIODS as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
    @endif

    @if ($message)
        <p role="status" class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">{{ $message }}</p>
    @endif

    @if ($showing)
        <div class="space-y-3" data-product-results>
            <button type="button" wire:click="backToLive" class="{{ $buttonClasses }}">Back to live</button>

            @if ($results === [])
                <p class="text-sm text-gray-500 dark:text-gray-400">No products found.</p>
            @else
                <ul class="divide-y divide-gray-200 overflow-hidden rounded-lg bg-white shadow-sm ring-1 ring-gray-950/5 dark:divide-white/10 dark:bg-gray-900 dark:ring-white/10">
                    @foreach ($results as $row)
                        @include('filament.dashboard.pages.live-weather.product-row')
                    @endforeach
                </ul>
            @endif

            @if ($cursor)
                <button type="button" wire:click="loadMore" wire:loading.attr="disabled" class="{{ $buttonClasses }}">Show more</button>
            @endif
        </div>
    @endif
</div>
