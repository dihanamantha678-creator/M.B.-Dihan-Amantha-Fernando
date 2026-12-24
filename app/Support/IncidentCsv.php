<?php

namespace App\Support;

use App\Models\Incident;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Writes incidents as a CSV file (FR-58), one row per incident, for Excel or any other tool.
 * It never holds all rows at once: it reads 500 at a time and writes each row straight out,
 * so even thousands of incidents use little memory.
 *
 * Who reported an incident, and their phone number, are left out: a file that leaves DMEAS
 * should carry what happened, not who told us.
 */
class IncidentCsv
{
    public const HEADINGS = [
        'Report number', 'Reported at', 'Disaster type', 'Severity', 'Severity level', 'Stage',
        'District', 'Place', 'Latitude', 'Longitude', 'Verified at', 'First team sent at',
        'Closed at', 'Departments', 'Description',
    ];

    /** @param  resource  $out  where to write, such as php://output */
    public static function write(Builder $incidents, $out): int
    {
        // A byte order mark, so Excel reads the file as UTF-8 and names like "Kotahena" stay right.
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, self::HEADINGS, escape: '');

        $rows = 0;
        $incidents->with(['disasterType', 'departments'])
            ->withMin('dispatches', 'dispatched_at')
            ->lazy(500)
            ->each(function (Incident $incident) use ($out, &$rows) {
                fputcsv($out, array_map(self::safe(...), self::row($incident)), escape: '');
                $rows++;
            });

        return $rows;
    }

    /** @return array<int, string|int|float|null> */
    public static function row(Incident $incident): array
    {
        $time = fn ($value) => $value ? Carbon::parse($value)->format('Y-m-d H:i') : '';

        return [
            $incident->id,
            $time($incident->created_at),
            $incident->disasterType->name,
            $incident->severity->value,
            $incident->severity->label(),
            $incident->status->label(),
            $incident->district,
            $incident->location_note ?? '',
            (float) $incident->latitude,
            (float) $incident->longitude,
            $time($incident->verified_at),
            $time($incident->dispatches_min_dispatched_at),
            $time($incident->closed_at),
            $incident->departments->sortBy('name')->pluck('name')->join('; '),
            $incident->description,
        ];
    }

    /**
     * Stops "CSV injection": a cell that starts with =, +, -, @ or a tab could run as a formula
     * when the file is opened in Excel. A ' in front makes Excel show it as plain text instead.
     * Civilians type the place and the description, so this matters.
     */
    public static function safe(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
