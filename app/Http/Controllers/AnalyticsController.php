<?php

namespace App\Http\Controllers;

use App\Support\Analytics;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The Analytics page (C10, FR-52 to FR-56): government officers and admins.
 * The numbers come from App\Support\Analytics; this only picks the period.
 */
class AnalyticsController extends Controller
{
    public function index(Request $request): View
    {
        $period = (string) $request->query('period', '12m');
        if (! array_key_exists($period, Analytics::PERIODS)) {
            $period = '12m'; // an unknown choice in the address falls back to the default
        }

        $analytics = Analytics::forPeriod($period);

        return view('analytics.index', [
            'period' => $period,
            'periods' => Analytics::PERIODS,
            'total' => $analytics->total(),
            'byType' => $analytics->byType(),
            'districts' => $analytics->byDistrict(),
            'monthly' => Analytics::monthly(),
            'response' => $analytics->responseTimes(),
            'resources' => $analytics->resourceUse(),
        ]);
    }
}
