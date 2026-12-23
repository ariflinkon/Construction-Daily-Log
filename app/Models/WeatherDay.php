<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\Day;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** The weather at a site on one day, from the weather service. */
class WeatherDay extends Model
{
    use BelongsToCompany, HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['on_date' => Day::class, 'data' => 'array'];
    }
}
