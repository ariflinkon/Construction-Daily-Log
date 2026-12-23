<?php

namespace App\Modules\Figures;

use App\Models\Posting;
use App\Models\Project;
use App\Models\Record;
use App\Modules\Companies\Tenant;
use App\Modules\Records\Kinds;
use App\Modules\Records\Num;
use App\Modules\Records\Records;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** What every group of figures needs: the books and records this person may see, and one shape for the answer. */
abstract class Desk
{
    public function __construct(protected Tenant $tenant) {}

    protected function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Dhaka')->startOfDay();
    }

    protected function seesMoney(): bool
    {
        return $this->tenant->can('money.see');
    }

    /** The books, as far as this person may look. */
    protected function books(string $book, Ask $ask, bool $until = true): Builder
    {
        return Posting::query()->where('book', $book)->when($ask->project, fn (Builder $q) => $q->where('postings.project_id', $ask->project->id))
            ->when(! $this->tenant->seesEverything(), fn (Builder $q) => $q->whereIn('postings.project_id', Project::query()->visible()->select('projects.id')))
            ->when($until, fn (Builder $q) => $q->whereDate('postings.on_date', '<=', $ask->to));
    }

    protected function total(string $book, Ask $ask): int|float
    {
        return Num::round($this->books($book, $ask)->sum('amount'));
    }

    /** Sums of a book by one of its columns. @return array<string, int|float> */
    protected function by(string $column, string $book, Ask $ask, string $what = 'amount'): array
    {
        return $this->books($book, $ask)->whereNotNull($column)->groupBy($column)->selectRaw("$column as k, sum($what) as v")->toBase()->pluck('v', 'k')->map(fn (mixed $sum) => Num::round($sum, $what === 'qty' ? 3 : 2))->all();
    }

    /** Records of a kind inside the projects this person may see. */
    protected function records(string $kind, ?Project $project = null): Builder
    {
        return Record::query()->where('records.kind', $kind)->when($project, fn (Builder $q) => $q->where('records.project_id', $project->id))
            ->when(! $this->tenant->seesEverything() && Kinds::get($kind)['scope'] !== 'company', fn (Builder $q) => $q->where(fn (Builder $in) => $in->whereIn('records.project_id', Project::query()->visible()->select('projects.id'))->orWhereNull('records.project_id')));
    }

    /** @return Collection<int, Project> */
    protected function projects(Ask $ask): Collection
    {
        return $ask->project !== null ? collect([$ask->project]) : Project::query()->visible()->where('status', 'active')->orderBy('code')->get()->toBase();
    }

    /** @return array<string, Record> by id */
    protected function named(array $ids): array
    {
        return Record::query()->withTrashed()->findMany(array_unique($ids))->keyBy('id')->all();
    }

    protected function nameOf(Project $project): string
    {
        return $project->code.' · '.(app()->getLocale() === 'en' ? $project->name_en ?? $project->name_bn : $project->name_bn);
    }

    protected function title(?Record $record): string
    {
        return $record === null ? '—' : Records::shown($record->title);
    }

    protected function link(Record|string $record): string
    {
        return route('records.page', $record instanceof Record ? $record->id : $record, false);
    }

    protected function more(string $figure, ?Project $project = null, ?string $subject = null): string
    {
        return route('figures.page', array_filter(['name' => $figure, 'project_id' => $project?->id, 'subject_id' => $subject]), false);
    }

    protected static function say(string $key, array $values = []): string
    {
        return (string) __("figures.$key", $values);
    }

    /** @return array{label: string, value: mixed, type: string, tone: string|null, href: string|null} */
    protected function card(string $label, mixed $value, string $type = 'money', ?string $tone = null, ?string $href = null): array
    {
        return ['label' => self::say("cards.$label"), 'value' => $value, 'type' => $type, 'tone' => $tone, 'href' => $href];
    }

    /**
     * @param  array<string, string>  $columns  key => type
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $sums  columns that are added up below
     * @return array<string, mixed>
     */
    protected function table(?string $title, array $columns, array $rows, array $sums = []): array
    {
        return [
            'title' => $title === null ? null : self::say("tables.$title"),
            'columns' => array_map(fn (string $key): array => ['key' => $key, 'label' => self::say("columns.$key"), 'type' => $columns[$key]], array_keys($columns)), 'rows' => array_values($rows),
            'total' => $sums === [] || $rows === [] ? null : array_combine($sums, array_map(fn (string $key): int|float => Num::sum(array_column($rows, $key), 3), $sums)),
        ];
    }

    /**
     * @param  list<string>  $labels
     * @param  array<string, list<int|float|null>>  $series  name => values
     * @return array<string, mixed>
     */
    protected function chart(string $title, string $type, array $labels, array $series, string $unit = 'money'): array
    {
        return ['title' => self::say("tables.$title"), 'type' => $type, 'labels' => $labels, 'series' => array_map(fn (string $name): array => ['label' => self::say("series.$name"), 'values' => $series[$name]], array_keys($series)), 'unit' => $unit];
    }

    /**
     * @param  list<array<string, mixed>>  $cards
     * @param  list<array<string, mixed>>  $tables
     * @param  list<array<string, mixed>>  $charts
     * @return array<string, mixed>
     */
    protected function figure(array $cards, array $tables, array $charts = [], ?string $note = null, ?string $subtitle = null): array
    {
        return ['subtitle' => $subtitle, 'note' => $note === null ? null : self::say("notes.$note"), 'cards' => $cards, 'charts' => $charts, 'tables' => $tables];
    }

    /** @return array{int|float, int|float} what the contract is worth now, and the part that came from extra work */
    protected function contractValue(Project $project): array
    {
        $extra = Num::round(Record::query()->where('kind', 'variation')->where('project_id', $project->id)->where('status', 'approved')->sum('amount'));

        return [Num::sum([Record::query()->where('kind', 'contract')->where('project_id', $project->id)->value('amount') ?? 0, $extra]), $extra];
    }
}
