<?php

namespace App\Support;

use App\Enums\IncidentStatus;
use App\Enums\Severity;
use App\Models\DisasterType;
use App\Models\Dispatch;
use App\Models\Incident;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The numbers behind the Analytics page (C10, FR-52 to FR-56), for one period.
 *
 * Every figure is worked out from the tables themselves (incidents, status_updates,
 * dispatches), so it always matches the database. Rejected reports are left out
 * everywhere: they were false alarms or duplicates, not incidents.
 */
class Analytics
{
    /** The choices of the period filter, and how far back each one goes. */
    public const PERIODS = [
        '30d' => 'Last 30 days',
        '90d' => 'Last 3 months',
        '12m' => 'Last 12 months',
        'all' => 'All time',
    ];

    /** @param  CarbonImmutable|null  $from  the start of the period; null for all time */
    public function __construct(public readonly ?CarbonImmutable $from) {}

    public static function forPeriod(string $period): self
    {
        $now = CarbonImmutable::now();

        return new self(match ($period) {
            '30d' => $now->subDays(30),
            '90d' => $now->subMonths(3),
            '12m' => $now->subMonths(12),
            default => null,
        });
    }

    /** Incidents reported in the period, without rejected reports. */
    private function incidents(): Builder
    {
        return Incident::query()
            ->where('status', '!=', IncidentStatus::Rejected)
            ->when($this->from, fn (Builder $query) => $query->where('created_at', '>=', $this->from));
    }

    public function total(): int
    {
        return $this->incidents()->count();
    }

    /**
     * FR-52: incidents per disaster type, most first. Types with none are listed too (as 0),
     * so "no landslides" is visible rather than missing.
     *
     * @return Collection<int, array{label: string, count: int}>
     */
    public function byType(): Collection
    {
        $counts = $this->incidents()->selectRaw('disaster_type_id, count(*) as total')
            ->groupBy('disaster_type_id')->pluck('total', 'disaster_type_id');

        return DisasterType::orderBy('name')->get()
            ->map(fn (DisasterType $type) => ['label' => $type->name, 'count' => (int) ($counts[$type->id] ?? 0)])
            ->sortByDesc('count')
            ->values();
    }

    /**
     * FR-52 and FR-56: districts ranked by number of incidents, the high-risk ones first.
     * A tie goes to the district with more severe or critical incidents (severity 4 or 5),
     * then by name, so the order never changes from one visit to the next.
     *
     * @return Collection<int, array{rank: int, label: string, count: int, severe: int}>
     */
    public function byDistrict(): Collection
    {
        return $this->incidents()
            ->selectRaw('district, count(*) as total, sum(case when severity >= ? then 1 else 0 end) as severe', [Severity::Severe->value])
            ->groupBy('district')
            ->get()
            ->map(fn ($row) => ['label' => $row->district, 'count' => (int) $row->total, 'severe' => (int) $row->severe])
            ->sort(fn (array $a, array $b) => [$b['count'], $b['severe'], $a['label']] <=> [$a['count'], $a['severe'], $b['label']])
            ->values()
            ->map(fn (array $row, int $index) => ['rank' => $index + 1, ...$row]);
    }

    /**
     * FR-54: incidents per month for the last 12 months, this month last. It always covers
     * 12 months, whatever the period filter says, so seasons can be compared.
     *
     * @return Collection<int, array{key: string, label: string, short: string, count: int, by_type: array<string, int>}>
     */
    public static function monthly(): Collection
    {
        $first = CarbonImmutable::now()->startOfMonth()->subMonths(11);

        $incidents = Incident::with('disasterType')
            ->where('status', '!=', IncidentStatus::Rejected)
            ->where('created_at', '>=', $first)
            ->get(['incident_id', 'disaster_type_id', 'created_at']);

        return collect(range(0, 11))->map(function (int $step) use ($first, $incidents) {
            $month = $first->addMonths($step);
            $inMonth = $incidents->filter(fn (Incident $incident) => $incident->created_at->format('Y-m') === $month->format('Y-m'));

            return [
                'key' => $month->format('Y-m'),
                'label' => $month->format('F Y'),
                'short' => $month->format('M'),
                'count' => $inMonth->count(),
                'by_type' => $inMonth->countBy(fn (Incident $incident) => $incident->disasterType->name)->all(),
            ];
        });
    }

    /**
     * FR-53: the average time from Reported to Emergency Response Dispatched, per department,
     * fastest first. Both times come from the status history (status_updates). The department
     * is the one whose officer sent the first team, from the same history row; if that person
     * has no department, it is the department of the first team sent.
     *
     * @return array{departments: Collection<int, array{label: string, minutes: float, count: int}>, average: ?float, count: int}
     */
    public function responseTimes(): array
    {
        $incidents = $this->incidents()
            ->whereHas('statusUpdates', fn (Builder $query) => $query->where('to_status', IncidentStatus::ResponseDispatched))
            ->with([
                'statusUpdates' => fn ($query) => $query->whereIn('to_status', [IncidentStatus::Reported, IncidentStatus::ResponseDispatched])->with('updater.department'),
                'dispatches' => fn ($query) => $query->oldest('dispatched_at')->with('responseTeam.department'),
            ])
            ->get();

        $measured = $incidents->map(function (Incident $incident) {
            $reported = $incident->statusUpdates->firstWhere('to_status', IncidentStatus::Reported);
            $dispatched = $incident->statusUpdates->firstWhere('to_status', IncidentStatus::ResponseDispatched);
            $start = $reported?->created_at ?? $incident->created_at;
            $department = $dispatched->updater?->department ?? $incident->dispatches->first()?->responseTeam?->department;

            return $department === null ? null : [
                'department' => $department->name,
                'minutes' => max(0, $start->diffInMinutes($dispatched->created_at)),
            ];
        })->filter();

        return [
            'departments' => $measured->groupBy('department')
                ->map(fn (Collection $rows, string $name) => ['label' => $name, 'minutes' => $rows->avg('minutes'), 'count' => $rows->count()])
                ->sortBy('minutes')
                ->values(),
            'average' => $measured->isEmpty() ? null : $measured->avg('minutes'),
            'count' => $measured->count(),
        ];
    }

    /**
     * FR-55: teams sent and time spent, from the dispatches table. A team's time runs from
     * when it was sent to when it was finished; a team still working counts up to now.
     * The list is the incidents that used the most team time.
     *
     * @return array{dispatches: int, incidents: int, minutes: float, still_working: int, top: Collection<int, array<string, mixed>>}
     */
    public function resourceUse(int $top = 10): array
    {
        $now = CarbonImmutable::now();
        $dispatches = Dispatch::query()
            ->with('incident.disasterType')
            ->whereHas('incident', fn (Builder $query) => $query->where('status', '!=', IncidentStatus::Rejected))
            ->when($this->from, fn (Builder $query) => $query->where('dispatched_at', '>=', $this->from))
            ->get();

        $minutes = fn (Dispatch $dispatch) => max(0, $dispatch->dispatched_at->diffInMinutes($dispatch->completed_at ?? $now));

        $perIncident = $dispatches->groupBy('incident_id')->map(function (Collection $rows) use ($minutes) {
            $incident = $rows->first()->incident;

            return [
                'incident' => $incident,
                'label' => "{$incident->disasterType->name} in {$incident->placeName()}",
                'teams' => $rows->count(),
                'minutes' => $rows->sum($minutes),
                'still_working' => $rows->whereNull('completed_at')->count(),
            ];
        });

        return [
            'dispatches' => $dispatches->count(),
            'incidents' => $perIncident->count(),
            'minutes' => $dispatches->sum($minutes),
            'still_working' => $dispatches->whereNull('completed_at')->count(),
            'top' => $perIncident->sortByDesc('minutes')->take($top)->values(),
        ];
    }
}
