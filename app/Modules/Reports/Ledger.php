<?php

namespace App\Modules\Reports;

use App\Models\DailyLog;
use App\Models\LogRevision;
use App\Models\Project;
use App\Modules\Ai\Vocabulary;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Adds up what approved logs say. Numbers are added as decimals, so 0.1 + 0.2 stays 0.3. */
final class Ledger
{
    /**
     * The newest approved words of every log in the time.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function approved(Project $project, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $logs = DailyLog::query()->where('project_id', $project->id)->whereDate('log_date', '>=', $from)->whereDate('log_date', '<=', $to)->select('id');

        return LogRevision::query()->whereIn('daily_log_id', $logs)->orderBy('revision')->get()->keyBy('daily_log_id')
            ->map(fn (LogRevision $revision): array => $revision->content + ['translations' => []])->sortBy(fn (array $content): string => $content['log']['date'].$content['log']['number'])->values();
    }

    /** @return array{from: string, to: string, logs: int, not_approved: int, materials: list<array<string, mixed>>} */
    public function materials(Project $project, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $approved = $this->approved($project, $from, $to);

        return [
            'from' => $from->toDateString(), 'to' => $to->toDateString(), 'logs' => $approved->count(),
            'not_approved' => DailyLog::query()->where('project_id', $project->id)->whereDate('log_date', '>=', $from)->whereDate('log_date', '<=', $to)->whereNotIn('id', LogRevision::query()->select('daily_log_id'))->count(),
            'materials' => $this->addMaterials($approved),
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $logs
     * @return list<array<string, mixed>>
     */
    public function addMaterials(Collection $logs): array
    {
        $sums = [];
        foreach ($logs as $content) {
            foreach ($content['items']['materials'] as $row) {
                $unit = Vocabulary::unit($row['unit']);
                $sum = &$sums[self::plain($row['name']).'|'.mb_strtolower((string) $unit)];
                $sum ??= ['name' => $row['name'], 'unit' => $unit, 'received' => null, 'used' => null, 'days' => 0, 'last_date' => null];
                foreach (['received', 'used'] as $side) {
                    // Never said stays "not mentioned". It is not zero.
                    if ($row[$side] !== null) {
                        $sum[$side] = BigDecimal::of((string) ($sum[$side] ?? 0))->plus((string) $row[$side]);
                    }
                }
                $sum['days']++;
                $sum['last_date'] = $content['log']['date'];
                unset($sum);
            }
        }
        ksort($sums);

        return array_values(array_map(function (array $sum): array {
            $balance = $sum['received'] !== null && $sum['used'] !== null ? $sum['received']->minus($sum['used']) : null;

            return [...$sum, 'received' => self::number($sum['received']), 'used' => self::number($sum['used']), 'balance' => self::number($balance)];
        }, $sums));
    }

    /**
     * Person-days by trade.
     *
     * @param  Collection<int, array<string, mixed>>  $logs
     * @return list<array{trade: string, days: int}>
     */
    public function addPeople(Collection $logs): array
    {
        $sums = [];
        foreach ($logs as $content) {
            foreach ($content['items']['manpower'] as $row) {
                if ($row['count'] !== null) {
                    $sums[$key = self::plain($row['trade'])] ??= ['trade' => $row['trade'], 'days' => 0];
                    $sums[$key]['days'] += $row['count'];
                }
            }
        }
        usort($sums, fn (array $a, array $b): int => $b['days'] <=> $a['days']);

        return $sums;
    }

    /** One name in different spelling of spaces, points and capitals is one thing. */
    public static function plain(string $name): string
    {
        return trim((string) preg_replace('/[\s\p{P}]+/u', ' ', mb_strtolower($name)));
    }

    private static function number(?BigDecimal $value): int|float|null
    {
        return $value === null ? null : ($value->toFloat() == (int) $value->toFloat() ? (int) $value->toFloat() : $value->toFloat());
    }
}
