<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Upload extends Model
{
    use BelongsToCompany, HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['received' => 'array', 'meta' => 'array', 'expires_at' => 'immutable_datetime', 'bytes' => 'integer', 'parts' => 'integer'];
    }

    /** @return BelongsTo<DailyLog, $this> */
    public function log(): BelongsTo
    {
        return $this->belongsTo(DailyLog::class, 'daily_log_id');
    }
}
