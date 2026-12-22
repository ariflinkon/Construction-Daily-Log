<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VoiceNote extends Model
{
    use BelongsToCompany, HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['segments' => 'array', 'transcript_edited' => 'boolean', 'duration_ms' => 'integer', 'bytes' => 'integer', 'position' => 'integer', 'lock_version' => 'integer', 'recorded_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<DailyLog, $this> */
    public function log(): BelongsTo
    {
        return $this->belongsTo(DailyLog::class, 'daily_log_id');
    }

    /** Seconds counted against the plan. A started second counts. */
    public function seconds(): int
    {
        return (int) ceil($this->duration_ms / 1000);
    }
}
