<?php

namespace App\Modules\Figures;

use App\Models\Posting;
use App\Models\Project;
use App\Models\Record;
use App\Modules\Records\Num;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** How far the work is, and how far it should be. From the schedule; without one from the parts of the work; without those from the BOQ. */
final class Progress
{
    /** @var array<string, array{done: int|float|null, planned: int|float|null}> */
    private array $known = [];

    /** @return array{done: int|float|null, planned: int|float|null} percent */
    public function of(Project $project): array
    {
        return $this->known[$project->id] ??= $this->work($project);
    }

    /** @return array{done: int|float|null, planned: int|float|null} */
    private function work(Project $project): array
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        $activities = Record::query()->where('kind', 'activity')->where('project_id', $project->id)->get()->toBase();
        if ($activities->isNotEmpty()) {
            return ['done' => self::weighted($activities, fn (Record $one): float => (float) ($one->data['progress'] ?? 0)), 'planned' => self::weighted($activities, fn (Record $one): float => self::plannedOn($one, $today))];
        }
        $phases = Record::query()->where('kind', 'phase')->where('project_id', $project->id)->get()->toBase()->filter(fn (Record $phase): bool => ($phase->data['progress'] ?? null) !== null);
        $time = $this->time($project, $today);
        if ($phases->isNotEmpty()) {
            return ['done' => self::weighted($phases, fn (Record $one): float => (float) $one->data['progress']), 'planned' => $time];
        }
        $boq = Record::query()->where('kind', 'boq')->where('project_id', $project->id)->get();
        $done = Posting::query()->where('book', 'work')->where('project_id', $project->id)->groupBy('subject_id')->selectRaw('subject_id, sum(qty) as q')->toBase()->pluck('q', 'subject_id');
        $worth = Num::sum($boq->pluck('amount'));

        return ['done' => $worth == 0 || $done->isEmpty() ? null : Num::round(min(100, Num::sum($boq->map(fn (Record $one): float => min((float) ($done[$one->id] ?? 0), (float) $one->data['qty']) * ($one->data['rate'] ?? 0))) / $worth * 100), 1), 'planned' => $time];
    }

    /** The part of the time that is over, by the contract or the dates of the project. */
    public function time(Project $project, CarbonImmutable $today): int|float|null
    {
        [$start, $end] = $this->dates($project);
        if ($start === null || $end === null || $end <= $start) {
            return null;
        }

        return Num::round(max(0, min(100, CarbonImmutable::parse($start)->diffInDays($today, false) / CarbonImmutable::parse($start)->diffInDays($end) * 100)), 1);
    }

    /** @return array{string|null, string|null} */
    public function dates(Project $project): array
    {
        $contract = Record::query()->where('kind', 'contract')->where('project_id', $project->id)->first();
        $end = $contract->data['ends'] ?? $project->ends_on?->toDateString();
        // Time that the client granted moves the last day.
        $given = Record::query()->where('kind', 'eot')->where('project_id', $project->id)->where('status', 'granted')->get()->sum(fn (Record $claim): int => (int) ($claim->data['given'] ?? 0));

        return [$contract->data['starts'] ?? $project->starts_on?->toDateString(), $end === null ? null : CarbonImmutable::parse($end)->addDays($given)->toDateString()];
    }

    public static function weight(Record $one): float
    {
        return (float) ($one->data['weight'] ?? 0) ?: (float) ($one->data['days'] ?? 1);
    }

    /** @param Collection<int, Record> $list @param callable(Record): float $percent */
    public static function weighted(Collection $list, callable $percent): int|float
    {
        $weights = $list->sum(self::weight(...));

        return $weights == 0 ? 0 : Num::round($list->sum(fn (Record $one): float => self::weight($one) * $percent($one)) / $weights, 1);
    }

    /** Work spread evenly over the first planned days. */
    public static function plannedOn(Record $activity, CarbonImmutable $day): float
    {
        $start = CarbonImmutable::parse($activity->data['base_starts'] ?? $activity->data['starts'], 'Asia/Dhaka');
        $end = CarbonImmutable::parse($activity->data['base_ends'] ?? $activity->data['ends'], 'Asia/Dhaka');

        return $day < $start ? 0 : ($day >= $end ? 100 : ($start->diffInDays($day) + 1) / ($start->diffInDays($end) + 1) * 100);
    }

    /** What the history of an activity says about a day. */
    public static function doneOn(Record $activity, string $day): float
    {
        $percent = 0;
        foreach ($activity->data['history'] ?? [] as $point) {
            if ($point['date'] <= $day) {
                $percent = $point['percent'];
            }
        }

        return (float) $percent;
    }
}
