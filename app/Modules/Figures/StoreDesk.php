<?php

namespace App\Modules\Figures;

use App\Models\Posting;
use App\Models\Project;
use App\Models\Record;
use App\Models\RecordLine;
use App\Modules\Companies\Tenant;
use App\Modules\Records\Kinds;
use App\Modules\Records\Num;
use App\Modules\Records\Prefill;

/** What is in the stores, what it cost and what is on its way. */
final class StoreDesk extends Desk
{
    public function __construct(Tenant $tenant)
    {
        parent::__construct($tenant);
    }

    /** @return array<string, mixed> */
    public function stock(Ask $ask): array
    {
        if ($ask->subject?->kind === 'item') {
            return $this->moves($ask);
        }
        $rows = $this->rows($ask);
        $money = $this->seesMoney() ? ['worth' => 'money'] : [];
        $low = count(array_filter($rows, fn (array $row): bool => $row['is_low']));

        return $this->figure([$this->card('items', count($rows), 'int'), $this->card('low', $low, 'int', $low > 0 ? 'bad' : 'good'), ...$money === [] ? [] : [$this->card('worth', Num::sum(array_column($rows, 'worth')))]],
            [$this->table('stock', ['store' => 'text', 'item' => 'text', 'came' => 'qty', 'went' => 'qty', 'qty' => 'signed', 'unit' => 'unit', 'low' => 'qty'] + $money, array_map(fn (array $row): array => array_diff_key($row, ['is_low' => 1]) + ['tone' => $row['is_low'] ? 'bad' : null], $rows), array_keys($money))]);
    }

    /** One row for each store and material. @return list<array<string, mixed>> */
    public function rows(Ask $ask): array
    {
        $sums = $this->books('stock', $ask)->groupBy('project_id', 'subject_id')->selectRaw('project_id, subject_id, sum(qty) as q, sum(amount) as a, sum(case when qty > 0 then qty else 0 end) as came, sum(case when qty < 0 then -qty else 0 end) as went')->toBase()->get();
        $items = $this->named($sums->pluck('subject_id')->all());
        $stores = Project::query()->findMany($sums->pluck('project_id')->filter())->keyBy('id');
        $rows = [];
        foreach ($sums as $sum) {
            if (! isset($items[$sum->subject_id])) {
                continue;
            }
            $item = $items[$sum->subject_id];
            $low = $item->data['low'] ?? null;
            $rows[] = ['store' => $stores[$sum->project_id]->code ?? self::say('columns.central'), 'item' => $item->title, 'came' => Num::round($sum->came, 3), 'went' => Num::round($sum->went, 3), 'qty' => Num::round($sum->q, 3), 'unit' => $item->data['unit'], 'low' => $low, 'is_low' => $low !== null && $sum->q < $low] + ($this->seesMoney() ? ['worth' => Num::round($sum->a)] : [])
                + ['project_id' => $sum->project_id, 'item_id' => $item->id, 'href' => $this->more('stock', $ask->project ?? ($sum->project_id === null ? null : $stores[$sum->project_id] ?? null), $item->id)];
        }
        usort($rows, fn (array $a, array $b): int => [$a['store'], $a['item']] <=> [$b['store'], $b['item']]);

        return $rows;
    }

    /** @return array<string, mixed> */
    private function moves(Ask $ask): array
    {
        $balance = Num::round($this->books('stock', new Ask($ask->project, $ask->from, $ask->from->subDay()))->where('subject_id', $ask->subject->id)->sum('qty'), 3);
        $rows = [['date' => $ask->from->toDateString(), 'paper' => null, 'about' => self::say('columns.before'), 'came' => null, 'went' => null, 'qty' => $balance]];
        foreach ($this->books('stock', $ask)->with('record')->where('subject_id', $ask->subject->id)->whereDate('on_date', '>=', $ask->from)->orderBy('on_date')->orderBy('id')->limit(MoneyDesk::MOST)->get() as $post) {
            $balance = Num::sum([$balance, $post->qty], 3);
            $rows[] = ['date' => $post->on_date->toDateString(), 'paper' => $post->record === null ? null : Kinds::code($post->record->kind, $post->record->number), 'about' => trim(Kinds::option($post->category).' · '.($post->record->data['receiver'] ?? $post->record->data['challan'] ?? ''), ' ·'), 'came' => $post->qty > 0 ? $post->qty : null, 'went' => $post->qty < 0 ? -$post->qty : null, 'qty' => $balance, 'href' => $post->record === null ? null : $this->link($post->record)];
        }

        return $this->figure([['label' => $ask->subject->title, 'value' => $balance, 'type' => 'qty', 'tone' => null, 'href' => null]], [$this->table(null, ['date' => 'date', 'paper' => 'text', 'about' => 'text', 'came' => 'qty', 'went' => 'qty', 'qty' => 'signed'], $rows, ['came', 'went'])], subtitle: $ask->subject->title.' ('.$ask->subject->data['unit'].') · '.$ask->period());
    }

    /** @return array<string, mixed> */
    public function prices(Ask $ask): array
    {
        $grns = $this->records('grn', $ask->project)->whereDate('on_date', '>=', $ask->from)->whereDate('on_date', '<=', $ask->to)->get()->keyBy('id');
        $lines = RecordLine::query()->whereIn('record_id', $grns->keys())->when($ask->subject?->kind === 'item', fn ($q) => $q->where('ref_id', $ask->subject->id))->get()->filter(fn (RecordLine $line): bool => ($line->data['rate'] ?? null) !== null);
        $names = $this->named([...$lines->pluck('ref_id')->all(), ...$grns->pluck('party_id')->all()]);
        $rows = $lines->map(fn (RecordLine $line): array => ['date' => $grns[$line->record_id]->on_date->toDateString(), 'item' => $names[$line->ref_id]->title ?? '—', 'name' => $names[$grns[$line->record_id]->party_id]->title ?? '—', 'qty' => $line->data['qty'], 'unit' => $line->data['unit'], 'rate' => $line->data['rate'], 'item_id' => $line->ref_id, 'href' => $this->link($line->record_id)])->sortBy('date')->values();
        $each = $rows->groupBy('item_id')->map(fn ($some): array => ['item' => $some[0]['item'], 'unit' => $some[0]['unit'], 'first' => $some->first()['rate'], 'last' => $some->last()['rate'], 'lowest' => $some->min('rate'), 'highest' => $some->max('rate'), 'cheapest' => $some->sortBy('rate')->first()['name'], 'href' => $this->more('prices', $ask->project, $some[0]['item_id'])])->sortBy('item')->values()->all();
        $charts = $ask->subject === null || $rows->isEmpty() ? [] : [$this->chart('price_line', 'line', $rows->pluck('date')->all(), ['rate' => $rows->pluck('rate')->all()])];

        return $this->figure([], [$this->table('prices', ['item' => 'text', 'unit' => 'unit', 'first' => 'rate', 'last' => 'rate', 'lowest' => 'rate', 'highest' => 'rate', 'cheapest' => 'text'], $each), $this->table('price_lines', ['date' => 'date', 'item' => 'text', 'name' => 'text', 'qty' => 'qty', 'unit' => 'unit', 'rate' => 'rate'], $rows->reverse()->map(fn (array $row): array => array_diff_key($row, ['item_id' => 1]))->all())], $charts, subtitle: $ask->period());
    }

    /** What the work should have taken, against what left the store. @return array<string, mixed> */
    public function wastage(Ask $ask): array
    {
        $used = [];
        foreach ($this->records('stock_move', $ask->project)->with('lines')->whereIn('data->type', ['issue', 'return'])->whereDate('on_date', '<=', $ask->to)->get() as $move) {
            foreach ($move->lines as $line) {
                $key = ($move->data['boq'] ?? '').'|'.$line->ref_id;
                $used[$key] = Num::sum([$used[$key] ?? 0, ($move->data['type'] === 'issue' ? 1 : -1) * $line->data['qty']], 3);
            }
        }
        $work = $this->by('subject_id', 'work', $ask, 'qty');
        $rows = [];
        $norms = $this->records('norm', $ask->project)->get();
        $names = $this->named([...$norms->pluck('ref_id')->all(), ...$norms->pluck('item_id')->all()]);
        foreach ($norms as $norm) {
            $done = $work[$norm->ref_id] ?? 0;
            $should = Num::round($done * $norm->data['per_unit'] * (1 + ($norm->data['waste'] ?? 0) / 100), 3);
            $real = $used[$norm->ref_id.'|'.$norm->item_id] ?? 0;
            $rows[] = ['about' => $names[$norm->ref_id]->title ?? '—', 'done' => $done, 'item' => $names[$norm->item_id]->title ?? '—', 'unit' => $names[$norm->item_id]->data['unit'] ?? null, 'should' => $should, 'used' => $real, 'more' => Num::sum([$real, -$should], 3), 'percent' => $should > 0 ? Num::round(($real - $should) / $should * 100, 1) : null, 'tone' => $should > 0 && $real > $should ? 'bad' : null, 'id' => $norm->id, 'href' => $this->link($norm)];
        }

        return $this->figure([], [$this->table('wastage', ['about' => 'text', 'done' => 'qty', 'item' => 'text', 'unit' => 'unit', 'should' => 'qty', 'used' => 'qty', 'more' => 'signed', 'percent' => 'percent'], $rows)], note: 'wastage');
    }

    /** @return array<string, mixed> */
    public function orders(Ask $ask): array
    {
        $rows = [];
        $orders = $this->records('order', $ask->project)->with('lines')->where('status', 'approved')->orderBy('due_on')->get();
        $names = $this->named([...$orders->pluck('party_id')->all(), ...$orders->flatMap(fn (Record $order) => $order->lines->pluck('ref_id'))->all()]);
        foreach ($orders as $order) {
            $came = Prefill::received($order->id);
            foreach ($order->lines as $line) {
                $rest = Num::round($line->data['qty'] - ($came[$line->ref_id] ?? 0), 3);
                if ($rest > 0) {
                    $late = ($order->data['delivery_on'] ?? null) !== null && $order->data['delivery_on'] < $this->today()->toDateString();
                    $rows[] = ['paper' => Kinds::code('order', $order->number), 'name' => $names[$order->party_id]->title ?? '—', 'item' => $names[$line->ref_id]->title ?? '—', 'ordered' => $line->data['qty'], 'came' => $came[$line->ref_id] ?? 0, 'left' => $rest, 'unit' => $line->data['unit'], 'delivery' => $order->data['delivery_on'], 'tone' => $late ? 'bad' : null, 'href' => $this->link($order)];
                }
            }
        }

        return $this->figure([$this->card('open_lines', count($rows), 'int'), $this->card('late', count(array_filter($rows, fn (array $row): bool => $row['tone'] !== null)), 'int', 'bad')], [$this->table('open_orders', ['paper' => 'text', 'name' => 'text', 'item' => 'text', 'ordered' => 'qty', 'came' => 'qty', 'left' => 'qty', 'unit' => 'unit', 'delivery' => 'date'], $rows)]);
    }

    /** The offers for one requisition side by side. @return array<string, mixed> */
    public function quotes(Ask $ask): array
    {
        if ($ask->subject?->kind !== 'requisition') {
            $counts = $this->records('quote', $ask->project)->whereNotNull('ref_id')->groupBy('ref_id')->selectRaw('ref_id, count(*) as n, min(amount) as best')->toBase()->get()->keyBy('ref_id');
            $rows = $this->records('requisition', $ask->project)->orderByDesc('on_date')->limit(100)->get()->map(fn (Record $one): array => ['paper' => Kinds::code('requisition', $one->number), 'about' => $this->title($one), 'date' => $one->data['date'], 'offers' => (int) ($counts[$one->id]->n ?? 0), 'lowest' => isset($counts[$one->id]) ? Num::round($counts[$one->id]->best) : null, 'href' => $this->more('quotes', $ask->project, $one->id)])->all();

            return $this->figure([], [$this->table('requisitions', ['paper' => 'text', 'about' => 'text', 'date' => 'date', 'offers' => 'int', 'lowest' => 'money'], $rows)], note: 'quotes');
        }
        $quotes = $this->records('quote')->with('lines')->where('ref_id', $ask->subject->id)->orderBy('amount')->get();
        $names = $this->named([...$quotes->pluck('party_id')->all(), ...$quotes->flatMap(fn (Record $quote) => $quote->lines->pluck('ref_id'))->all()]);
        $columns = [['key' => 'item', 'label' => self::say('columns.item'), 'type' => 'text'], ['key' => 'qty', 'label' => self::say('columns.qty'), 'type' => 'qty']];
        $rows = [];
        foreach ($quotes as $n => $quote) {
            $columns[] = ['key' => "q$n", 'label' => $names[$quote->party_id]->title ?? '—', 'type' => 'rate'];
            foreach ($quote->lines as $line) {
                $rows[$line->ref_id] = ($rows[$line->ref_id] ?? ['item' => $names[$line->ref_id]->title ?? '—', 'qty' => $line->data['qty']]) + ["q$n" => $line->data['rate']];
            }
        }
        $offers = $quotes->map(fn (Record $quote, int $n): array => ['name' => $names[$quote->party_id]->title ?? '—', 'transport' => $quote->data['transport'], 'amount' => $quote->amount, 'delivery' => $quote->data['delivery'], 'valid' => $quote->data['valid'], 'status' => $quote->status, 'reason' => $quote->data['reason'], 'tone' => $n === 0 ? 'good' : null, 'href' => $this->link($quote)])->all();

        return $this->figure([$this->card('lowest', $quotes->first()?->amount), $this->card('spread', $quotes->isEmpty() ? null : Num::sum([$quotes->last()->amount, -$quotes->first()->amount]))], [
            $this->table('offers', ['name' => 'text', 'transport' => 'money', 'amount' => 'money', 'delivery' => 'text', 'valid' => 'date', 'status' => 'status', 'reason' => 'text'], $offers), ['title' => self::say('tables.offer_rates'), 'columns' => $columns, 'rows' => array_values($rows), 'total' => null],
        ], subtitle: $this->title($ask->subject), note: 'quotes');
    }

    /** How much of a material is there now. */
    public static function left(string $item, ?string $project): int|float
    {
        return Num::round(Posting::query()->where('book', 'stock')->where('subject_id', $item)->where('project_id', $project)->sum('qty'), 3);
    }
}
