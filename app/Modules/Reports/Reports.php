<?php

namespace App\Modules\Reports;

use App\Models\DailyLog;
use App\Models\LogRevision;
use App\Models\Project;
use App\Models\Report;
use App\Modules\Billing\Access;
use App\Modules\Billing\Plans;
use App\Modules\Companies\Tenant;
use App\Modules\System\AuditLogger;
use App\Support\ApiException;
use App\Support\Files;
use App\Support\Resources;
use App\Support\Soon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Asking for a PDF. The same content gives the same file again, without building it twice. */
final class Reports
{
    /** Changes with the drawing, so a better layout makes new files and never touches old ones. */
    private const LAYOUT = 1;

    public function __construct(private Tenant $tenant, private Access $access, private ReportContent $content, private Translations $translations, private Summary $summary, private AuditLogger $audit, private Files $files, private Plans $plans, private MonthlyParts $parts) {}

    /** Works without a running plan too: a customer can always take their own work with them. */
    public function forLog(DailyLog $log, string $language, ?int $revision = null): Report
    {
        $this->tenant->authorize('read');
        $revision ??= $log->revision;
        $approved = LogRevision::query()->where(['daily_log_id' => $log->id, 'revision' => $revision])->first();
        if ($approved === null && ($revision !== $log->revision || $log->status === 'processing' || $log->status === 'draft')) {
            throw $revision !== $log->revision ? new ApiException('NOT_FOUND') : new ApiException('WRONG_STATE', ['status' => $log->status]);
        }
        $content = $approved->content ?? $this->content->ofLog($log->loadMissing(Resources::LOG));
        $shift = $log->shift === 'full_day' ? '' : "-{$log->shift}";
        $date = $content['log']['date'];

        return $this->make($log->project, $log, $content, [
            'report_type' => 'daily', 'language' => $language, 'revision' => $revision, 'from_date' => $date, 'to_date' => $date, 'draft' => $approved === null, 'approved_at' => $approved?->approved_at,
        ], "{$date}{$shift}_R{$revision}");
    }

    /** A week or a month from approved logs. Nothing here costs AI. */
    public function summary(Project $project, string $type, string $from, string $to, string $language): Report
    {
        $this->tenant->authorize('summaries.create');
        if (! $this->access->flag($this->tenant->company(), 'summary_reports')) {
            throw new ApiException('FEATURE_NOT_IN_PLAN', ['feature' => 'summary_reports']);
        }
        $content = $this->summary->of($project, CarbonImmutable::parse($from), CarbonImmutable::parse($to), $language);
        if ($content['days']['logs'] === 0) {
            throw new ApiException('NO_APPROVED_LOGS');
        }
        if ($type === 'monthly' && $this->plans->has($this->tenant->company(), 'monthly')) {
            $content += $this->parts->of($project, CarbonImmutable::parse($from), CarbonImmutable::parse($to), $language);
        }

        return $this->make($project, null, $content, ['report_type' => $type, 'language' => $language, 'revision' => 1, 'from_date' => $from, 'to_date' => $to, 'draft' => false, 'approved_at' => now(), 'has_money' => ($content['bills'] ?? []) !== []], "{$from}_to_{$to}_summary");
    }

    /** The company takes a report back. Its page for checking says so from now on. */
    public function revoke(Report $report): Report
    {
        $this->tenant->authorize('logs.approve');
        if ($report->revoked_at === null) {
            $report->update(['revoked_at' => now()]);
            $report->shareLinks()->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $this->audit->record('report.revoked', ['report' => $report->id]);
        }

        return $report;
    }

    /**
     * @param  array<string, mixed>  $content
     * @param  array<string, mixed>  $facts
     */
    private function make(Project $project, ?DailyLog $log, array $content, array $facts, string $name): Report
    {
        $content['brand'] = $this->content->brand($this->tenant->company());
        $hash = hash('sha256', json_encode([self::LAYOUT, $facts['report_type'], $facts['language'], $facts['revision'], $facts['draft'], $facts['from_date'], $facts['to_date'], $content], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $missing = $log === null ? [] : $this->translations->missing($log, $content, $facts['language']);
        $translate = $missing !== [] && $this->translations->possible();
        // Two requests at the same moment get the same row.
        $report = DB::transaction(fn (): Report => Report::query()->createOrFirst(['content_hash' => $hash], [
            'project_id' => $project->id, 'daily_log_id' => $log?->id, ...$facts, 'status' => 'waiting', 'content' => $content, 'verification_hash' => Str::random(43),
            'file_name' => $this->name($project, $name, $facts['language']), 'created_by' => $this->tenant->user()?->id,
        ]));
        if ($report->revoked_at !== null) {
            throw new ApiException('GONE');
        }
        $again = $report->status === 'failed' || (! $report->translated && $translate) || ($report->status === 'ready' && ! $this->files->disk()->exists($report->path));
        if (! $report->wasRecentlyCreated && ! $again) {
            return $report;
        }
        if ($again) {
            $report->update(['status' => 'waiting', 'problem' => null]);
        }
        $translate ? $this->translations->start($log, $missing, $facts['language']) : Soon::push(new BuildReport($report->company_id, $report->id));

        return $report->refresh();
    }

    private function name(Project $project, string $middle, string $language): string
    {
        $code = trim((string) preg_replace('/[^A-Za-z0-9-]+/', '-', $project->code), '-') ?: 'project';

        return "{$code}_{$middle}_{$language}.pdf";
    }
}
