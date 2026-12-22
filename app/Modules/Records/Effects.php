<?php

namespace App\Modules\Records;

use App\Models\DailyLog;
use App\Models\Posting;
use App\Models\Record;
use App\Modules\Ai\Vocabulary;
use App\Modules\Billing\Plans;
use App\Modules\Companies\Tenant;
use App\Modules\Reports\Ledger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** What one record changes in others: a sold flat, a newer drawing, dates that move. */
final class Effects
{
    public function __construct(private Books $books, private Plans $plans, private Tenant $tenant) {}

    public function after(Record $record, ?string $oldStatus = null): void
    {
        match ($record->kind) {
            'sale' => $this->unit($record), 'drawing' => $this->olderDrawings($record), 'activity' => $this->shift((string) $record->project_id),
            'rate_analysis' => $record->status === 'applied' && $oldStatus !== 'applied' ? $this->rate($record) : null,
            'quote' => $record->status === 'chosen' && $oldStatus !== 'chosen' ? Record::query()->where('kind', 'quote')->where('ref_id', $record->ref_id)->whereNotNull('ref_id')->whereKeyNot($record->id)->where('status', 'open')->update(['status' => 'refused']) : null,
            'progress' => $this->activities($record), default => null,
        };
    }

    private function unit(Record $sale): void
    {
        $sold = Record::query()->where('kind', 'sale')->where('ref_id', $sale->ref_id)->where('status', '!=', 'cancelled')->exists();
        Record::query()->whereKey($sale->ref_id)->update(['status' => $sold ? 'sold' : 'free']);
    }

    private function olderDrawings(Record $drawing): void
    {
        if ($drawing->trashed() || $drawing->status !== 'current') {
            return;
        }
        Record::query()->where('kind', 'drawing')->where('project_id', $drawing->project_id)->where('data->number', $drawing->data['number'])->whereKeyNot($drawing->id)->where('number', '<', $drawing->number)->update(['status' => 'old']);
    }

    private function rate(Record $analysis): void
    {
        $boq = Record::query()->where('kind', 'boq')->find($analysis->ref_id);
        if ($boq !== null) {
            $boq->update(['data' => ['rate' => $analysis->data['rate'], 'amount' => $amount = Num::times($boq->data['qty'], $analysis->data['rate'])] + $boq->data, 'amount' => $amount, 'lock_version' => $boq->lock_version + 1]);
        }
    }

    /** Work cannot start before what it waits for has ended. Later work moves later; nothing moves earlier by itself. */
    public function shift(string $projectId): void
    {
        $all = Record::query()->where('kind', 'activity')->where('project_id', $projectId)->get()->keyBy('id');
        for ($round = 0; $round <= $all->count(); $round++) {
            $moved = false;
            foreach ($all as $activity) {
                $data = $activity->data;
                $earliest = $data['starts'];
                foreach ($data['after'] ?? [] as $id) {
                    if (isset($all[$id])) {
                        $earliest = max($earliest, CarbonImmutable::parse($all[$id]->data['ends'])->addDays(1 + (int) ($data['lag'] ?? 0))->toDateString());
                    }
                }
                if ($earliest > $data['starts']) {
                    $data['starts'] = $earliest;
                    $data['ends'] = CarbonImmutable::parse($earliest)->addDays($data['days'] - 1)->toDateString();
                    $activity->fill(['data' => $data, 'on_date' => $data['starts'], 'due_on' => $data['ends'], 'lock_version' => $activity->lock_version + 1]);
                    $moved = true;
                }
            }
            if (! $moved) {
                break;
            }
            if ($round === $all->count()) {
                // A circle: each waits for the other, so there is no first one.
                throw ValidationException::withMessages(['data.after' => __('records.refusals.circle')]);
            }
        }
        $all->filter->isDirty()->each->save();
    }

    /** Approved work moves the activities that belong to the same BOQ line. */
    private function activities(Record $progress): void
    {
        if ($progress->ref_id === null || ($boq = Record::query()->where('kind', 'boq')->find($progress->ref_id)) === null || (float) $boq->data['qty'] === 0.0) {
            return;
        }
        $done = (float) Posting::query()->where('book', 'work')->where('subject_id', $boq->id)->sum('qty');
        $percent = Num::round(min(100, max(0, $done / $boq->data['qty'] * 100)), 1);
        foreach (Record::query()->where('kind', 'activity')->where('ref_id', $boq->id)->get() as $activity) {
            $data = $activity->data;
            if (($data['progress'] ?? null) != $percent) {
                $data['history'] = Compute::history($data['history'] ?? [], $data['progress'] ?? null, $percent);
                $data['progress'] = $percent;
                $activity->update(['data' => $data, 'lock_version' => $activity->lock_version + 1]);
            }
        }
    }

    /**
     * An approved log fills the progress list and the list of problems. A line of work is only counted by itself when a person linked
     * the same words to the same BOQ line before; anything else waits as a draft for a person.
     *
     * @param  array<string, mixed>  $content  the approved words of the log
     */
    public function ofLog(DailyLog $log, array $content): void
    {
        $company = $this->tenant->company();
        if ($this->plans->has($company, 'auto_progress')) {
            $this->progressOf($log, $content['items']['work_done'] ?? []);
        }
        if ($this->plans->has($company, 'issue')) {
            foreach ($content['items']['issues'] ?? [] as $row) {
                $about = trim((string) ($row['description'] ?? ''));
                if ($about === '' || ($row['resolved'] ?? false) || Record::query()->withTrashed()->where('kind', 'issue')->where('data->log', $log->id)->where('title', mb_substr($about, 0, 240))->exists()) {
                    continue;
                }
                $this->make('issue', $log, ['date' => $log->log_date->toDateString(), 'about' => mb_substr($about, 0, 500), 'urgency' => 'normal', 'person' => null, 'due_on' => null, 'log' => $log->id, 'answer' => null], mb_substr($about, 0, 240), 'open');
            }
        }
    }

    /** @param list<array<string, mixed>> $rows */
    private function progressOf(DailyLog $log, array $rows): void
    {
        $lines = Record::query()->where('kind', 'boq')->where('project_id', $log->project_id)->get();
        if ($lines->isEmpty()) {
            return;
        }
        // The log may be approved again after a change, so what it gave before goes first. What a person confirmed stays.
        foreach (Record::query()->where('kind', 'progress')->where('project_id', $log->project_id)->where('data->log', $log->id)->whereNull('decided_by')->get() as $old) {
            $old->forceDelete();
        }
        $kept = Record::query()->withTrashed()->where('kind', 'progress')->where('data->log', $log->id)->pluck('title')->all();
        $known = Record::query()->where('kind', 'progress')->where('project_id', $log->project_id)->whereNotNull('decided_by')->whereNotNull('ref_id')->orderBy('decided_at')->get()->mapWithKeys(fn (Record $record): array => [Ledger::plain($record->data['about']) => $record->ref_id])->all();
        foreach ($rows as $row) {
            [$about, $qty] = [mb_substr(trim((string) ($row['activity'] ?? '')), 0, 300), $row['quantity'] ?? null];
            if ($about === '' || $qty === null || $qty <= 0 || in_array(mb_substr($about, 0, 240), $kept, true)) {
                continue;
            }
            $sure = $known[Ledger::plain($about)] ?? null;
            $guess = $sure ?? $this->alike($about, $row['unit'] ?? null, $lines);
            if ($guess === null) {
                continue;
            }
            $record = $this->make('progress', $log, ['date' => $log->log_date->toDateString(), 'about' => $about, 'boq' => $guess, 'phase' => null, 'qty' => $qty, 'unit' => $row['unit'] ?? null, 'log' => $log->id, 'note' => null], mb_substr($about, 0, 240), $sure === null ? 'submitted' : 'approved', $guess);
            if ($sure !== null) {
                $this->books->write($record);
                $this->activities($record);
            }
        }
    }

    /**
     * The BOQ line that shares most words with what was said, and has the same unit. At least half of the words must be there.
     *
     * @param  Collection<int, Record>  $lines
     */
    private function alike(string $about, ?string $unit, Collection $lines): ?string
    {
        $words = fn (string $text): array => array_unique(array_filter(explode(' ', Ledger::plain($text)), fn (string $word): bool => mb_strlen($word) > 2));
        $said = $words($about);
        $best = [0.0, null];
        foreach ($lines as $line) {
            if ($unit !== null && Vocabulary::unit($line->data['unit']) !== Vocabulary::unit($unit)) {
                continue;
            }
            $share = $said === [] ? 0 : count(array_intersect($said, $words($line->data['about']))) / count($said);
            if ($share > $best[0]) {
                $best = [$share, $line->id];
            }
        }

        return $best[0] >= 0.5 ? $best[1] : null;
    }

    /** @param array<string, mixed> $data */
    private function make(string $kind, DailyLog $log, array $data, string $title, string $status, ?string $ref = null): Record
    {
        return Record::query()->create([
            'kind' => $kind, 'project_id' => $log->project_id, 'number' => Records::next($kind), 'title' => $title, 'status' => $status, 'on_date' => $data['date'], 'ref_id' => $ref, 'data' => $data, 'created_by' => $log->submitted_by ?? $log->created_by,
        ]);
    }
}
