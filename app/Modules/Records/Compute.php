<?php

namespace App\Modules\Records;

use App\Models\Posting;
use App\Models\Record;
use App\Models\RecordLine;
use App\Modules\Companies\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Works out what a person does not type: totals, taxes, weights, dates and what came before. */
final class Compute
{
    /** Kilograms of a metre of bar is d² divided by this. */
    public const REBAR = 162.2;

    public function __construct(private Tenant $tenant) {}

    public function run(Paper $paper): void
    {
        $method = 'of'.str_replace('_', '', ucwords($paper->kind, '_'));
        if (method_exists($this, $method)) {
            $this->$method($paper);
        }
    }

    private function ofExpense(Paper $p): void
    {
        $this->paid($p);
    }

    private function ofFuel(Paper $p): void
    {
        $p->data['amount'] = Num::times($p->data['litres'], $p->data['rate']);
        $this->paid($p);
    }

    private function ofService(Paper $p): void
    {
        if (($p->data['amount'] ?? null) !== null && $p->data['amount'] > 0) {
            $p->data['pay'] ??= 'paid';
            $this->paid($p);
        }
    }

    /** Paid at once needs the account it came from. Not paid yet needs the one who waits for the money. */
    private function paid(Paper $p): void
    {
        $p->need($p->data['pay'] === 'paid' ? 'account' : 'party');
        if ($p->data['pay'] === 'credit') {
            $p->data['account'] = null;
        }
    }

    private function ofTransfer(Paper $p): void
    {
        if ($p->data['account'] === $p->data['to_account']) {
            $p->refuse('data.to_account', 'same_account');
        }
    }

    private function ofTaxPaper(Paper $p): void
    {
        if (! in_array($p->data['type'], ['tds_deposit', 'vds_deposit'], true)) {
            $p->data['account'] = null;
        }
    }

    private function ofInvoice(Paper $p): void
    {
        $this->rows($p, 'work');
        $this->priced($p);
        $this->plan($p);
    }

    private function ofQuotation(Paper $p): void
    {
        $this->rows($p, 'work');
        $this->priced($p);
    }

    private function ofSale(Paper $p): void
    {
        $taken = Record::query()->where('kind', 'sale')->where('ref_id', $p->data['unit'])->where('status', '!=', 'cancelled')->when($p->record, fn (Builder $query) => $query->whereKeyNot($p->record->id))->exists();
        if ($taken) {
            $p->refuse('data.unit', 'sold');
        }
        $this->plan($p);
    }

    private function ofAttendance(Paper $p): void
    {
        $this->once($p, ['on_date' => $p->data['date']], 'data.date', 'day_exists');
        $seen = [];
        foreach ($p->lines['workers'] as $n => &$line) {
            $worker = $p->ref($line['worker']);
            if (isset($seen[$line['worker']])) {
                $p->refuse("lines.workers.$n.worker", 'twice');
            }
            $seen[$line['worker']] = true;
            // The wage of that day is kept, so a later change of wages does not touch old days.
            $line['wage'] ??= $worker->data['wage'] ?? 0;
            $line['overtime_rate'] ??= $worker->data['overtime'] ?? Num::round($line['wage'] / 8, 4);
            $part = ['full' => 1, 'half' => 0.5, 'absent' => 0][$line['day'] ?? 'full'];
            $line['day'] ??= 'full';
            $line['amount'] = Num::sum([Num::times($line['wage'], $part), Num::times($line['overtime_rate'], $line['overtime'] ?? 0)]);
        }
        unset($line);
        $p->data['days'] = Num::sum(array_map(fn (array $line): float => ['full' => 1, 'half' => 0.5, 'absent' => 0][$line['day']], $p->lines['workers']), 1);
        $p->data['hours'] = $p->sum('workers', 'overtime');
        $p->data['amount'] = $p->sum('workers', 'amount');
    }

    private function ofPayroll(Paper $p): void
    {
        $same = Record::query()->where('kind', 'payroll')->where('data->month', $p->data['month'])->when($p->record, fn (Builder $query) => $query->whereKeyNot($p->record->id))->exists();
        if ($same) {
            $p->refuse('data.month', 'month_exists');
        }
        foreach ($p->lines['people'] as &$line) {
            $line['amount'] = Num::sum([$line['basic'], $line['allowance'] ?? 0, $line['bonus'] ?? 0, -($line['deduct'] ?? 0)]);
        }
        unset($line);
        $p->data['amount'] = $p->sum('people', 'amount');
    }

    /** The first press of the day is the coming, the last one the leaving. The place is only looked at in that moment. */
    private function ofCheckin(Paper $p): void
    {
        $time = now('Asia/Dhaka')->format('H:i');
        $far = $this->distance($p);
        if ($p->record === null) {
            $me = $this->tenant->user()?->id;
            $today = now('Asia/Dhaka')->toDateString();
            if (Record::query()->where('kind', 'checkin')->where('project_id', $p->project?->id)->where('created_by', $me)->whereDate('on_date', $today)->exists()) {
                $p->refuse('data.date', 'checked_in');
            }
            $p->data = ['date' => $today, 'person' => $me, 'in_at' => $time, 'out_at' => null, 'distance' => $far, 'out_distance' => null] + $p->data;

            return;
        }
        if ($p->record->data['out_at'] !== null || $p->record->data['date'] !== now('Asia/Dhaka')->toDateString()) {
            $p->refuse('data.date', 'checked_out');
        }
        $p->data = ['out_at' => $time, 'out_distance' => $far, 'note' => $p->data['note'] ?? $p->record->data['note'] ?? null] + $p->record->data;
    }

    /** Metres between the phone and the site, when both are known. */
    private function distance(Paper $p): ?int
    {
        [$lat, $lng, $site] = [$p->data['latitude'] ?? null, $p->data['longitude'] ?? null, $p->project];
        if ($lat === null || $lng === null || $site?->latitude === null || $site->longitude === null) {
            return null;
        }
        [$a, $b] = [deg2rad($lat), deg2rad((float) $site->latitude)];
        $half = sin(($b - $a) / 2) ** 2 + cos($a) * cos($b) * sin(deg2rad((float) $site->longitude - $lng) / 2) ** 2;

        return (int) round(12_742_000 * asin(min(1, sqrt($half))));
    }

    private function ofRequisition(Paper $p): void
    {
        $this->units($p);
    }

    private function ofQuote(Paper $p): void
    {
        $this->units($p);
        $this->rows($p, 'items');
        $p->data['amount'] = Num::sum([$p->sum('items', 'amount'), $p->data['transport'] ?? 0]);
    }

    private function ofOrder(Paper $p): void
    {
        $this->ofQuote($p);
    }

    private function ofGrn(Paper $p): void
    {
        $this->units($p);
        $order = $p->ref($p->data['order'] ?? null);
        if ($order !== null && $order->party_id !== $p->data['party']) {
            $p->refuse('data.party', 'other_party');
        }
        $agreed = $order?->lines->where('part', 'items')->mapWithKeys(fn (RecordLine $line): array => [$line->ref_id => $line->data['rate']]) ?? collect();
        foreach ($p->lines['items'] as &$line) {
            $line['rate'] ??= $agreed[$line['item']] ?? $p->ref($line['item'])->data['rate'] ?? null;
        }
        unset($line);
        $this->rows($p, 'items');
        $p->data['amount'] = Num::sum([$p->sum('items', 'amount'), $p->data['transport'] ?? 0]);
    }

    private function ofStockMove(Paper $p): void
    {
        $this->units($p);
        $type = $p->data['type'];
        if ($type === 'transfer') {
            if (($p->data['to_project'] ?? null) === $p->project?->id) {
                $p->refuse('data.to_project', 'same_store');
            }
        } else {
            $p->data['to_project'] = null;
        }
        $wanted = [];
        foreach ($p->lines['items'] as $n => &$line) {
            [$have, $worth] = $this->stock($p, $line['item']);
            $wanted[$line['item']] = ($wanted[$line['item']] ?? 0) + $line['qty'];
            if (in_array($type, ['issue', 'transfer', 'waste', 'count_less'], true)) {
                if ($wanted[$line['item']] > $have + 0.0005) {
                    $p->refuse("lines.items.$n.qty", 'not_in_store', ['have' => $have, 'unit' => $line['unit'] ?? '']);
                }
                // Goods leave the store at the average price they came in for.
                $line['rate'] = Num::share($worth, $have) ?? 0;
            } elseif ($type !== 'opening' || ($line['rate'] ?? null) === null) {
                $line['rate'] = Num::share($worth, $have) ?? $p->ref($line['item'])->data['rate'] ?? 0;
            }
        }
        unset($line);
        $this->rows($p, 'items');
        $p->data['amount'] = $p->sum('items', 'amount');
    }

    /** @return array{int|float, int|float} how much is in this store and what it is worth, without this paper itself */
    private function stock(Paper $p, string $item): array
    {
        $sum = Posting::query()->where('book', 'stock')->where('subject_id', $item)->where('project_id', $p->project?->id)->when($p->record, fn (Builder $query) => $query->where('record_id', '!=', $p->record->id))->selectRaw('sum(qty) as q, sum(amount) as a')->toBase()->first();

        return [Num::round($sum->q ?? 0, 3), Num::round($sum->a ?? 0)];
    }

    private function ofSubcontract(Paper $p): void
    {
        $this->rows($p, 'work');
        $p->data['amount'] = $p->sum('work', 'amount');
    }

    private function ofSubbill(Paper $p): void
    {
        $order = $p->ref($p->data['subcontract']);
        if ($order->status !== 'approved' && $order->status !== 'closed') {
            $p->refuse('data.subcontract', 'order_not_approved');
        }
        $p->data['party'] = $order->data['party'];
        $p->data['retention'] ??= $order->data['retention'] ?? null;
        $before = $this->before('subbill', $order->id, 'source', $p->record);
        $this->billed($p, fn (array $line) => $before[$line['source'] ?? ''] ?? 0);
        foreach ($p->lines['work'] as $n => $line) {
            $agreed = $order->lines->firstWhere('id', $line['source'] ?? null);
            if ($agreed !== null && $line['total'] > $agreed->data['qty'] + 0.0005) {
                $p->refuse("lines.work.$n.qty", 'over_order', ['most' => Num::round($agreed->data['qty'] - $line['before'], 3)]);
            }
        }
        $this->cuts($p);
    }

    private function ofBill(Paper $p): void
    {
        $before = $this->before('bill', null, 'boq', $p->record, $p->project?->id);
        foreach ($p->lines['work'] as &$line) {
            $boq = $p->ref($line['boq'] ?? null);
            $line['unit'] ??= $boq?->data['unit'];
        }
        unset($line);
        $this->billed($p, fn (array $line) => $before[$line['boq'] ?? ''] ?? 0);
        $this->cuts($p);
    }

    /** What earlier bills already had, by the line they are about. @return array<string, int|float> */
    private function before(string $kind, ?string $ref, string $key, ?Record $self, ?string $project = null): array
    {
        $bills = Record::query()->where('kind', $kind)->when($ref, fn (Builder $query) => $query->where('ref_id', $ref))->when($project, fn (Builder $query) => $query->where('project_id', $project))
            ->whereIn('status', Kinds::get($kind)['steps']['effective'])->when($self, fn (Builder $query) => $query->whereKeyNot($self->id)->where('number', '<', $self->number))->select('id');
        $sums = [];
        foreach (RecordLine::query()->whereIn('record_id', $bills)->where('part', 'work')->get() as $line) {
            $id = $line->data[$key] ?? null;
            if ($id !== null) {
                $sums[$id] = Num::sum([$sums[$id] ?? 0, $line->data['qty']], 3);
            }
        }

        return $sums;
    }

    /** @param callable(array<string, mixed>): (int|float) $before */
    private function billed(Paper $p, callable $before): void
    {
        foreach ($p->lines['work'] as &$line) {
            $line['before'] = $before($line);
            $line['total'] = Num::sum([$line['before'], $line['qty']], 3);
            $line['amount'] = Num::times($line['qty'], $line['rate']);
        }
        unset($line);
        $p->data['gross'] = $p->sum('work', 'amount');
    }

    /** What the payer keeps back. The rates are the company's own: the app knows no tax rate. */
    private function cuts(Paper $p): void
    {
        foreach (['retention', 'tds', 'vds'] as $cut) {
            $p->data["{$cut}_amount"] = Num::percent($p->data['gross'], $p->data[$cut] ?? 0);
        }
        $p->data['amount'] = Num::sum([$p->data['gross'], -$p->data['retention_amount'], -$p->data['tds_amount'], -$p->data['vds_amount'], -($p->data['advance_cut'] ?? 0), -($p->data['other_cut'] ?? 0)]);
    }

    private function ofPriceAdjustment(Paper $p): void
    {
        $weights = Num::sum([$p->data['fixed'], ...array_column($p->lines['parts'], 'weight')], 4);
        if (abs($weights - 1) > 0.001) {
            $p->refuse('data.fixed', 'weights', ['sum' => $weights]);
        }
        foreach ($p->lines['parts'] as $n => &$line) {
            if ((float) $line['index_then'] === 0.0) {
                $p->refuse("lines.parts.$n.index_then", 'not_zero');
            }
            $line['value'] = Num::round($line['weight'] * $line['index_now'] / $line['index_then'], 5);
        }
        unset($line);
        $p->data['factor'] = Num::sum([$p->data['fixed'], ...array_column($p->lines['parts'], 'value')], 5);
        $p->data['amount'] = Num::times($p->data['base'], Num::round($p->data['factor'] - 1, 5));
    }

    private function ofContract(Paper $p): void
    {
        $this->once($p, [], 'data.party', 'one_contract');
        [$start, $end, $days] = [$p->data['starts'] ?? null, $p->data['ends'] ?? null, $p->data['days'] ?? null];
        if ($start !== null && $end === null && $days !== null) {
            $p->data['ends'] = CarbonImmutable::parse($start)->addDays(max(0, $days - 1))->toDateString();
        } elseif ($start !== null && $end !== null) {
            if ($end < $start) {
                $p->refuse('data.ends', 'end_before_start');
            }
            $p->data['days'] = (int) CarbonImmutable::parse($start)->diffInDays($end) + 1;
        }
    }

    private function ofVariation(Paper $p): void
    {
        foreach ($p->lines['work'] as $n => &$line) {
            $boq = $p->ref($line['boq'] ?? null);
            $line['about'] ??= $boq?->data['about'] === null ? null : mb_substr($boq->data['about'], 0, 300);
            $line['unit'] ??= $boq?->data['unit'];
            if ($line['about'] === null) {
                $p->refuse("lines.work.$n.about", 'needed', ['field' => Kinds::label('variation', 'about')]);
            }
        }
        unset($line);
        $this->rows($p, 'work');
        $p->data['amount'] = $p->sum('work', 'amount');
    }

    private function ofEot(Paper $p): void
    {
        $this->order($p, 'from', 'to');
    }

    private function ofLeave(Paper $p): void
    {
        $this->order($p, 'date', 'until');
    }

    private function ofBoq(Paper $p): void
    {
        $p->data['amount'] = ($p->data['rate'] ?? null) === null ? null : Num::times($p->data['qty'], $p->data['rate']);
    }

    private function ofRateAnalysis(Paper $p): void
    {
        if ((float) $p->data['output'] === 0.0) {
            $p->refuse('data.output', 'not_zero');
        }
        $this->rows($p, 'parts');
        $p->data['direct'] = $p->sum('parts', 'amount');
        $withOverhead = Num::sum([$p->data['direct'], Num::percent($p->data['direct'], $p->data['overhead'] ?? 0)]);
        $p->data['amount'] = Num::sum([$withOverhead, Num::percent($withOverhead, $p->data['profit'] ?? 0)]);
        $p->data['rate'] = Num::share($p->data['amount'], $p->data['output'], 2);
    }

    private function ofMeasurement(Paper $p): void
    {
        foreach ($p->lines['rows'] as &$line) {
            $qty = $line['number'] * ($line['length'] ?? 1) * ($line['width'] ?? 1) * ($line['height'] ?? 1);
            $line['qty'] = Num::round(($line['minus'] ?? false) ? -$qty : $qty, 3);
        }
        unset($line);
        $p->data['total'] = $p->sum('rows', 'qty', 3);
    }

    private function ofRebar(Paper $p): void
    {
        foreach ($p->lines['bars'] as &$line) {
            $line['metres'] = Num::round($line['members'] * $line['bars'] * $line['length'], 3);
            $line['weight'] = Num::round($line['metres'] * $line['dia'] ** 2 / self::REBAR, 3);
        }
        unset($line);
        $p->data['weight'] = $p->sum('bars', 'weight', 3);
        $p->data['total'] = Num::round($p->data['weight'] * (1 + ($p->data['waste'] ?? 0) / 100), 3);
    }

    private function ofScore(Paper $p): void
    {
        $p->data['average'] = Num::round(($p->data['quality'] + $p->data['speed'] + $p->data['safety'] + $p->data['manners']) / 4, 2);
    }

    private function ofEquipmentUse(Paper $p): void
    {
        $equipment = $p->ref($p->data['equipment']);
        // Our own machine has no rent. A rented one is paid by the hour, or by the units written here.
        $rented = ($equipment->data['own'] ?? 'own') === 'rented';
        $p->data['rent'] = $rented ? $p->data['rent'] ?? $equipment->data['rent'] ?? null : null;
        $units = ($equipment->data['rent_per'] ?? 'hour') === 'hour' ? $p->data['units'] ?? $p->data['hours'] : $p->data['units'] ?? 1;
        $p->data['amount'] = $p->data['rent'] === null ? null : Num::times($units, $p->data['rent']);
    }

    private function ofActivity(Paper $p): void
    {
        $p->data['ends'] = CarbonImmutable::parse($p->data['starts'])->addDays($p->data['days'] - 1)->toDateString();
        $old = $p->record?->data ?? [];
        $p->data['base_starts'] = $old['base_starts'] ?? $p->data['starts'];
        $p->data['base_ends'] = $old['base_ends'] ?? $p->data['ends'];
        if (in_array($p->record?->id, $p->data['after'] ?? [], true)) {
            $p->refuse('data.after', 'after_itself');
        }
        $p->data['history'] = self::history($old['history'] ?? [], $old['progress'] ?? null, $p->data['progress'] ?? null);
    }

    /**
     * How far the work was on each day it changed, for the curve.
     *
     * @param  list<array{date: string, percent: int|float}>  $history
     * @return list<array{date: string, percent: int|float}>
     */
    public static function history(array $history, int|float|null $old, int|float|null $new): array
    {
        if ($new === null || $new === $old) {
            return $history;
        }
        $today = now('Asia/Dhaka')->toDateString();
        $history = array_values(array_filter($history, fn (array $point): bool => $point['date'] !== $today));

        return [...$history, ['date' => $today, 'percent' => $new]];
    }

    private function ofChecklist(Paper $p): void
    {
        $p->data['not_right'] = count(array_filter($p->lines['points'], fn (array $line): bool => ($line['answer'] ?? null) === 'no'));
    }

    private function ofLabTest(Paper $p): void
    {
        $next = $last = null;
        foreach ($p->lines['tests'] as &$line) {
            $line['due'] = CarbonImmutable::parse($p->data['date'])->addDays($line['age'])->toDateString();
            if (($line['value'] ?? null) === null) {
                $next = $next === null ? $line['due'] : min($next, $line['due']);
            } elseif ($last === null || $line['age'] >= $last['age']) {
                $last = $line;
            }
        }
        unset($line);
        $p->data['next_on'] = $next;
        // Only compares two numbers that people wrote. What they mean for the building is for an engineer to say.
        $p->data['result'] = $last === null || ($p->data['required'] ?? null) === null || $next !== null ? 'waiting' : ($last['value'] >= $p->data['required'] ? 'reached' : 'below');
    }

    private function ofDefect(Paper $p): void
    {
        $contract = Record::query()->where('kind', 'contract')->where('project_id', $p->project?->id)->first();
        $end = self::liabilityEnds($contract);
        $p->data['in_time'] = $end === null ? 'unknown' : ($p->data['date'] <= $end ? 'inside' : 'outside');
    }

    public static function liabilityEnds(?Record $contract): ?string
    {
        $done = $contract->data['finished'] ?? null;
        $months = $contract->data['defect_months'] ?? null;

        return $done === null || $months === null ? null : CarbonImmutable::parse($done)->addMonths($months)->toDateString();
    }

    private function ofRfi(Paper $p): void
    {
        if (($p->data['due_on'] ?? null) === null && ($p->data['days'] ?? null) !== null) {
            $p->data['due_on'] = CarbonImmutable::parse($p->data['date'])->addDays($p->data['days'])->toDateString();
        }
        [$due, $done] = [$p->data['due_on'] ?? null, $p->data['answered_on'] ?? null];
        $p->data['late'] = $due !== null && $done !== null ? max(0, (int) CarbonImmutable::parse($due)->diffInDays($done)) : null;
    }

    private function ofProgress(Paper $p): void
    {
        $p->data['unit'] ??= $p->ref($p->data['boq'] ?? null)?->data['unit'];
        $p->data['log'] = $p->record?->data['log'] ?? null;
    }

    private function ofIssue(Paper $p): void
    {
        $p->data['log'] = $p->record?->data['log'] ?? null;
    }

    private function ofPhase(Paper $p): void
    {
        if ($p->record !== null && ($p->data['parent'] ?? null) === $p->record->id) {
            $p->refuse('data.parent', 'after_itself');
        }
    }

    private function ofSavedReport(Paper $p): void
    {
        $fields = array_keys(Kinds::all()[$p->data['source']]['fields'] ?? []);
        if ($fields === [] || ! $this->tenant->can(Kinds::get($p->data['source'])['see'])) {
            $p->refuse('data.source', 'unknown');
        }
        $p->data['columns'] = array_values(array_intersect($p->data['columns'], [...$fields, 'number', 'status', 'project']));
        if (! in_array($p->data['group'] ?? null, [...$fields, 'status', 'project'], true)) {
            $p->data['group'] = null;
        }
        if ($p->data['columns'] === []) {
            $p->refuse('data.columns', 'unknown');
        }
    }

    /** The amount of every line: how many, times the price. */
    private function rows(Paper $p, string $part): void
    {
        foreach ($p->lines[$part] as &$line) {
            $line['amount'] = ($line['rate'] ?? null) === null ? null : Num::times($line['qty'], $line['rate']);
        }
    }

    private function units(Paper $p): void
    {
        foreach ($p->lines['items'] as &$line) {
            $line['unit'] = $p->ref($line['item'])?->data['unit'];
        }
    }

    private function priced(Paper $p): void
    {
        $p->data['subtotal'] = $p->sum('work', 'amount');
        $rest = Num::sum([$p->data['subtotal'], -($p->data['discount'] ?? 0)]);
        if ($rest < 0) {
            $p->refuse('data.discount', 'too_much');
        }
        $p->data['vat_amount'] = Num::percent($rest, $p->data['vat'] ?? 0);
        $p->data['amount'] = Num::sum([$rest, $p->data['vat_amount']]);
    }

    /** Instalments together are the whole price, not a taka more or less. */
    private function plan(Paper $p): void
    {
        if (($p->lines['plan'] ?? []) !== [] && abs(($sum = $p->sum('plan', 'amount')) - $p->data['amount']) >= 0.01) {
            $p->refuse('lines.plan', 'plan_sum', ['sum' => $sum, 'amount' => $p->data['amount']]);
        }
    }

    private function order(Paper $p, string $from, string $to): void
    {
        if ($p->data[$to] < $p->data[$from]) {
            $p->refuse("data.$to", 'end_before_start');
        }
    }

    /** @param array<string, mixed> $where */
    private function once(Paper $p, array $where, string $field, string $reason): void
    {
        $query = Record::query()->where('kind', $p->kind)->where('project_id', $p->project?->id)->when($p->record, fn (Builder $query) => $query->whereKeyNot($p->record->id));
        foreach ($where as $column => $value) {
            $query->whereDate($column, $value);
        }
        if ($query->exists()) {
            $p->refuse($field, $reason);
        }
    }
}
