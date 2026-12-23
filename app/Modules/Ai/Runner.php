<?php

namespace App\Modules\Ai;

use App\Models\AiRun;
use App\Models\DailyLog;
use App\Models\Photo;
use App\Models\VoiceNote;
use App\Modules\Companies\Tenant;
use App\Modules\Reports\Translations;
use App\Modules\System\Alarm;
use App\Support\Files;
use App\Support\Soon;
use Throwable;

/** Does one run: takes it, checks the budget, asks the provider, checks and keeps the answer. */
final class Runner
{
    /** Minutes before the next try, for a provider that is slow, busy or down. */
    private const PAUSES = [1, 5, 15];

    /** Somebody is waiting for the PDF, which can also come with the original words. */
    private const PAUSES_TRANSLATE = [1];

    public function __construct(private Tenant $tenant, private Engine $engine, private Budget $budget, private Pipeline $pipeline, private Translations $translations, private Files $files, private Alarm $alarm) {}

    /**
     * Makes the run for a piece of work, or finds the one that did it already.
     *
     * @param  list<string>  $depends  what the answer depends on
     * @param  array<array-key, mixed>|null  $input  the records the work is about
     */
    public static function prepare(DailyLog $log, Step $step, string $subject, array $depends, ?array $input = null): AiRun
    {
        $key = hash('sha256', implode("\n", [$log->id, $step->name, $subject, $step->provider, $step->model, Prompts::VERSION, ...$depends]));

        return AiRun::query()->firstOrCreate(['idempotency_key' => $key], [
            'daily_log_id' => $log->id, 'step' => $step->name, 'subject' => $subject, 'provider' => $step->provider, 'model' => $step->model, 'prompt_version' => Prompts::VERSION, 'status' => 'waiting', 'input' => $input,
        ]);
    }

    /** Starts the work unless it is done or under way. A run that failed earlier gets a fresh set of tries. */
    public static function start(AiRun $run): void
    {
        if (in_array($run->status, ['failed', 'budget'], true)) {
            $run->update(['status' => 'waiting', 'attempts' => 0, 'error_code' => null, 'finished_at' => null]);
        }
        if ($run->status === 'waiting') {
            Soon::push(new RunStep($run->company_id, $run->id));
        }
    }

    public function run(AiRun $run): void
    {
        if ($run->status !== 'waiting') {
            return;
        }
        if (($over = $this->budget->over($run->company_id)) !== null) {
            $run->update(['status' => 'budget', 'error_code' => strtoupper("BUDGET_$over")]);
            $this->alarm->raise("budget-$over", $over === 'total' ? 'The AI budget of today is used up. New AI work waits until midnight, Dhaka time.' : 'A company used up its AI budget of today.');
            // Nobody waits until tomorrow for a PDF. It comes with the original words, and the next one asks again.
            $run->step === 'translate' ? $this->translations->finished($run) : $this->pipeline->touch($run->daily_log_id);

            return;
        }
        if (AiRun::query()->whereKey($run->id)->where('status', 'waiting')->update(['status' => 'running', 'started_at' => now(), 'attempts' => $run->attempts + 1]) !== 1) {
            return;
        }
        $run->refresh();
        $start = hrtime(true);
        try {
            $answer = $this->ask($run);
            $this->keep($run, $answer, $start);
            $this->after($run);
        } catch (AiFailure $failure) {
            $this->failed($run, $failure, $start);
        } catch (Throwable $error) {
            $this->failed($run, new AiFailure('SERVER'), $start);
            report($error);
        }
    }

    /** Also used when a run was cut off by the host and never came back. */
    public function failed(AiRun $run, AiFailure $failure, ?int $start = null): void
    {
        // A wrong answer is asked for once more, with the mistake named. A slow or busy provider gets three more tries.
        $pauses = $run->step === 'translate' ? self::PAUSES_TRANSLATE : self::PAUSES;
        $again = $failure->reason === 'BAD_ANSWER' ? $run->error_code !== 'BAD_ANSWER' : $failure->again() && $run->attempts <= count($pauses);
        $run->update([
            'status' => $again ? 'waiting' : 'failed', 'error_code' => $failure->reason, 'finished_at' => $again ? null : now(),
            'result' => $failure->reason === 'BAD_ANSWER' ? ['wrong' => mb_substr($failure->getMessage(), 0, 300)] : null,
            ...($failure->used === null ? [] : $this->usage($run, $failure->used)), ...($start === null ? [] : ['latency_ms' => intdiv(hrtime(true) - $start, 1_000_000)]),
        ]);
        if ($again) {
            $minutes = $failure->reason === 'BAD_ANSWER' ? 0 : $pauses[$run->attempts - 1];
            Soon::push(new RunStep($run->company_id, $run->id), $minutes);

            return;
        }
        logger()->warning('AI work failed.', ['run' => $run->id, 'step' => $run->step, 'code' => $failure->reason]);
        if (in_array($failure->reason, ['KEY', 'PRICE'], true)) {
            $this->alarm->raise('ai-key', 'The AI provider refused the key, or a price is missing. No AI work is possible until this is put right.');
        }
        $this->after($run);
    }

    private function after(AiRun $run): void
    {
        $run->step === 'translate' ? $this->translations->finished($run) : $this->pipeline->advance($run->daily_log_id);
    }

    private function ask(AiRun $run): Answer
    {
        $step = (new Step($run->step, $run->provider, $run->model, $this->engine->step($run->step)->thinking))->with($run->idempotency_key);
        $log = DailyLog::query()->with('project')->findOrFail($run->daily_log_id);
        $hints = $log->project->glossary_terms ?? [];
        [$answer, $schema] = match ($run->step) {
            'transcribe' => [$this->transcribe($step, $run, $hints), Schemas::transcribe()],
            'photos' => [$this->engine->photos($step)->read($step, $this->jpegs($run), $hints), Schemas::photos()],
            'extract' => [$this->engine->extractor($step)->extract($step, $this->material($log, $run), $run->result['wrong'] ?? null), Schemas::extract()],
            'translate' => [$this->engine->translator($step)->translate($step, $this->translations->texts($run), $run->subject, $hints), Schemas::translate()],
        };
        if (($problem = Schemas::problem($schema, $answer->data)) !== null) {
            throw new AiFailure('BAD_ANSWER', $answer, $problem);
        }

        return $answer;
    }

    /** The same words the run was planned for. */
    private function material(DailyLog $log, AiRun $run): Material
    {
        $whole = Material::of($log, $this->engine->free());

        return ($run->input['only'] ?? false) ? $whole->newSince(array_diff_key($whole->prints(), $run->input['prints'])) ?? $whole : $whole;
    }

    /** @param list<string> $hints */
    private function transcribe(Step $step, AiRun $run, array $hints): Answer
    {
        $note = VoiceNote::query()->findOrFail($run->subject);
        if ($note->path === null) {
            throw new AiFailure('NO_AUDIO');
        }

        return $this->engine->speech($step)->transcribe($step, $this->files->read($note->path), $note->mime, $note->duration_ms, $hints);
    }

    /** @return array<string, string> */
    private function jpegs(AiRun $run): array
    {
        return Photo::query()->whereIn('id', $run->input)->get()->mapWithKeys(fn (Photo $photo) => [$photo->id => $this->files->read($photo->path)])->all();
    }

    private function keep(AiRun $run, Answer $answer, int $start): void
    {
        $run->update(['status' => 'done', 'result' => $answer->data, 'error_code' => null, 'finished_at' => now(), 'latency_ms' => intdiv(hrtime(true) - $start, 1_000_000), ...$this->usage($run, $answer)]);
    }

    /** Every try costs, so the amounts add up. @return array<string, mixed> */
    private function usage(AiRun $run, Answer $answer): array
    {
        return [
            'input_tokens' => $run->input_tokens + $answer->inputTokens, 'output_tokens' => $run->output_tokens + $answer->outputTokens,
            'audio_seconds' => $run->audio_seconds + $answer->audioSeconds, 'cost_usd' => (float) $run->cost_usd + $this->engine->cost($run->model, $answer),
        ];
    }
}
