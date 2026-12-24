{{--
| A number card (redesigned in Part 11): a coloured icon, a label, the number in large type and,
| if given, a short note or a bar under it.
| Use: @include('partials.stat', ['label' => '...', 'value' => 5, 'icon' => 'bell', 'colour' => 'danger',
|          'note' => 'optional line', 'meter' => optional percentage 0-100])
--}}
<div class="col">
    <div class="stat-tile">
        <div class="stat-head">
            <span class="stat-icon is-{{ $colour ?? 'secondary' }}"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></span>
            <span>{{ $label }}</span>
        </div>
        <div class="stat-value">{{ $value }}</div>
        @isset($meter)
            <div class="stat-meter" aria-hidden="true"><span style="width: {{ max(0, min(100, (int) $meter)) }}%"></span></div>
        @endisset
        @if (! empty($note))
            <div class="stat-note">{{ $note }}</div>
        @endif
    </div>
</div>
