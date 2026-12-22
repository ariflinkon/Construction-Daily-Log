<?php

namespace App\Modules\Weather;

use App\Models\Company;
use App\Models\Project;
use App\Models\WeatherDay;
use App\Modules\Billing\Access;
use App\Modules\Billing\Plans;
use App\Modules\Companies\Tenant;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * The weather of every site that has a place on the map. It is asked for every three hours; an hour that has passed keeps the last
 * figure that was known shortly before it. This is a forecast model and no measurement on the site, and the screens say so.
 */
final class Weather
{
    /** From this much rain in a day the day counts as rainy. */
    public const RAINY = 10;

    public function __construct(private Source $source, private Tenant $tenant, private Plans $plans, private Access $access) {}

    /** @return int how many sites got an answer */
    public function fetchAll(): int
    {
        $done = 0;
        $until = now()->addSeconds(35);
        // Two sites at one place need one question.
        $known = [];
        foreach (Project::query()->withoutGlobalScope('company')->where('status', 'active')->whereNotNull('latitude')->whereNotNull('longitude')->orderBy('updated_at')->get() as $project) {
            $company = Company::query()->with('owner')->find($project->company_id);
            if ($company === null || ! $this->access->running($company) || ! $this->plans->has($company, 'weather')) {
                continue;
            }
            $place = round((float) $project->latitude, 2).'|'.round((float) $project->longitude, 2);
            if (! isset($known[$place])) {
                if (now() > $until) {
                    break;
                }
                try {
                    $known[$place] = $this->source->hours((float) $project->latitude, (float) $project->longitude);
                } catch (Throwable) {
                    // The next round asks again. The log can always be written without it.
                    $known[$place] = [];
                }
            }
            if ($known[$place] !== []) {
                $this->tenant->run($company, fn () => $this->keep($project, $known[$place]));
                $done++;
            }
        }

        return $done;
    }

    /** @param array<string, array<string, mixed>> $hours */
    public function keep(Project $project, array $hours): void
    {
        $days = [];
        foreach ($hours as $hour => $data) {
            $local = CarbonImmutable::createFromFormat('Y-m-d\TH', $hour, 'UTC')->timezone('Asia/Dhaka');
            $days[$local->toDateString()][$local->format('H')] = $data;
        }
        foreach (array_slice($days, 0, 3) as $day => $new) {
            $row = WeatherDay::query()->firstOrNew(['project_id' => $project->id, 'on_date' => $day]);
            $all = array_replace($row->data['hours'] ?? [], $new);
            ksort($all);
            $row->fill(['data' => self::sum($all) + ['hours' => $all]])->save();
        }
    }

    /** @param array<string, array<string, mixed>> $hours @return array<string, mixed> */
    private static function sum(array $hours): array
    {
        $of = fn (string $name): array => array_filter(array_column($hours, $name), fn (mixed $value): bool => $value !== null);
        // The hours people work.
        $work = array_filter($hours, fn (string $hour): bool => $hour >= '07' && $hour <= '18', ARRAY_FILTER_USE_KEY);
        $wet = array_filter($work, fn (array $one): bool => ($one['rain'] ?? 0) >= 0.5);
        $rain = $of('rain');

        return ['rain' => $rain === [] ? null : round(array_sum($rain), 1), 'wet_hours' => count($wet), 'high' => $of('temperature') === [] ? null : round(max($of('temperature'))), 'low' => $of('temperature') === [] ? null : round(min($of('temperature'))), 'wind' => $of('wind') === [] ? null : round(max($of('wind')) * 3.6), 'known' => count($hours)];
    }

    /** What the log would call this day. @param array<string, mixed> $data */
    public static function condition(array $data): ?string
    {
        $symbols = implode(' ', array_column($data['hours'] ?? [], 'symbol'));

        return match (true) {
            ($data['rain'] ?? null) === null => null, str_contains($symbols, 'thunder') && $data['rain'] >= 5 => 'storm', $data['rain'] >= 1 => 'rain',
            substr_count($symbols, 'fog') >= 3 => 'fog', substr_count($symbols, 'cloudy') - substr_count($symbols, 'partlycloudy') > count($data['hours']) / 2 => 'cloudy', default => 'sunny',
        };
    }
}
