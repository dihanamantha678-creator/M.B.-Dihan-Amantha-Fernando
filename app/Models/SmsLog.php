<?php

namespace App\Models;

use App\Models\Concerns\KeyNamedAfterTable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Simulated SMS: stored and shown in the app, never sent (FR-26). */
#[Fillable(['user_id', 'alert_id', 'phone', 'message'])]
class SmsLog extends Model
{
    use KeyNamedAfterTable;

    protected $primaryKey = 'sms_log_id';

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function alert(): BelongsTo
    {
        return $this->belongsTo(Alert::class);
    }
}
