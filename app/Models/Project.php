<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\Synced;
use App\Modules\Companies\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use BelongsToCompany, HasUuids, Synced;

    protected $guarded = [];

    protected $attributes = ['status' => 'active', 'last_number' => 0, 'lock_version' => 1];

    protected function casts(): array
    {
        return ['glossary_terms' => 'array', 'starts_on' => 'immutable_date:Y-m-d', 'ends_on' => 'immutable_date:Y-m-d', 'lock_version' => 'integer', 'last_number' => 'integer'];
    }

    /** Owners and managers see every project. Engineers and viewers see the ones they are assigned to. */
    public function scopeVisible(Builder $query): void
    {
        $tenant = app(Tenant::class);
        if (! $tenant->seesEverything()) {
            $query->whereIn('projects.id', $tenant->assignedProjects());
        }
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps()->orderBy('name');
    }

    /** @return HasMany<DailyLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(DailyLog::class);
    }

    public function syncName(): string
    {
        return 'project';
    }

    public function syncProject(): ?string
    {
        return $this->id;
    }
}
