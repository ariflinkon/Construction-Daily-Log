<?php

namespace App\Modules\Reports;

use App\Models\Company;
use App\Models\Report;
use App\Modules\Companies\Tenant;
use App\Support\Soon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Mails a PDF as soon as it is drawn. */
class MailReport implements ShouldQueue
{
    use Queueable;

    private const LOOKS = 15;

    public int $tries = 1;

    public int $timeout = 40;

    /** @param list<string> $people */
    public function __construct(public string $companyId, public string $reportId, public array $people, public int $look = 1) {}

    public function handle(Tenant $tenant, Mails $mails): void
    {
        $company = Company::query()->with(['owner', 'profile'])->find($this->companyId);
        if ($company === null) {
            return;
        }
        $tenant->run($company, function () use ($mails): void {
            $report = Report::query()->with('project')->find($this->reportId);
            if ($report === null || $report->revoked_at !== null) {
                return;
            }
            if ($report->status === 'ready') {
                $mails->send($report, $this->people);
            } elseif ($report->status !== 'failed' && $this->look < self::LOOKS) {
                Soon::push(new self($this->companyId, $this->reportId, $this->people, $this->look + 1), 1);
            }
        });
    }
}
