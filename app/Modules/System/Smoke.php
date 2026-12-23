<?php

namespace App\Modules\System;

use App\Modules\Admin\Overview;
use App\Modules\Ai\Allowance;
use App\Modules\Ai\Engine;
use App\Modules\Reports\Pdf;
use App\Modules\Site\MainSite;
use App\Support\Files;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** What must work before a customer comes in. Writes one small file and removes it, and makes one backup, which stays. */
final class Smoke
{
    public function __construct(private MainSite $site, private Files $files, private Engine $engine, private Allowance $allowance, private Settings $settings, private Pdf $pdf, private Backup $backup) {}

    public function run(Command $console, bool $live): int
    {
        $bad = 0;
        foreach ($this->checks($live) as $name => $check) {
            try {
                $console->line("ok    $name  ".$check());
            } catch (Throwable $error) {
                $bad++;
                $console->error("WRONG $name  ".$error->getMessage());
            }
        }
        $console->line($bad === 0 ? 'All as expected.' : "$bad checks failed.");

        return $bad === 0 ? 0 : 1;
    }

    /** @return array<string, Closure(): string> */
    private function checks(bool $live): array
    {
        $must = fn (bool $true, string $or) => $true ? null : throw new RuntimeException($or);

        return [
            'settings' => function () use ($must): string {
                $must(($missing = Overview::missing()) === [], 'Missing in .env: '.implode(', ', $missing));
                $must(! app()->isProduction() || ! config('app.debug'), 'APP_DEBUG is on.');

                return 'complete';
            },
            'database' => function () use ($must): string {
                $must(DB::table('migrations')->count() >= count(glob(database_path('migrations/*.php'))), 'A migration has not run.');

                return DB::connection()->getServerVersion();
            },
            'private files' => function () use ($must): string {
                $this->files->disk()->put($path = 'smoke/'.Str::random(12), 'x');
                $same = $this->files->disk()->get($path) === 'x';
                $this->files->disk()->delete($path);
                $must($same, 'A file did not come back as it was written.');

                return config('sitelog.disk');
            },
            'uploads' => function () use ($must): string {
                $bytes = fn (string $size): int => (int) $size * (['K' => 1024, 'M' => 1024 ** 2, 'G' => 1024 ** 3][strtoupper(substr($size, -1))] ?? 1);
                $must($bytes((string) ini_get('post_max_size')) >= config('sitelog.upload.part_bytes') * 1.2, 'post_max_size is too small.');
                $must(extension_loaded('gd'), 'The gd extension is missing.');

                return 'post_max_size '.ini_get('post_max_size');
            },
            'pdf' => function () use ($must): string {
                $file = $this->pdf->test();
                $must(str_starts_with($file, '%PDF'), 'No PDF came out.');

                return intdiv(strlen($file), 1024).' KB with Bangla letters';
            },
            'backup' => fn (): string => $this->backup->run() ?? throw new RuntimeException('No backup was made. The log says why.'),
            'scheduler' => function () use ($must): string {
                $last = Cache::get('scheduler:last');
                $must($last !== null && now()->parse($last)->gt(now()->subMinutes(5)), 'The cron line has not run in the last 5 minutes.');

                return $last;
            },
            'geckox.net' => function (): string {
                // User 0 never exists. A signed answer shows that the secret is the same on both sides.
                return ($this->site->access(0)['exists'] ?? false) ? 'answers' : 'answers, the secret fits';
            },
            'ai' => function () use ($must, $live): string {
                $state = $this->allowance->state();
                if ($this->settings->get('ai_plans') === [] && $state !== 'text') {
                    return "off, and no package uses it ($state)";
                }
                $must($this->settings->get('ai_plans') === [] || $state === 'on', 'The voice and photo AI cannot work: '.($this->engine->obstacle() ?? '').'.');
                if (! $live) {
                    return ($state === 'on' ? 'ready' : 'ready for typed notes only').', not asked (use --live)';
                }
                // The only step a free key may do.
                $step = $this->engine->step($state === 'on' ? 'translate' : 'extract');
                $answer = $this->engine->translator($step)->translate($step, ['a' => 'আজকে ছাদ ঢালাই হয়েছে।'], 'en', []);

                return 'answered: '.($answer->data['texts'][0]['text'] ?? '?').', $'.$this->engine->cost($step->model, $answer);
            },
            // The apps record AAC with ADTS headers. The provider documents it, and this asks with a real file.
            'sound of the apps' => function () use ($live): string {
                if (! $live) {
                    return 'not asked (use --live)';
                }
                $step = $this->engine->step('transcribe');
                $answer = $this->engine->speech($step)->transcribe($step, file_get_contents(resource_path('smoke/phone.aac')), 'audio/aac', 5000, []);

                return 'AAC was accepted, $'.$this->engine->cost($step->model, $answer);
            },
        ];
    }
}
