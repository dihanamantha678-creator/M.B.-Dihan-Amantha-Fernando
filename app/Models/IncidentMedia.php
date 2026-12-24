<?php

namespace App\Models;

use App\Enums\MediaType;
use App\Models\Concerns\KeyNamedAfterTable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['incident_id', 'uploaded_by', 'path', 'original_name', 'mime_type', 'file_type', 'size_kb'])]
class IncidentMedia extends Model
{
    use KeyNamedAfterTable;

    protected $primaryKey = 'incident_media_id';

    protected $table = 'incident_media';

    protected function casts(): array
    {
        return [
            'file_type' => MediaType::class,
            'size_kb' => 'integer',
        ];
    }

    /** The size in words, for example "850 KB" or "12.4 MB". */
    public function sizeText(): string
    {
        return $this->size_kb < 1024 ? "{$this->size_kb} KB" : round($this->size_kb / 1024, 1).' MB';
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
