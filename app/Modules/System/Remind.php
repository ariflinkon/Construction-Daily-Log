<?php

namespace App\Modules\System;

use App\Models\Company;
use App\Modules\Billing\Access;
use App\Modules\Billing\Plans;
use App\Modules\Companies\Tenant;
use App\Modules\Reports\Mails;
use App\Support\Soon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** One round of news for one company. Every company has a job of its own, so a big one does not hold up the others. */
class Remind implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 40;

    public function __construct(public string $companyId, public string $round) {}

    /** @param string $round morning, evening, weekly or monthly */
    public static function everyone(string $round): void
    {
        $day = now('Asia/Dhaka')->toDateString();
        foreach (Company::query()->with('owner')->lazy(100) as $company) {
            if (! app(Access::class)->running($company) || ! app(Plans::class)->has($company, $round === 'morning' || $round === 'evening' ? 'alerts' : 'mail')) {
                continue;
            }
            if ($round === 'evening' && ! app(Tenant::class)->run($company, fn (): bool => app(Reminders::class)->eveningIsDue())) {
                continue;
            }
            // The scheduler may come by twice. The mark lets the round run once a day.
            if (DB::table('alert_marks')->insertOrIgnore(['company_id' => $company->id, 'mark' => "round:$round:$day", 'created_at' => now()]) === 1) {
                Soon::push(new self($company->id, $round));
            }
        }
    }

    public function handle(Tenant $tenant, Reminders $reminders, Mails $mails): void
    {
        $company = Company::query()->with(['owner', 'profile'])->find($this->companyId);
        if ($company !== null) {
            $tenant->run($company, fn () => match ($this->round) {
                'morning' => $reminders->morning(), 'evening' => $reminders->evening(), default => $mails->periods($this->round)
            });
        }
    }
}
