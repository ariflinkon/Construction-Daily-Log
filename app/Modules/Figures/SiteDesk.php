<?php

namespace App\Modules\Figures;

use App\Models\DailyLog;
use App\Models\Photo;
use App\Models\Project;
use App\Models\Record;
use App\Models\RecordEvent;
use App\Models\RecordLine;
use App\Models\WeatherDay;
use App\Modules\Billing\Plans;
use App\Modules\Companies\Tenant;
use App\Modules\Records\Kinds;
use App\Modules\Records\Num;
use App\Modules\Records\Records;
use App\Modules\Reports\Ledger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** The work itself: the BOQ, the schedule, quality, and where two papers do not agree. */
final class SiteDesk extends Desk
{
    public function __construct(Tenant $tenant, private Progress $progress, private Ledger $ledger)
    {
        parent::__construct($tenant);
    }

    /** @return array<string, mixed> */
    public function boq(Ask $ask): array
    {
        [$work, $measured, $billed] = array_map(fn (string $book): array => $this->by('subject_id', $book, $ask, 'qty'), ['work', 'measured', 'billed']);
        $rows = [];
        $money = $this->seesMoney();
        foreach ($this->records('boq', $ask->project)->orderBy('project_id')->orderBy('number')->get() as $item) {
            $qty = $item->data['qty'];
            $done = max($work[$item->id] ?? 0, $measured[$item->id] ?? 0);
            $rows[] = ['item_no' => $item->data['item_no'], 'about' => $item->data['about'], 'unit' => $item->data['unit'], 'qty' => $qty, 'done' => $work[$item->id] ?? 0, 'measured' => $measured[$item->id] ?? 0, 'billed' => $billed[$item->id] ?? 0, 'left' => Num::sum([$qty, -$done], 3), 'percent' => $qty > 0 ? Num::round($done / $qty * 100, 1) : null]
                + ($money ? ['amount' => $item->amount, 'not_billed' => $item->data['rate'] === null ? null : Num::times(max(0, $done - ($billed[$item->id] ?? 0)), $item->data['rate'])] : []) + ['tone' => $done > $qty ? 'bad' : null, 'href' => $this->link($item)];
        }

        return $this->figure([
            $this->card('items', count($rows), 'int'), $this->card('over_boq', count(array_filter($rows, fn (array $row): bool => $row['tone'] !== null)), 'int', 'bad'), ...$money ? [$this->card('boq_total', Num::sum(array_column($rows, 'amount'))), $this->card('not_billed', Num::sum(array_column($rows, 'not_billed')), tone: 'good')] : [],
        ], [$this->table('boq', ['item_no' => 'text', 'about' => 'text', 'unit' => 'unit', 'qty' => 'qty', 'done' => 'qty', 'measured' => 'qty', 'billed' => 'qty', 'left' => 'signed', 'percent' => 'percent'] + ($money ? ['amount' => 'money', 'not_billed' => 'money'] : []), $rows, $money ? ['amount', 'not_billed'] : [])], note: 'boq');
    }

    /** Planned against done, week by week. @return array<string, mixed> */
    public function curve(Ask $ask): array
    {
        if ($ask->project === null) {
            return $this->choose($ask, 's_curve');
        }
        $all = $this->records('activity', $ask->project)->orderBy('on_date')->get()->toBase();
        if ($all->isEmpty()) {
            return $this->figure([], [], note: 'no_schedule');
        }
        $today = $this->today();
        $start = CarbonImmutable::parse($all->min(fn (Record $one): string => min($one->data['starts'], $one->data['base_starts'] ?? $one->data['starts'])), 'Asia/Dhaka');
        $end = CarbonImmutable::parse($all->max(fn (Record $one): string => max($one->data['ends'], $one->data['base_ends'] ?? $one->data['ends'])), 'Asia/Dhaka')->max($today);
        $step = max(7, (int) ceil($start->diffInDays($end) / 40));
        $labels = $planned = $done = [];
        for ($day = $start; $day < $end->addDays($step); $day = $day->addDays($step)) {
            $day = $day->min($end);
            $labels[] = $day->toDateString();
            $planned[] = Progress::weighted($all, fn (Record $one): float => Progress::plannedOn($one, $day));
            $done[] = $day->subDays($step) >= $today ? null : Progress::weighted($all, fn (Record $one): float => Progress::doneOn($one, $day->min($today)->toDateString()));
        }
        $now = $this->progress->of($ask->project);
        $gap = Num::sum([$now['done'], -$now['planned']], 1);
        $late = $all->filter(fn (Record $one): bool => ($one->data['progress'] ?? 0) < 100 && $one->data['ends'] > ($one->data['base_ends'] ?? $one->data['ends']) || (($one->data['progress'] ?? 0) < 100 && $one->data['ends'] < $today->toDateString()))
            ->map(fn (Record $one): array => ['about' => $one->title, 'planned_end' => $one->data['base_ends'], 'ends' => $one->data['ends'], 'days_late' => (int) max(CarbonImmutable::parse($one->data['base_ends'])->diffInDays($one->data['ends']), CarbonImmutable::parse($one->data['base_ends'], 'Asia/Dhaka')->diffInDays($today, false)), 'done' => $one->data['progress'] ?? 0, 'href' => $this->link($one)])->sortByDesc('days_late')->values()->all();

        return $this->figure([$this->card('planned', $now['planned'], 'percent'), $this->card('done', $now['done'], 'percent'), $this->card('gap', $gap, 'percent', $gap < 0 ? 'bad' : 'good')],
            [$this->table('late_work', ['about' => 'text', 'planned_end' => 'date', 'ends' => 'date', 'days_late' => 'int', 'done' => 'percent'], $late)], [$this->chart('s_curve', 'line', $labels, ['planned' => $planned, 'done' => $done], 'percent')], note: 's_curve', subtitle: $this->nameOf($ask->project));
    }

    /** The next two weeks, and what they need. @return array<string, mixed> */
    public function lookahead(Ask $ask): array
    {
        [$from, $to] = [$this->today()->toDateString(), $this->today()->addDays(14)->toDateString()];
        $projects = $this->projects($ask)->keyBy('id');
        $code = fn (Record $one): ?string => $projects[$one->project_id]->code ?? null;
        $work = $this->records('activity', $ask->project)->whereIn('project_id', $projects->keys())->whereDate('on_date', '<=', $to)->orderBy('on_date')->get()->filter(fn (Record $one): bool => ($one->data['progress'] ?? 0) < 100)
            ->map(fn (Record $one): array => ['project' => $code($one), 'about' => $one->title, 'starts' => $one->data['starts'], 'ends' => $one->data['ends'], 'done' => $one->data['progress'] ?? 0, 'people' => $one->data['people'] ?? null, 'needs' => $one->data['needs'] ?? null, 'tone' => $one->data['ends'] < $from ? 'bad' : null, 'href' => $this->link($one)])->values()->all();
        $others = collect();
        foreach (['milestone' => ['planned'], 'task' => ['open', 'doing'], 'requisition' => ['submitted', 'approved'], 'order' => ['approved'], 'rfi' => ['open'], 'lab_test' => ['open']] as $kind => $statuses) {
            if ($this->tenant->can(Kinds::get($kind)['see'])) {
                $others = $others->merge($this->records($kind, $ask->project)->whereIn('status', $statuses)->whereNotNull('due_on')->whereDate('due_on', '<=', $to)->orderBy('due_on')->limit(100)->get()
                    ->map(fn (Record $one): array => ['project' => $code($one), 'what' => Kinds::name($kind), 'about' => $this->title($one), 'date' => $one->due_on->toDateString(), 'tone' => $one->due_on->toDateString() < $from ? 'bad' : null, 'href' => $this->link($one)])->toBase());
            }
        }

        return $this->figure([], [$this->table('two_weeks', ['project' => 'text', 'about' => 'text', 'starts' => 'date', 'ends' => 'date', 'done' => 'percent', 'people' => 'int', 'needs' => 'text'], $work), ...$this->goods($ask, $from, $to), $this->table('dates', ['date' => 'date', 'project' => 'text', 'what' => 'text', 'about' => 'text'], $others->sortBy('date')->values()->all())], subtitle: "$from – $to");
    }

    /** Materials for the work of these days, from the standard amounts of the company. @return list<array<string, mixed>> */
    private function goods(Ask $ask, string $from, string $to): array
    {
        if (! $this->tenant->can('store.see') || ! app(Plans::class)->has($this->tenant->company(), 'norm')) {
            return [];
        }
        $norms = $this->records('norm', $ask->project)->get()->groupBy('ref_id');
        $work = $this->records('activity', $ask->project)->whereNotNull('ref_id')->whereDate('on_date', '<=', $to)->get()->filter(fn (Record $one): bool => ($one->data['progress'] ?? 0) < 100 && isset($norms[$one->ref_id]));
        $items = $this->named($work->pluck('ref_id')->all());
        $need = [];
        foreach ($work as $one) {
            // The rest of the work is spread evenly over the days it still has.
            [$start, $end] = [max($from, $one->data['starts']), max($from, $one->data['ends'])];
            $days = CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::parse($end)) + 1;
            $soon = CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::parse(min($to, $end))) + 1;
            $rest = ($items[$one->ref_id]->data['qty'] ?? 0) * (100 - ($one->data['progress'] ?? 0)) / 100 * $soon / $days;
            foreach ($norms[$one->ref_id] as $norm) {
                $need[$norm->item_id] = ($need[$norm->item_id] ?? 0) + $rest * $norm->data['per_unit'] * (1 + ($norm->data['waste'] ?? 0) / 100);
            }
        }
        $have = $this->by('subject_id', 'stock', $ask, 'qty');
        $names = $this->named(array_keys($need));
        $rows = array_map(fn (string $id): array => ['item' => $names[$id]->title ?? '—', 'unit' => $names[$id]->data['unit'] ?? null, 'needed' => $all = Num::round($need[$id], 2), 'have' => $now = $have[$id] ?? 0, 'short' => $all > $now ? Num::sum([$all, -$now], 2) : null, 'tone' => $all > $now ? 'bad' : null], array_keys($need));

        return $rows === [] ? [] : [$this->table('goods_ahead', ['item' => 'text', 'unit' => 'unit', 'needed' => 'qty', 'have' => 'signed', 'short' => 'qty'], $rows)];
    }

    /** Every floor, block or chainage against the work in it. @return array<string, mixed> */
    public function grid(Ask $ask): array
    {
        if ($ask->project === null) {
            return $this->choose($ask, 'phase_grid');
        }
        $phases = $this->records('phase', $ask->project)->get()->sortBy(fn (Record $one): int => $one->data['place'] ?? 9999);
        $work = $this->records('activity', $ask->project)->get()->toBase()->groupBy(fn (Record $one): string => $one->data['phase'] ?? '');
        $rows = $phases->map(function (Record $phase) use ($work): array {
            $mine = $work[$phase->id] ?? collect();
            $done = $mine->isNotEmpty() ? Progress::weighted($mine, fn (Record $one): float => (float) ($one->data['progress'] ?? 0)) : $phase->data['progress'];
            $late = ($phase->data['deadline'] ?? null) !== null && $phase->data['deadline'] < $this->today()->toDateString() && ($done ?? 0) < 100;

            return ['phase' => $phase->title, 'type' => $phase->data['type'], 'activities' => $mine->count(), 'finished' => $mine->filter(fn (Record $one): bool => ($one->data['progress'] ?? 0) >= 100)->count(), 'done' => $done, 'deadline' => $phase->data['deadline'], 'tone' => $late ? 'bad' : (($done ?? 0) >= 100 ? 'good' : null), 'href' => $this->link($phase)];
        })->values()->all();

        return $this->figure([$this->card('done', $this->progress->of($ask->project)['done'], 'percent')], [$this->table('phases', ['phase' => 'text', 'type' => 'pick', 'activities' => 'int', 'finished' => 'int', 'done' => 'percent', 'deadline' => 'date'], $rows)], subtitle: $this->nameOf($ask->project));
    }

    /** @return array<string, mixed> */
    private function choose(Ask $ask, string $figure): array
    {
        return $this->figure([], [$this->table('choose', ['project' => 'text'], $this->projects($ask)->map(fn (Project $one): array => ['project' => $this->nameOf($one), 'href' => $this->more($figure, $one)])->all())], note: 'choose');
    }

    /** @return array<string, mixed> */
    public function quality(Ask $ask): array
    {
        $today = $this->today()->toDateString();
        $open = $this->records('snag', $ask->project)->where('status', '!=', 'closed')->orderBy('due_on')->get();
        $snags = $open->map(fn (Record $one): array => ['paper' => Kinds::code('snag', $one->number), 'type' => $one->data['type'], 'about' => $one->data['about'], 'place' => $one->data['place'], 'date' => $one->data['date'], 'due' => $one->data['due_on'], 'status' => $one->status, 'tone' => ($one->data['due_on'] ?? '9999') < $today ? 'bad' : null, 'href' => $this->link($one)])->values()->all();
        $tests = $this->records('lab_test', $ask->project)->whereDate('on_date', '<=', $ask->to)->orderByDesc('on_date')->limit(200)->get();
        $rows = $tests->map(fn (Record $one): array => ['date' => $one->data['date'], 'type' => $one->data['type'], 'sample' => $one->data['sample'], 'place' => $one->data['place'], 'result' => $one->data['result'], 'next' => $one->data['next_on'], 'tone' => $one->data['result'] === 'below' ? 'bad' : null, 'href' => $this->link($one)])->values()->all();
        $safety = $this->records('safety', $ask->project)->whereDate('on_date', '>=', $ask->from)->whereDate('on_date', '<=', $ask->to)->get();
        $last = $this->records('safety', $ask->project)->where('data->type', 'accident')->max('on_date');
        $lists = $this->records('checklist', $ask->project)->whereDate('on_date', '>=', $ask->from)->whereDate('on_date', '<=', $ask->to)->get();

        return $this->figure([
            $this->card('open_snags', count($snags), 'int', $snags === [] ? 'good' : 'bad'), $this->card('tests_below', $tests->where('data.result', 'below')->count(), 'int'), $this->card('tests_waiting', $tests->where('data.result', 'waiting')->count(), 'int'), $this->card('checklists', $lists->count(), 'int'), $this->card('not_right', (int) $lists->sum('data.not_right'), 'int'),
            $this->card('accidents', $safety->where('data.type', 'accident')->count(), 'int'), $this->card('near_misses', $safety->where('data.type', 'near_miss')->count(), 'int'), $this->card('days_since_accident', $last === null ? null : (int) CarbonImmutable::parse($last, 'Asia/Dhaka')->diffInDays($this->today()), 'int'),
        ], [$this->table('snags', ['paper' => 'text', 'type' => 'pick', 'about' => 'text', 'place' => 'text', 'date' => 'date', 'due' => 'date', 'status' => 'status'], $snags), $this->table('lab_tests', ['date' => 'date', 'type' => 'pick', 'sample' => 'text', 'place' => 'text', 'result' => 'pick', 'next' => 'date'], $rows)], note: 'quality', subtitle: $ask->period());
    }

    /** Papers that do not agree with each other. Only numbers that people wrote are compared; nobody is accused. @return array<string, mixed> */
    public function checks(Ask $ask): array
    {
        $rows = [];
        foreach ($this->projects($ask) as $project) {
            array_push($rows, ...$this->differences($project, $ask));
        }
        usort($rows, fn (array $a, array $b): int => $b['date'] <=> $a['date']);

        return $this->figure([$this->card('differences', count($rows), 'int', $rows === [] ? 'good' : 'bad')], [$this->table('checks', ['date' => 'date', 'project' => 'text', 'what' => 'text', 'first' => 'text', 'second' => 'text'], $rows)], note: 'checks', subtitle: $ask->period());
    }

    /** @return list<array<string, mixed>> */
    public function differences(Project $project, Ask $ask): array
    {
        $found = [];
        $see = function (string $day, string $what, string $first, string $second, ?string $href) use (&$found, $project): void {
            $found[] = ['date' => $day, 'project' => $project->code, 'what' => self::say("checks.$what"), 'first' => $first, 'second' => $second, 'href' => $href];
        };
        $on = fn (string $kind): Collection => $this->records($kind, $project)->with('lines')->whereDate('on_date', '>=', $ask->from)->whereDate('on_date', '<=', $ask->to)->get()->toBase()->groupBy(fn (Record $one): string => $one->on_date->toDateString());
        [$attendance, $grns, $moves, $fuel, $uses] = array_map($on, ['attendance', 'grn', 'stock_move', 'fuel', 'equipment_use']);
        $names = $this->named([...$grns->flatten()->flatMap(fn (Record $one) => $one->lines->pluck('ref_id'))->all(), ...$moves->flatten()->flatMap(fn (Record $one) => $one->lines->pluck('ref_id'))->all()]);
        $weather = WeatherDay::query()->where('project_id', $project->id)->whereDate('on_date', '>=', $ask->from)->whereDate('on_date', '<=', $ask->to)->get()->keyBy(fn (WeatherDay $day): string => $day->on_date->toDateString());
        $say = fn (string $key, array $values = []): string => self::say("checks.$key", $values);
        foreach ($this->ledger->approved($project, $ask->from, $ask->to)->groupBy('log.date') as $day => $logs) {
            $href = route('logs.page', $logs[0]['log']['id'], false);
            $people = $logs->flatMap(fn (array $one): array => $one['items']['manpower'])->whereNotNull('count')->sum('count');
            $came = ($attendance[$day] ?? collect())->flatMap(fn (Record $one) => $one->lines)->filter(fn (RecordLine $line): bool => $line->data['day'] !== 'absent')->count();
            if ($people > 0 && $came > 0 && abs($people - $came) >= max(2, $people * 0.15)) {
                $see($day, 'people', $say('log_people', ['n' => $people]), $say('attendance_people', ['n' => $came]), $href);
            }
            if ($logs->every(fn (array $one): bool => $one['log']['log_type'] === 'no_work') && $came > 0) {
                $see($day, 'no_work', $say('log_no_work'), $say('attendance_people', ['n' => $came]), $href);
            }
            foreach ([['received', $grns[$day] ?? collect(), 'grn'], ['used', ($moves[$day] ?? collect())->filter(fn (Record $one): bool => $one->data['type'] === 'issue'), 'store']] as [$side, $papers, $word]) {
                $store = [];
                foreach ($papers->flatMap(fn (Record $one) => $one->lines) as $line) {
                    $key = Ledger::plain($names[$line->ref_id]->title ?? '');
                    $store[$key] = Num::sum([$store[$key] ?? 0, $line->data['qty']], 3);
                }
                foreach ($logs->flatMap(fn (array $one): array => $one['items']['materials'])->whereNotNull($side)->groupBy(fn (array $row): string => Ledger::plain($row['name'])) as $key => $same) {
                    $said = Num::sum($same->pluck($side), 3);
                    if (isset($store[$key]) && abs($store[$key] - $said) > max(0.01, $said * 0.05)) {
                        $see($day, $side, $say('log_goods', ['name' => $same[0]['name'], 'n' => $said]), $say($word.'_goods', ['n' => $store[$key]]), $href);
                    }
                }
            }
            $rain = $weather[$day]->data['rain'] ?? null;
            if ($rain !== null && $rain >= 10 && $logs->every(fn (array $one): bool => $one['log']['weather'] === 'sunny')) {
                $see($day, 'weather', $say('log_sunny'), $say('rain', ['n' => $rain]), $href);
            }
            $old = $logs->flatMap(fn (array $one): array => $one['photos'])->filter(fn (array $photo): bool => ($photo['taken_at'] ?? null) !== null && abs(CarbonImmutable::parse($photo['taken_at'])->timezone('Asia/Dhaka')->startOfDay()->diffInDays(CarbonImmutable::parse($day, 'Asia/Dhaka'), false)) >= 2);
            if ($old->isNotEmpty()) {
                $see($day, 'photos', $say('photos_n', ['n' => $old->count()]), CarbonImmutable::parse($old->first()['taken_at'])->timezone('Asia/Dhaka')->toDateString(), $href);
            }
        }
        foreach ($fuel as $day => $papers) {
            foreach ($papers as $one) {
                if (! ($uses[$day] ?? collect())->contains(fn (Record $use): bool => $use->ref_id === $one->ref_id)) {
                    $see($day, 'fuel', $this->title($one).': '.$one->data['litres'].' L', $say('no_use'), $this->link($one));
                }
            }
        }
        [$work, $measured, $billed] = array_map(fn (string $book): array => $this->by('subject_id', $book, new Ask($project, $ask->from, $ask->to), 'qty'), ['work', 'measured', 'billed']);
        foreach ($this->records('boq', $project)->get() as $item) {
            $done = max($work[$item->id] ?? 0, $measured[$item->id] ?? 0);
            if ($done > $item->data['qty'] + 0.001) {
                $see($ask->to->toDateString(), 'over_boq', $item->title.': '.$done, $say('boq_has', ['n' => $item->data['qty']]), $this->link($item));
            }
            if (isset($measured[$item->id]) && ($billed[$item->id] ?? 0) > $measured[$item->id] + 0.001) {
                $see($ask->to->toDateString(), 'over_bill', $item->title.': '.$billed[$item->id], $say('measured', ['n' => $measured[$item->id]]), $this->link($item));
            }
        }

        return $found;
    }

    /** Who changed what in the whole company. @return array<string, mixed> */
    public function history(Ask $ask): array
    {
        $rows = RecordEvent::query()->when($ask->project, fn ($q) => $q->whereIn('record_id', Record::query()->withTrashed()->where('project_id', $ask->project->id)->select('id')))
            ->where('created_at', '>=', $ask->from->startOfDay()->utc())->where('created_at', '<', $ask->to->addDay()->startOfDay()->utc())->orderByDesc('created_at')->orderByDesc('id')->limit(MoneyDesk::MOST)->get()
            ->map(function (RecordEvent $event): array {
                $status = $event->changes['status'] ?? null;

                return ['time' => $event->created_at->timezone('Asia/Dhaka')->format('Y-m-d H:i'), 'who' => $event->by_name, 'what' => Kinds::name($event->kind), 'about' => Records::shown($event->label), 'action' => self::say("actions.{$event->action}"), 'changed' => is_array($status) ? Kinds::status($status[0]).' → '.Kinds::status($status[1]) : ($event->changes === null ? $event->note : self::say('columns.changes_n', ['n' => count($event->changes)])), 'href' => $event->action === 'deleted' ? null : $this->link($event->record_id)];
            })->all();

        return $this->figure([$this->card('changes', count($rows), 'int')], [$this->table('history', ['time' => 'text', 'who' => 'text', 'action' => 'text', 'what' => 'text', 'about' => 'text', 'changed' => 'text'], $rows)], subtitle: $ask->period());
    }

    /** What goes to the client at the end: as-built drawings, tests, checklists and papers. @return array<string, mixed> */
    public function handover(Ask $ask): array
    {
        if ($ask->project === null) {
            return $this->choose($ask, 'handover');
        }
        $rows = [];
        foreach (Handover::PARTS as $kind => $test) {
            $all = $this->records($kind, $ask->project)->where('project_id', $ask->project->id)->withCount('files')->get()->toBase()->filter($test);
            $rows[] = ['what' => (string) __("records.many.$kind"), 'papers' => $all->count(), 'files' => $all->sum('files_count'), 'href' => route('books', ['kind' => $kind, 'project_id' => $ask->project->id], false)];
        }
        $open = $this->records('snag', $ask->project)->where('status', '!=', 'closed')->count();
        $parts = array_keys(app(Handover::class)->plan($ask->project));
        $files = array_map(fn (int $n): array => ['name' => 'handover-'.$ask->project->code.'-'.($n + 1).'.zip', 'href' => route('api.projects.handover', ['project' => $ask->project, 'part' => $n + 1], false)], $parts);

        return $this->figure([$this->card('open_snags', $open, 'int', $open > 0 ? 'bad' : 'good'), $this->card('photos', Photo::query()->whereIn('daily_log_id', DailyLog::query()->where('project_id', $ask->project->id)->where('status', 'approved')->select('id'))->count(), 'int')], [$this->table('handover', ['what' => 'text', 'papers' => 'int', 'files' => 'int'], $rows), $this->table('downloads', ['name' => 'text'], $files)], note: 'handover', subtitle: $this->nameOf($ask->project));
    }

    /** A list that somebody put together. @return array<string, mixed> */
    public function saved(Ask $ask): array
    {
        if ($ask->subject?->kind !== 'saved_report') {
            return $this->figure([], [$this->table('saved', ['name' => 'text'], $this->records('saved_report')->orderBy('title')->get()->map(fn (Record $one): array => ['name' => $one->title, 'href' => $this->more('saved', $one->project, $one->id)])->all())], note: 'saved');
        }
        $plan = $ask->subject->data;
        $kind = Kinds::get($plan['source']);
        $this->tenant->authorize($kind['see']);
        $money = $this->seesMoney();
        $fields = $kind['fields'];
        $list = $this->records($plan['source'], $ask->subject->project)->with('project')->when($plan['status'] ?? null, fn ($q, string $status) => $q->where('status', $status))->when($plan['from'] ?? null, fn ($q, string $day) => $q->whereDate('on_date', '>=', $day))->when($plan['to'] ?? null, fn ($q, string $day) => $q->whereDate('on_date', '<=', $day))->orderBy('on_date')->orderBy('number')->limit(MoneyDesk::MOST)->get();
        $points = array_filter($fields, fn ($field): bool => in_array($field->type, ['ref', 'refs'], true));
        $names = $this->named($list->flatMap(fn (Record $one): array => array_merge(...array_values(array_map(fn ($field): array => array_filter((array) ($one->data[$field->name] ?? [])), $points)) ?: [[]]))->all());
        $people = $this->tenant->company()->users()->pluck('users.name', 'users.id');
        $value = fn (Record $one, string $name): mixed => match (true) {
            $name === 'number' => Kinds::code($one->kind, $one->number), $name === 'status' => Kinds::status($one->status), $name === 'project' && ! isset($fields['project']) => $one->project?->code,
            in_array($fields[$name]->type, ['ref', 'refs'], true) => implode(', ', array_map(fn (string $id): string => $this->title($names[$id] ?? null), (array) ($one->data[$name] ?? []))), $fields[$name]->type === 'person' => $people[$one->data[$name] ?? ''] ?? null,
            default => $one->data[$name] ?? null,
        };
        $type = fn (string $name): string => isset($fields[$name]) && ! in_array($fields[$name]->type, ['ref', 'refs', 'person', 'project', 'area', 'words'], true) ? $fields[$name]->type : 'text';
        $columns = array_values(array_filter($plan['columns'], fn (string $name): bool => ! isset($fields[$name]) || $money || ! $fields[$name]->isMoney()));
        $describe = fn (string $name): array => ['key' => $name, 'label' => $name === 'project' ? self::say('columns.project') : Kinds::label($plan['source'], $name), 'type' => $type($name)];
        $sums = array_values(array_filter($columns, fn (string $name): bool => in_array($type($name), ['money', 'signedmoney', 'qty'], true)));
        $row = fn (Record $one): array => array_combine($columns, array_map(fn (string $name): mixed => $value($one, $name), $columns)) + ['href' => $this->link($one)];
        $add = fn (array $rows): ?array => $sums === [] || $rows === [] ? null : array_combine($sums, array_map(fn (string $name): int|float => Num::sum(array_column($rows, $name)), $sums));
        $tables = [];
        if (($plan['group'] ?? null) !== null) {
            $groups = $list->groupBy(fn (Record $one): string => (string) (is_scalar($group = $value($one, $plan['group'])) ? $group : ''));
            $rows = $groups->map(fn ($some, string $name): array => ['group' => $type($plan['group']) === 'pick' ? Kinds::option($name) : ($name ?: '—'), 'count' => $some->count()] + ($add($some->map($row)->all()) ?? []))->values()->all();
            $tables[] = ['title' => self::say('tables.groups'), 'columns' => [['key' => 'group', 'label' => $describe($plan['group'])['label'], 'type' => 'text'], ['key' => 'count', 'label' => self::say('columns.count'), 'type' => 'int'], ...array_map($describe, $sums)], 'rows' => $rows, 'total' => $add($rows)];
        }
        $rows = $list->map($row)->all();
        $tables[] = ['title' => (string) __("records.many.{$plan['source']}"), 'columns' => array_map($describe, $columns), 'rows' => $rows, 'total' => $add($rows)];

        return $this->figure([$this->card('count', count($rows), 'int')], $tables, subtitle: $ask->subject->title);
    }
}
