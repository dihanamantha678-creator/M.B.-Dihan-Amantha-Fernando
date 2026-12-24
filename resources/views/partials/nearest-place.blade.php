{{-- One "nearest help" row: a shelter or hospital with its distance, directions and a call link.
     Use: @include('partials.nearest-place', ['label' => 'Shelter', 'icon' => 'house-heart', 'place' => $facility]) --}}
<div class="place">
    <i class="bi bi-{{ $icon }} place-icon" aria-hidden="true"></i>
    <div class="flex-grow-1">
        <div class="small text-muted">{{ $label }}</div>
        @if ($place)
            <div class="fw-semibold">{{ $place->name }}</div>
            <div class="small">{{ \App\Support\Distance::text($place->distance_km) }} from your home</div>
            <div class="place-actions">
                {{-- Starts from the person's home, like the distance above (App\Support\Directions). --}}
                @php $me = auth()->user(); @endphp
                <a href="{{ \App\Support\Directions::url(
                        (float) $place->latitude, (float) $place->longitude,
                        $me->hasCoordinates() ? (float) $me->latitude : null,
                        $me->hasCoordinates() ? (float) $me->longitude : null) }}"
                   target="_blank" rel="noopener">Directions</a>
                @if ($place->phone)
                    <a href="tel:{{ preg_replace('/[^\d+]/', '', $place->phone) }}">Call {{ $place->phone }}</a>
                @endif
            </div>
        @elseif (! $hasHome)
            <div class="small">Add your home location to see the nearest {{ strtolower($label) }}.</div>
        @else
            <div class="small">None listed within {{ $helpMaxKm }} km of your home. Call 117 to find the nearest one.</div>
        @endif
    </div>
</div>
