{{--
| Incidents per month for the last 12 months (FR-54), as columns. One series, so one colour.
| Only the peak month and this month carry a number on the cap; the gridlines, the hover text
| and the table under the chart give the rest (a number on every column goes unread).
| Use: @include('analytics.partials.months', ['months' => Analytics::monthly()])
--}}
@php
    $months = collect($months)->values();
    $max = max(1, $months->max('count'));
    // Gridlines at clean numbers: the smallest step of 1, 2 or 5 (times 1, 10, 100...) that
    // needs no more than four steps to reach the top, so 27 gets 0, 10, 20, 30.
    $magnitude = 10 ** floor(log10(max(1, $max / 4)));
    $step = (int) collect([1, 2, 5, 10])->map(fn ($n) => $n * $magnitude)->first(fn ($n) => $n * 4 >= $max);
    $top = $step * (int) ceil($max / $step);
    $peak = $months->search(fn ($month) => $month['count'] === $max);
    $last = $months->count() - 1;
@endphp
<div class="month-chart">
    <div class="month-grid" aria-hidden="true">
        @foreach (range(0, $top, $step) as $tick)
            <span class="month-tick" style="--at: {{ $tick / $top }}"><span>{{ $tick }}</span></span>
        @endforeach
    </div>
    <ol class="month-columns" aria-label="Incidents per month, last 12 months">
        @foreach ($months as $index => $month)
            <li class="month" title="{{ $month['label'] }}: {{ $month['count'] }} {{ \Illuminate\Support\Str::plural('incident', $month['count']) }}">
                <span class="month-area" aria-hidden="true">
                    @if ($month['count'] > 0 && ($index === $last || $index === $peak))
                        <span class="month-value">{{ $month['count'] }}</span>
                    @endif
                    <span class="month-bar" style="--p: {{ $month['count'] / $top }}"></span>
                </span>
                <span class="month-label" aria-hidden="true">
                    {{ $month['short'] }}
                    @if ($index === 0 || $month['short'] === 'Jan')
                        <span class="month-year">{{ substr($month['key'], 0, 4) }}</span>
                    @endif
                </span>
                <span class="visually-hidden">{{ $month['label'] }}: {{ $month['count'] }} {{ \Illuminate\Support\Str::plural('incident', $month['count']) }}</span>
            </li>
        @endforeach
    </ol>
</div>
