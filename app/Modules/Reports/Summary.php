<?php

namespace App\Modules\Reports;

use App\Models\DailyLog;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** The weekly and monthly report: approved daily logs added up. */
final class Summary
{
    private const PHOTOS = 8;

    public function __construct(private Ledger $ledger, private ReportContent $content, private Translations $translations) {}

    /** @return array<string, mixed> */
    public function of(Project $project, CarbonImmutable $from, CarbonImmutable $to, string $language): array
    {
        $found = $this->ledger->approved($project, $from, $to);
        $records = DailyLog::query()->findMany($found->pluck('log.id'))->keyBy('id');
        // Words that a daily report already had translated are used. New ones are not asked for.
        $logs = $found->map(fn (array $content): array => isset($records[$content['log']['id']]) ? $this->translations->apply($records[$content['log']['id']], $content, $language)[0] : $content);
        $noWork = $logs->where('log.log_type', 'no_work');
        $lost = $logs->sum(fn (array $content): float => (float) ($content['log']['hours_lost'] ?? 0));

        return [
            'project' => $this->content->project($project), 'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'days' => [
                'calendar' => (int) $from->diffInDays($to) + 1, 'logs' => $logs->count(), 'worked' => $logs->where('log.log_type', 'normal')->pluck('log.date')->unique()->count(),
                'no_work' => $noWork->pluck('log.date')->unique()->diff($logs->where('log.log_type', 'normal')->pluck('log.date'))->count(),
                'weather' => $noWork->where('log.no_work_reason', 'weather')->pluck('log.date')->unique()->count(), 'hours_lost' => $lost == (int) $lost ? (int) $lost : $lost,
            ],
            'work' => $logs->where('log.log_type', 'normal')->map(fn (array $content): array => ['date' => $content['log']['date'], 'shift' => $content['log']['shift'], 'summary' => $content['log']['summary'],
                'done' => array_map(fn (array $row): array => array_intersect_key($row, array_flip(['activity', 'location', 'quantity', 'unit'])), $content['items']['work_done'])])->values()->all(),
            'stops' => $noWork->map(fn (array $content): array => ['date' => $content['log']['date'], 'reason' => $content['log']['no_work_reason']])->values()->all(),
            'people' => $this->ledger->addPeople($logs), 'materials' => $this->ledger->addMaterials($logs), 'issues' => $this->issues($logs), 'photos' => $this->photos($logs),
        ];
    }

    /**
     * A problem carried from day to day is one problem. Its last day says whether it is over.
     *
     * @param  Collection<int, array<string, mixed>>  $logs
     * @return list<array<string, mixed>>
     */
    private function issues(Collection $logs): array
    {
        $all = [];
        foreach ($logs as $content) {
            foreach ($content['items']['issues'] as $row) {
                $key = Ledger::plain($row['description']);
                $all[$key] = ['since' => $all[$key]['since'] ?? $content['log']['date'], 'last' => $content['log']['date'], 'type' => $row['type'], 'description' => $row['description'], 'action' => $row['action'] ?? $all[$key]['action'] ?? null, 'resolved' => (bool) $row['resolved']];
            }
        }
        usort($all, fn (array $a, array $b): int => [$a['resolved'], $a['since']] <=> [$b['resolved'], $b['since']]);

        return $all;
    }

    /**
     * Photos spread over the time, one from a day before a second one.
     *
     * @param  Collection<int, array<string, mixed>>  $logs
     * @return list<array<string, mixed>>
     */
    private function photos(Collection $logs): array
    {
        $days = $logs->filter(fn (array $content): bool => $content['photos'] !== [])->values();
        $picked = [];
        for ($round = 0; count($picked) < self::PHOTOS && $round < 30; $round++) {
            $step = max(1, (int) ceil($days->count() / self::PHOTOS));
            foreach ($days->nth($step) as $content) {
                if (isset($content['photos'][$round]) && count($picked) < self::PHOTOS) {
                    $picked[] = $content['photos'][$round] + ['date' => $content['log']['date']];
                }
            }
        }
        usort($picked, fn (array $a, array $b): int => $a['date'] <=> $b['date']);

        return $picked;
    }
}
