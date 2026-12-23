<?php

namespace App\Modules\Weather;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

/**
 * The open forecast of MET Norway, https://api.met.no/weatherapi/locationforecast/2.0/documentation. Free under CC BY 4.0 with its name
 * shown, for commercial use too. Its rules: name the caller, and at most four decimals. Two are enough here and tell less about the site.
 */
final class MetNorway implements Source
{
    public function hours(float $latitude, float $longitude): array
    {
        $answer = Http::withHeaders(['User-Agent' => 'GeckoX-Site-Log/1.0 '.config('app.url')])->connectTimeout(5)->timeout(12)->acceptJson()
            ->get('https://api.met.no/weatherapi/locationforecast/2.0/compact', ['lat' => round($latitude, 2), 'lon' => round($longitude, 2)])->throw()->json();
        $hours = [];
        foreach ($answer['properties']['timeseries'] ?? [] as $one) {
            $next = $one['data']['next_1_hours'] ?? null;
            if ($next === null) {
                // Further away there is only one figure for six hours.
                break;
            }
            $now = $one['data']['instant']['details'] ?? [];
            $hours[CarbonImmutable::parse($one['time'])->utc()->format('Y-m-d\TH')] = ['rain' => $next['details']['precipitation_amount'] ?? null, 'temperature' => $now['air_temperature'] ?? null, 'wind' => $now['wind_speed'] ?? null, 'symbol' => $next['summary']['symbol_code'] ?? null];
        }

        return $hours;
    }
}
