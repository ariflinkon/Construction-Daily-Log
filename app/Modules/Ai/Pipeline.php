<?php

namespace App\Modules\Ai;

use App\Models\AiRun;
use App\Models\Company;
use App\Models\DailyLog;
use App\Models\Photo;
use App\Models\VoiceNote;
use App\Modules\Billing\Quota;
use App\Modules\Companies\Tenant;
use App\Modules\Logs\Logs;
use App\Modules\System\AuditLogger;
use App\Support\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Takes a log from what was captured to a draft that a person reviews:
 * sound to words and photos to captions, side by side, then everything into rows.
 */
final class Pipeline
{
    public const PHOTOS_PER_CALL = 6;

    /** The first time and five more. */
    private const MOST_ROUNDS = 6;

    public function __construct(private Tenant $tenant, private Engine $engine, private Allowance $allowance, private Quota $quota, private Draft $draft, private AuditLogger $audit, private Logs $logs) {}

    public function process(DailyLog $log): DailyLog
    {
        $this->tenant->authorize('logs.write');
        $level = $this->allowance->level($this->tenant->company());
        if ($level === Allowance::NONE) {
            throw new ApiException('AI_OFF');
        }
        $user = $this->tenant->user();
        if ($user === null || ! $this->allowance->agreed($user)) {
            throw new ApiException('CONSENT_REQUIRED');
        }
        $hears = $level === Allowance::FULL;
        $runs = DB::transaction(function () use ($log, $hears): array {
            $log = DailyLog::query()->lockForUpdate()->findOrFail($log->id);
            if (! in_array($log->status, ['draft', 'review'], true) || $log->log_type !== 'normal') {
                throw new ApiException('WRONG_STATE', ['status' => $log->status]);
            }
            $voices = $log->voiceNotes()->get();
            $nothing = $hears ? $voices->isEmpty() && $log->photos()->doesntExist() && blank($log->capture_notes) : Material::of($log, $this->engine->free())->empty();
            if ($nothing) {
                throw new ApiException('NOTHING_TO_PROCESS');
            }
            if ($log->process_count >= self::MOST_ROUNDS) {
                throw new ApiException('REPROCESS_LIMIT_REACHED', ['limit' => self::MOST_ROUNDS - 1]);
            }
            $company = $this->tenant->company();
            if ($log->ai_charge === null) {
                $log->ai_charge = ['period' => $this->quota->take($company, Quota::AI_LOGS, 1, 'process', $log->id)];
            }
            $unheard = $voices->filter(fn (VoiceNote $note): bool => $hears && $note->transcript === null && $note->path !== null);
            foreach ($unheard->whereNull('charged_period') as $note) {
                $note->update(['charged_period' => $this->quota->take($company, Quota::VOICE, $note->seconds(), 'process', $note->id)]);
            }
            $log->fill(['status' => 'processing', 'processing_since' => now(), 'process_count' => $log->process_count + 1, 'problem' => null]);
            $log->lock_version++;
            $log->save();

            $runs = $unheard->map(fn (VoiceNote $note): AiRun => Runner::prepare($log, $this->engine->step('transcribe'), $note->id, [$note->sha256]));
            foreach (($hears ? $log->photos()->whereNull('caption_bn')->whereNull('caption_en')->get() : collect())->chunk(self::PHOTOS_PER_CALL) as $photos) {
                $runs->push(Runner::prepare($log, $this->engine->step('photos'), substr(hash('sha256', $photos->pluck('id')->join(',')), 0, 32), $photos->pluck('sha256')->all(), $photos->pluck('id')->values()->all()));
            }

            return $runs->values()->all();
        });
        $this->audit->record('log.processed', ['log' => $log->id]);
        foreach ($runs as $run) {
            // A finished answer from an earlier round is used again. It was paid for once.
            $run->status === 'done' ? $this->absorb($run) : Runner::start($run);
        }
        $this->advance($log->id);

        return $this->logs->load($log);
    }

    /** Looks at what is finished and starts what comes next. Called after every run, and safe to call at any time. */
    public function advance(string $logId): void
    {
        $next = DB::transaction(function () use ($logId): ?AiRun {
            $log = DailyLog::query()->with('project')->lockForUpdate()->find($logId);
            if ($log === null || $log->status !== 'processing') {
                return null;
            }
            foreach ($log->aiRuns()->whereIn('step', ['transcribe', 'photos'])->where('status', 'done')->get() as $run) {
                $this->absorb($run);
            }
            $this->touch($log->id);
            if ($log->aiRuns()->whereIn('step', ['transcribe', 'photos'])->whereIn('status', ['waiting', 'running', 'budget'])->exists()) {
                return null;
            }
            $whole = Material::of($log, $this->engine->free());
            // Something was said after the first draft: only that part is read, and it is added to the rows that are there.
            $added = $whole->newSince(self::read($log));
            $material = $added ?? $whole;
            if ($material->empty()) {
                $this->finish($log, 'voice_failed');

                return null;
            }
            $run = Runner::prepare($log, $this->engine->step('extract'), 'log', [$material->digest()], ['prints' => $material->prints(), 'only' => $added !== null, 'round' => $log->process_count]);
            if ($run->wasRecentlyCreated) {
                return $run;
            }
            if ($run->status === 'done') {
                $this->draft->apply($log, $material, $run->result ?? [], $added !== null);
                $photosFailed = $log->aiRuns()->where(['step' => 'photos', 'status' => 'failed'])->where('finished_at', '>=', $log->processing_since)->exists();
                $this->finish($log, $this->allowance->level($this->tenant->company()) === Allowance::FULL && $this->unheard($log) ? 'voice_failed' : ($photosFailed ? 'photos_failed' : null));
            } elseif ($run->status === 'failed') {
                // An old failure of the same work, from before the person asked again, gets a new chance.
                if ($run->finished_at?->lt($log->processing_since)) {
                    return $run;
                }
                $this->finish($log, 'extract_failed');
            }

            return null;
        });
        if ($next !== null) {
            Runner::start($next);
        }
    }

    /** What the drafts of earlier rounds were made from. @return array<string, string> */
    public static function read(DailyLog $log): array
    {
        $prints = [];
        $runs = $log->aiRuns()->where(['step' => 'extract', 'status' => 'done'])->get()->filter(fn (AiRun $run): bool => ($run->input['round'] ?? 0) < $log->process_count)->sortBy(fn (AiRun $run): int => $run->input['round'] ?? 0);
        foreach ($runs as $run) {
            $prints = ($run->input['only'] ?? false) ? [...$prints, ...$run->input['prints']] : $run->input['prints'] ?? [];
        }

        return $prints;
    }

    /** Puts transcripts and captions on their records. Words a person changed stay. */
    private function absorb(AiRun $run): void
    {
        if ($run->step === 'transcribe') {
            $note = VoiceNote::query()->find($run->subject);
            if ($note !== null && $note->transcript === null) {
                $segments = Draft::segments($run->result['segments'] ?? [], $note->duration_ms);
                $note->update(['transcript' => implode(' ', array_column($segments, 'text')), 'segments' => $segments, 'language' => $run->result['language'] ?? null, 'lock_version' => $note->lock_version + 1]);
            }
        } elseif ($run->step === 'photos') {
            foreach ($run->result['photos'] ?? [] as $seen) {
                $photo = in_array($seen['ref'], $run->input ?? [], true) ? Photo::query()->find($seen['ref']) : null;
                if ($photo !== null && ! $photo->caption_edited && $photo->caption_bn === null && $photo->caption_en === null) {
                    $photo->update(Draft::caption($seen) + ['lock_version' => $photo->lock_version + 1]);
                }
            }
        }
    }

    /**
     * The log goes to a person, with or without an AI draft. What failed for a reason that is not theirs is not counted.
     */
    private function finish(DailyLog $log, ?string $problem): void
    {
        $company = $this->tenant->company();
        foreach ($log->voiceNotes()->whereNull('transcript')->whereNotNull('charged_period')->get() as $note) {
            $this->quota->giveBack($company, Quota::VOICE, $note->seconds(), $note->charged_period, 'ai_failed', $note->id);
            $note->update(['charged_period' => null]);
        }
        $nothing = $problem === 'extract_failed' || $problem === 'stuck' || ($problem !== null && $log->items()->where('source_type', '!=', 'user')->doesntExist());
        if ($nothing) {
            // This round gave no draft, so it uses neither the log of the month nor one of the tries.
            if ($log->ai_charge !== null && $log->process_count <= 1) {
                $this->quota->giveBack($company, Quota::AI_LOGS, 1, $log->ai_charge['period'], 'ai_failed', $log->id);
                $log->ai_charge = null;
            }
            $log->process_count = max(0, $log->process_count - 1);
        }
        $log->fill(['status' => 'review', 'processing_since' => null, 'problem' => $problem]);
        $log->lock_version++;
        $log->save();
    }

    private function unheard(DailyLog $log): bool
    {
        return $log->voiceNotes()->whereNull('transcript')->whereNotNull('path')->exists();
    }

    /** An administrator tries failed work again. The customer is not charged for it. */
    public function again(AiRun $run): void
    {
        if ($run->status !== 'failed') {
            throw new ApiException('WRONG_STATE', ['status' => $run->status]);
        }
        if ($run->step !== 'translate') {
            DB::transaction(function () use ($run): void {
                $log = DailyLog::query()->lockForUpdate()->findOrFail($run->daily_log_id);
                if (! in_array($log->status, ['draft', 'review', 'processing'], true)) {
                    throw new ApiException('WRONG_STATE', ['status' => $log->status]);
                }
                $log->fill(['status' => 'processing', 'processing_since' => now(), 'problem' => null]);
                $log->lock_version++;
                $log->save();
            });
        }
        Runner::start($run);
    }

    /** Tells apps that keep a copy that a step moved on. */
    public function touch(string $logId): void
    {
        DailyLog::query()->find($logId)?->touch();
    }

    /**
     * Every five minutes: work the host cut off, work whose job was lost, and logs that nobody is working on.
     * No log stays in "processing" without somebody working on it.
     */
    public function rescueStuck(Runner $runner): int
    {
        $found = 0;
        $everywhere = fn () => AiRun::query()->withoutGlobalScope('company');
        $inCompany = function (string $companyId, callable $work) use (&$found): void {
            $company = Company::query()->with('owner')->find($companyId);
            if ($company !== null) {
                $found++;
                $this->tenant->run($company, $work);
            }
        };
        foreach ($everywhere()->where('status', 'running')->where('started_at', '<', now()->subSeconds((int) config('queue.connections.database.retry_after')))->limit(100)->get() as $run) {
            $inCompany($run->company_id, fn () => $runner->failed($run, new AiFailure('TIMEOUT')));
        }
        // The longest pause between two tries is 15 minutes, so older ones have lost their job.
        foreach ($everywhere()->where('status', 'waiting')->where('updated_at', '<', now()->subMinutes(20))->limit(100)->get() as $run) {
            $inCompany($run->company_id, function () use ($run): void {
                $run->touch();
                Runner::start($run);
            });
        }
        if (! app(Budget::class)->allOver()) {
            foreach ($everywhere()->where('status', 'budget')->limit(200)->get() as $run) {
                if (app(Budget::class)->over($run->company_id) === null) {
                    $inCompany($run->company_id, fn () => Runner::start($run));
                }
            }
        }
        foreach (DailyLog::query()->withoutGlobalScope('company')->where('status', 'processing')->where('processing_since', '<', now()->subMinutes(5))->limit(100)->get() as $log) {
            $busy = $everywhere()->where('daily_log_id', $log->id)->whereIn('status', ['waiting', 'running', 'budget'])->exists();
            if ($busy) {
                continue;
            }
            $inCompany($log->company_id, function () use ($log): void {
                $this->advance($log->id);
                $log = DailyLog::query()->find($log->id);
                if ($log?->status === 'processing' && $log->aiRuns()->whereIn('status', ['waiting', 'running', 'budget'])->doesntExist()) {
                    DB::transaction(fn () => $this->finish($log, 'stuck'));
                }
            });
        }

        return $found;
    }
}
