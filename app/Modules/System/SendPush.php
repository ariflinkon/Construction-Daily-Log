<?php

namespace App\Modules\System;

use App\Models\Company;
use App\Modules\Companies\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 35;

    /** @param list<string> $ids */
    public function __construct(public string $companyId, public array $ids) {}

    public function handle(Tenant $tenant, Push $push): void
    {
        $company = Company::query()->with('owner')->find($this->companyId);
        if ($company !== null) {
            $tenant->run($company, fn () => $push->send($this->ids));
        }
    }
}
