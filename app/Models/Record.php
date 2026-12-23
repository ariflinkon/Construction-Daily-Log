<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\Day;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One paper of a company: a bill, a day of attendance, a drawing. App\Modules\Records\Kinds says what each kind holds. */
class Record extends Model
{
    use BelongsToCompany, HasUuids, SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['data' => 'array', 'on_date' => Day::class, 'due_on' => Day::class, 'amount' => 'float', 'number' => 'integer', 'lock_version' => 'integer', 'decided_at' => 'immutable_datetime'];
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
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return HasMany<RecordLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(RecordLine::class)->orderBy('position');
    }

    /** @return HasMany<RecordFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(RecordFile::class)->orderBy('id');
    }

    /** @return HasMany<Posting, $this> */
    public function postings(): HasMany
    {
        return $this->hasMany(Posting::class);
    }
}
