<?php

namespace App\Modules\Reports;

use App\Models\Acknowledgement;
use App\Models\Company;
use App\Models\LogRevision;
use App\Models\Report;
use App\Models\ShareLink;
use App\Modules\Companies\Tenant;
use App\Modules\System\AuditLogger;
use App\Modules\System\Notifier;
use App\Support\ApiException;
use Illuminate\Support\Str;

/** Showing one report to somebody without an account. */
final class Sharing
{
    /** The same visitor may send the form again by mistake. */
    private const MOST_RECEIPTS = 20;

    public function __construct(private Tenant $tenant, private AuditLogger $audit, private Notifier $notifier) {}

    /** @return array{ShareLink, string} the link and its address, which is shown only once */
    public function create(Report $report, int $days): array
    {
        $this->tenant->authorize('logs.approve');
        if ($report->draft || $report->revoked_at !== null) {
            throw new ApiException('WRONG_STATE', ['reason' => $report->draft ? 'draft' : 'revoked']);
        }
        $token = Str::random(43);
        $link = ShareLink::query()->create(['report_id' => $report->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays($days), 'created_by' => $this->tenant->user()?->id])->refresh();
        $this->audit->record('report.shared', ['report' => $report->id, 'days' => $days]);

        return [$link->load('acknowledgements'), route('share', $token)];
    }

    public function revoke(ShareLink $link): ShareLink
    {
        $this->tenant->authorize('logs.approve');
        $link->update(['revoked_at' => $link->revoked_at ?? now()]);

        return $link->load('acknowledgements');
    }

    /** Opens a link from outside, and sets its company for the rest of the request. Null when it does not work any more. */
    public function open(string $token): ?ShareLink
    {
        $link = ShareLink::query()->withoutGlobalScope('company')->where('token_hash', hash('sha256', $token))->first();
        if ($link === null || ! $link->works()) {
            return null;
        }
        $company = Company::query()->with('owner')->findOrFail($link->company_id);
        $this->tenant->set($company);
        $link->load(['report.project', 'report.log', 'acknowledgements']);

        return $link->report->revoked_at === null ? $link : null;
    }

    /** @param array{name: string, organisation?: string|null, note?: string|null} $data */
    public function acknowledge(ShareLink $link, array $data): Acknowledgement
    {
        if ($link->acknowledgements()->count() >= self::MOST_RECEIPTS) {
            throw new ApiException('RATE_LIMITED', ['retry_after' => 3600]);
        }
        $receipt = $link->acknowledgements()->create([...$data, 'report_id' => $link->report_id]);
        $this->notifier->receipt($link->report, $receipt->name);

        return $receipt;
    }

    /** What the page behind the QR code may tell anyone. Nothing from inside the report. @return array<string, mixed>|null */
    public function verify(string $hash): ?array
    {
        $report = Report::query()->withoutGlobalScope('company')->where('verification_hash', $hash)->where('draft', false)->first();
        if ($report === null) {
            return null;
        }
        $newest = $report->daily_log_id === null ? $report->revision : (int) LogRevision::query()->withoutGlobalScope('company')->where('daily_log_id', $report->daily_log_id)->max('revision');
        $brand = $report->content['brand'];

        return [
            'company' => $brand['name_bn'] ?? $brand['name_en'] ?? $brand['name'], 'company_en' => $brand['name_en'], 'project_code' => $report->content['project']['code'], 'type' => $report->report_type,
            'number' => $report->daily_log_id === null ? null : $report->content['project']['code'].'-'.str_pad((string) $report->content['log']['number'], 3, '0', STR_PAD_LEFT),
            'from' => $report->from_date->toDateString(), 'to' => $report->to_date->toDateString(), 'revision' => $report->revision, 'newest' => $newest, 'approved_at' => $report->approved_at,
            'status' => match (true) {
                $report->revoked_at !== null => 'revoked', $newest > $report->revision => 'superseded', default => 'valid'
            },
        ];
    }
}
