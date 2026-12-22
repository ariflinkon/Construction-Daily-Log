<?php

namespace App\Modules\Logs;

use App\Models\DailyLog;
use App\Models\LogItem;
use App\Models\Project;
use App\Support\Resources;
use Illuminate\Support\Collection;

/** Yesterday's people, machines and open problems, so nobody says them again every day. */
final class CarryForward
{
    /** The plan is a reminder to read, not something that happened today, so it is shown and not copied. */
    private const COPIED = ['manpower', 'equipment', 'issues'];

    /** @return array<string, mixed>|null null when the project has no earlier log */
    public function preview(Project $project, string $date): ?array
    {
        $last = $this->last($project, $date);
        if ($last === null) {
            return null;
        }
        $rows = fn (string $section): array => $this->rows($last, $section)->map(Resources::item(...))->values()->all();

        return ['log_id' => $last->id, 'date' => $last->log_date->toDateString(), 'manpower' => $rows('manpower'), 'equipment' => $rows('equipment'), 'issues' => $rows('issues'), 'next_day' => $rows('next_day')];
    }

    /**
     * Copies are marked for checking, because they are yesterday's facts. Rows with this source are "carried":
     * they came from a person's earlier log and nobody has confirmed them for today.
     */
    public function copy(Project $project, DailyLog $log): void
    {
        $last = $this->last($project, $log->log_date->toDateString());
        if ($last === null) {
            return;
        }
        foreach (self::COPIED as $section) {
            foreach ($this->rows($last, $section) as $n => $row) {
                LogItem::query()->create([
                    'daily_log_id' => $log->id, 'section' => $section, 'position' => $n + 1, 'data' => Sections::clean($section, $row->data),
                    'source_type' => 'user', 'source_id' => $last->id, 'needs_check' => true, 'edited' => false,
                ]);
            }
        }
        $log->update(['carried_from' => $last->id]);
    }

    private function last(Project $project, string $date): ?DailyLog
    {
        return DailyLog::query()->where(['project_id' => $project->id, 'log_type' => 'normal'])->whereDate('log_date', '<', $date)->whereIn('status', ['review', 'pending_approval', 'approved'])
            ->with('items')->orderByDesc('log_date')->orderByDesc('number')->first();
    }

    /** @return Collection<int, LogItem> */
    private function rows(DailyLog $log, string $section): Collection
    {
        return $log->items->where('section', $section)->reject(fn (LogItem $row): bool => $section === 'issues' && ($row->data['resolved'] ?? false))->values();
    }
}
