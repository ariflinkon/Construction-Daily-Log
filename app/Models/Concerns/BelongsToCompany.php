<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Modules\Companies\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Keeps every query on a customer table inside the current company.
 * With no company set, queries return nothing. Background code must name its company with Tenant::run().
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', fn (Builder $query) => $query->where(
            $query->getModel()->qualifyColumn('company_id'), app(Tenant::class)->id() ?? '',
        ));
        static::creating(function ($model): void {
            $model->company_id ??= app(Tenant::class)->idOrFail();
        });
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
