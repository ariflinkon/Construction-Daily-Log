<?php

namespace App\Modules\Admin;

use App\Models\Company;
use App\Models\Export;
use App\Modules\Ai\Allowance;
use App\Modules\Billing\Access;
use App\Modules\System\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** The numbers of the whole tool, for the administrator's page and for the status command. No words from any log. */
final class Overview
{
    private const DAYS = 14;

    public function __construct(private Access $access, private Settings $settings, private Allowance $allowance) {}

    /** @return array<string, mixed> */
    public function numbers(): array
    {
        $states = array_fill_keys(Access::STATES, 0);
        foreach (Company::query()->with('owner')->lazy(200) as $company) {
            $states[$this->access->state($company)]++;
        }
        $from = now('Asia/Dhaka')->startOfDay()->subDays(self::DAYS - 1);
        $since = $from->utc();
        $runs = DB::table('ai_runs')->where('created_at', '>=', $since)->selectRaw("count(*) as total, sum(case when status = 'failed' then 1 else 0 end) as failed, sum(cost_usd) as cost, sum(audio_seconds) as sound")->first();

        return [
            'states' => $states,
            'days' => $this->days($from),
            'ai' => ['runs' => (int) $runs->total, 'failed' => (int) $runs->failed, 'cost_usd' => round((float) $runs->cost, 4), 'voice_minutes' => (int) round($runs->sound / 60), 'days' => self::DAYS],
            'storage_bytes' => (int) DB::table('usage_counters')->where('feature', 'storage_bytes')->sum('used'),
        ] + $this->health();
    }

    /** @return array<string, mixed> */
    public function health(): array
    {
        $oldest = DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<=', now()->timestamp)->min('available_at');
        $spent = (float) DB::table('ai_runs')->where('updated_at', '>=', now('Asia/Dhaka')->startOfDay()->utc())->sum('cost_usd');

        return [
            'oldest_job_seconds' => $oldest === null ? null : max(0, now()->timestamp - (int) $oldest),
            'waiting_jobs' => DB::table('jobs')->count(), 'failed_jobs' => DB::table('failed_jobs')->count(),
            'stuck_logs' => DB::table('daily_logs')->where('status', 'processing')->where('processing_since', '<', now()->subHour())->count(),
            'waiting_exports' => Export::query()->withoutGlobalScope('company')->whereIn('status', ['waiting', 'building'])->count(),
            'spent_today_usd' => round($spent, 4), 'budget_today_usd' => (float) $this->settings->get('ai_budget_day_usd'),
            'ai_state' => $this->allowance->state(),
            'scheduler_at' => Cache::get('scheduler:last'), 'hub_at' => Cache::get('main-site:last-answer'),
            'newest_backup' => ($file = collect(Storage::disk(config('sitelog.backup.disk'))->files('backups'))->sort()->last()) === null ? null : basename($file),
            'alarms' => Cache::get('alarms', []),
            'missing' => self::missing(),
        ];
    }

    /** Settings of the .env file that are still empty. Only their names, never a value. @return list<string> */
    public static function missing(): array
    {
        $settings = app(Settings::class);
        // Without a package that uses it, the AI is a choice and not something that is missing.
        $ai = $settings->get('ai_on') && $settings->get('ai_plans') !== [];

        return array_keys(array_filter([
            'GECKOX_TOOL_SECRET' => blank(config('sitelog.site.secret')), 'GEMINI_API_KEY' => $ai && blank(config('sitelog.ai.gemini_key')), 'GEMINI_PAID_TIER' => $ai && ! config('sitelog.ai.gemini_paid'),
            'BACKUP_KEY' => blank(config('sitelog.backup.key')), 'MAIL_MAILER' => in_array(config('mail.default'), ['log', 'array'], true),
        ]));
    }

    /** Logs, official PDFs and spending per day, Dhaka time. @return list<array{date: string, logs: int, reports: int, cost_usd: float}> */
    private function days(CarbonImmutable $from): array
    {
        $rows = [];
        for ($n = 0; $n < self::DAYS; $n++) {
            [$start, $end] = [$from->addDays($n)->utc(), $from->addDays($n + 1)->utc()];
            $in = fn (string $table) => DB::table($table)->where('created_at', '>=', $start)->where('created_at', '<', $end);
            $rows[] = ['date' => $from->addDays($n)->toDateString(), 'logs' => $in('daily_logs')->count(), 'reports' => $in('reports')->where('draft', false)->where('status', 'ready')->count(), 'cost_usd' => round((float) $in('ai_runs')->sum('cost_usd'), 4)];
        }

        return $rows;
    }
}
