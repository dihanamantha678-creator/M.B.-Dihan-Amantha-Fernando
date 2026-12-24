{{-- One filter of the map's filter bar (FR-51): a dropdown of ticked choices.
     Use: @include('map.partials.filter', ['name' => 'type', 'label' => 'Type', 'options' => $filterTypes])
     Each option is ['value' => ..., 'label' => ..., 'colour' => optional swatch colour].
     resources/js/map.js reads the ticks, shows the counts and keeps the summary on the button. --}}
<div class="dropdown" data-map-filter="{{ $name }}">
    <button type="button" class="btn btn-sm btn-outline-dark dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
        {{ $label }}: <span data-map-filter-summary>all</span>
    </button>
    <fieldset class="dropdown-menu map-filter-menu">
        <legend class="map-filter-legend">{{ $label }}</legend>
        @foreach ($options as $option)
            <label class="map-filter-option">
                <input type="checkbox" class="form-check-input" value="{{ $option['value'] }}" checked>
                @isset($option['colour'])
                    <span class="map-swatch" style="background-color: {{ $option['colour'] }}" aria-hidden="true"></span>
                @endisset
                <span class="map-filter-name">{{ $option['label'] }}</span>
                <span class="map-filter-count text-muted" data-count-for="{{ $option['value'] }}"></span>
            </label>
        @endforeach
        <div class="map-filter-quick">
            <button type="button" class="btn btn-sm btn-link p-0" data-map-filter-all>Tick all</button>
            <button type="button" class="btn btn-sm btn-link p-0" data-map-filter-none>Untick all</button>
        </div>
    </fieldset>
</div>
