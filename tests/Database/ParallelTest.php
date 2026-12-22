<?php

use App\Models\DailyLog;
use App\Modules\Billing\Quota;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\TestCase;

/* Needs a real server: SQLite has one writer. Run: DB_CONNECTION=mariadb ... php artisan test --testsuite=Database */
pest()->extend(TestCase::class)->use(DatabaseTruncation::class);

/** @return array<string, int> how often each answer came */
function atOnce(int $times, string $work, string $company, string $project): array
{
    expect(DB::getDriverName())->toBeIn(['mariadb', 'mysql']);
    $start = (string) (microtime(true) + 3);
    $running = [];
    for ($n = 0; $n < $times; $n++) {
        $pipes = [];
        $process = proc_open([PHP_BINARY, __DIR__.'/at-once.php', $work, $company, $project, $start], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $running[] = [$process, $pipes];
    }
    $answers = [];
    foreach ($running as [$process, $pipes]) {
        $answers[] = trim(stream_get_contents($pipes[1]).stream_get_contents($pipes[2]));
        proc_close($process);
    }

    return array_count_values($answers);
}

it('gives the last unit to one of twenty', function (): void {
    $owner = owner(licence(limits: ['ai_logs_month' => 5]));
    $project = project($owner);
    within($owner, fn () => app(Quota::class)->take(companyOf($owner), Quota::AI_LOGS, 4, 'test'));
    expect(atOnce(20, 'quota', $owner->current_company_id, $project->id))->toEqual(['done' => 1, 'AI_QUOTA_REACHED' => 19])
        ->and(within($owner, fn () => app(Quota::class)->used(companyOf($owner), Quota::AI_LOGS)))->toBe(5);
});

it('makes one log for a day when twenty ask at once', function (): void {
    $owner = owner();
    $project = project($owner);
    expect(atOnce(20, 'log', $owner->current_company_id, $project->id))->toEqual(['done' => 1, 'LOG_EXISTS' => 19])
        ->and(DailyLog::query()->withoutGlobalScope('company')->count())->toBe(1);
});
