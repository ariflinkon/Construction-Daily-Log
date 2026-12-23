<?php

namespace App\Modules\Reports;

use App\Models\DailyLog;
use App\Models\Project;
use App\Models\Report;
use App\Modules\Billing\Plans;
use App\Modules\Companies\Tenant;
use App\Modules\Records\Options;
use App\Support\ApiException;
use App\Support\Files;
use App\Support\Soon;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;

/** Sends finished reports to the addresses the company chose. Only approved work goes out. */
final class Mails
{
    public function __construct(private Tenant $tenant, private Plans $plans, private Options $options, private Files $files) {}

    /** False while the mailbox of this installation is not set up. The screens say so. */
    public static function works(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array', null], true) || app()->runningUnitTests();
    }

    public function daily(DailyLog $log): void
    {
        $this->plan('mail_daily', fn (): Report => app(Reports::class)->forLog($log->fresh(), $this->language()));
    }

    /** The week that ended yesterday, or the month before this one. */
    public function periods(string $type): void
    {
        $today = now('Asia/Dhaka');
        [$from, $to] = $type === 'weekly' ? [$today->subDays(7), $today->subDay()] : [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()];
        foreach (Project::query()->where('status', 'active')->get() as $project) {
            $this->plan("mail_$type", fn (): Report => app(Reports::class)->summary($project, $type, $from->toDateString(), $to->toDateString(), $this->language()));
        }
    }

    /** @param callable(): Report $make */
    private function plan(string $option, callable $make): void
    {
        $company = $this->tenant->company();
        if (! self::works() || ! $this->plans->has($company, 'mail') || ($people = $this->options->get($option)) === []) {
            return;
        }
        try {
            $report = $make();
        } catch (ApiException) {
            // A week without an approved log has no report.
            return;
        }
        Soon::push(new MailReport($company->id, $report->id, $people));
    }

    /** @param list<string> $people */
    public function send(Report $report, array $people): void
    {
        $company = $this->tenant->company();
        $words = new Words($report->language, $this->language());
        $values = ['company' => $company->name, 'project' => $report->project->name_bn, 'date' => $report->from_date->equalTo($report->to_date) ? $words->date($report->from_date->toDateString()) : $words->date($report->from_date->toDateString()).' - '.$words->date($report->to_date->toDateString())];
        $bytes = $this->files->read($report->path);
        foreach ($people as $person) {
            Mail::raw(__('app.report_body', $values, $report->language), fn (Message $message) => $message->to($person)->subject(__("app.report_subject_{$report->report_type}", $values, $report->language))->attachData($bytes, $report->file_name, ['mime' => 'application/pdf']));
        }
    }

    private function language(): string
    {
        return $this->tenant->company()->profile->report_language ?? 'bn';
    }
}
