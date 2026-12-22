<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiRun extends Model
{
    use BelongsToCompany, HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['input' => 'array', 'result' => 'encrypted:array', 'started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime', 'attempts' => 'integer', 'cost_usd' => 'decimal:8'];
    }

    /** @return BelongsTo<DailyLog, $this> */
    public function log(): BelongsTo
    {
        return $this->belongsTo(DailyLog::class, 'daily_log_id');
    }
}
