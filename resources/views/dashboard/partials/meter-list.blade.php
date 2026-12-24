{{--
| A list of names with a count and a thin bar each (Part 11), such as open incidents by stage
| or user accounts by role. $rows: a list of ['label' => ..., 'count' => ...]. The bars are
| measured against the biggest count; the number is always written next to the name.
--}}
@php($most = max(1, collect($rows)->max('count')))
<ul class="meter-list">
    @foreach ($rows as $row)
        <li class="meter-row">
            <span class="meter-name">{{ $row['label'] }}</span>
            <span class="meter-count">{{ $row['count'] }}</span>
            <span class="meter-track" aria-hidden="true">
                <span class="meter-bar" style="width: {{ round($row['count'] / $most * 100) }}%"></span>
            </span>
        </li>
    @endforeach
</ul>
