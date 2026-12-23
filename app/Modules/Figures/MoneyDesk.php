<?php

namespace App\Modules\Figures;

use App\Models\Posting;
use App\Models\Project;
use App\Models\Record;
use App\Modules\Companies\Tenant;
use App\Modules\Records\Compute;
use App\Modules\Records\Kinds;
use App\Modules\Records\Num;
use App\Modules\Records\Prefill;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Cash, debts, profit, budget, retention and taxes. */
final class MoneyDesk extends Desk
{
    /** Longest row of postings on one page. The Excel file has all. */
    public const MOST = 2000;

    public function __construct(Tenant $tenant, private Progress $progress)
    {
        parent::__construct($tenant);
    }

    /** @return array<string, mixed> */
    public function cashbook(Ask $ask): array
    {
        if ($ask->subject?->kind === 'account') {
            return $this->running('cash', $ask, 'came', 'went');
        }
        $rows = [];
        $before = new Ask($ask->project, $ask->from, $ask->from->subDay());
        [$old, $new] = [$this->by('subject_id', 'cash', $before), $this->by('subject_id', 'cash', $ask)];
        $moves = $this->books('cash', $ask)->whereDate('on_date', '>=', $ask->from)->groupBy('subject_id')->selectRaw('subject_id, sum(case when amount > 0 then amount else 0 end) as came, sum(case when amount < 0 then -amount else 0 end) as went')->toBase()->get()->keyBy('subject_id');
        foreach ($this->records('account')->orderBy('title')->get() as $account) {
            if ($ask->project !== null && ! isset($new[$account->id]) && $account->project_id !== $ask->project->id) {
                continue;
            }
            $rows[] = ['account' => $account->title, 'type' => $account->data['type'], 'before' => $old[$account->id] ?? 0, 'came' => Num::round($moves[$account->id]->came ?? 0), 'went' => Num::round($moves[$account->id]->went ?? 0), 'balance' => $new[$account->id] ?? 0, 'href' => $this->more('cashbook', $ask->project, $account->id)];
        }
        $waiting = $this->records('cheque', $ask->project)->where('status', 'waiting')->get();

        return $this->figure([
            $this->card('cash_now', Num::sum(array_column($rows, 'balance'))), $this->card('came', Num::sum(array_column($rows, 'came')), tone: 'good'), $this->card('went', Num::sum(array_column($rows, 'went'))),
            $this->card('cheques_out', Num::sum($waiting->filter(fn (Record $one): bool => $one->data['way'] === 'issued')->pluck('amount')), href: route('books', ['kind' => 'cheque'], false)), $this->card('cheques_in', Num::sum($waiting->filter(fn (Record $one): bool => $one->data['way'] === 'received')->pluck('amount'))),
        ], [$this->table('accounts', ['account' => 'text', 'type' => 'pick', 'before' => 'money', 'came' => 'money', 'went' => 'money', 'balance' => 'money'], $rows, ['before', 'came', 'went', 'balance'])], note: $ask->project === null ? null : 'project_cash');
    }

    /** @return array<string, mixed> */
    public function ledger(Ask $ask): array
    {
        if ($ask->subject !== null && in_array($ask->subject->kind, ['party', 'worker', 'staff'], true)) {
            return $this->running('party', $ask, 'we_owe', 'they_owe');
        }
        $balances = array_filter($this->by('subject_id', 'party', $ask), fn (int|float $sum): bool => $sum != 0);
        $people = $this->named(array_keys($balances));
        $rows = [];
        foreach ($balances as $id => $sum) {
            if (isset($people[$id])) {
                $rows[] = ['name' => $people[$id]->title, 'type' => $people[$id]->data['type'] ?? null, 'kind' => Kinds::name($people[$id]->kind), 'we_owe' => $sum > 0 ? $sum : null, 'they_owe' => $sum < 0 ? -$sum : null, 'href' => $this->more('ledger', $ask->project, $id)];
            }
        }
        usort($rows, fn (array $a, array $b): int => max($b['we_owe'], $b['they_owe']) <=> max($a['we_owe'], $a['they_owe']));

        return $this->figure([$this->card('they_owe', Num::sum(array_column($rows, 'they_owe')), tone: 'good'), $this->card('we_owe', Num::sum(array_column($rows, 'we_owe')), tone: 'bad')],
            [$this->table('balances', ['name' => 'text', 'kind' => 'text', 'type' => 'pick', 'they_owe' => 'money', 'we_owe' => 'money'], $rows, ['they_owe', 'we_owe'])], note: 'ledger');
    }

    /** One account or person, line by line with the balance after each. @return array<string, mixed> */
    private function running(string $book, Ask $ask, string $plus, string $minus): array
    {
        $before = Num::round($this->books($book, new Ask($ask->project, $ask->from, $ask->from->subDay()))->where('subject_id', $ask->subject->id)->sum('amount'));
        $balance = $before;
        $rows = [['date' => $ask->from->toDateString(), 'paper' => null, 'about' => self::say('columns.before'), $plus => null, $minus => null, 'balance' => $before]];
        $sums = [$plus => 0, $minus => 0];
        foreach ($this->books($book, $ask)->with('record')->where('subject_id', $ask->subject->id)->whereDate('on_date', '>=', $ask->from)->orderBy('on_date')->orderBy('id')->limit(self::MOST)->get() as $post) {
            $balance = Num::sum([$balance, $post->amount]);
            $side = $post->amount >= 0 ? $plus : $minus;
            $sums[$side] = Num::sum([$sums[$side], abs($post->amount)]);
            $rows[] = ['date' => $post->on_date->toDateString(), 'paper' => $post->record === null ? null : Kinds::code($post->record->kind, $post->record->number), 'about' => $this->about($post), $plus => $post->amount >= 0 ? $post->amount : null, $minus => $post->amount < 0 ? -$post->amount : null, 'balance' => $balance, 'href' => $post->record === null ? null : $this->link($post->record)];
        }
        $cards = $book === 'party'
            ? [$balance > 0 ? $this->card('we_owe', $balance, tone: 'bad') : $this->card('they_owe', -$balance, tone: 'good')] : [$this->card('cash_now', $balance)];
        $table = $this->table(null, ['date' => 'date', 'paper' => 'text', 'about' => 'text', $plus => 'money', $minus => 'money', 'balance' => 'signedmoney'], $rows);

        return $this->figure([...$cards, $this->card($plus === 'came' ? 'came' : 'added', $sums[$plus]), $this->card($plus === 'came' ? 'went' : 'taken', $sums[$minus])], [['total' => $sums + ['balance' => $balance]] + $table], subtitle: $ask->subject->title.' · '.$ask->period(), note: $book === 'party' ? 'ledger' : null);
    }

    private function about(Posting $post): string
    {
        $what = Kinds::option($post->category);
        $record = $post->record;

        return $record === null ? $what : trim(Kinds::name($record->kind).($what === '' || str_starts_with($what, 'records.') ? '' : " · $what").' · '.mb_strimwidth($this->title($record), 0, 80, '…'), ' ·');
    }

    /** Who owes how much for how long. Money that came in settles the oldest first. @return array<string, mixed> */
    public function dues(Ask $ask): array
    {
        $sides = [];
        foreach (['they_owe' => -1, 'we_owe' => 1] as $side => $sign) {
            $rows = [];
            foreach ($this->open($ask, $sign) as $id => $open) {
                $row = ['id' => $id, 'd30' => 0, 'd60' => 0, 'd90' => 0, 'older' => 0];
                foreach ($open as [$day, $amount]) {
                    $age = CarbonImmutable::parse($day)->diffInDays($ask->to);
                    $slot = $age <= 30 ? 'd30' : ($age <= 60 ? 'd60' : ($age <= 90 ? 'd90' : 'older'));
                    $row[$slot] = Num::sum([$row[$slot], $amount]);
                }
                $rows[] = $row + ['balance' => Num::sum(array_column($open, 1))];
            }
            $people = $this->named(array_column($rows, 'id'));
            $rows = array_map(fn (array $row): array => ['name' => $people[$row['id']]->title ?? '—', 'href' => $this->more('ledger', $ask->project, $row['id'])] + array_diff_key($row, ['id' => 1]), $rows);
            usort($rows, fn (array $a, array $b): int => $b['balance'] <=> $a['balance']);
            $sides[$side] = $rows;
        }
        $columns = ['name' => 'text', 'd30' => 'money', 'd60' => 'money', 'd90' => 'money', 'older' => 'money', 'balance' => 'money'];

        return $this->figure([
            $this->card('they_owe', Num::sum(array_column($sides['they_owe'], 'balance')), tone: 'good'), $this->card('late_90', Num::sum(array_column($sides['they_owe'], 'older')), tone: 'bad'), $this->card('we_owe', Num::sum(array_column($sides['we_owe'], 'balance'))),
        ], [$this->table('they_owe', $columns, $sides['they_owe'], array_keys(array_diff_key($columns, ['name' => 1]))), $this->table('we_owe', $columns, $sides['we_owe'], array_keys(array_diff_key($columns, ['name' => 1])))], note: 'dues');
    }

    /** What is still open, oldest first. @return array<string, list<array{string, int|float}>> */
    public function open(Ask $ask, int $sign): array
    {
        $all = [];
        foreach ($this->books('party', $ask)->whereNotNull('subject_id')->orderBy('on_date')->orderBy('id')->get(['subject_id', 'on_date', 'amount'])->groupBy('subject_id') as $id => $posts) {
            $sum = Num::sum($posts->pluck('amount'));
            if ($sum * $sign <= 0) {
                continue;
            }
            $settled = Num::sum($posts->filter(fn (Posting $post): bool => $post->amount * $sign < 0)->map(fn (Posting $post): float => abs($post->amount)));
            foreach ($posts as $post) {
                $amount = $post->amount * $sign;
                if ($amount <= 0) {
                    continue;
                }
                $rest = Num::round(max(0, $amount - $settled));
                $settled = max(0, $settled - $amount);
                if ($rest > 0) {
                    $all[$id][] = [$post->on_date->toDateString(), $rest];
                }
            }
        }

        return $all;
    }

    /** @return array<string, mixed> */
    public function profit(Ask $ask): array
    {
        $rows = [];
        foreach ($this->projects($ask) as $project) {
            $one = new Ask($project, $ask->from, $ask->to);
            [$income, $cost] = [$this->between('income', $one), $this->between('cost', $one)];
            $rows[] = ['project' => $this->nameOf($project), 'income' => $income, 'cost' => $cost, 'profit' => Num::sum([$income, -$cost]), 'percent' => $income > 0 ? Num::round(($income - $cost) / $income * 100, 1) : null, 'href' => $this->more('profit', $project)];
        }
        if ($ask->project === null && $this->tenant->seesEverything()) {
            [$income, $cost] = array_map(fn (string $book): int|float => Num::round(Posting::query()->where('book', $book)->whereNull('project_id')->whereDate('on_date', '>=', $ask->from)->whereDate('on_date', '<=', $ask->to)->sum('amount')), ['income', 'cost']);
            $rows[] = ['project' => self::say('columns.office'), 'income' => $income, 'cost' => $cost, 'profit' => Num::sum([$income, -$cost]), 'percent' => null, 'href' => null];
        }
        $parts = fn (string $book): array => array_map(fn (string $key, int|float $sum): array => ['category' => $key, 'amount' => $sum], array_keys($sums = $this->categories($book, $ask)), $sums);
        [$income, $cost] = [Num::sum(array_column($rows, 'income')), Num::sum(array_column($rows, 'cost'))];

        return $this->figure([$this->card('income', $income), $this->card('cost', $cost), $this->card('profit', Num::sum([$income, -$cost]), 'signedmoney', $income >= $cost ? 'good' : 'bad')], [
            $this->table('by_project', ['project' => 'text', 'income' => 'money', 'cost' => 'money', 'profit' => 'signedmoney', 'percent' => 'percent'], $rows, ['income', 'cost', 'profit']),
            $this->table('income_parts', ['category' => 'pick', 'amount' => 'signedmoney'], $parts('income'), ['amount']), $this->table('cost_parts', ['category' => 'pick', 'amount' => 'signedmoney'], $parts('cost'), ['amount']),
        ], [$this->months($ask)], note: 'profit', subtitle: $ask->period());
    }

    private function between(string $book, Ask $ask): int|float
    {
        return Num::round($this->books($book, $ask)->whereDate('on_date', '>=', $ask->from)->sum('amount'));
    }

    /** @return array<string, int|float> biggest first */
    public function categories(string $book, Ask $ask): array
    {
        $sums = $this->books($book, $ask)->whereDate('on_date', '>=', $ask->from)->groupBy('category')->selectRaw('category as k, sum(amount) as v')->toBase()->pluck('v', 'k')->map(fn (mixed $sum) => Num::round($sum))->all();
        arsort($sums);

        return $sums;
    }

    /** Income and cost of the last months. @return array<string, mixed> */
    public function months(Ask $ask, int $many = 6): array
    {
        $labels = $income = $cost = [];
        for ($n = $many - 1; $n >= 0; $n--) {
            $month = $ask->to->startOfMonth()->subMonthsNoOverflow($n);
            $labels[] = $month->format('Y-m');
            $one = new Ask($ask->project, $month, $month->endOfMonth()->min($ask->to));
            $income[] = $this->between('income', $one);
            $cost[] = $this->between('cost', $one);
        }

        return $this->chart('months', 'bar', $labels, ['income' => $income, 'cost' => $cost]);
    }

    /** @return array<string, mixed> */
    public function budget(Ask $ask): array
    {
        $rows = [];
        foreach ($this->projects($ask) as $project) {
            $spent = $this->books('cost', new Ask($project, $ask->from, $ask->to))->groupBy('category', 'phase_id')->selectRaw('category, phase_id, sum(amount) as v')->toBase()->get();
            $budgets = $this->records('budget', $project)->get();
            $phases = $this->named($budgets->pluck('data.phase')->filter()->all());
            foreach ($budgets as $budget) {
                $phase = $budget->data['phase'] ?? null;
                $sum = Num::sum($spent->where('category', $budget->data['category'])->when($phase !== null, fn (Collection $list) => $list->where('phase_id', $phase))->pluck('v'));
                $rows[] = ['project' => $project->code, 'category' => $budget->data['category'], 'phase' => $phases[$phase]->title ?? null, 'budget' => $budget->amount, 'cost' => $sum, 'left' => Num::sum([$budget->amount, -$sum]), 'percent' => $budget->amount > 0 ? Num::round($sum / $budget->amount * 100, 1) : null, 'id' => $budget->id, 'href' => $this->link($budget)];
            }
        }
        $over = count(array_filter($rows, fn (array $row): bool => ($row['percent'] ?? 0) > 100));

        return $this->figure([$this->card('budget', Num::sum(array_column($rows, 'budget'))), $this->card('spent', Num::sum(array_column($rows, 'cost'))), $this->card('over_budget', $over, 'int', $over > 0 ? 'bad' : 'good')],
            [$this->table('budget', ['project' => 'text', 'category' => 'pick', 'phase' => 'text', 'budget' => 'money', 'cost' => 'money', 'left' => 'signedmoney', 'percent' => 'percent'], $rows, ['budget', 'cost', 'left'])], note: 'budget');
    }

    /** What the work will cost in the end when it goes on as until now. @return array<string, mixed> */
    public function finalCost(Ask $ask): array
    {
        $rows = [];
        foreach ($this->projects($ask) as $project) {
            $rows[] = $this->forecast($project) + ['href' => $this->more('project', $project)];
        }

        return $this->figure([], [$this->table('final_cost', ['project' => 'text', 'contract' => 'money', 'done' => 'percent', 'cost' => 'money', 'final_cost' => 'money', 'final_profit' => 'signedmoney', 'final_percent' => 'percent'], $rows, ['contract', 'cost'])], note: 'final_cost');
    }

    /** @return array<string, mixed> */
    public function forecast(Project $project): array
    {
        $cost = $this->total('cost', new Ask($project, $this->today(), $this->today()));
        $done = $this->progress->of($project)['done'];
        [$contract] = $this->contractValue($project);
        // Below five in a hundred the sum says more about luck than about the work.
        $final = $done === null || $done < 5 ? null : Num::round($cost / $done * 100);

        return ['project' => $this->nameOf($project), 'contract' => $contract ?: null, 'done' => $done, 'cost' => $cost, 'final_cost' => $final, 'final_profit' => $final === null || $contract == 0 ? null : Num::sum([$contract, -$final]), 'final_percent' => $final === null || $contract == 0 ? null : Num::round(($contract - $final) / $contract * 100, 1)];
    }

    /** Money that is known to come and go in the next 90 days. @return array<string, mixed> */
    public function cashForecast(Ask $ask): array
    {
        $today = $this->today();
        $now = $this->total('cash', new Ask($ask->project, $today, $today));
        $items = [];
        $add = function (?string $day, int|float $amount, Record $record, string $what) use (&$items, $today): void {
            if ($day !== null && $amount != 0 && $day <= $today->addDays(90)->toDateString()) {
                // What is late is expected now.
                $items[] = ['date' => max($day, $today->toDateString()), 'about' => self::say("columns.$what").' · '.$this->title($record), 'came' => $amount > 0 ? $amount : null, 'went' => $amount < 0 ? -$amount : null, 'href' => $this->link($record)];
            }
        };
        foreach ($this->records('cheque', $ask->project)->where('status', 'waiting')->get() as $cheque) {
            $add($cheque->data['cash_on'], $cheque->data['way'] === 'received' ? $cheque->amount : -$cheque->amount, $cheque, 'cheque');
        }
        foreach ($this->records('payment', $ask->project)->where('status', 'approved')->get() as $payment) {
            $add($payment->data['date'], -$payment->amount, $payment, 'payment');
        }
        foreach ($this->records('bill', $ask->project)->where('status', 'certified')->get() as $bill) {
            $add($bill->data['due_on'] ?? $bill->data['date'], $this->unpaid($bill), $bill, 'bill');
        }
        foreach ([['invoice', 'issued'], ['sale', 'active']] as [$kind, $status]) {
            foreach ($this->records($kind, $ask->project)->with('lines')->where('status', $status)->get() as $paper) {
                foreach ($this->instalments($paper) as $one) {
                    $add($one['due'], $one['left'], $paper, 'instalment');
                }
            }
        }
        foreach ($this->records('order', $ask->project)->with('lines')->where('status', 'approved')->get() as $order) {
            $came = Prefill::received($order->id);
            $rest = Num::sum($order->lines->map(fn ($line): int|float => Num::times(max(0, $line->data['qty'] - ($came[$line->ref_id] ?? 0)), $line->data['rate'])));
            $add($order->data['delivery_on'] ?? $today->toDateString(), -$rest, $order, 'order');
        }
        usort($items, fn (array $a, array $b): int => $a['date'] <=> $b['date']);
        $labels = $line = [];
        $periods = [];
        foreach ([30, 60, 90] as $days) {
            $soon = array_filter($items, fn (array $item): bool => $item['date'] <= $today->addDays($days)->toDateString());
            $periods[] = ['days' => $days, 'came' => $in = Num::sum(array_column($soon, 'came')), 'went' => $out = Num::sum(array_column($soon, 'went')), 'balance' => Num::sum([$now, $in, -$out])];
        }
        for ($week = 0; $week <= 13; $week++) {
            $day = $today->addWeeks($week)->toDateString();
            $labels[] = $day;
            $line[] = Num::sum([$now, ...array_map(fn (array $item): int|float => ($item['came'] ?? 0) - ($item['went'] ?? 0), array_filter($items, fn (array $item): bool => $item['date'] <= $day))]);
        }
        $lowest = min($line);

        return $this->figure([$this->card('cash_now', $now), $this->card('lowest', $lowest, 'signedmoney', $lowest < 0 ? 'bad' : 'good')], [
            $this->table('cash_periods', ['days' => 'int', 'came' => 'money', 'went' => 'money', 'balance' => 'signedmoney'], $periods), $this->table('cash_items', ['date' => 'date', 'about' => 'text', 'came' => 'money', 'went' => 'money'], $items, ['came', 'went']),
        ], [$this->chart('cash_line', 'line', $labels, ['balance' => $line])], note: 'cash_forecast');
    }

    /** What is still open of a bill: receipts that name it are taken off. */
    public function unpaid(Record $paper): int|float
    {
        return Num::round(max(0, $paper->amount - $this->receivedFor($paper)));
    }

    public function receivedFor(Record $paper): int|float
    {
        return Num::sum(Record::query()->where('kind', 'collection')->where('ref_id', $paper->id)->get()->flatMap(fn (Record $one): array => [$one->data['amount'], $one->data['tds'] ?? 0, $one->data['vds'] ?? 0]));
    }

    /** The plan of an invoice or a sale, with what came in counted from the first instalment on. @return list<array{title: string, due: string|null, amount: int|float, left: int|float}> */
    public function instalments(Record $paper): array
    {
        $paid = $this->receivedFor($paper);
        $plan = $paper->lines->where('part', 'plan')->map(fn ($line): array => ['title' => $line->data['title'], 'due' => $line->data['due'], 'amount' => $line->data['amount']])->sortBy('due')->values()->all()
            ?: [['title' => $this->title($paper), 'due' => $paper->data['due_on'] ?? $paper->data['date'], 'amount' => $paper->amount]];
        foreach ($plan as &$one) {
            $take = min($paid, $one['amount']);
            $paid = Num::sum([$paid, -$take]);
            $one['left'] = Num::sum([$one['amount'], -$take]);
        }

        return $plan;
    }

    /** @return array<string, mixed> */
    public function retention(Ask $ask): array
    {
        $rows = [];
        foreach (['retention_due' => 'kept_from_us', 'retention_held' => 'kept_by_us'] as $book => $side) {
            foreach ($this->projects($ask) as $project) {
                $contract = Record::query()->where('kind', 'contract')->where('project_id', $project->id)->first();
                $sums = array_filter($this->by('subject_id', $book, new Ask($project, $ask->from, $ask->to)), fn (int|float $sum): bool => $sum != 0);
                $people = $this->named(array_keys($sums));
                foreach ($sums as $id => $sum) {
                    $rows[$side][] = ['project' => $project->code, 'name' => $people[$id]->title ?? '—', 'amount' => $sum, 'release' => Compute::liabilityEnds($contract), 'href' => $this->more('ledger', $project, $id)];
                }
            }
        }
        $columns = ['project' => 'text', 'name' => 'text', 'amount' => 'money', 'release' => 'date'];

        return $this->figure([$this->card('kept_from_us', Num::sum(array_column($rows['kept_from_us'] ?? [], 'amount')), tone: 'good'), $this->card('kept_by_us', Num::sum(array_column($rows['kept_by_us'] ?? [], 'amount')))],
            [$this->table('kept_from_us', $columns, $rows['kept_from_us'] ?? [], ['amount']), $this->table('kept_by_us', $columns, $rows['kept_by_us'] ?? [], ['amount'])], note: 'retention');
    }

    /** @return array<string, mixed> */
    public function tax(Ask $ask): array
    {
        $left = array_replace(array_fill_keys(['tds_client', 'vds_client', 'tds_payable', 'vds_payable', 'vat_out'], 0), $this->by('category', 'tax', $ask));
        $rows = $this->books('tax', $ask)->with('record')->whereDate('on_date', '>=', $ask->from)->orderBy('on_date')->orderBy('id')->limit(self::MOST)->get()->map(fn (Posting $post): array => [
            'date' => $post->on_date->toDateString(), 'paper' => $post->record === null ? null : Kinds::code($post->record->kind, $post->record->number), 'what' => self::say("cards.{$post->category}"), 'name' => $post->record === null ? '—' : $this->title($post->record), 'cut' => $post->amount > 0 ? $post->amount : null, 'settled' => $post->amount < 0 ? -$post->amount : null, 'href' => $post->record === null ? null : $this->link($post->record),
        ])->all();
        $papers = $this->records('tax_paper', $ask->project)->whereDate('on_date', '>=', $ask->from)->whereDate('on_date', '<=', $ask->to)->orderBy('on_date')->get()->map(fn (Record $paper): array => ['date' => $paper->data['date'], 'type' => $paper->data['type'], 'number' => $paper->data['number'], 'amount' => $paper->amount, 'href' => $this->link($paper)])->all();

        return $this->figure(array_map(fn (string $name): array => $this->card($name, $left[$name], 'signedmoney', in_array($name, ['tds_payable', 'vds_payable', 'vat_out'], true) && $left[$name] > 0 ? 'bad' : null), array_keys($left)), [
            $this->table('tax_lines', ['date' => 'date', 'paper' => 'text', 'what' => 'text', 'name' => 'text', 'cut' => 'money', 'settled' => 'money'], $rows, ['cut', 'settled']), $this->table('tax_papers', ['date' => 'date', 'type' => 'pick', 'number' => 'text', 'amount' => 'money'], $papers, ['amount']),
        ], note: 'tax', subtitle: $ask->period());
    }

    /** @return array<string, mixed> */
    public function partners(Ask $ask): array
    {
        $profit = Num::sum([$this->total('income', $ask), -$this->total('cost', $ask)]);
        $sums = $this->books('capital', $ask)->groupBy('subject_id', 'category')->selectRaw('subject_id, category, sum(amount) as v')->toBase()->get()->groupBy('subject_id');
        $rows = [];
        foreach ($this->records('party')->where('data->type', 'partner')->orderBy('title')->get() as $partner) {
            $mine = fn (string $type): int|float => Num::round(abs((float) (($sums[$partner->id] ?? collect())->firstWhere('category', $type)->v ?? 0)));
            $share = $partner->data['share'] ?? null;
            $due = $share === null ? null : Num::percent($profit, $share);
            $rows[] = ['name' => $partner->title, 'invested' => $mine('invest'), 'withdrawn' => $mine('withdraw'), 'share' => $share, 'profit_share' => $due, 'profit_paid' => $mine('profit'), 'balance' => Num::sum([$mine('invest'), -$mine('withdraw'), $due ?? 0, -$mine('profit')]), 'href' => $this->link($partner)];
        }

        return $this->figure([$this->card('profit', $profit, 'signedmoney', $profit >= 0 ? 'good' : 'bad'), $this->card('invested', Num::sum(array_column($rows, 'invested')))],
            [$this->table('partners', ['name' => 'text', 'invested' => 'money', 'withdrawn' => 'money', 'share' => 'percent', 'profit_share' => 'signedmoney', 'profit_paid' => 'money', 'balance' => 'signedmoney'], $rows, ['invested', 'withdrawn', 'profit_share', 'profit_paid', 'balance'])], note: 'partners');
    }

    /** Contract, extra work, bills, cuts and what came in, on one page. @return array<string, mixed> */
    public function finalAccount(Ask $ask): array
    {
        if ($ask->project === null) {
            return $this->figure([], [$this->table('choose', ['project' => 'text'], $this->projects($ask)->map(fn (Project $one): array => ['project' => $this->nameOf($one), 'href' => $this->more('final_account', $one)])->all())], note: 'choose');
        }
        [$contract, $extra] = $this->contractValue($ask->project);
        $bills = $this->records('bill', $ask->project)->whereIn('status', ['certified', 'paid'])->orderBy('on_date')->orderBy('number')->get();
        $sum = fn (string $field): int|float => Num::sum($bills->map(fn (Record $bill): mixed => $bill->data[$field] ?? 0));
        $adjusted = Num::round($this->records('price_adjustment', $ask->project)->where('status', 'approved')->sum('amount'));
        $received = Num::sum($this->records('collection', $ask->project)->whereIn('data->purpose', ['for_bill', 'advance', 'retention'])->pluck('amount'));
        $lines = [['contract_first', Num::sum([$contract, -$extra])], ['extra_work', $extra], ['price_adjusted', $adjusted], ['contract_now', Num::sum([$contract, $adjusted])], ['billed', $sum('gross')], ['retention_cut', -$sum('retention_amount')], ['tds_cut', -$sum('tds_amount')], ['vds_cut', -$sum('vds_amount')], ['other_cut', -$sum('other_cut')], ['received', $received],
            ['still_due', -Num::round($this->books('party', $ask)->whereIn('subject_id', $bills->pluck('party_id')->unique())->sum('amount'))], ['retention_left', $this->total('retention_due', $ask)]];

        return $this->figure([$this->card('contract_now', $lines[3][1]), $this->card('billed', $lines[4][1]), $this->card('received', $received, tone: 'good'), $this->card('still_due', $lines[10][1], 'signedmoney')], [
            $this->table('final_account', ['what' => 'text', 'amount' => 'signedmoney'], array_map(fn (array $line): array => ['what' => self::say("cards.$line[0]"), 'amount' => $line[1]], $lines)),
            $this->table('bills', ['date' => 'date', 'paper' => 'text', 'gross' => 'money', 'cuts' => 'money', 'amount' => 'money', 'status' => 'status'], $bills->map(fn (Record $bill): array => ['date' => $bill->data['date'], 'paper' => Kinds::code('bill', $bill->number), 'gross' => $bill->data['gross'], 'cuts' => Num::sum([$bill->data['gross'], -$bill->amount]), 'amount' => $bill->amount, 'status' => $bill->status, 'href' => $this->link($bill)])->all(), ['gross', 'cuts', 'amount']),
        ], subtitle: $this->nameOf($ask->project));
    }

    /** Flats, buyers and instalments. @return array<string, mixed> */
    public function flats(Ask $ask): array
    {
        $today = $this->today()->toDateString();
        $sales = $this->records('sale', $ask->project)->with('lines')->whereIn('status', ['active', 'handed_over'])->get()->keyBy('ref_id');
        $buyers = $this->named($sales->pluck('party_id')->all());
        $rows = $late = [];
        foreach ($this->records('unit', $ask->project)->orderBy('title')->get() as $unit) {
            $sale = $sales[$unit->id] ?? null;
            $paid = $sale === null ? null : $this->receivedFor($sale);
            $rows[] = ['unit' => $unit->title, 'holder' => $unit->data['holder'], 'status' => $unit->status, 'buyer' => $sale === null ? null : ($buyers[$sale->party_id]->title ?? '—'), 'price' => $sale->amount ?? $unit->data['price'], 'received' => $paid, 'left' => $sale === null ? null : Num::sum([$sale->amount, -$paid]), 'href' => $this->link($sale ?? $unit)];
            foreach ($sale === null ? [] : $this->instalments($sale) as $one) {
                if ($one['left'] > 0 && $one['due'] <= $today) {
                    $late[] = ['unit' => $unit->title, 'buyer' => $buyers[$sale->party_id]->title ?? '—', 'about' => $one['title'], 'date' => $one['due'], 'left' => $one['left'], 'href' => $this->link($sale)];
                }
            }
        }
        $company = array_filter($rows, fn (array $row): bool => $row['holder'] === 'company_share');

        return $this->figure([$this->card('flats', count($rows), 'int'), $this->card('company_flats', count($company), 'int'), $this->card('sold', count(array_filter($rows, fn (array $row): bool => $row['status'] === 'sold')), 'int', 'good'), $this->card('received', Num::sum(array_column($rows, 'received')), tone: 'good'), $this->card('late_instalments', Num::sum(array_column($late, 'left')), tone: 'bad')], [
            $this->table('late_instalments', ['unit' => 'text', 'buyer' => 'text', 'about' => 'text', 'date' => 'date', 'left' => 'money'], $late, ['left']),
            $this->table('flats', ['unit' => 'text', 'holder' => 'pick', 'status' => 'status', 'buyer' => 'text', 'price' => 'money', 'received' => 'money', 'left' => 'money'], $rows, ['received', 'left']),
        ]);
    }
}
