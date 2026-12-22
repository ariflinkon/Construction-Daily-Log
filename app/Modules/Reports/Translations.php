<?php

namespace App\Modules\Reports;

use App\Models\AiRun;
use App\Models\DailyLog;
use App\Models\Report;
use App\Modules\Ai\Allowance;
use App\Modules\Ai\Engine;
use App\Modules\Ai\Numbers;
use App\Modules\Ai\Runner;
use App\Modules\Billing\Access;
use App\Modules\Companies\Tenant;
use App\Modules\Logs\Sections;
use App\Support\Soon;
use Illuminate\Support\Facades\DB;

/** The sentences of a log in the other language. A sentence is translated once and kept with the log. */
final class Translations
{
    private const PER_CALL = 60;

    public function __construct(private Tenant $tenant, private Engine $engine, private Allowance $allowance, private Access $access) {}

    /**
     * Sentences of the content that still have no words in the language.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, string> hash => sentence
     */
    public function missing(DailyLog $log, array $content, string $to): array
    {
        $known = $log->translations[$to] ?? [];

        return array_filter(array_diff_key($this->sentences($content, $to), $known), fn (string $text): bool => ! $this->already($text, $to));
    }

    /** Never with a free key: a report names people, and the provider could keep it. */
    public function possible(): bool
    {
        return $this->access->running($this->tenant->company()) && $this->allowance->level($this->tenant->company()) !== Allowance::NONE && $this->engine->hasKey($this->engine->step('translate')->provider);
    }

    /** @param array<string, string> $texts */
    public function start(DailyLog $log, array $texts, string $to): void
    {
        foreach (array_chunk($texts, self::PER_CALL, true) as $part) {
            Runner::start(Runner::prepare($log, $this->engine->step('translate'), $to, array_keys($part), $part));
        }
    }

    /** @return array<string, string> */
    public function texts(AiRun $run): array
    {
        return $run->input;
    }

    /** Keeps the answer, and lets the reports that waited for it be built, with or without it. */
    public function finished(AiRun $run): void
    {
        $waiting = DB::transaction(function () use ($run): array {
            $log = DailyLog::query()->lockForUpdate()->findOrFail($run->daily_log_id);
            if ($run->status === 'done') {
                $all = $log->translations ?? [];
                foreach ($run->result['texts'] ?? [] as $pair) {
                    $source = $run->input[$pair['id']] ?? null;
                    // A translation that lost or changed a number is worse than none.
                    if ($source !== null && trim($pair['text']) !== '' && Numbers::digits($source) === Numbers::digits($pair['text'])) {
                        $all[$run->subject][$pair['id']] = mb_substr(trim($pair['text']), 0, 1000);
                    }
                }
                $log->translations = $all;
                $log->save();
            }
            if ($log->aiRuns()->where(['step' => 'translate', 'subject' => $run->subject])->whereIn('status', ['waiting', 'running'])->exists()) {
                return [];
            }

            return Report::query()->where(['daily_log_id' => $log->id, 'language' => $run->subject, 'status' => 'waiting'])->get()->all();
        });
        foreach ($waiting as $report) {
            Soon::push(new BuildReport($report->company_id, $report->id));
        }
    }

    /**
     * The content with every sentence in the language, and whether all of them could be.
     *
     * @param  array<string, mixed>  $content
     * @return array{array<string, mixed>, bool}
     */
    public function apply(DailyLog $log, array $content, string $to): array
    {
        $words = $log->translations[$to] ?? [];
        $complete = true;
        $say = function (?string $text) use ($words, $to, &$complete): ?string {
            if ($text === null || $this->already($text, $to)) {
                return $text;
            }
            $complete = $complete && isset($words[self::hash($text)]);

            return $words[self::hash($text)] ?? $text;
        };
        $other = $to === 'bn' ? 'en' : 'bn';
        $content['log']['summary'] = $content['log']["summary_$to"] ?? $say($content['log']["summary_$other"]);
        $content['log']['weather_note'] = $say($content['log']['weather_note']);
        foreach (Sections::TRANSLATED as $section => $fields) {
            foreach ($content['items'][$section] as $n => $row) {
                foreach ($fields as $field) {
                    $content['items'][$section][$n][$field] = $say($row[$field]);
                }
            }
        }
        foreach ($content['photos'] as $n => $photo) {
            $content['photos'][$n]['caption'] = $photo["caption_$to"] ?? $say($photo["caption_$other"]);
        }

        return [$content, $complete];
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array<string, string>
     */
    private function sentences(array $content, string $to): array
    {
        $other = $to === 'bn' ? 'en' : 'bn';
        $texts = [$content['log']["summary_$to"] === null ? $content['log']["summary_$other"] : null, $content['log']['weather_note']];
        foreach (Sections::TRANSLATED as $section => $fields) {
            foreach ($content['items'][$section] as $row) {
                array_push($texts, ...array_map(fn (string $field) => $row[$field], $fields));
            }
        }
        foreach ($content['photos'] as $photo) {
            $texts[] = $photo["caption_$to"] === null ? $photo["caption_$other"] : null;
        }
        $texts = array_values(array_unique(array_filter($texts, 'filled')));

        return array_combine(array_map(self::hash(...), $texts), $texts);
    }

    /** Text without a letter of the other script needs no translation: "M20", "Block A" in a Bangla report. */
    private function already(string $text, string $to): bool
    {
        return $to === 'en' ? ! preg_match('/\p{Bengali}/u', $text) : preg_match('/\p{Bengali}/u', $text) === 1 || ! preg_match('/[a-z]{3}/i', $text);
    }

    private static function hash(string $text): string
    {
        return substr(hash('sha256', $text), 0, 20);
    }
}
