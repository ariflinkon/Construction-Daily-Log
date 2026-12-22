<?php

namespace App\Modules\Companies;

use App\Models\Company;
use App\Models\Export;
use App\Support\Soon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** One ZIP of an export. */
class BuildExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 40;

    public function __construct(public string $companyId, public string $exportId) {}

    public function handle(Tenant $tenant, Exports $exports): void
    {
        $company = Company::query()->with('owner')->find($this->companyId);
        $lock = Cache::lock("export:{$this->exportId}", 60);
        if ($company === null || ! $lock->get()) {
            return;
        }
        try {
            $more = $tenant->run($company, function () use ($exports): bool {
                $export = Export::query()->find($this->exportId);
                try {
                    return $export !== null && $exports->next($export);
                } catch (Throwable $error) {
                    report($error);
                    $export->update(['status' => 'failed']);

                    return false;
                }
            });
        } finally {
            $lock->release();
        }
        if ($more) {
            Soon::push(new self($this->companyId, $this->exportId));
        }
    }
}
