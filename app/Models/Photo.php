<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Photo extends Model
{
    use BelongsToCompany, HasUuids;

    public const CATEGORIES = ['progress', 'material', 'equipment', 'issue', 'safety', 'other'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['include_in_report' => 'boolean', 'caption_edited' => 'boolean', 'needs_check' => 'boolean', 'taken_at' => 'immutable_datetime', 'confidence' => 'float', 'position' => 'integer', 'bytes' => 'integer', 'lock_version' => 'integer', 'marks' => 'array', 'marked_bytes' => 'integer'];
    }

    /** @return BelongsTo<DailyLog, $this> */
    public function log(): BelongsTo
    {
        return $this->belongsTo(DailyLog::class, 'daily_log_id');
    }
}
