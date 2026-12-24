{{--
| One page of the PDF report's table (history/pdf.blade.php). $rows: the incidents on this page.
| Every cell stays within 3 lines (department codes, the place cut to 70 characters), so a page
| of 10 rows always fits and never spills onto a nearly empty page.
--}}
<table class="incidents">
    <thead>
        <tr>
            <th style="width: 6%">Report</th>
            <th style="width: 12%">Reported</th>
            <th style="width: 10%">Type</th>
            <th style="width: 8%">Severity</th>
            <th style="width: 14%">Stage</th>
            <th style="width: 18%">Place</th>
            <th style="width: 13%">Departments</th>
            <th style="width: 9.5%">First team sent</th>
            <th style="width: 9.5%">Closed</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as $incident)
            <tr>
                <td class="num">#{{ $incident->id }}</td>
                <td class="num">{{ $incident->created_at->format('j M Y, H:i') }}</td>
                <td>{{ $incident->disasterType->name }}</td>
                <td class="num">{{ $incident->severity->value }} {{ $incident->severity->label() }}</td>
                <td>{{ $incident->status->label() }}</td>
                <td>{{ Str::limit($incident->placeName(), 70) }}</td>
                <td>{{ $incident->departments->sortBy('code')->pluck('code')->join(', ') ?: '-' }}</td>
                <td class="num">{{ $incident->dispatches_min_dispatched_at ? \Illuminate\Support\Carbon::parse($incident->dispatches_min_dispatched_at)->format('j M H:i') : '-' }}</td>
                <td class="num">{{ $incident->closed_at?->format('j M H:i') ?? '-' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
