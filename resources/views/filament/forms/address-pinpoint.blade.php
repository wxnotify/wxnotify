{{-- The package's map, plus moving its marker when an address is chosen from the search results. --}}
<div
    x-data
    x-on:pinpoint-address-chosen.window="
        const root = $el.querySelector('[wire\\:ignore][x-data]');
        const picker = root && window.Alpine.$data(root);
        if (picker?.map) {
            picker.lat = $event.detail.lat;
            picker.lng = $event.detail.lng;
            picker.marker.setLatLng([picker.lat, picker.lng]);
            picker.map.setView([picker.lat, picker.lng], 17);
        }
    "
>
    @include('filament-pinpoint::pinpoint-leaflet')
</div>
