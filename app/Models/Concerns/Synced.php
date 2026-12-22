<?php

namespace App\Models\Concerns;

use App\Modules\Devices\ChangeFeed;

/** Writes every change of the record to the change feed, for apps that keep a copy. */
trait Synced
{
    public static function bootSynced(): void
    {
        static::saved(fn ($model) => app(ChangeFeed::class)->record($model, 'upsert'));
        static::deleted(fn ($model) => app(ChangeFeed::class)->record($model, 'delete'));
    }

    /** The name of this record in the API. */
    abstract public function syncName(): string;

    abstract public function syncProject(): ?string;
}
