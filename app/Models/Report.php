<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\Synced;
use App\Modules\Companies\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Report extends Model
{
    use BelongsToCompany, HasUuids, Synced;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['content' => 'array', 'draft' => 'boolean', 'has_money' => 'boolean', 'translated' => 'boolean', 'from_date' => 'immutable_date:Y-m-d', 'to_date' => 'immutable_date:Y-m-d', 'approved_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime', 'revision' => 'integer', 'bytes' => 'integer', 'pages' => 'integer'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<DailyLog, $this> */
    public function log(): BelongsTo
    {
        return $this->belongsTo(DailyLog::class, 'daily_log_id');
    }

    /** @return HasMany<ShareLink, $this> */
    public function shareLinks(): HasMany
    {
        return $this->hasMany(ShareLink::class);
    }

    /** @return HasMany<Acknowledgement, $this> */
    public function acknowledgements(): HasMany
    {
        return $this->hasMany(Acknowledgement::class);
    }

    public function syncName(): string
    {
        return 'report';
    }

    public function syncProject(): ?string
    {
        return $this->project_id;
    }

    /**
     * Reports of the projects of this person, and those with money only for people who may see it.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->whereIn('reports.project_id', Project::query()->visible()->select('projects.id'))->when(! app(Tenant::class)->can('money.see'), fn (Builder $q) => $q->where('reports.has_money', false));
    }
}
