<?php

namespace App\Modules\Figures;

use App\Models\Record;
use App\Models\RecordLine;
use App\Modules\Companies\Tenant;
use App\Modules\Records\Compute;
use App\Modules\Records\Num;
use Illuminate\Support\Collection;

/** Workers, staff, subcontractors and machines. */
final class PeopleDesk extends Desk
{
    public function __construct(Tenant $tenant)
    {
        parent::__construct($tenant);
    }

    /** @return Collection<int, RecordLine> rows of attendance in the time, with their day and project */
    private function days(Ask $ask): Collection
    {
        $sheets = $this->records('attendance', $ask->project)->whereDate('on_date', '>=', $ask->from)->whereDate('on_date', '<=', $ask->to)->get()->keyBy('id');

        return RecordLine::query()->whereIn('record_id', $sheets->keys())->get()->toBase()->each(fn (RecordLine $line) => $line->setRelation('record', $sheets[$line->record_id]));
    }

    private static function part(RecordLine $line): float
    {
        return ['full' => 1, 'half' => 0.5, 'absent' => 0][$line->data['day']];
    }

    /** The wage sheet: what everybody earned and got in the time, ready to sign. @return array<string, mixed> */
    public function wages(Ask $ask): array
    {
        $lines = $this->days($ask)->groupBy('ref_id');
        // What was paid in the time belongs to the sheet, also to people who did not come.
        $paid = $this->books('party', $ask)->where('amount', '<', 0)->whereDate('on_date', '>=', $ask->from)->whereIn('subject_id', $this->records('worker')->select('id'))->groupBy('subject_id')->selectRaw('subject_id as k, -sum(amount) as v')->toBase()->pluck('v', 'k');
        $before = $this->by('subject_id', 'party', new Ask($ask->project, $ask->from, $ask->from->subDay()));
        $people = $this->named([...$lines->keys()->all(), ...$paid->keys()->all()]);
        $leaders = $this->named(array_filter(array_map(fn (Record $one): ?string => $one->data['leader'] ?? null, $people)));
        $rows = [];
        foreach ($people as $id => $worker) {
            $mine = $lines[$id] ?? collect();
            $wage = Num::sum($mine->pluck('amount'));
            $got = Num::round($paid[$id] ?? 0);
            $old = $before[$id] ?? 0;
            $rows[] = ['name' => $worker->title, 'trade' => $worker->data['trade'] ?? null, 'leader' => ($leaders[$worker->data['leader'] ?? ''] ?? null)?->title, 'days' => Num::sum($mine->map(self::part(...)), 1), 'overtime' => Num::sum($mine->map(fn (RecordLine $line): mixed => $line->data['overtime'] ?? 0), 1), 'before' => $old, 'wages' => $wage, 'paid' => $got, 'balance' => Num::sum([$old, $wage, -$got]), 'signature' => null, 'href' => $this->more('ledger', null, $id)];
        }
        usort($rows, fn (array $a, array $b): int => [$a['leader'] ?? '', $a['name']] <=> [$b['leader'] ?? '', $b['name']]);

        return $this->figure([$this->card('wages', Num::sum(array_column($rows, 'wages'))), $this->card('paid', Num::sum(array_column($rows, 'paid'))), $this->card('to_pay', Num::sum(array_column($rows, 'balance')), 'signedmoney', 'bad')],
            [$this->table('wages', ['name' => 'text', 'trade' => 'text', 'leader' => 'text', 'days' => 'number', 'overtime' => 'number', 'before' => 'signedmoney', 'wages' => 'money', 'paid' => 'money', 'balance' => 'signedmoney', 'signature' => 'sign'], $rows, ['days', 'overtime', 'before', 'wages', 'paid', 'balance'])], subtitle: $ask->period().($ask->project === null ? '' : ' · '.$this->nameOf($ask->project)), note: 'wages');
    }

    /** @return array<string, mixed> */
    public function attendance(Ask $ask): array
    {
        $lines = $this->days($ask);
        $workers = $this->named($lines->pluck('ref_id')->all());
        $byDay = $lines->groupBy(fn (RecordLine $line): string => $line->record->on_date->toDateString())->sortKeys();
        $trades = $lines->groupBy(fn (RecordLine $line): string => $workers[$line->ref_id]->data['trade'] ?? '—')->map(fn (Collection $some, string $trade): array => ['trade' => $trade, 'days' => Num::sum($some->map(self::part(...)), 1), 'overtime' => Num::sum($some->map(fn (RecordLine $line): mixed => $line->data['overtime'] ?? 0), 1)] + ($this->seesMoney() ? ['wages' => Num::sum($some->pluck('amount'))] : []))->sortByDesc('days')->values()->all();
        $rows = $byDay->map(fn (Collection $some, string $day): array => ['date' => $day, 'came' => $some->filter(fn (RecordLine $line): bool => $line->data['day'] !== 'absent')->count(), 'absent' => $some->where('data.day', 'absent')->count(), 'days' => Num::sum($some->map(self::part(...)), 1)])->values()->all();

        return $this->figure([$this->card('person_days', Num::sum($lines->map(self::part(...)), 1), 'number')], [
            $this->table('by_trade', ['trade' => 'text', 'days' => 'number', 'overtime' => 'number'] + ($this->seesMoney() ? ['wages' => 'money'] : []), $trades, ['days', 'overtime', ...$this->seesMoney() ? ['wages'] : []]),
            $this->table('by_day', ['date' => 'date', 'came' => 'int', 'absent' => 'int', 'days' => 'number'], $rows, ['days']),
        ], [$this->chart('by_day', 'bar', array_column($rows, 'date'), ['days' => array_column($rows, 'days')], 'number')], subtitle: $ask->period());
    }

    /** Work done for each day of labour, by the part of the building both were written for. @return array<string, mixed> */
    public function productivity(Ask $ask): array
    {
        $labour = [];
        foreach ($this->records('attendance', $ask->project)->whereDate('on_date', '>=', $ask->from)->whereDate('on_date', '<=', $ask->to)->get() as $sheet) {
            $key = $sheet->project_id.'|'.($sheet->data['phase'] ?? '');
            $labour[$key]['days'] = Num::sum([$labour[$key]['days'] ?? 0, $sheet->data['days']], 1);
            $labour[$key]['cost'] = Num::sum([$labour[$key]['cost'] ?? 0, $sheet->amount]);
        }
        $work = $this->books('work', $ask)->whereDate('on_date', '>=', $ask->from)->groupBy('project_id', 'phase_id', 'subject_id')->selectRaw('project_id, phase_id, subject_id, sum(qty) as q')->toBase()->get();
        $names = $this->named([...$work->pluck('subject_id')->all(), ...$work->pluck('phase_id')->filter()->all()]);
        $shared = $work->countBy(fn (object $row): string => $row->project_id.'|'.$row->phase_id);
        $rows = [];
        foreach ($work as $row) {
            $key = $row->project_id.'|'.$row->phase_id;
            $mine = $labour[$key] ?? null;
            $only = $shared[$key] === 1;
            $rows[] = ['phase' => $names[$row->phase_id]->title ?? null, 'about' => $names[$row->subject_id]->title ?? '—', 'qty' => Num::round($row->q, 3), 'unit' => $names[$row->subject_id]->data['unit'] ?? null, 'days' => $mine['days'] ?? null, 'per_day' => $only && ($mine['days'] ?? 0) > 0 ? Num::round($row->q / $mine['days'], 2) : null] + ($this->seesMoney() ? ['labour_rate' => $only && $mine !== null && $row->q > 0 ? Num::round($mine['cost'] / $row->q) : null] : []);
        }

        return $this->figure([], [$this->table('productivity', ['phase' => 'text', 'about' => 'text', 'qty' => 'qty', 'unit' => 'unit', 'days' => 'number', 'per_day' => 'number'] + ($this->seesMoney() ? ['labour_rate' => 'money'] : []), $rows)], note: 'productivity', subtitle: $ask->period());
    }

    /** @return array<string, mixed> */
    public function leave(Ask $ask): array
    {
        $year = $ask->to->startOfYear()->toDateString();
        $taken = $this->records('leave')->where('status', 'approved')->whereDate('on_date', '>=', $year)->get()->groupBy('party_id');
        $came = $this->records('checkin')->whereDate('on_date', '>=', $ask->from)->whereDate('on_date', '<=', $ask->to)->get()->groupBy('created_by');
        $rows = $this->records('staff')->orderBy('title')->get()->filter(fn (Record $one): bool => $one->data['active'] ?? true)->map(function (Record $one) use ($taken, $came): array {
            $mine = $taken[$one->id] ?? collect();
            $sum = fn (bool $paid): int|float => Num::sum($mine->filter(fn (Record $leave): bool => ($leave->data['type'] !== 'unpaid') === $paid)->map(fn (Record $leave): mixed => $leave->data['days']), 1);

            return ['name' => $one->title, 'post' => $one->data['post'], 'came' => ($one->data['person'] ?? null) === null ? null : ($came[$one->data['person']] ?? collect())->count(), 'allowed' => $one->data['leave_days'], 'taken' => $sum(true), 'unpaid' => $sum(false), 'left' => ($one->data['leave_days'] ?? null) === null ? null : Num::sum([$one->data['leave_days'], -$sum(true)], 1), 'href' => $this->link($one)];
        })->values()->all();

        return $this->figure([], [$this->table('leave', ['name' => 'text', 'post' => 'text', 'came' => 'int', 'allowed' => 'number', 'taken' => 'number', 'left' => 'number', 'unpaid' => 'number'], $rows)], note: 'leave');
    }

    /** @return array<string, mixed> */
    public function subcontractors(Ask $ask): array
    {
        $orders = $this->records('subcontract', $ask->project)->whereIn('status', ['approved', 'closed'])->get();
        $bills = $this->records('subbill', $ask->project)->where('status', 'approved')->get()->groupBy('ref_id');
        $scores = $this->records('score', $ask->project)->get()->groupBy('party_id');
        $people = $this->named([...$orders->pluck('party_id')->all(), ...$scores->keys()->all()]);
        [$owed, $kept] = [$this->by('subject_id', 'party', $ask), $this->by('subject_id', 'retention_held', $ask)];
        $rows = $orders->map(function (Record $order) use ($bills, $people): array {
            $billed = Num::sum(($bills[$order->id] ?? collect())->map(fn (Record $bill): mixed => $bill->data['gross']));

            return ['name' => $people[$order->party_id]->title ?? '—', 'about' => $order->data['about'], 'amount' => $order->amount, 'billed' => $billed, 'percent' => $order->amount > 0 ? Num::round($billed / $order->amount * 100, 1) : null, 'ends' => $order->data['ends'], 'href' => $this->link($order)];
        })->values()->all();
        $each = [];
        foreach ($people as $id => $one) {
            $marks = $scores[$id] ?? collect();
            $each[] = ['name' => $one->title, 'we_owe' => $owed[$id] ?? 0, 'retention' => $kept[$id] ?? 0, 'score' => $marks->isEmpty() ? null : Num::round($marks->avg(fn (Record $mark): float => $mark->data['average']), 2), 'times' => $marks->count(), 'href' => $this->more('ledger', $ask->project, $id)];
        }

        return $this->figure([$this->card('ordered', Num::sum(array_column($rows, 'amount'))), $this->card('billed', Num::sum(array_column($rows, 'billed'))), $this->card('we_owe', Num::sum(array_column($each, 'we_owe')), 'signedmoney')], [
            $this->table('work_orders', ['name' => 'text', 'about' => 'text', 'amount' => 'money', 'billed' => 'money', 'percent' => 'percent', 'ends' => 'date'], $rows, ['amount', 'billed']), $this->table('subcontractors', ['name' => 'text', 'we_owe' => 'signedmoney', 'retention' => 'money', 'score' => 'number', 'times' => 'int'], $each, ['we_owe', 'retention']),
        ]);
    }

    /** Hours, fuel and servicing of every machine. @return array<string, mixed> */
    public function equipment(Ask $ask): array
    {
        $in = fn (string $kind): Collection => $this->records($kind, $ask->project)->whereDate('on_date', '>=', $ask->from)->whereDate('on_date', '<=', $ask->to)->get()->groupBy('ref_id')->toBase();
        [$uses, $fuel, $stops] = [$in('equipment_use'), $in('fuel'), $in('service')];
        $rows = [];
        foreach ($this->records('equipment')->orderBy('title')->get() as $machine) {
            $mine = $uses[$machine->id] ?? collect();
            $tank = $fuel[$machine->id] ?? collect();
            [$hours, $litres] = [Num::sum($mine->map(fn (Record $one): mixed => $one->data['hours']), 1), Num::sum($tank->map(fn (Record $one): mixed => $one->data['litres']), 2)];
            $usual = $machine->data['fuel_per_hour'] ?? null;
            $rows[] = ['name' => $machine->title, 'own' => $machine->data['own'], 'hours' => $hours, 'idle' => Num::sum($mine->map(fn (Record $one): mixed => $one->data['idle'] ?? 0), 1), 'litres' => $litres, 'per_hour' => $hours > 0 && $litres > 0 ? Num::round($litres / $hours, 2) : null, 'usual' => $usual, 'days_off' => Num::sum(($stops[$machine->id] ?? collect())->map(fn (Record $one): mixed => $one->data['days_off'] ?? 0), 1)]
                + ($this->seesMoney() ? ['rent' => Num::sum($mine->pluck('amount')), 'fuel' => Num::sum($tank->pluck('amount'))] : []) + ['since_service' => self::sinceService($machine), 'service_every' => $machine->data['service_every'], 'href' => $this->link($machine)];
        }
        $money = $this->seesMoney() ? ['rent' => 'money', 'fuel' => 'money'] : [];

        return $this->figure([$this->card('hours', Num::sum(array_column($rows, 'hours')), 'number'), $this->card('litres', Num::sum(array_column($rows, 'litres')), 'number')],
            [$this->table('equipment', ['name' => 'text', 'own' => 'pick', 'hours' => 'number', 'idle' => 'number', 'litres' => 'number', 'per_hour' => 'number', 'usual' => 'number', 'days_off' => 'number'] + $money + ['since_service' => 'number', 'service_every' => 'number'], $rows, ['hours', 'idle', 'litres', ...array_keys($money)])], note: 'equipment', subtitle: $ask->period());
    }

    /** Hours a machine ran since it was serviced last. */
    public static function sinceService(Record $machine): int|float
    {
        $last = Record::query()->where('kind', 'service')->where('ref_id', $machine->id)->max('on_date');

        return Num::sum(Record::query()->where('kind', 'equipment_use')->where('ref_id', $machine->id)->when($last, fn ($q) => $q->whereDate('on_date', '>', $last))->get()->map(fn (Record $use): mixed => $use->data['hours']), 1);
    }

    /** How long the company still answers for faults. @return array<string, mixed> */
    public function liability(Ask $ask): array
    {
        $rows = [];
        foreach ($this->projects($ask) as $project) {
            $contract = Record::query()->where('kind', 'contract')->where('project_id', $project->id)->first();
            $faults = $this->records('defect', $project)->get();
            if ($contract !== null) {
                $rows[] = ['project' => $this->nameOf($project), 'finished' => $contract->data['finished'], 'release' => Compute::liabilityEnds($contract), 'found' => $faults->count(), 'open' => $faults->where('status', '!=', 'closed')->count(), 'inside' => $faults->filter(fn (Record $one): bool => $one->data['in_time'] === 'inside')->count(), 'href' => route('books', ['kind' => 'defect', 'project_id' => $project->id], false)];
            }
        }

        return $this->figure([], [$this->table('liability', ['project' => 'text', 'finished' => 'date', 'release' => 'date', 'found' => 'int', 'open' => 'int', 'inside' => 'int'], $rows)], note: 'liability');
    }
}
