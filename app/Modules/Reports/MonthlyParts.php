<?php

namespace App\Modules\Reports;

use App\Models\Posting;
use App\Models\Project;
use App\Models\Record;
use App\Modules\Companies\Tenant;
use App\Modules\Figures\MoneyDesk;
use App\Modules\Figures\Progress;
use App\Modules\Records\Kinds;
use App\Modules\Records\Num;
use Carbon\CarbonImmutable;

/**
 * What the full monthly report has beside the daily logs: the schedule, the BOQ and the bills. A client may read it, so nothing in it
 * says what the work costs the company.
 */
final class MonthlyParts
{
    public function __construct(private Tenant $tenant, private Progress $progress, private MoneyDesk $money) {}

    /** @return array<string, mixed> */
    public function of(Project $project, CarbonImmutable $from, CarbonImmutable $to, string $language): array
    {
        return Sheets::in($language, fn (): array => ['progress' => $this->progress->of($project), 'schedule' => $this->schedule($project, $to), 'milestones' => $this->milestones($project), 'boq' => $this->boq($project, $from, $to), 'bills' => $this->tenant->can('money.see') ? $this->bills($project, $to) : []]);
    }

    /** @return list<array<string, mixed>> */
    private function schedule(Project $project, CarbonImmutable $to): array
    {
        return Record::query()->where('kind', 'activity')->where('project_id', $project->id)->whereDate('on_date', '<=', $to)->orderBy('on_date')->orderBy('id')->limit(200)->get()
            ->map(fn (Record $one): array => ['about' => $one->title, 'starts' => $one->data['starts'], 'ends' => $one->data['ends'], 'planned' => Num::round(Progress::plannedOn($one, $to), 1), 'done' => Progress::doneOn($one, $to->toDateString())])->all();
    }

    /** @return list<array<string, mixed>> */
    private function milestones(Project $project): array
    {
        return Record::query()->where('kind', 'milestone')->where('project_id', $project->id)->orderBy('on_date')->get()->map(fn (Record $one): array => ['about' => $one->title, 'date' => $one->data['date'], 'reached_on' => $one->data['reached_on'] ?? null, 'status' => $one->status])->all();
    }

    /** Lines on which something was done, with this month apart. @return list<array<string, mixed>> */
    private function boq(Project $project, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $sum = fn (?CarbonImmutable $since): array => Posting::query()->where('book', 'work')->where('project_id', $project->id)->whereDate('on_date', '<=', $to)->when($since, fn ($q, $day) => $q->whereDate('on_date', '>=', $day))->groupBy('subject_id')->selectRaw('subject_id as k, sum(qty) as v')->toBase()->pluck('v', 'k')->all();
        [$all, $month] = [$sum(null), $sum($from)];

        return Record::query()->where('kind', 'boq')->where('project_id', $project->id)->whereIn('id', array_keys($all))->orderBy('number')->get()
            ->map(fn (Record $item): array => ['item_no' => $item->data['item_no'], 'about' => $item->data['about'], 'unit' => $item->data['unit'], 'qty' => $item->data['qty'], 'month' => Num::round($month[$item->id] ?? 0, 3), 'done' => $done = Num::round($all[$item->id], 3), 'percent' => $item->data['qty'] > 0 ? Num::round($done / $item->data['qty'] * 100, 1) : null])->all();
    }

    /** @return list<array<string, mixed>> */
    private function bills(Project $project, CarbonImmutable $to): array
    {
        return Record::query()->where('project_id', $project->id)->where(fn ($q) => $q->where(fn ($in) => $in->where('kind', 'bill')->whereIn('status', ['certified', 'paid']))->orWhere(fn ($in) => $in->where('kind', 'invoice')->where('status', 'issued')))->whereDate('on_date', '<=', $to)->orderBy('on_date')->orderBy('id')->get()
            ->map(fn (Record $bill): array => ['paper' => Kinds::code($bill->kind, $bill->number), 'date' => $bill->data['date'], 'amount' => $bill->amount, 'left' => $this->money->unpaid($bill)])->all();
    }
}
