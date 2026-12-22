<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\Synced;
use App\Modules\Companies\Tenant;
use App\Support\Day;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One project, one date, one shift. */
class DailyLog extends Model
{
    use BelongsToCompany, HasUuids, Synced;

    public const SHIFTS = ['full_day', 'day', 'night'];

    public const TYPES = ['normal', 'no_work'];

    public const NO_WORK_REASONS = ['holiday', 'weekly_off', 'weather', 'strike', 'material_shortage', 'labour_shortage', 'client_instruction', 'other'];

    public const STATUSES = ['draft', 'processing', 'review', 'pending_approval', 'approved'];

    public const WEATHER = ['sunny', 'cloudy', 'rain', 'storm', 'fog'];

    protected $guarded = [];

    protected $attributes = ['status' => 'draft', 'shift' => 'full_day', 'log_type' => 'normal', 'revision' => 1, 'language' => 'bn', 'process_count' => 0, 'lock_version' => 1];

    protected function casts(): array
    {
        return [
            'log_date' => Day::class, 'hours_lost' => 'float', 'open_questions' => 'array', 'translations' => 'array', 'ai_charge' => 'array',
            'processing_since' => 'immutable_datetime', 'submitted_at' => 'immutable_datetime', 'approved_at' => 'immutable_datetime',
            'number' => 'integer', 'revision' => 'integer', 'process_count' => 'integer', 'lock_version' => 'integer',
        ];
    }

    public function scopeVisible(Builder $query): void
    {
        $tenant = app(Tenant::class);
        if (! $tenant->seesEverything()) {
            $query->whereIn('daily_logs.project_id', $tenant->assignedProjects());
        }
    }

    /** May the words of this log be changed now? */
    public function open(): bool
    {
        return in_array($this->status, ['draft', 'review', 'pending_approval'], true);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return HasMany<LogItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(LogItem::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<VoiceNote, $this> */
    public function voiceNotes(): HasMany
    {
        return $this->hasMany(VoiceNote::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<Photo, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<AiRun, $this> */
    public function aiRuns(): HasMany
    {
        return $this->hasMany(AiRun::class);
    }

    /** @return HasMany<Report, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(Report::class)->latest();
    }

    public function syncName(): string
    {
        return 'log';
    }

    public function syncProject(): ?string
    {
        return $this->project_id;
    }
}
