<?php

namespace App\Support;

use App\Enums\IncidentStatus;
use App\Models\DisasterType;
use App\Models\Incident;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\Rule;

/**
 * The incident history search (C12, FR-57): the filters an officer chose, checked, and the query
 * they make. The History page, the CSV export (FR-58) and the PDF export (FR-59) all use this one
 * class, so a download always holds exactly the rows the page shows.
 */
class IncidentSearch
{
    /** The filters, in the order the form shows them. */
    public const FIELDS = ['from', 'to', 'type', 'district', 'status', 'q'];

    /** @param  array<string, string>  $filters  only filters that passed the checks */
    private function __construct(public readonly array $filters, public readonly MessageBag $errors) {}

    /**
     * Read the filters from the address (?from=...&type=...). A filter that fails its check is
     * left out, and its error is kept for the page to show: the search still runs with the rest.
     */
    public static function fromInput(array $input): self
    {
        $input = array_filter(Arr::only($input, self::FIELDS), fn ($value) => is_string($value) && trim($value) !== '');

        $validator = Validator::make($input, [
            'from' => ['date_format:Y-m-d'],
            'to' => ['date_format:Y-m-d', ...(isset($input['from']) ? ['after_or_equal:from'] : [])],
            'type' => ['integer', Rule::exists('disaster_types', 'disaster_type_id')],
            'district' => [Rule::in(Districts::names())],
            'status' => [Rule::enum(IncidentStatus::class)],
            'q' => ['string', 'max:100'],
        ], [
            'from.date_format' => 'Choose a real date in From.',
            'to.date_format' => 'Choose a real date in To.',
            'to.after_or_equal' => 'To must be the same day as From or later.',
            'type.integer' => 'Choose a disaster type from the list.',
            'type.exists' => 'Choose a disaster type from the list.',
            'district.in' => 'Choose a district from the list.',
            'status.enum' => 'Choose a stage from the list.',
            'q.max' => 'Search for at most 100 characters.',
        ]);

        $errors = $validator->errors();
        $valid = array_filter($input, fn ($value, $key) => ! $errors->has($key), ARRAY_FILTER_USE_BOTH);

        return new self(array_map('trim', $valid), $errors);
    }

    /**
     * The incidents that match, newest first. The id breaks ties, so the order never changes
     * between one page of results and the next.
     */
    public function query(): Builder
    {
        $f = $this->filters;

        return Incident::query()
            ->when($f['from'] ?? null, fn (Builder $q, string $day) => $q->where('created_at', '>=', Carbon::parse($day)->startOfDay()))
            ->when($f['to'] ?? null, fn (Builder $q, string $day) => $q->where('created_at', '<', Carbon::parse($day)->addDay()->startOfDay()))
            ->when($f['type'] ?? null, fn (Builder $q, string $id) => $q->where('disaster_type_id', (int) $id))
            ->when($f['district'] ?? null, fn (Builder $q, string $district) => $q->inDistrict($district))
            ->when($f['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($f['q'] ?? null, fn (Builder $q, string $text) => $this->matchText($q, $text))
            ->latest()
            ->latest('incident_id');
    }

    /** "#221" or "221" finds that report; any other words are looked for in the place and description. */
    private function matchText(Builder $query, string $text): Builder
    {
        if (preg_match('/^#?(\d+)$/', $text, $match)) {
            return $query->whereKey((int) $match[1]);
        }

        // addcslashes: a % or _ typed by the officer is a real character, not a wildcard.
        $like = '%'.addcslashes($text, '%_\\').'%';

        return $query->where(fn (Builder $q) => $q
            ->where('location_note', 'like', $like)
            ->orWhere('description', 'like', $like));
    }

    public function isFiltered(): bool
    {
        return $this->filters !== [];
    }

    /** The filters in words, for the PDF and the activity log: "Flood, Colombo, Closed, from 1 Dec 2026". */
    public function describe(): string
    {
        $f = $this->filters;
        $parts = array_filter([
            isset($f['type']) ? DisasterType::whereKey($f['type'])->value('name') : null,
            $f['district'] ?? null,
            isset($f['status']) ? IncidentStatus::from($f['status'])->label() : null,
            isset($f['from']) ? 'from '.Carbon::parse($f['from'])->format('j M Y') : null,
            isset($f['to']) ? 'to '.Carbon::parse($f['to'])->format('j M Y') : null,
            isset($f['q']) ? "matching \"{$f['q']}\"" : null,
        ]);

        return $parts === [] ? 'All incidents' : implode(', ', $parts);
    }
}
