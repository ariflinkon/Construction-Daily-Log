<?php

namespace App\Modules\Logs;

use App\Models\DailyLog;
use App\Models\LogRevision;
use App\Modules\Companies\Tenant;
use App\Modules\Records\Effects;
use App\Modules\Records\Webhooks;
use App\Modules\Reports\Mails;
use App\Modules\Reports\ReportContent;
use App\Modules\System\AuditLogger;
use App\Modules\System\Notifier;
use App\Support\ApiException;
use App\Support\Resources;
use Closure;
use Illuminate\Support\Facades\DB;

/** draft → processing → review → (pending_approval) → approved, and back. */
final class Approval
{
    public function __construct(private Tenant $tenant, private AuditLogger $audit, private Notifier $notifier, private Effects $effects, private Webhooks $webhooks, private Mails $mails) {}

    public function submit(DailyLog $log, int $version): DailyLog
    {
        $this->tenant->authorize('logs.write');

        return $this->move($log, $version, ['review'], function (DailyLog $log): void {
            $log->fill(['status' => 'pending_approval', 'submitted_by' => $this->tenant->user()?->id, 'submitted_at' => now(), 'return_note' => null]);
            $this->notifier->approvers($log, 'log_submitted');
        }, 'log.submitted');
    }

    /** A person takes responsibility for the words. From here an official PDF exists. */
    public function approve(DailyLog $log, int $version): DailyLog
    {
        $this->tenant->authorize('logs.approve');

        return $this->move($log, $version, ['review', 'pending_approval'], function (DailyLog $log): void {
            $log->items()->where('needs_check', true)->update(['needs_check' => false]);
            $log->photos()->where('needs_check', true)->update(['needs_check' => false]);
            $log->fill(['status' => 'approved', 'approved_by' => $this->tenant->user()?->id, 'approved_at' => now(), 'return_note' => null]);
            $log->save();
            LogRevision::query()->updateOrCreate(['daily_log_id' => $log->id, 'revision' => $log->revision], [
                'content' => $content = app(ReportContent::class)->ofLog($log->fresh(Resources::LOG)), 'approved_by' => $log->approved_by, 'approved_at' => $log->approved_at,
            ]);
            $this->notifier->writers($log, 'log_approved');
            $this->effects->ofLog($log, $content);
            $this->webhooks->tell('log.approved', null, ['id' => $log->id, 'project_id' => $log->project_id, 'date' => $log->log_date->toDateString(), 'revision' => $log->revision]);
            $this->mails->daily($log);
        }, 'log.approved');
    }

    public function sendBack(DailyLog $log, int $version, string $note): DailyLog
    {
        $this->tenant->authorize('logs.approve');

        return $this->move($log, $version, ['pending_approval'], function (DailyLog $log) use ($note): void {
            $log->fill(['status' => 'review', 'return_note' => $note]);
            $this->notifier->writers($log, 'log_returned');
        }, 'log.returned');
    }

    /** Changing an approved log starts the next revision. PDFs of the earlier one stay as they are. */
    public function reopen(DailyLog $log, int $version): DailyLog
    {
        $this->tenant->authorize('logs.approve');

        return $this->move($log, $version, ['approved'], function (DailyLog $log): void {
            $log->fill(['status' => 'review', 'revision' => $log->revision + 1, 'approved_by' => null, 'approved_at' => null, 'submitted_by' => null, 'submitted_at' => null]);
        }, 'log.reopened');
    }

    /**
     * @param  list<string>  $from
     * @param  Closure(DailyLog): void  $work
     */
    private function move(DailyLog $log, int $version, array $from, Closure $work, string $action): DailyLog
    {
        $log = DB::transaction(function () use ($log, $version, $from, $work): DailyLog {
            $log = DailyLog::query()->lockForUpdate()->findOrFail($log->id);
            if (! in_array($log->status, $from, true)) {
                throw new ApiException('WRONG_STATE', ['status' => $log->status]);
            }
            if ($log->lock_version !== $version) {
                throw new ApiException('CONFLICT', ['current' => Resources::log($log->load(Resources::LOG))]);
            }
            if ($log->log_type === 'normal' && $from !== ['approved'] && $log->items()->doesntExist() && $log->photos()->doesntExist() && blank($log->summary_bn) && blank($log->summary_en)) {
                throw new ApiException('EMPTY_LOG');
            }
            $log->lock_version++;
            $work($log);
            $log->save();

            return $log;
        });
        $this->audit->record($action, ['log' => $log->id, 'revision' => $log->revision]);

        return $log->fresh(Resources::LOG);
    }
}
