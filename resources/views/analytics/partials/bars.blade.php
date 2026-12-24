{{--
| A horizontal bar chart (C10). One series, so one colour and no legend. Each bar has its
| number at the tip, the same numbers are in a table under the chart, and hovering a row
| shows a little more (its "detail").
| Use: @include('analytics.partials.bars', ['label' => 'Incidents by type', 'rows' => $rows])
| Each row: ['label' => ..., 'value' => a number, 'text' => what the tip says, 'detail' => hover text].
| 'reference' (optional): ['value' => a number, 'label' => 'Average: 1 h'], drawn as a dashed line.
--}}
@php
    $reference = $reference ?? null;
    $max = max(1, collect($rows)->max('value') ?? 0, $reference['value'] ?? 0);
    $fraction = fn ($value) => round($value / $max, 4);
@endphp
<div class="bar-chart @if ($reference) has-reference @endif" role="list" aria-label="{{ $label }}">
    @if ($reference)
        {{-- The average, as a dashed line over the bars, ending in its name and number. --}}
        <div class="bar-reference @if ($fraction($reference['value']) > 0.6) is-right @endif"
             style="--at: {{ $fraction($reference['value']) }}" aria-hidden="true">
            <span>{{ $reference['label'] }}</span>
        </div>
    @endif
    @foreach ($rows as $row)
        <div class="bar-row" role="listitem" @if (! empty($row['detail'])) title="{{ $row['detail'] }}" @endif>
            <span class="bar-label">{{ $row['label'] }}</span>
            <span class="bar-track">
                <span class="bar" style="--p: {{ $fraction($row['value']) }}" aria-hidden="true"></span>
                <span class="bar-value">{{ $row['text'] }}</span>
            </span>
        </div>
    @endforeach
</div>
