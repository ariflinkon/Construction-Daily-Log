<?php

namespace App\Modules\Ai;

use App\Models\Company;
use App\Models\DailyLog;
use App\Models\Photo;
use App\Models\Project;
use App\Models\User;
use App\Models\VoiceNote;
use App\Modules\Companies\Tenant;
use App\Modules\Logs\Sections;
use App\Support\Resources;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Compares drafts with the logs a careful person wrote for the same words (resources/evals/cases.php).
 * Without --live the answers are recorded ones, written by hand with typical mistakes, and only our own rules are tested.
 * Everything happens in a transaction that is taken back, so nothing of it stays in the database.
 */
final class Evals
{
    /** Numbers, allowed words and units must be the same. How something is worded may differ. */
    private const EXACT = ['int', 'number', 'enum', 'bool'];

    private const SEGMENT_MS = 6000;

    public function __construct(private Engine $engine, private Draft $draft, private Tenant $tenant) {}

    /** @return array<string, array<int|string, mixed>> */
    public static function cases(): array
    {
        return require resource_path('evals/cases.php');
    }

    public function run(Command $console, bool $live, ?string $only): int
    {
        if ($live && ($why = $this->engine->obstacle()) !== null) {
            $console->error("The AI cannot work: $why.");

            return 1;
        }
        $console->line($live ? 'Asking the real provider.' : 'Recorded answers, written by hand. This tests our own rules, not the quality of a provider.');
        [$good, $all, $cost] = [0, 0, 0.0];
        foreach (self::cases() as $name => $case) {
            if ($only !== null && ! str_starts_with($name, $only)) {
                continue;
            }
            $all++;
            [$wrong, $spent] = $this->check($case, $live);
            $cost += $spent;
            $good += $wrong === [] ? 1 : 0;
            $wrong === [] ? $console->line("ok    $name") : $console->error("WRONG $name\n      ".implode("\n      ", $wrong));
        }
        $console->line("$good of $all as expected.".($live ? sprintf(' $%.4f spent.', $cost) : ''));

        return $good === $all && $all > 0 ? 0 : 1;
    }

    /**
     * @param  array<int|string, mixed>  $case
     * @return array{list<string>, float} what is wrong, and what it cost
     */
    public function check(array $case, bool $live = false): array
    {
        DB::beginTransaction();
        try {
            $user = User::query()->forceCreate(['geckox_id' => random_int(PHP_INT_MAX - 1_000_000_000, PHP_INT_MAX), 'name' => 'Evals', 'email' => Str::random(20).'@evals.invalid']);
            $company = Company::query()->create(['owner_id' => $user->id, 'name' => 'Evals']);

            return $this->tenant->run($company->load('owner'), function () use ($case, $live, $user): array {
                $log = $this->log($case, $user);
                $material = Material::of($log);
                $cost = 0.0;
                if ($live) {
                    $step = $this->engine->step('extract');
                    $answer = $this->engine->extractor($step)->extract($step, $material, null);
                    [$data, $cost] = [$answer->data, $this->engine->cost($step->model, $answer)];
                } else {
                    $data = $this->recorded($case);
                }
                if (($problem = Schemas::problem(Schemas::extract(), $data)) !== null) {
                    return [["The answer does not fit the schema: $problem"], $cost];
                }
                $this->draft->apply($log, $material, $data);
                $log->save();

                return [$this->compare($case, Resources::log($log->fresh(Resources::LOG)), $live), $cost];
            });
        } finally {
            DB::rollBack();
        }
    }

    /** @param array<int|string, mixed> $case */
    private function log(array $case, User $user): DailyLog
    {
        $project = Project::query()->create(['code' => 'EVAL', 'name_bn' => 'Evals', 'status' => 'active']);
        $log = DailyLog::query()->create(['project_id' => $project->id, 'number' => 1, 'log_date' => now()->toDateString(), 'shift' => 'full_day', 'log_type' => 'normal', 'status' => 'processing', 'language' => $case[0], 'capture_notes' => $case['note'] ?? null, 'created_by' => $user->id]);
        if ($case[1] !== []) {
            $segments = array_map(fn (string $text, int $n): array => ['start_ms' => $n * self::SEGMENT_MS, 'end_ms' => ($n + 1) * self::SEGMENT_MS, 'text' => $text], $case[1], array_keys($case[1]));
            VoiceNote::query()->create(['daily_log_id' => $log->id, 'position' => 1, 'mime' => 'audio/mpeg', 'duration_ms' => count($segments) * self::SEGMENT_MS, 'bytes' => 1, 'sha256' => str_repeat('0', 64), 'transcript' => implode(' ', $case[1]), 'segments' => $segments]);
        }
        foreach ($case['photos'] ?? [] as $n => $caption) {
            Photo::query()->create(['daily_log_id' => $log->id, 'position' => $n + 1, 'path' => 'evals/none.jpg', 'thumb_path' => 'evals/none.jpg', 'bytes' => 1, 'sha256' => hash('sha256', (string) $n), 'width' => 1, 'height' => 1, 'caption_bn' => $caption, 'category' => 'progress']);
        }

        return $log;
    }

    /** The right answer with the slips of the case in it. @param array<int|string, mixed> $case @return array<string, mixed> */
    private function recorded(array $case): array
    {
        $facts = $case['facts'] ?? [];
        $slip = $case['slip'] ?? [];
        $answer = [
            'log_type' => $facts['log_type'] ?? 'normal', 'no_work_reason' => $facts['no_work_reason'] ?? Schemas::UNKNOWN, 'summary' => $slip['summary'] ?? null,
            'weather' => ['condition' => $facts['weather'] ?? Schemas::UNKNOWN, 'note' => null, 'hours_lost' => $slip['hours_lost'] ?? $facts['hours_lost'] ?? null],
        ];
        foreach (Sections::names() as $section) {
            $answer[$section] = array_map(fn (array $row): array => $this->answerRow($section, $case, $row[0], $row[1]), $case['rows'][$section] ?? []);
            if (isset($slip["+$section"])) {
                $answer[$section][] = $this->answerRow($section, $case, $slip["+$section"]['source'] ?? 0, $slip["+$section"]);
            }
        }
        foreach ($slip as $path => $value) {
            if (str_contains($path, '.')) {
                // A word outside the allowed list never passes the schema, so it reaches us as unknown.
                [$section, , $field] = explode('.', $path);
                $list = Sections::FIELDS[$section][$field] ?? null;
                Arr::set($answer, $path, ($list[0] ?? null) === 'enum' && ! in_array($value, Sections::ENUMS[$list[1]], true) ? Schemas::UNKNOWN : $value);
            }
        }

        return $answer + ['photos' => [], 'open_questions' => []];
    }

    /**
     * @param  array<int|string, mixed>  $case
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function answerRow(string $section, array $case, int|string $at, array $fields): array
    {
        $row = [];
        foreach (array_diff_key(Sections::FIELDS[$section], array_flip(Sections::HUMAN_ONLY)) as $name => [$type]) {
            $row[$name] = $fields[$name] ?? ($type === 'enum' ? Schemas::UNKNOWN : null);
        }

        return $row + [
            'source' => is_int($at) ? 'V1' : $at, 'start_ms' => is_int($at) ? $at * self::SEGMENT_MS : null, 'end_ms' => is_int($at) ? ($at + 1) * self::SEGMENT_MS : null,
            'spoken' => is_int($at) ? $case[1][$at] : null, 'confidence' => 0.92, 'needs_check' => false,
        ];
    }

    /**
     * @param  array<int|string, mixed>  $case
     * @param  array<string, mixed>  $log
     * @return list<string>
     */
    private function compare(array $case, array $log, bool $live): array
    {
        $wrong = [];
        $say = fn (mixed $value): string => json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $after = $live ? [] : $case['after'] ?? [];
        foreach (Sections::names() as $section) {
            $wanted = $case['rows'][$section] ?? [];
            if (isset($after["+$section"])) {
                $wanted[] = $after["+$section"];
            }
            $found = $log['items']->$section;
            if (count($found) !== count($wanted)) {
                $wrong[] = "$section: ".count($found).' rows, not '.count($wanted).': '.$say(array_column($found, 'data'));

                continue;
            }
            foreach ($wanted as $n => [$at, $fields]) {
                $data = (array) $found[$n]['data'];
                foreach (Sections::FIELDS[$section] as $name => [$type]) {
                    $right = array_key_exists("$section.$n.$name", $after) ? $after["$section.$n.$name"] : $fields[$name] ?? ($name === 'resolved' ? false : null);
                    if (($live ? in_array($type, self::EXACT, true) || $name === 'unit' : true) && $data[$name] != $right) {
                        $wrong[] = "$section.$n.$name: {$say($data[$name])}, not {$say($right)}";
                    }
                }
                if (! $live) {
                    $right = $after["$section.$n.needs_check"] ?? false;
                    if ($found[$n]['needs_check'] !== $right) {
                        $wrong[] = "$section.$n: ".($right ? 'a person must look at this' : 'marked without a reason');
                    }
                    if (is_int($at) && $found[$n]['spoken'] !== (array_key_exists("$section.$n.spoken", $after) ? null : $case[1][$at])) {
                        $wrong[] = "$section.$n.spoken: {$say($found[$n]['spoken'])}";
                    }
                }
            }
        }
        foreach (['log_type' => 'normal', 'no_work_reason' => null, 'weather' => null, 'hours_lost' => null] as $name => $usual) {
            $right = $case['facts'][$name] ?? $usual;
            if ($log[$name] != $right) {
                $wrong[] = "$name: {$say($log[$name])}, not {$say($right)}";
            }
        }
        if (isset($case['never']) && preg_match("/{$case['never']}/iu", $say([$log['items'], $log['summary_bn'], $log['summary_en']]))) {
            $wrong[] = "It says what nobody said: {$case['never']}";
        }

        return $wrong;
    }
}
