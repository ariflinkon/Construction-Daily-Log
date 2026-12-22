<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LogItem extends Model
{
    use BelongsToCompany, HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['data' => 'array', 'needs_check' => 'boolean', 'edited' => 'boolean', 'confidence' => 'float', 'position' => 'integer', 'start_ms' => 'integer', 'end_ms' => 'integer', 'lock_version' => 'integer'];
    }

    /** @return BelongsTo<DailyLog, $this> */
    public function log(): BelongsTo
    {
        return $this->belongsTo(DailyLog::class, 'daily_log_id');
    }
}
