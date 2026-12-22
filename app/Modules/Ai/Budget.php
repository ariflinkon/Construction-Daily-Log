<?php

namespace App\Modules\Ai;

use App\Modules\System\Settings;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** The most the AI may cost in one day, Dhaka time: for everyone together and for one company. */
final class Budget
{
    public function __construct(private Settings $settings) {}

    public function spent(?string $companyId = null, ?CarbonInterface $day = null): float
    {
        $start = ($day ?? now())->timezone('Asia/Dhaka')->startOfDay()->utc();

        $sum = fn (string $table, string $time): float => (float) DB::table($table)->whereBetween($time, [$start, $start->addDay()])->when($companyId, fn ($query) => $query->where('company_id', $companyId))->sum('cost_usd');

        return $sum('ai_runs', 'started_at') + $sum('paper_reads', 'created_at');
    }

    /** @return string|null "total" or "company" when that budget is used up */
    public function over(string $companyId): ?string
    {
        return match (true) {
            $this->allOver() => 'total',
            $this->spent($companyId) >= (float) $this->settings->get('ai_budget_company_day_usd') => 'company',
            default => null,
        };
    }

    public function allOver(): bool
    {
        return $this->spent() >= (float) $this->settings->get('ai_budget_day_usd');
    }
}
