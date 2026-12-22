<?php

namespace App\Modules\Weather;

/** Where the weather of a place comes from. */
interface Source
{
    /**
     * The hours from now on. Each hour is in UTC, like "2026-12-23T05".
     *
     * @return array<string, array{rain: float|null, temperature: float|null, wind: float|null, symbol: string|null}>
     */
    public function hours(float $latitude, float $longitude): array;
}
