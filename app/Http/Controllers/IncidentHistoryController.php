<?php

namespace App\Http\Controllers;

use App\Enums\IncidentStatus;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\DisasterType;
use App\Models\Incident;
use App\Support\Districts;
use App\Support\IncidentCsv;
use App\Support\IncidentSearch;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Dompdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Incident history and reports (C12): search every incident (FR-57), and download the
 * incidents found as a CSV file (FR-58) or a PDF report (FR-59).
 */
class IncidentHistoryController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Incident::class);
        $search = IncidentSearch::fromInput($request->query());

        return view('history.index', [
            'search' => $search,
            'incidents' => $search->query()
                ->with('disasterType')
                ->paginate(config('dmeas.history.per_page'))
                ->withQueryString(),
            'disasterTypes' => DisasterType::orderBy('name')->get(),
            'districts' => Districts::names(),
            'stages' => IncidentStatus::cases(),
        ])->withErrors($search->errors);
    }

    public function csv(Request $request): StreamedResponse|RedirectResponse
    {
        Gate::authorize('viewAny', Incident::class);
        $search = IncidentSearch::fromInput($request->query());

        // A filter with a mistake: back to the page, which says what is wrong, instead of a file
        // that quietly holds more incidents than the officer asked for.
        if ($search->errors->isNotEmpty()) {
            return redirect()->route('history.index', $request->query());
        }

        $count = $search->query()->count();
        ActivityLog::record('history.exported', "Exported {$count} ".Str::plural('incident', $count)." as CSV ({$search->describe()})");

        return response()->streamDownload(
            fn () => IncidentCsv::write($search->query(), fopen('php://output', 'w')),
            'dmeas-incidents-'.now()->format('Y-m-d-Hi').'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    public function pdf(Request $request): Response|RedirectResponse
    {
        Gate::authorize('viewAny', Incident::class);
        $search = IncidentSearch::fromInput($request->query());

        if ($search->errors->isNotEmpty()) {
            return redirect()->route('history.index', $request->query());
        }

        $count = $search->query()->count();
        $max = config('dmeas.history.pdf_max_rows');
        if ($count > $max) {
            return redirect()->route('history.index', $request->query())->with('error',
                'These filters match '.number_format($count).' incidents, and a PDF can hold up to '.number_format($max).'. '
                .'Narrow the filters, for example to fewer months, or download the CSV, which has no limit.');
        }

        $incidents = $search->query()
            ->with(['disasterType', 'departments'])
            ->withMin('dispatches', 'dispatched_at')
            ->get();

        ActivityLog::record('history.exported', "Exported {$count} ".Str::plural('incident', $count)." as PDF ({$search->describe()})");

        $pdf = Pdf::loadView('history.pdf', [
            'incidents' => $incidents,
            'filters' => $search->describe(),
            'byStage' => $incidents->countBy(fn (Incident $incident) => $incident->status->label()),
            'departments' => Department::orderBy('code')->get(['code', 'name']), // the key to the codes
            'by' => $request->user(),
            'at' => now(),
        ])
            ->setPaper('a4', 'landscape')
            // Embed only the letters the report uses, not the whole font: a much smaller file.
            ->setOption('isFontSubsettingEnabled', true);

        $pdf->render();
        $this->numberPages($pdf->getDomPDF());

        return $pdf->download('dmeas-incidents-'.now()->format('Y-m-d-Hi').'.pdf');
    }

    /**
     * "Page 2 of 30" at the bottom right of every page. CSS can't count the pages in DomPDF,
     * so this writes onto each page after the whole PDF is drawn, when the total is known.
     */
    private function numberPages(Dompdf $dompdf): void
    {
        $canvas = $dompdf->getCanvas();
        $metrics = $dompdf->getFontMetrics();
        $font = $metrics->getFont('DejaVu Sans');
        $width = $metrics->getTextWidth('Page 000 of 000', $font, 7.5);

        // 34 points (12 mm) from the right edge, in the footer's line; grey like the footer text.
        $canvas->page_text($canvas->get_width() - 34 - $width, $canvas->get_height() - 27,
            'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 7.5, [0.35, 0.39, 0.43]);
    }
}
