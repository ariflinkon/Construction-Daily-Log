<?php

namespace App\Modules\Logs;

use App\Models\DailyLog;
use App\Models\LogItem;
use App\Models\Project;
use App\Modules\Companies\Tenant;
use App\Modules\System\AuditLogger;
use App\Support\ApiException;
use App\Support\Files;
use App\Support\Resources;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/** Writing a daily log. Who may approve it and what follows is in Approval. */
final class Logs
{
    public function __construct(private Tenant $tenant, private AuditLogger $audit, private CarryForward $carry, private Files $files) {}

    /** @param array<string, mixed> $data */
    public function create(Project $project, array $data): DailyLog
    {
        $this->tenant->authorize('logs.write');

        return DB::transaction(function () use ($project, $data): DailyLog {
            $project = Project::query()->lockForUpdate()->findOrFail($project->id);
            if ($project->status !== 'active') {
                throw new ApiException('WRONG_STATE', ['reason' => 'project_archived']);
            }
            $this->assertFree($project->id, $data['date'], $data['shift'] ?? 'full_day');
            $this->assertNew('daily_logs', $data['id'] ?? null);
            Project::query()->whereKey($project->id)->increment('last_number');
            $noWork = ($data['log_type'] ?? 'normal') === 'no_work';
            $log = new DailyLog([
                'project_id' => $project->id, 'number' => $project->last_number + 1, 'log_date' => $data['date'], 'shift' => $data['shift'] ?? 'full_day',
                'log_type' => $noWork ? 'no_work' : 'normal', 'no_work_reason' => $noWork ? $data['no_work_reason'] : null,
                'language' => $data['language'] ?? $this->tenant->company()->profile?->report_language ?? 'bn',
                'capture_notes' => $data['capture_notes'] ?? null, 'hours_lost' => $data['hours_lost'] ?? null, 'created_by' => $this->tenant->user()?->id,
                // Nothing is left to capture for these two, so they open for writing at once.
                'status' => $noWork || ($data['manual'] ?? false) ? 'review' : 'draft',
            ]);
            $log->id = $data['id'] ?? $log->newUniqueId();
            $log->save();
            if ($data['carry_forward'] ?? false) {
                $this->carry->copy($project, $log);
            }

            return $this->load($log);
        });
    }

    /** @param array<string, mixed> $data */
    public function update(DailyLog $log, array $data): DailyLog
    {
        return $this->change($log, $data['lock_version'], function (DailyLog $log) use ($data): void {
            $date = $data['date'] ?? $log->log_date->toDateString();
            $shift = $data['shift'] ?? $log->shift;
            if ($date !== $log->log_date->toDateString() || $shift !== $log->shift) {
                if ($log->revision > 1) {
                    // Earlier PDFs carry this date in their number and name.
                    throw new ApiException('WRONG_STATE', ['reason' => 'date_fixed']);
                }
                $this->assertFree($log->project_id, $date, $shift, $log->id);
                $log->fill(['log_date' => $date, 'shift' => $shift]);
            }
            $log->fill(array_intersect_key($data, array_flip(['language', 'summary_bn', 'summary_en', 'weather', 'weather_note', 'hours_lost', 'capture_notes', 'open_questions'])));
            if (($data['log_type'] ?? null) !== null) {
                $log->fill(['log_type' => $data['log_type'], 'no_work_reason' => $data['log_type'] === 'no_work' ? $data['no_work_reason'] ?? $log->no_work_reason ?? 'other' : null]);
            }
        });
    }

    /** The person would rather type the log than use the AI. What they noted down is their summary until they write a better one. */
    public function openByHand(DailyLog $log): DailyLog
    {
        return $this->change($log, null, function (DailyLog $log): void {
            if ($log->status === 'draft') {
                $log->status = 'review';
                if ($log->summary_bn === null && $log->summary_en === null && filled($log->capture_notes) && mb_strlen($log->capture_notes) <= 3000) {
                    $log->{"summary_{$log->language}"} = trim($log->capture_notes);
                }
            }
        });
    }

    public function delete(DailyLog $log): void
    {
        $this->tenant->authorize('logs.write');
        $paths = DB::transaction(function () use ($log): array {
            $log = DailyLog::query()->lockForUpdate()->findOrFail($log->id);
            if ($log->revision > 1 || ! in_array($log->status, ['draft', 'review'], true)) {
                throw new ApiException('LOG_LOCKED', ['status' => $log->status]);
            }
            $paths = [...$log->photos()->get(['path', 'thumb_path', 'marked_path'])->flatMap(fn ($photo) => [$photo->path, $photo->thumb_path, $photo->marked_path]), ...$log->voiceNotes()->pluck('path'), ...$log->reports()->pluck('path')];
            app(Media::class)->freeStorage($log);
            $log->reports()->get()->each->delete();
            $log->delete();

            return $paths;
        });
        $this->files->delete(...$paths);
        $this->audit->record('log.deleted', ['log' => $log->id]);
    }

    /** @param array<string, mixed> $data */
    public function addItem(DailyLog $log, string $section, array $data, ?int $position = null, ?string $id = null): DailyLog
    {
        return $this->change($log, null, function (DailyLog $log) use ($section, $data, $position, $id): void {
            if ($id !== null && $log->items()->whereKey($id)->exists()) {
                // Sent again long after the first answer was lost.
                return;
            }
            $this->assertNew('log_items', $id);
            if ($log->items()->where('section', $section)->count() >= Sections::MAX_ROWS) {
                throw new ApiException('VALIDATION_FAILED', ['fields' => ['section' => [__('app.too_many_rows')]]]);
            }
            $item = new LogItem([
                'daily_log_id' => $log->id, 'section' => $section, 'data' => Sections::clean($section, $data), 'source_type' => 'user', 'edited' => true,
                'position' => $position ?? ((int) $log->items()->where('section', $section)->max('position')) + 1,
                'needs_check' => false,
            ]);
            $item->id = $id ?? $item->newUniqueId();
            $item->save();
        });
    }

    /** @param array<string, mixed> $data */
    public function updateItem(LogItem $item, array $data): DailyLog
    {
        return $this->change($item->log, null, function () use ($item, $data): void {
            $item = LogItem::query()->lockForUpdate()->findOrFail($item->id);
            if ($data['lock_version'] !== $item->lock_version) {
                throw new ApiException('CONFLICT', ['current' => Resources::item($item)]);
            }
            if (isset($data['data'])) {
                $item->data = Sections::clean($item->section, [...$item->data, ...$data['data']]);
                $item->edited = true;
                // A person has now looked at this row.
                $item->needs_check = false;
            }
            if (isset($data['needs_check'])) {
                $item->needs_check = $data['needs_check'];
                $item->edited = true;
            }
            $item->lock_version++;
            $item->save();
        });
    }

    public function deleteItem(LogItem $item): DailyLog
    {
        return $this->change($item->log, null, fn () => $item->delete());
    }

    /** @param list<string> $ids */
    public function orderItems(DailyLog $log, string $section, array $ids): DailyLog
    {
        return $this->change($log, null, function (DailyLog $log) use ($section, $ids): void {
            foreach ($log->items()->where('section', $section)->get() as $item) {
                $place = array_search($item->id, $ids, true);
                $item->update(['position' => $place === false ? count($ids) + 1 : $place + 1]);
            }
        });
    }

    /**
     * Every change of a log goes through here: the right, the lock, the state, the version and the news for the apps.
     *
     * @param  Closure(DailyLog): mixed  $work
     */
    public function change(DailyLog $log, ?int $version, Closure $work): DailyLog
    {
        $this->tenant->authorize('logs.write');

        return DB::transaction(function () use ($log, $version, $work): DailyLog {
            $log = DailyLog::query()->lockForUpdate()->findOrFail($log->id);
            if (! $log->open() || ($log->status === 'pending_approval' && ! $this->tenant->can('logs.approve'))) {
                throw new ApiException('LOG_LOCKED', ['status' => $log->status]);
            }
            if ($version !== null && $version !== $log->lock_version) {
                throw new ApiException('CONFLICT', ['current' => Resources::log($this->load($log))]);
            }
            $work($log);
            $log->lock_version++;
            $log->save();

            return $this->load($log);
        });
    }

    public function load(DailyLog $log): DailyLog
    {
        return DailyLog::query()->with(Resources::LOG)->findOrFail($log->id);
    }

    /** Somebody else's name for a record is refused like any wrong value, and does not say whose it is. */
    private function assertNew(string $table, ?string $id): void
    {
        if ($id !== null && DB::table($table)->where('id', $id)->exists()) {
            throw new ApiException('VALIDATION_FAILED', ['fields' => ['id' => [__('validation.uuid', ['attribute' => 'id'])]]]);
        }
    }

    private function assertFree(string $projectId, string $date, string $shift, ?string $self = null): void
    {
        if (CarbonImmutable::parse($date, 'Asia/Dhaka')->gt(now('Asia/Dhaka')->endOfDay())) {
            throw new ApiException('VALIDATION_FAILED', ['fields' => ['date' => [__('app.date_future')]]]);
        }
        $other = DailyLog::query()->where(['project_id' => $projectId, 'shift' => $shift])->whereDate('log_date', $date)->when($self, fn ($query) => $query->whereKeyNot($self))->first();
        if ($other !== null) {
            throw new ApiException('LOG_EXISTS', ['log_id' => $other->id]);
        }
    }
}
