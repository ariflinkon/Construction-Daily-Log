<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** The local copy of an account on geckox.net. Nobody has a password here. */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids;

    protected $guarded = [];

    protected $hidden = ['remember_token', 'access'];

    protected function casts(): array
    {
        return [
            'geckox_id' => 'integer', 'email_verified' => 'boolean', 'admin' => 'boolean', 'access' => 'array',
            'access_checked_at' => 'immutable_datetime', 'ai_consent_at' => 'immutable_datetime', 'ai_consent_free_at' => 'immutable_datetime',
            'delete_requested_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsToMany<Company, $this> */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class)->withPivot('role', 'can_approve')->withTimestamps()->orderBy('company_user.created_at')->orderBy('companies.id');
    }
}
