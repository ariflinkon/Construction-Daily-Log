<?php

namespace App\Modules\System;

use App\Models\DailyLog;
use App\Models\Project;
use App\Models\Record;
use App\Models\User;
use App\Modules\Billing\Plans;
use App\Modules\Companies\Tenant;
use App\Modules\Figures\Ask;
use App\Modules\Figures\MoneyDesk;
use App\Modules\Figures\PeopleDesk;
use App\Modules\Figures\StoreDesk;
use App\Modules\Records\Compute;
use App\Modules\Records\Kinds;
use App\Modules\Records\Num;
use App\Modules\Records\Options;
use App\Modules\Records\Records;
use App\Modules\Reports\Mails;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Message;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** Tells people in time: papers that end, money that is due, goods that run out, a log that is missing. Each thing is said once. */
final class Reminders
{
    /** kind => [alert, open statuses, days before the date, who hears it]. "person" is the one the record names. */
    private const DATES = [
        'security' => ['security_expires', ['active'], [30, 7, 1], 'money.see'], 'document' => ['document_expires', ['open'], [30, 7, 1], 'plan.write'], 'cheque' => ['cheque_due', ['waiting'], [3, 1, 0], 'money.see'],
        'lab_test' => ['lab_due', ['open'], [1, 0], 'plan.write'], 'task' => ['task_due', ['open', 'doing'], [1, -1], 'person'], 'snag' => ['snag_due', ['open', 'doing'], [1, -1], 'person'], 'rfi' => ['rfi_due', ['open'], [1, -1], 'plan.write'],
        'service' => ['service_due', ['open'], [7, 1], 'plan.write'], 'milestone' => ['milestone_due', ['planned'], [7, 1], 'plan.write'], 'phase' => ['phase_due', ['open'], [7, 1], 'plan.write'], 'requisition' => ['requisition_due', ['submitted', 'approved'], [3, 1], 'store.write'], 'bill' => ['bill_due', ['certified'], [0, -7], 'money.see'],
    ];

    /** @var array<string, list<array{what: string, data: array<string, mixed>}>> by person, for the e-mail */
    private array $mail = [];

    /** @var Collection<int, User> */
    private Collection $people;

    public function __construct(private Tenant $tenant, private Plans $plans, private Options $options, private Notifier $notifier, private MoneyDesk $money, private StoreDesk $store) {}

    /** Once in the morning, for one company. */
    public function morning(): void
    {
        $this->begin();
        $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        foreach (self::DATES as $kind => [$what, $statuses, $days, $who]) {
            if (! $this->has($kind)) {
                continue;
            }
            foreach (Record::query()->with('project')->where('kind', $kind)->whereIn('status', $statuses)->whereNotNull('due_on')->whereDate('due_on', '<=', $today->addDays(max($days)))->whereDate('due_on', '>=', $today->subDays(14))->get() as $one) {
                if ($kind === 'phase' && (float) ($one->data['progress'] ?? 0) >= 100) {
                    continue;
                }
                $left = (int) $today->diffInDays($one->due_on->shiftTimezone('Asia/Dhaka'), false);
                // The nearest step that has come. When a morning was missed, the next one makes up for it.
                $step = min(array_filter($days, fn (int $day): bool => $left <= $day) ?: [null]);
                if ($step !== null) {
                    $this->tell("$what:{$one->id}:{$one->due_on->toDateString()}:$step", $what, ['date' => $one->due_on->format('d/m/Y')] + $this->facts($one), $who, $one);
                }
            }
        }
        $this->waiting();
        $this->machines();
        $this->moneyThings($today);
        $this->stores($today);
        $this->waste($today);
        $this->finish();
    }

    /** In the evening: active sites without a log of today. */
    public function evening(): void
    {
        $this->begin();
        $today = now('Asia/Dhaka')->toDateString();
        $have = DailyLog::query()->whereDate('log_date', $today)->whereIn('status', ['pending_approval', 'approved'])->pluck('project_id')->flip();
        foreach (Project::query()->where('status', 'active')->get() as $project) {
            // A project that never had a log is not run with this app yet.
            if ($have->has($project->id) || DailyLog::query()->where('project_id', $project->id)->whereDate('log_date', '>=', now()->subDays(14)->toDateString())->doesntExist()) {
                continue;
            }
            $members = DB::table('project_user')->where('project_id', $project->id)->pluck('user_id')->flip();
            $people = $this->people->filter(fn (User $user): bool => in_array($user->pivot->role, ['owner', 'manager'], true) || ($user->pivot->role === 'engineer' && $members->has($user->id)));
            $this->say("missing_log:{$project->id}:$today", 'missing_log', ['title' => $project->code.' · '.$project->name_bn], $people);
        }
        $this->finish();
    }

    /** Has the hour come that the company chose? */
    public function eveningIsDue(): bool
    {
        $at = $this->options->get('missing_log_at');

        return $at !== null && now('Asia/Dhaka')->format('H:i') >= $at;
    }

    private function begin(): void
    {
        $this->mail = [];
        $this->people = $this->tenant->company()->users()->get()->toBase();
    }

    private function has(string $part): bool
    {
        return $this->plans->has($this->tenant->company(), $part);
    }

    /** What lies there for more than a day without a decision. */
    private function waiting(): void
    {
        foreach (Record::query()->with('project')->where('status', 'submitted')->where('updated_at', '<', now()->subDay())->get() as $one) {
            $it = Kinds::get($one->kind);
            if ($it['steps']['decide'] !== [] && $this->has($one->kind)) {
                $this->tell("waits:{$one->id}:{$one->lock_version}", 'waits', $this->facts($one), $it['approve'], $one);
            }
        }
        foreach (DailyLog::query()->with('project')->where('status', 'pending_approval')->where('submitted_at', '<', now()->subDay())->get() as $log) {
            $this->say("waits:{$log->id}:{$log->lock_version}", 'log_waits', ['title' => $log->project->code, 'date' => $log->log_date->format('d/m/Y')], $this->people->filter(fn (User $user): bool => Tenant::allows('logs.approve', $user->pivot->role, (bool) $user->pivot->can_approve, (bool) $user->pivot->can_money)));
        }
    }

    private function machines(): void
    {
        if (! $this->has('equipment')) {
            return;
        }
        $over = $this->options->get('fuel_over');
        foreach (Record::query()->where('kind', 'equipment')->get() as $machine) {
            $every = $machine->data['service_every'] ?? null;
            if ($every !== null && $every > 0 && ($hours = PeopleDesk::sinceService($machine)) >= $every) {
                $last = Record::query()->where('kind', 'service')->where('ref_id', $machine->id)->max('on_date') ?? 'never';
                $this->tell("service_hours:{$machine->id}:".substr((string) $last, 0, 10), 'service_hours', ['hours' => $hours] + $this->facts($machine), 'plan.write', $machine);
            }
            $usual = $machine->data['fuel_per_hour'] ?? null;
            if ($usual === null || $usual <= 0 || $over === null) {
                continue;
            }
            // One filling says little, so a week is taken.
            $week = fn (string $kind, string $field): int|float => Num::sum(Record::query()->where('kind', $kind)->where('ref_id', $machine->id)->whereDate('on_date', '>=', now('Asia/Dhaka')->subDays(7)->toDateString())->get()->map(fn (Record $one): mixed => $one->data[$field] ?? 0));
            [$hours, $litres] = [$week('equipment_use', 'hours'), $week('fuel', 'litres')];
            if ($hours >= 8 && ($more = Num::round(($litres / $hours / $usual - 1) * 100, 0)) > $over) {
                $this->tell("fuel_high:{$machine->id}:".now('Asia/Dhaka')->format('o-W'), 'fuel_high', ['percent' => $more] + $this->facts($machine), 'plan.write', $machine);
            }
        }
    }

    private function moneyThings(CarbonImmutable $today): void
    {
        foreach (['invoice' => 'issued', 'sale' => 'active'] as $kind => $status) {
            foreach ($this->has($kind) ? Record::query()->with(['lines', 'project'])->where('kind', $kind)->where('status', $status)->get() : [] as $paper) {
                foreach ($this->money->instalments($paper) as $one) {
                    $left = (int) $today->diffInDays(CarbonImmutable::parse($one['due'], 'Asia/Dhaka'), false);
                    if ($one['left'] > 0 && $left <= 7 && $left >= -14) {
                        $this->tell("instalment_due:{$paper->id}:{$one['due']}:".($left < 0 ? 'late' : 'soon'), 'instalment_due', ['amount' => number_format($one['left']), 'date' => CarbonImmutable::parse($one['due'])->format('d/m/Y')] + $this->facts($paper), 'money.see', $paper);
                    }
                }
            }
        }
        foreach (Project::query()->get() as $project) {
            $ask = new Ask($project, $today, $today);
            $name = ['title' => $project->code.' · '.$project->name_bn, 'project' => $project->code];
            if ($this->has('budget') && $project->status === 'active') {
                foreach ($this->money->budget($ask)['tables'][0]['rows'] as $row) {
                    foreach ([100, 80] as $step) {
                        if (($row['percent'] ?? 0) >= $step) {
                            $budget = Record::query()->find($row['id']);
                            $this->tell("budget_near:{$row['id']}:$step", 'budget_near', ['percent' => $row['percent'], 'title' => $budget->title, 'project' => $project->code], 'money.see', $budget);
                            break;
                        }
                    }
                }
            }
            $contract = Record::query()->where('kind', 'contract')->where('project_id', $project->id)->first();
            $ends = $contract === null ? null : Compute::liabilityEnds($contract);
            if ($ends === null) {
                continue;
            }
            $left = (int) $today->diffInDays(CarbonImmutable::parse($ends, 'Asia/Dhaka'), false);
            $kept = $left <= 0 && $this->has('bills') ? Num::sum($this->money->retention($ask)['tables'][0]['rows'] === [] ? [] : array_column($this->money->retention($ask)['tables'][0]['rows'], 'amount')) : 0;
            if ($kept > 0) {
                $this->tell("retention_due:{$project->id}:$ends", 'retention_due', ['amount' => number_format($kept)] + $name, 'money.see', $contract);
            }
            if ($this->has('defect') && $left >= 0 && $left <= 30) {
                $this->tell("liability_ends:{$project->id}:$ends", 'liability_ends', ['date' => CarbonImmutable::parse($ends)->format('d/m/Y')] + $name, 'plan.write', $contract);
            }
        }
    }

    private function stores(CarbonImmutable $today): void
    {
        if (! $this->has('stock')) {
            return;
        }
        foreach ($this->store->rows(new Ask(null, $today, $today)) as $row) {
            $mark = "low_stock:{$row['item_id']}:{$row['project_id']}";
            if ($row['is_low']) {
                $this->tell($mark, 'low_stock', ['title' => "{$row['item']} ({$row['store']})", 'have' => $row['qty'], 'unit' => $row['unit']], 'store.write');
            } else {
                // Filled up again: the next time it runs low is news.
                DB::table('alert_marks')->where(['company_id' => $this->tenant->idOrFail(), 'mark' => $mark])->delete();
            }
        }
    }

    /** More goods used than the work should need. */
    private function waste(CarbonImmutable $today): void
    {
        foreach ($this->has('buying') ? $this->store->wastage(new Ask(null, $today, $today))['tables'][0]['rows'] : [] as $row) {
            if (($row['percent'] ?? 0) >= 10) {
                // Told again only when it has become clearly worse.
                $this->tell('waste:'.substr((string) $row['id'], 0, 36).':'.(int) floor($row['percent'] / 20), 'waste_high', ['title' => $row['item'], 'about' => Str::limit($row['about'], 60), 'percent' => $row['percent']], 'plan.write', Record::query()->find($row['id']));
            }
        }
    }

    /** @return array<string, mixed> */
    private function facts(Record $record): array
    {
        return ['kind' => $record->kind, 'title' => Str::limit($record->title, 80), 'project' => $record->project->code ?? ''];
    }

    /** @param array<string, mixed> $data */
    private function tell(string $mark, string $what, array $data, string $who, ?Record $record = null): void
    {
        $may = fn (User $user, string $right): bool => Tenant::allows($right, $user->pivot->role, (bool) $user->pivot->can_approve, (bool) $user->pivot->can_money);
        $named = $who === 'person' ? ($record->data['person'] ?? $record?->created_by) : null;
        // Engineers and storekeepers hear about their own sites only.
        $sites = $record?->project_id === null ? null : DB::table('project_user')->where('project_id', $record->project_id)->pluck('user_id')->flip();
        $this->say($mark, $what, $data, $this->people->filter(fn (User $user): bool => $who === 'person' ? $user->id === $named : $may($user, $who) && (in_array($user->pivot->role, ['owner', 'manager', 'accountant'], true) || ($sites?->has($user->id) ?? true))), $record);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Collection<int, User>  $people
     */
    private function say(string $mark, string $what, array $data, Collection $people, ?Record $record = null): void
    {
        if ($people->isEmpty() || DB::table('alert_marks')->insertOrIgnore(['company_id' => $this->tenant->idOrFail(), 'mark' => mb_substr($mark, 0, 120), 'created_at' => now()]) === 0) {
            return;
        }
        $this->notifier->tell($people, 'alert', ['what' => $what] + array_map(strval(...), $data), $record?->id);
        foreach ($people as $user) {
            $this->mail[$user->id][] = ['what' => $what, 'data' => $data];
        }
    }

    /** One e-mail for each person with everything that is new. */
    private function finish(): void
    {
        if ($this->mail === [] || ! Mails::works() || ! $this->options->get('mail_alerts')) {
            return;
        }
        $company = $this->tenant->company()->name;
        foreach ($this->mail as $id => $news) {
            $user = $this->people->firstWhere('id', $id);
            $locale = $user->locale === 'en' ? 'en' : 'bn';
            $before = app()->getLocale();
            app()->setLocale($locale);
            try {
                $lines = array_map(function (array $one): string {
                    $data = $one['data'];
                    $data = [...$data, ...isset($data['kind']) ? ['kind' => __("records.kinds.{$data['kind']}")] : [], 'title' => Records::shown((string) $data['title'])];

                    return '• '.(($data['project'] ?? '') === '' ? '' : "{$data['project']}: ").__("records.alerts.{$one['what']}", $data);
                }, $news);
                $text = implode("\n", $lines)."\n\n".route('notifications.page');
                rescue(fn () => Mail::raw($text, fn (Message $message) => $message->to($user->email)->subject(__('app.alerts_subject', ['company' => $company]))));
            } finally {
                app()->setLocale($before);
            }
        }
    }
}
