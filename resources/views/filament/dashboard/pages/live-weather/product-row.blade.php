{{-- One product in the feed or in search results. Takes $row (ListLiveProducts' shape) and $timezone. --}}
@php
    $linked = \App\Filament\Dashboard\Pages\LiveWeather\Products::isLinkable($row['view_url']);
@endphp
<li wire:key="product-{{ $row['id'] }}" @class(['relative flex flex-wrap items-start justify-between gap-x-4 gap-y-1 px-4 py-3', 'hover:bg-gray-50 dark:hover:bg-white/5' => $linked]) data-product-row>
    <div class="min-w-0 flex-1">
        <p class="text-sm font-medium text-gray-950 dark:text-white">
            @if ($linked)
                <a href="{{ $row['view_url'] }}" target="_blank" rel="noopener" class="outline-none after:absolute after:inset-0 focus-visible:after:ring-2 focus-visible:after:ring-inset focus-visible:after:ring-primary-600 dark:focus-visible:after:ring-primary-400" data-row-link>{{ $row['name'] }}</a>
            @else
                {{ $row['name'] }}
            @endif
        </p>
        <p class="text-xs text-gray-500 dark:text-gray-400">
            {{ \Illuminate\Support\Carbon::parse($row['issued_at'])->setTimezone($timezone)->format('M j, g:i A T') }}
            @if ($row['office'])
                &middot; {{ $row['office'] }}
            @endif
            &middot; {{ \App\Support\LiveProductCategory::from($row['category'])->label() }}
        </p>
        @if ($row['headline'])
            <p class="mt-1 text-sm text-gray-700 dark:text-gray-300">{{ $row['headline'] }}</p>
        @endif
    </div>
</li>
