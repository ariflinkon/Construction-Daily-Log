<?php

namespace App\Modules\Figures;

use App\Models\Project;
use App\Models\Record;
use App\Modules\Billing\Plans;
use App\Modules\Companies\Tenant;
use App\Modules\Records\Kinds;
use App\Modules\Records\Records;
use App\Support\ApiException;
use Carbon\CarbonImmutable;

/** Every dashboard and report, by name. Each gives cards, charts and tables in one shape for the screen, the PDF, Excel and the API. */
final class Figures
{
    /** name => [desk, method, right, part of the package, group in the menu, what "subject" is, wide paper] */
    public const ALL = [
        'overview' => [HomeDesk::class, 'overview', 'read', 'dashboard', 'home', null, false],
        'project' => [HomeDesk::class, 'project', 'read', 'dashboard', 'home', null, false],
        'todo' => [HomeDesk::class, 'todo', 'read', 'dashboard', 'home', null, false],
        'compare' => [HomeDesk::class, 'compare', 'money.see', 'compare', 'home', null, true],
        'risk' => [HomeDesk::class, 'risk', 'money.see', 'risk', 'home', null, false],
        'cashbook' => [MoneyDesk::class, 'cashbook', 'money.see', 'cashbook', 'money', 'account', false],
        'ledger' => [MoneyDesk::class, 'ledger', 'money.see', 'ledger', 'money', 'party,worker,staff', false],
        'dues' => [MoneyDesk::class, 'dues', 'money.see', 'ledger', 'money', null, false],
        'profit' => [MoneyDesk::class, 'profit', 'money.see', 'profit', 'money', null, false],
        'budget' => [MoneyDesk::class, 'budget', 'money.see', 'budget', 'money', null, false],
        'final_cost' => [MoneyDesk::class, 'finalCost', 'money.see', 'forecast', 'money', null, true],
        'cash_forecast' => [MoneyDesk::class, 'cashForecast', 'money.see', 'forecast', 'money', null, false],
        'tax' => [MoneyDesk::class, 'tax', 'money.see', 'bills', 'money', null, false],
        'partners' => [MoneyDesk::class, 'partners', 'money.see', 'profit', 'money', null, true],
        'retention' => [MoneyDesk::class, 'retention', 'money.see', 'bills', 'contract', null, false],
        'final_account' => [MoneyDesk::class, 'finalAccount', 'money.see', 'final_account', 'contract', null, false],
        'boq' => [SiteDesk::class, 'boq', 'site.write', 'boq', 'contract', null, true],
        'wages' => [PeopleDesk::class, 'wages', 'money.see', 'wages', 'people', null, true],
        'attendance' => [PeopleDesk::class, 'attendance', 'people.write', 'wages', 'people', null, false],
        'productivity' => [PeopleDesk::class, 'productivity', 'site.write', 'people', 'people', null, false],
        'leave' => [PeopleDesk::class, 'leave', 'money.see', 'people', 'people', null, false],
        'stock' => [StoreDesk::class, 'stock', 'store.see', 'stock', 'store', 'item', false],
        'orders' => [StoreDesk::class, 'orders', 'store.see', 'buying', 'store', null, true],
        'quotes' => [StoreDesk::class, 'quotes', 'money.see', 'buying', 'store', 'requisition', true],
        'prices' => [StoreDesk::class, 'prices', 'money.see', 'stock', 'store', 'item', false],
        'wastage' => [StoreDesk::class, 'wastage', 'store.see', 'buying', 'store', null, false],
        'subcontractors' => [PeopleDesk::class, 'subcontractors', 'money.see', 'subcontract', 'sub', null, false],
        'equipment' => [PeopleDesk::class, 'equipment', 'site.write', 'equipment', 'sub', null, true],
        's_curve' => [SiteDesk::class, 'curve', 'read', 'schedule', 'schedule', null, false],
        'lookahead' => [SiteDesk::class, 'lookahead', 'read', 'schedule', 'schedule', null, false],
        'phase_grid' => [SiteDesk::class, 'grid', 'read', 'schedule', 'schedule', null, false],
        'quality' => [SiteDesk::class, 'quality', 'read', 'snag', 'quality', null, true],
        'checks' => [SiteDesk::class, 'checks', 'records.approve', 'checks', 'quality', null, false],
        'liability' => [PeopleDesk::class, 'liability', 'plan.write', 'defect', 'quality', null, false],
        'handover' => [SiteDesk::class, 'handover', 'plan.write', 'handover', 'papers', null, false],
        'flats' => [MoneyDesk::class, 'flats', 'money.see', 'unit', 'client', null, true],
        'saved' => [SiteDesk::class, 'saved', 'plan.write', 'custom', 'client', 'saved_report', true],
        'history' => [SiteDesk::class, 'history', 'company.manage', 'history', 'home', null, true],
    ];

    public function __construct(private Tenant $tenant, private Plans $plans, private Records $records) {}

    /** What this person may open, and whether the package has it. @return list<array<string, mixed>> */
    public function list(): array
    {
        $all = [];
        foreach (self::ALL as $name => [, , $right, $part, $group, $subject]) {
            if ($this->tenant->can($right)) {
                $all[] = ['name' => $name, 'title' => self::title($name), 'about' => (string) __("figures.about.$name"), 'group' => $group, 'plan' => $this->plans->needed($part), 'open' => $this->plans->has($this->tenant->company(), $part), 'subjects' => $subject === null ? [] : explode(',', $subject)];
            }
        }

        return $all;
    }

    public static function title(string $name): string
    {
        return (string) __("figures.titles.$name");
    }

    /** @return array<string, mixed> */
    public function of(string $name, ?string $projectId = null, ?string $from = null, ?string $to = null, ?string $subjectId = null): array
    {
        [$desk, $method, $right, $part, , $kinds, $wide] = self::ALL[$name] ?? throw new ApiException('NOT_FOUND');
        $this->tenant->authorize($right);
        $this->plans->require($this->tenant->company(), $part);
        $project = $projectId === null ? null : Project::query()->visible()->find($projectId) ?? throw new ApiException('NOT_FOUND');
        $subject = null;
        if ($subjectId !== null && $kinds !== null) {
            $subject = Record::query()->whereIn('kind', explode(',', $kinds))->find($subjectId);
            if ($subject === null || ! $this->records->mayRead($subject)) {
                throw new ApiException('NOT_FOUND');
            }
        }
        $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        $until = $to === null ? $today : CarbonImmutable::parse($to, 'Asia/Dhaka');
        $since = $from === null ? $until->startOfMonth() : CarbonImmutable::parse($from, 'Asia/Dhaka');
        $ask = new Ask($project, $since->min($until), $until, $subject);

        $figure = app($desk)->$method($ask);

        return ['name' => $name, 'title' => self::title($name), 'project_id' => $project?->id, 'from' => $ask->from->toDateString(), 'to' => $ask->to->toDateString(), 'wide' => $wide] + $figure + ['words' => self::words($figure['tables'])];
    }

    /**
     * What the codes in the tables are called, for the screen.
     *
     * @param  list<array<string, mixed>>  $tables
     * @return array{pick: object, status: object}
     */
    private static function words(array $tables): array
    {
        $words = ['pick' => [], 'status' => []];
        foreach ($tables as $table) {
            foreach (array_filter($table['columns'], fn (array $column): bool => isset($words[$column['type']])) as $column) {
                foreach (array_unique(array_filter(array_column($table['rows'], $column['key']), is_string(...))) as $value) {
                    $words[$column['type']][$value] = $column['type'] === 'pick' ? Kinds::option($value) : Kinds::status($value);
                }
            }
        }

        return array_map(fn (array $list): object => (object) $list, $words);
    }
}
