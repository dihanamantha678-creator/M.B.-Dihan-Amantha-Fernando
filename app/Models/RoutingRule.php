<?php

namespace App\Models;

use App\Models\Concerns\KeyNamedAfterTable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One row = one disaster type is sent to one department (FR-33). */
#[Fillable(['disaster_type_id', 'department_id'])]
class RoutingRule extends Model
{
    use KeyNamedAfterTable;

    protected $primaryKey = 'routing_rule_id';

    public function disasterType(): BelongsTo
    {
        return $this->belongsTo(DisasterType::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
