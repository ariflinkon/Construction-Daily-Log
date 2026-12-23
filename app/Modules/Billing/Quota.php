<?php

namespace App\Modules\Billing;

use App\Models\Company;
use App\Models\UsageCounter;
use App\Modules\Ai\Allowance;
use App\Support\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Counts what a company uses. A unit is taken with one UPDATE that also checks the limit,
 * so requests at the same moment can never go over it together.
 */
final class Quota
{
    public const AI_LOGS = 'ai_logs';

    public const VOICE = 'voice_seconds';

    public const STORAGE = 'storage_bytes';

    public function __construct(private Access $access, private Allowance $allowance) {}

    /** A trial has one allowance for its whole length. Everyone else starts again on the 1st, Dhaka time. */
    public function period(Company $company, string $feature): string
    {
        $licence = $this->access->licence($company);

        return match (true) {
            $feature === self::STORAGE => 'all',
            (bool) ($licence['trial'] ?? false) => 'trial:'.$licence['license'],
            default => now('Asia/Dhaka')->format('Y-m'),
        };
    }

    /** Null means no limit. Extra units from an administrator are included. */
    public function limit(Company $company, string $feature): ?int
    {
        $trial = (bool) ($this->access->licence($company)['trial'] ?? false);
        [$key, $size] = match ($feature) {
            self::AI_LOGS => [$trial ? 'trial_ai_logs' : 'ai_logs_month', 1],
            self::VOICE => [$trial ? 'trial_voice_minutes' : 'voice_minutes_month', 60],
            self::STORAGE => ['storage_gb', 1024 ** 3],
        };
        $limit = $this->access->limit($company, $key);

        return $limit === null ? null : $limit * $size + (int) $this->counter($company, $feature, $this->period($company, $feature))?->extra;
    }

    public function used(Company $company, string $feature): int
    {
        return (int) $this->counter($company, $feature, $this->period($company, $feature))?->used;
    }

    /** Takes units, or refuses. Returns the period they were taken from, which giving back needs. */
    public function take(Company $company, string $feature, int $amount, string $reason, ?string $subject = null): string
    {
        $period = $this->period($company, $feature);
        $key = ['company_id' => $company->id, 'feature' => $feature, 'period' => $period];
        DB::table('usage_counters')->insertOrIgnore($key + ['created_at' => now(), 'updated_at' => now()]);
        $limit = $this->limit($company, $feature);
        $taken = DB::table('usage_counters')->where($key)
            // The extra units are read inside the UPDATE too, in case they change at this moment.
            ->when($limit !== null, fn ($query) => $query->whereRaw('used + ? <= ? + extra', [$amount, $limit - (int) $this->counter($company, $feature, $period)?->extra]))
            ->update(['used' => DB::raw('used + '.$amount), 'updated_at' => now()]);
        if ($taken !== 1) {
            throw new ApiException(match ($feature) {
                self::AI_LOGS => 'AI_QUOTA_REACHED', self::VOICE => 'VOICE_QUOTA_REACHED', self::STORAGE => 'STORAGE_FULL',
            }, ['used' => $this->used($company, $feature), 'limit' => $limit]);
        }
        $this->note($key, $amount, $reason, $subject);

        return $period;
    }

    public function giveBack(Company $company, string $feature, int $amount, string $period, string $reason, ?string $subject = null): void
    {
        $key = ['company_id' => $company->id, 'feature' => $feature, 'period' => $period];
        DB::table('usage_counters')->where($key)->update(['used' => DB::raw("CASE WHEN used > $amount THEN used - $amount ELSE 0 END"), 'updated_at' => now()]);
        $this->note($key, -$amount, $reason, $subject);
    }

    /** What the plan page and the apps show. @return array<string, mixed> */
    public function summary(Company $company): array
    {
        $licence = $this->access->licence($company);
        $time = fn (string $key): ?string => isset($licence[$key]) ? CarbonImmutable::createFromTimestamp($licence[$key])->toIso8601ZuluString() : null;
        $ai = [$this->used($company, self::AI_LOGS), $this->limit($company, self::AI_LOGS)];
        $voice = [(int) ceil($this->used($company, self::VOICE) / 60), ($limit = $this->limit($company, self::VOICE)) === null ? null : intdiv($limit, 60)];
        $members = DB::table('company_user')->where('company_id', $company->id)->count();
        $devices = fn (array $platforms): int => DB::table('app_devices')->where('company_id', $company->id)->whereNull('signed_out_at')->whereIn('platform', $platforms)->count();

        return [
            'state' => $this->access->state($company),
            'plan' => $licence['plan'] ?? null, 'plan_name' => $licence['plan_name'] ?? null, 'trial' => (bool) ($licence['trial'] ?? false),
            'ends_at' => $time('ends_at'), 'grace_until' => $time('grace_until'),
            'platforms' => $this->access->list($company, 'platforms'),
            'summary_reports' => $this->access->flag($company, 'summary_reports'),
            'hide_geckox_mark' => $this->access->flag($company, 'hide_geckox_mark'),
            // "full", "text" (a draft from the typed note only) or "none". Free: Google may use and read the note.
            'ai' => $this->allowance->level($company), 'ai_free' => $this->allowance->free(),
            'usage' => [
                'ai_logs' => $this->line(...$ai),
                'voice_minutes' => $this->line(...$voice),
                'storage_mb' => $this->line((int) ceil($this->used($company, self::STORAGE) / 1024 ** 2), ($gb = $this->access->limit($company, 'storage_gb')) === null ? null : $gb * 1024),
                'users' => $this->line($members, $this->access->limit($company, 'max_users')),
                'projects' => $this->line(DB::table('projects')->where(['company_id' => $company->id, 'status' => 'active'])->count(), $this->access->limit($company, 'max_projects')),
                'mobile_devices' => $this->line($devices(['android', 'ios']), $this->access->limit($company, 'max_mobile_devices')),
                'desktop_devices' => $this->line($devices(['windows', 'macos']), $this->access->limit($company, 'max_desktop_devices')),
            ],
            'photos_per_log' => $this->access->limit($company, 'max_photos_per_log'),
            'resets_at' => ($licence['trial'] ?? false) ? null : now('Asia/Dhaka')->startOfMonth()->addMonth()->utc()->toIso8601ZuluString(),
            'parts' => app(Plans::class)->all($company),
        ];
    }

    /** @return array{used: int, limit: int|null, warn: bool, full: bool} */
    private function line(int $used, ?int $limit): array
    {
        return ['used' => $used, 'limit' => $limit, 'warn' => $limit !== null && $limit > 0 && $used >= $limit * 0.8, 'full' => $limit !== null && $used >= $limit];
    }

    private function counter(Company $company, string $feature, string $period): ?UsageCounter
    {
        return UsageCounter::query()->withoutGlobalScope('company')->where(['company_id' => $company->id, 'feature' => $feature, 'period' => $period])->first();
    }

    /** @param array<string, string> $key */
    private function note(array $key, int $amount, string $reason, ?string $subject): void
    {
        DB::table('usage_events')->insert($key + ['amount' => $amount, 'reason' => $reason, 'subject_id' => $subject, 'created_at' => now()]);
    }
}
