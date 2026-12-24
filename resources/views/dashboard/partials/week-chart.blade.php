{{--
| A small bar chart of the last 7 days, today last and in green (Part 11).
| $week comes from DashboardController::lastSevenDays(); $title and $what ("reports",
| "incidents") come from the page. Every bar has its number written above it, and a screen
| reader hears one sentence per day, so the chart never relies on bar length or colour alone.
--}}
@php
    $most = max(1, $week->max('count'));
    $total = $week->sum('count');
@endphp
<section class="panel h-100" aria-labelledby="week-title">
    <div class="panel-head">
        <h2 id="week-title" class="panel-title">{{ $title }}</h2>
        <span class="panel-figure">{{ $total }} <span>in 7 days</span></span>
    </div>
    <ol class="week-chart">
        @foreach ($week as $day)
            @php($sentence = $day['date']->format('l j F').': '.$day['count'].' '.Str::plural(Str::singular($what), $day['count']))
            <li @class(['week-day', 'is-today' => $day['today']]) title="{{ $sentence }}">
                <span class="visually-hidden">{{ $day['today'] ? 'Today, ' : '' }}{{ $sentence }}</span>
                <span class="week-value" aria-hidden="true">{{ $day['count'] }}</span>
                <span class="week-track" aria-hidden="true">
                    <span class="week-bar" style="height: {{ round($day['count'] / $most * 100) }}%"></span>
                </span>
                <span class="week-label" aria-hidden="true">{{ $day['today'] ? 'Today' : $day['date']->format('D') }}</span>
            </li>
        @endforeach
    </ol>
</section>
