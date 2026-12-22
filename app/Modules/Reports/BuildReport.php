<?php

namespace App\Modules\Reports;

use App\Models\Company;
use App\Models\DailyLog;
use App\Models\Report;
use App\Modules\Companies\Tenant;
use App\Support\Files;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Draws a PDF in the queue. Running twice gives the same file. */
class BuildReport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 40;

    public function __construct(public string $companyId, public string $reportId) {}

    public function handle(Tenant $tenant, Translations $translations, Pdf $pdf, Files $files): void
    {
        $company = Company::query()->with('owner')->find($this->companyId);
        $lock = Cache::lock("build-report:{$this->reportId}", 60);
        if ($company === null || ! $lock->get()) {
            return;
        }
        try {
            $tenant->run($company, function () use ($translations, $pdf, $files): void {
                $report = Report::query()->find($this->reportId);
                if ($report === null || $report->status === 'ready') {
                    return;
                }
                $report->update(['status' => 'building']);
                try {
                    [$content, $complete] = $report->daily_log_id === null ? [$report->content, true]
                        : $translations->apply(DailyLog::query()->findOrFail($report->daily_log_id), $report->content, $report->language);
                    [$bytes, $pages] = $pdf->draw($report, $content);
                    $old = $report->path;
                    $report->update(['status' => 'ready', 'path' => $files->put('reports', 'pdf', $bytes), 'bytes' => strlen($bytes), 'pages' => $pages, 'translated' => $complete, 'problem' => null]);
                    $files->delete($old);
                } catch (Throwable $error) {
                    report($error);
                    $report->update(['status' => 'failed', 'problem' => 'build_failed']);
                }
            });
        } finally {
            $lock->release();
        }
    }
}
