<?php

namespace App\Modules\Figures;

use App\Models\DailyLog;
use App\Models\LogItem;
use App\Models\Project;
use App\Models\Record;
use App\Modules\Billing\Plans;
use App\Modules\Companies\Tenant;
use App\Modules\Records\Kinds;
use App\Modules\Records\Num;
use Carbon\CarbonImmutable;

/** The first look: how the company is doing, how a project is doing, and what waits for this person. */
final class HomeDesk extends Desk
{
    public function __construct(Tenant $tenant, private Progress $progress, private MoneyDesk $money, private SiteDesk $site, private StoreDesk $store, private Plans $plans)
    {
        parent::__construct($tenant);
    }

    private function has(string $part): bool
    {
        return $this->plans->has($this->tenant->company(), $part);
    }

    /** @return array<string, mixed> */
    public function overview(Ask $ask): array
    {
        $today = $this->today();
        $month = new Ask($ask->project, $today->startOfMonth(), $today);
        $cards = $charts = $rows = [];
        $projects = $this->projects($ask);
        $logs = DailyLog::query()->whereIn('project_id', $projects->pluck('id'));
        $in = (clone $logs)->whereDate('log_date', $today)->whereIn('status', ['pending_approval', 'approved'])->distinct()->count('project_id');
        $cards[] = $this->card('logs_today', "$in/{$projects->count()}", 'text', $in < $projects->count() ? null : 'good', route('history', absolute: false));
        $cards[] = $this->card('logs_waiting', (clone $logs)->where('status', 'pending_approval')->count(), 'int', href: route('history', ['status' => 'pending_approval'], false));
        $people = LogItem::query()->where('section', 'manpower')->whereIn('daily_log_id', (clone $logs)->whereDate('log_date', $today)->whereIn('status', ['pending_approval', 'approved'])->select('id'))->get()->sum(fn (LogItem $one): int|float => (float) ($one->data['count'] ?? 0));
        $cards[] = $this->card('people_today', $in === 0 ? null : (int) $people, 'int');
        if ($this->seesMoney()) {
            $balances = $this->by('subject_id', 'party', $ask);
            $cards[] = $this->card('cash_now', $this->total('cash', $ask), href: $this->more('cashbook', $ask->project));
            $cards[] = $this->card('they_owe', -Num::sum(array_filter($balances, fn (int|float $sum): bool => $sum < 0)), tone: 'good', href: $this->more('dues', $ask->project));
            $cards[] = $this->card('we_owe', Num::sum(array_filter($balances, fn (int|float $sum): bool => $sum > 0)), tone: 'bad', href: $this->more('dues', $ask->project));
            $cards[] = $this->card('spent_month', Num::sum($this->money->categories('cost', $month)), href: $this->more('cashbook', $ask->project));
            if ($this->has('profit')) {
                $cards[] = $this->card('profit', $profit = Num::sum([$this->total('income', $ask), -$this->total('cost', $ask)]), 'signedmoney', $profit >= 0 ? 'good' : 'bad', $this->more('profit', $ask->project));
            }
            $charts[] = $this->money->months($ask);
            $costs = $this->money->categories('cost', $month);
            if ($costs !== []) {
                $charts[] = $this->chart('cost_month', 'bar', array_map(Kinds::option(...), array_keys($costs)), ['cost' => array_values($costs)]);
            }
            if ($this->has('forecast')) {
                $charts[] = $this->money->cashForecast($ask)['charts'][0];
            }
        }
        if ($this->tenant->can('store.see') && $this->has('stock')) {
            $low = count(array_filter($this->store->rows($ask), fn (array $row): bool => $row['is_low']));
            $cards[] = $this->card('low', $low, 'int', $low > 0 ? 'bad' : 'good', $this->more('stock', $ask->project));
        }
        foreach ($projects as $project) {
            $now = $this->has('schedule') ? $this->progress->of($project) : ['done' => null, 'planned' => $this->progress->time($project, $today)];
            $row = ['project' => $this->nameOf($project), 'planned' => $now['planned'], 'done' => $now['done'], 'last_log' => DailyLog::query()->where('project_id', $project->id)->whereIn('status', ['pending_approval', 'approved'])->max('log_date')];
            $row['last_log'] = $row['last_log'] === null ? null : substr((string) $row['last_log'], 0, 10);
            if ($this->seesMoney()) {
                $row['cost'] = $this->total('cost', new Ask($project, $ask->from, $ask->to));
                $row['budget'] = $this->has('budget') ? (Num::sum($this->records('budget', $project)->pluck('amount')) ?: null) : null;
            }
            if ($this->has('risk')) {
                $risk = $this->signal($project);
                $row += ['risk' => self::say("risk.{$risk['level']}"), 'tone' => ['high' => 'bad', 'middle' => 'warn', 'low' => 'good'][$risk['level']]];
            }
            $rows[] = $row + ['href' => route('projects.show', $project, false)];
        }

        return $this->figure($cards, [$this->table('projects', ['project' => 'text', 'planned' => 'percent', 'done' => 'percent', 'last_log' => 'date'] + ($this->seesMoney() ? ($this->has('budget') ? ['budget' => 'money'] : []) + ['cost' => 'money'] : []) + ($this->has('risk') ? ['risk' => 'text'] : []), $rows)], $charts);
    }

    /** @return array<string, mixed> */
    public function project(Ask $ask): array
    {
        if ($ask->project === null) {
            return $this->overview($ask);
        }
        $project = $ask->project;
        $today = $this->today();
        [$starts, $ends] = $this->progress->dates($project);
        $now = $this->progress->of($project);
        $left = $ends === null ? null : (int) $today->diffInDays(CarbonImmutable::parse($ends, 'Asia/Dhaka'), false);
        $cards = [$this->card('done', $now['done'], 'percent'), $this->card('planned', $now['planned'], 'percent'), $this->card('time_used', $this->progress->time($project, $today), 'percent'), $this->card('days_left', $left, 'int', $left !== null && $left < 0 ? 'bad' : null)];
        $tables = $charts = [];
        if ($this->seesMoney()) {
            [$contract] = $this->contractValue($project);
            $cards = [...$cards, $this->card('contract_now', $contract ?: null), $this->card('income', $income = $this->total('income', $ask)), $this->card('cost', $cost = $this->total('cost', $ask), href: $this->more('cashbook', $project))];
            if ($this->has('profit')) {
                $cards[] = $this->card('profit', $profit = Num::sum([$income, -$cost]), 'signedmoney', $profit >= 0 ? 'good' : 'bad', $this->more('profit', $project));
            }
            $costs = $this->money->categories('cost', new Ask($project, CarbonImmutable::parse('2000-01-01'), $today));
            $charts[] = $this->chart('cost_parts', 'bar', array_map(Kinds::option(...), array_keys($costs)), ['cost' => array_values($costs)]);
            $charts[] = $this->money->months($ask);
        }
        if ($this->has('risk')) {
            $risk = $this->signal($project);
            $cards[] = $this->card('risk', self::say("risk.{$risk['level']}"), 'text', ['high' => 'bad', 'middle' => 'warn', 'low' => 'good'][$risk['level']], $this->more('risk', $project));
        }
        $open = [];
        foreach (['snag' => ['open', 'doing', 'fixed'], 'issue' => ['open', 'doing'], 'task' => ['open', 'doing'], 'rfi' => ['open'], 'milestone' => ['planned'], 'requisition' => ['submitted'], 'client_request' => ['sent']] as $kind => $statuses) {
            if ($this->has($kind) && $this->tenant->can(Kinds::get($kind)['see'])) {
                $all = $this->records($kind, $project)->whereIn('status', $statuses);
                $open[] = ['what' => (string) __("records.many.$kind"), 'open' => (clone $all)->count(), 'late' => $late = (clone $all)->whereNotNull('due_on')->whereDate('due_on', '<', $today)->count(), 'tone' => $late > 0 ? 'bad' : null, 'href' => route('books', ['kind' => $kind, 'project_id' => $project->id], false)];
            }
        }
        $tables[] = $this->table('open_things', ['what' => 'text', 'open' => 'int', 'late' => 'int'], $open);

        return $this->figure($cards, $tables, $charts, subtitle: $this->nameOf($project).($starts === null ? '' : " · $starts – ".($ends ?? '')));
    }

    /** All projects side by side. @return array<string, mixed> */
    public function compare(Ask $ask): array
    {
        $rows = $this->projects($ask)->map(function (Project $project) use ($ask): array {
            $one = new Ask($project, $ask->from, $ask->to);
            [$contract] = $this->contractValue($project);
            [$income, $cost] = [$this->total('income', $one), $this->total('cost', $one)];
            $now = $this->progress->of($project);
            $due = -Num::sum(array_filter($this->by('subject_id', 'party', $one), fn (int|float $sum): bool => $sum < 0));

            return ['project' => $this->nameOf($project), 'contract' => $contract ?: null, 'planned' => $now['planned'], 'done' => $now['done'], 'income' => $income, 'cost' => $cost, 'profit' => Num::sum([$income, -$cost]), 'percent' => $income > 0 ? Num::round(($income - $cost) / $income * 100, 1) : null, 'they_owe' => $due, 'open_snags' => $this->records('snag', $project)->where('status', '!=', 'closed')->count(), 'href' => route('projects.show', $project, false)];
        });

        return $this->figure([], [$this->table('compare', ['project' => 'text', 'contract' => 'money', 'planned' => 'percent', 'done' => 'percent', 'income' => 'money', 'cost' => 'money', 'profit' => 'signedmoney', 'percent' => 'percent', 'they_owe' => 'money', 'open_snags' => 'int'], $rows->sortByDesc('profit')->values()->all(), ['contract', 'income', 'cost', 'profit', 'they_owe'])],
            [$this->chart('compare', 'bar', $rows->map(fn (array $row): string => explode(' · ', $row['project'])[0])->all(), ['income' => $rows->pluck('income')->all(), 'cost' => $rows->pluck('cost')->all()])]);
    }

    /** @return array<string, mixed> */
    public function risk(Ask $ask): array
    {
        $rows = [];
        foreach ($this->projects($ask) as $project) {
            $risk = $this->signal($project);
            foreach ($risk['reasons'] ?: [self::say('risk.none')] as $n => $reason) {
                $rows[] = ['project' => $n === 0 ? $this->nameOf($project) : '', 'risk' => $n === 0 ? self::say("risk.{$risk['level']}") : '', 'reason' => $reason, 'tone' => ['high' => 'bad', 'middle' => 'warn', 'low' => 'good'][$risk['level']], 'href' => route('projects.show', $project, false)];
            }
        }

        return $this->figure([], [$this->table('risk', ['project' => 'text', 'risk' => 'text', 'reason' => 'text'], $rows)], note: 'risk');
    }

    /** Points for what usually goes wrong first. Each one says its reason. @return array{level: string, reasons: list<string>} */
    public function signal(Project $project): array
    {
        $today = $this->today();
        $points = 0;
        $reasons = [];
        $see = function (int $many, string $reason, array $values = []) use (&$points, &$reasons): void {
            $points += $many;
            $reasons[] = self::say("risk.$reason", $values);
        };
        $now = $this->progress->of($project);
        if ($now['done'] !== null && $now['planned'] !== null && ($gap = Num::round($now['planned'] - $now['done'], 1)) >= 5) {
            $see($gap >= 15 ? 3 : ($gap >= 10 ? 2 : 1), 'behind', ['n' => $gap]);
        }
        if ($this->seesMoney()) {
            $end = $this->money->forecast($project);
            if ($end['final_percent'] !== null && $end['final_percent'] < 5) {
                $see($end['final_percent'] < 0 ? 3 : 2, $end['final_percent'] < 0 ? 'loss' : 'thin', ['n' => abs($end['final_percent'])]);
            }
            if ($this->has('budget')) {
                $over = array_filter($this->money->budget(new Ask($project, $today, $today))['tables'][0]['rows'], fn (array $row): bool => ($row['percent'] ?? 0) > 100);
                if ($over !== []) {
                    $see(2, 'budget', ['n' => count($over)]);
                }
            }
            $old = Num::sum(array_merge(...array_values(array_map(fn (array $open): array => array_map(fn (array $one): int|float => CarbonImmutable::parse($one[0], 'Asia/Dhaka')->diffInDays($today) > 60 ? $one[1] : 0, $open), $this->money->open(new Ask($project, $today, $today), -1))) ?: [[]]));
            if ($old > 0) {
                $see(1, 'late_money', ['n' => number_format($old)]);
            }
        }
        $late = Record::query()->whereIn('kind', ['snag', 'task', 'issue', 'milestone', 'rfi'])->where('project_id', $project->id)->whereIn('status', ['open', 'doing', 'planned'])->whereNotNull('due_on')->whereDate('due_on', '<', $today)->count();
        if ($late > 0) {
            $see($late > 5 ? 2 : 1, 'late_things', ['n' => $late]);
        }
        $last = DailyLog::query()->where('project_id', $project->id)->whereIn('status', ['pending_approval', 'approved'])->max('log_date');
        if ($last !== null && ($days = (int) CarbonImmutable::parse(substr((string) $last, 0, 10), 'Asia/Dhaka')->diffInDays($today)) > 3) {
            $see(1, 'no_logs', ['n' => $days]);
        }
        $ends = $this->progress->dates($project)[1];
        if ($ends !== null && $ends < $today->toDateString() && ($now['done'] ?? 0) < 100) {
            $see(3, 'over_time');
        }

        return ['level' => $points >= 4 ? 'high' : ($points >= 2 ? 'middle' : 'low'), 'reasons' => $reasons];
    }

    /** What waits for this person today. @return array<string, mixed> */
    public function todo(Ask $ask): array
    {
        $me = $this->tenant->user()?->id;
        $today = $this->today()->toDateString();
        $rows = [];
        $projects = $this->projects($ask)->keyBy('id');
        $add = function (string $what, Record $one) use (&$rows, $today, $projects): void {
            $due = $one->due_on?->toDateString();
            $rows[$one->id] ??= ['what' => self::say("todo.$what"), 'about' => Kinds::name($one->kind).' · '.$this->title($one), 'project' => $projects[$one->project_id]->code ?? null, 'date' => $due, 'tone' => $due !== null && $due < $today ? 'bad' : null, 'href' => $this->link($one)];
        };
        foreach (Kinds::all() as $kind => $it) {
            if ($it['steps']['decide'] !== [] && $this->tenant->can($it['approve']) && $this->has($kind)) {
                foreach ($this->records($kind, $ask->project)->where('status', 'submitted')->when(in_array($it['flow'], ['count', 'check'], true), fn ($q) => $q->where('created_by', '!=', $me))->orderBy('on_date')->limit(30)->get() as $one) {
                    $add('approve', $one);
                }
            }
        }
        foreach ($this->records('task', $ask->project)->whereIn('status', ['open', 'doing'])->where('data->person', $me)->orderBy('due_on')->limit(50)->get() as $one) {
            $add('do', $one);
        }
        foreach (['snag' => ['open', 'doing'], 'defect' => ['open', 'doing'], 'issue' => ['open', 'doing'], 'safety' => ['open', 'doing']] as $kind => $statuses) {
            foreach ($this->records($kind, $ask->project)->whereIn('status', $statuses)->where('data->person', $me)->orderBy('due_on')->limit(30)->get() as $one) {
                $add('do', $one);
            }
        }
        if ($this->tenant->can('plan.write')) {
            foreach (['milestone' => ['planned'], 'rfi' => ['open'], 'lab_test' => ['open'], 'document' => ['open'], 'security' => ['active']] as $kind => $statuses) {
                if ($this->has($kind) && $this->tenant->can(Kinds::get($kind)['see'])) {
                    foreach ($this->records($kind, $ask->project)->whereIn('status', $statuses)->whereNotNull('due_on')->whereDate('due_on', '<=', $this->today()->addDays(7))->orderBy('due_on')->limit(30)->get() as $one) {
                        $add('look', $one);
                    }
                }
            }
        }
        if ($this->seesMoney() && $this->has('cheque')) {
            foreach ($this->records('cheque', $ask->project)->where('status', 'waiting')->whereDate('due_on', '<=', $this->today()->addDays(3))->orderBy('due_on')->limit(30)->get() as $one) {
                $add('cheque', $one);
            }
        }
        $rows = array_values($rows);
        $status = $this->tenant->can('logs.approve') ? ['pending_approval'] : ['draft', 'review'];
        foreach (DailyLog::query()->with('project')->whereIn('project_id', $projects->keys())->whereIn('status', $status)->when(! $this->tenant->can('logs.approve'), fn ($q) => $q->where('created_by', $me))->orderBy('log_date')->limit(30)->get() as $log) {
            $rows[] = ['what' => self::say($status[0] === 'pending_approval' ? 'todo.approve' : 'todo.finish'), 'about' => self::say('todo.log'), 'project' => $log->project->code, 'date' => $log->log_date->toDateString(), 'tone' => null, 'href' => route('logs.page', $log, false)];
        }
        if ($this->tenant->can('logs.write')) {
            $have = DailyLog::query()->whereDate('log_date', $today)->pluck('project_id')->flip();
            foreach ($projects as $project) {
                if (! $have->has($project->id)) {
                    $rows[] = ['what' => self::say('todo.write'), 'about' => self::say('todo.log'), 'project' => $project->code, 'date' => $today, 'tone' => null, 'href' => route('logs.new', ['project' => $project->id], false)];
                }
            }
        }
        usort($rows, fn (array $a, array $b): int => ($a['date'] ?? '9999') <=> ($b['date'] ?? '9999'));

        return $this->figure([$this->card('todo', count($rows), 'int'), $this->card('late', count(array_filter($rows, fn (array $row): bool => $row['tone'] === 'bad')), 'int', 'bad')], [$this->table('todo', ['what' => 'text', 'about' => 'text', 'project' => 'text', 'date' => 'date'], $rows)]);
    }
}
