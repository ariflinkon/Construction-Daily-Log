<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A contractor's office. The person who made it owns the licence that covers everyone in it. */
class Company extends Model
{
    use HasUuids;

    public const ROLES = ['owner', 'manager', 'accountant', 'engineer', 'storekeeper', 'viewer'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['suspended_at' => 'immutable_datetime', 'support_until' => 'immutable_datetime', 'delete_requested_at' => 'immutable_datetime', 'last_active_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role', 'can_approve', 'can_money')->withTimestamps()->orderBy('company_user.created_at')->orderBy('users.id');
    }

    /** @return HasOne<CompanyProfile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(CompanyProfile::class);
    }
}
