<?php

namespace App\Modules\Ai;

use App\Models\AiRun;
use App\Models\Company;
use App\Modules\Companies\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One piece of AI work. Safe to run twice: only one of them can take the work. */
class RunStep implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 40;

    public function __construct(public string $companyId, public string $runId) {}

    public function handle(Tenant $tenant, Runner $runner): void
    {
        $company = Company::query()->with('owner')->find($this->companyId);
        if ($company !== null) {
            $tenant->run($company, function () use ($runner): void {
                $run = AiRun::query()->find($this->runId);
                if ($run !== null) {
                    $runner->run($run);
                }
            });
        }
    }
}
