<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A date without a time. As text it is only the date too, which the cursor of a list compares with the column.
 *
 * @implements CastsAttributes<CarbonImmutable, CarbonImmutable|string>
 */
final class Day implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse(substr($value, 0, 10))->settings(['toStringFormat' => 'Y-m-d']);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value)->toDateString();
    }
}
