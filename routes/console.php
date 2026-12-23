<?php

use App\Modules\Admin\Overview;
use App\Modules\Ai\Evals;
use App\Modules\Ai\Pipeline;
use App\Modules\Ai\Runner;
use App\Modules\Capture\Uploads;
use App\Modules\Companies\Exports;
use App\Modules\Companies\Removal;
use App\Modules\Site\Entitlements;
use App\Modules\System\Alarm;
use App\Modules\System\Backup;
use App\Modules\System\Cleaning;
use App\Modules\System\Remind;
use App\Modules\System\Smoke;
use App\Modules\Weather\Weather;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

/*
 * Everything runs inside the scheduler's own process: the host has no permanent worker and refuses shell commands.
 * Times are Bangladesh time. The queue comes last, so the timed work starts on time.
 */
$dhaka = 'Asia/Dhaka';

Schedule::call(fn () => Cache::forever('scheduler:last', now()->toIso8601ZuluString()))->name('heartbeat')->everyMinute();
Schedule::call(fn (Pipeline $pipeline, Runner $runner) => $pipeline->rescueStuck($runner))->name('rescue')->everyFiveMinutes()->withoutOverlapping(5);
Schedule::call(fn (Entitlements $entitlements) => $entitlements->refreshAll())->name('access')->hourlyAt(7)->withoutOverlapping(5);
Schedule::call(fn (Backup $backup) => $backup->run())->name('backup')->timezone($dhaka)->dailyAt('02:30')->when(fn () => filled(config('sitelog.backup.key')));
Schedule::call(function (Cleaning $cleaning, Uploads $uploads, Exports $exports, Removal $removal): void {
    $uploads->prune();
    $exports->prune();
    $removal->audio();
    $removal->companies();
    $removal->accounts();
    $cleaning->run();
})->name('clean')->timezone($dhaka)->dailyAt('03:10');
Schedule::call(function (Overview $overview, Alarm $alarm): void {
    $health = $overview->health();
    if (($health['oldest_job_seconds'] ?? 0) > 900) {
        $alarm->raise('queue', 'Work has been waiting for more than 15 minutes.');
    }
    if ($health['stuck_logs'] > 0) {
        $alarm->raise('stuck', "{$health['stuck_logs']} logs have been processing for more than an hour.");
    }
})->name('watch')->everyThirtyMinutes();
Schedule::call(fn () => Remind::everyone('morning'))->name('morning')->timezone($dhaka)->dailyAt('07:30');
Schedule::call(fn () => Remind::everyone('evening'))->name('evening')->timezone($dhaka)->everyFifteenMinutes()->between('12:00', '23:50');
// The week here ends on Friday.
Schedule::call(fn () => Remind::everyone('weekly'))->name('weekly')->timezone($dhaka)->weeklyOn(6, '08:00');
Schedule::call(fn () => Remind::everyone('monthly'))->name('monthly')->timezone($dhaka)->monthlyOn(1, '08:10');
Schedule::call(fn (Weather $weather) => $weather->fetchAll())->name('weather')->timezone($dhaka)->cron('20 0,4,7,10,13,16,19 * * *')->withoutOverlapping(5);
Schedule::call(fn () => Artisan::call('queue:work', ['--stop-when-empty' => true, '--max-time' => 50, '--tries' => 1]))->name('queue')->everyMinute()->withoutOverlapping(3);

Artisan::command('sitelog:status', function (Overview $overview): int {
    $health = $overview->health();
    $this->table(['', ''], [
        ['Site', config('app.url').'/'.config('sitelog.base_path').' ('.app()->environment().', debug '.(config('app.debug') ? 'ON' : 'off').')'],
        ['PHP, database', PHP_VERSION.', '.DB::connection()->getServerVersion()],
        ['Scheduler last ran', $health['scheduler_at'] ?? 'NEVER: the cron line is missing'],
        ['Oldest waiting job', $health['oldest_job_seconds'] === null ? 'none' : $health['oldest_job_seconds'].' s'],
        ['Jobs waiting, failed', "{$health['waiting_jobs']}, {$health['failed_jobs']}"],
        ['Logs processing for over an hour', $health['stuck_logs']],
        ['AI', $health['ai_state'] === 'on' ? 'on' : "OFF ({$health['ai_state']})"],
        ['AI cost today', "\${$health['spent_today_usd']} of \${$health['budget_today_usd']}"],
        ['Storage used by customers', round(DB::table('usage_counters')->where('feature', 'storage_bytes')->sum('used') / 1024 ** 2, 1).' MB'],
        ['Last answer of geckox.net', $health['hub_at'] ?? 'none yet'],
        ['Newest backup', $health['newest_backup'] ?? 'none yet'],
        ['Missing in .env', implode(', ', $health['missing']) ?: 'nothing'],
    ]);

    return 0;
})->purpose('One look at how the live app is doing');

Artisan::command('sitelog:smoke {--live : Also asks the real AI provider one small question}', fn (Smoke $smoke): int => $smoke->run($this, (bool) $this->option('live')))
    ->purpose('Checks the parts a customer needs, before the product is switched on');

Artisan::command('sitelog:evals {--live : Ask the real provider. Costs a little money} {--only=}', fn (Evals $evals): int => $evals->run($this, (bool) $this->option('live'), $this->option('only')))
    ->purpose('Runs the example transcripts and compares the drafts with what a person expects');

Artisan::command('backup:run', function (Backup $backup): int {
    $file = $backup->run();
    $file === null ? $this->error('No backup was made. The log says why.') : $this->info($file);

    return $file === null ? 1 : 0;
})->purpose('Make an encrypted backup now');

Artisan::command('backup:restore {file} {--force}', function (Backup $backup, string $file): int {
    if (! $this->option('force') && ! $this->confirm('This replaces every row in the current database. Continue?')) {
        return 1;
    }
    $this->info($backup->restore($file).' rows restored.');

    return 0;
})->purpose('Restore an encrypted backup');
