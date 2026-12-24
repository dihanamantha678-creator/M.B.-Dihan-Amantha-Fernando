{{--
| The PDF incident report (FR-59), drawn by DomPDF from this HTML. DomPDF knows only simple CSS:
| tables and fixed blocks, no flexbox or grid, so the layout is a table. The header and footer are
| "position: fixed", which DomPDF repeats on every page. No reporter names or phone numbers.
| Page numbers are added by IncidentHistoryController::numberPages(), because CSS can't count them here.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>DMEAS incident report</title>
    <style>
        @page { margin: 26mm 12mm 16mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5pt; color: #1f2328; }
        header { position: fixed; top: -19mm; left: 0; right: 0; height: 14mm; border-bottom: 2px solid #b71c1c; }
        header .brand { font-size: 13pt; font-weight: bold; color: #b71c1c; }
        header .meta { font-size: 8pt; color: #59636e; }
        footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7.5pt; color: #59636e; }
        h1 { font-size: 14pt; margin: 0 0 2mm; }
        .lead { margin: 0 0 4mm; color: #59636e; }
        .summary { margin: 0 0 3mm; }
        .page-break { page-break-before: always; }
        table.incidents { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.incidents th { background: #f0f2f5; text-align: left; font-weight: bold; padding: 2mm 1.5mm; border-bottom: 1px solid #c9ced6; }
        table.incidents td { padding: 1.8mm 1.5mm; border-bottom: 1px solid #e3e6ea; vertical-align: top; }
        table.incidents tr { page-break-inside: avoid; }
        thead { display: table-header-group; } /* the column names again at the top of every page */
        .num { white-space: nowrap; }
        .muted { color: #59636e; }
    </style>
</head>
<body>
    <header>
        <table style="width: 100%"><tr>
            <td class="brand">DMEAS incident report</td>
            <td class="meta" style="text-align: right">Disaster Management and Emergency Alert System</td>
        </tr></table>
    </header>

    <footer>
        <table style="width: 100%"><tr>
            <td>Made by {{ $by->name }} ({{ $by->role->label() }}) on {{ $at->format('j M Y, g:i A') }}. For official use.</td>
            {{-- The page number is written here by IncidentHistoryController::numberPages(). --}}
        </tr></table>
    </footer>

    <h1>{{ $filters }}</h1>
    <p class="lead">{{ number_format($incidents->count()) }} {{ Str::plural('incident', $incidents->count()) }}, newest first.</p>

    @if ($byStage->isNotEmpty())
        <p class="summary">
            <strong>By stage:</strong>
            @foreach ($byStage->sortDesc() as $stage => $count)
                {{ $stage }} {{ $count }}{{ $loop->last ? '.' : ',' }}
            @endforeach
        </p>
    @endif

    <p class="summary">
        <strong>Departments:</strong>
        @foreach ($departments as $department)
            {{ $department->code }} {{ $department->name }}{{ $loop->last ? '.' : ',' }}
        @endforeach
    </p>

    @if ($incidents->isEmpty())
        <p>No incidents match these filters.</p>
    @else
        {{--
        | A small table per page, not one big table: DomPDF lays out a table as a whole, so one table
        | of 1,000 rows takes over half a minute and nearly 900 MB. Small tables take a few seconds.
        | The first page has the title, so it holds 7 rows; every other page holds 10.
        --}}
        @include('history.partials.pdf-table', ['rows' => $incidents->take(7)])
        @foreach ($incidents->skip(7)->chunk(10) as $rows)
            <div class="page-break"></div>
            @include('history.partials.pdf-table', ['rows' => $rows])
        @endforeach
    @endif
</body>
</html>
