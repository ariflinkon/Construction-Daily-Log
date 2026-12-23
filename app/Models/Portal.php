<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A page for the client, opened with a PIN and without an account. */
class Portal extends Model
{
    use BelongsToCompany, HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['parts' => 'array', 'token' => 'encrypted', 'locked_until' => 'immutable_datetime', 'seen_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime', 'tries' => 'integer', 'views' => 'integer'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
