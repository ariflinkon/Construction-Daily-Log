<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Record;
use App\Modules\Billing\Plans;
use App\Modules\Companies\Portals;
use App\Modules\Companies\Tenant;
use App\Modules\Figures\Figures;
use App\Modules\Records\Kinds;
use App\Modules\Records\Menu;
use App\Modules\Records\Records;
use App\Modules\Records\Show;
use App\Modules\Records\Templates;
use App\Support\ApiException;
use App\Support\Resources;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Pages of everything beside the daily logs. The page of a kind fetches its list from the API. */
class WorksController extends Controller
{
    public function __construct(private Tenant $tenant, private Plans $plans, private Figures $figures, private Menu $menu) {}

    /** Every page of the app in one place, with a search. */
    public function menu(): Response
    {
        return Inertia::render('works/menu', ['areas' => $this->menu->areas(), 'figures' => $this->figures->list()]);
    }

    /** One subject: its tools, books and reports, for the company or for one project. */
    public function area(Request $request, string $area): Response
    {
        $one = collect($this->menu->areas())->firstWhere('area', $area) ?? throw new ApiException(in_array($area, Kinds::AREAS, true) ? 'FORBIDDEN' : 'NOT_FOUND');

        return Inertia::render('works/area', ['one' => $one, 'figures' => array_values(array_filter($this->figures->list(), fn (array $figure): bool => $figure['group'] === $area)), 'projects' => $this->projects(), 'project' => $this->asked($request)]);
    }

    /** The whole company at a glance. */
    public function overview(): Response
    {
        return Inertia::render('works/overview', ['figure' => $this->figure('overview', null), 'figures' => $this->figures->list(), 'projects' => $this->projects()]);
    }

    public function project(Project $project): Response
    {
        return Inertia::render('works/project', ['project' => Resources::project($project->load('members')), 'figure' => $this->figure('project', $project->id), 'templates' => Templates::names()['projects']]);
    }

    public function book(Request $request, string $kind): Response
    {
        if (! in_array($kind, Kinds::names(), true)) {
            throw new ApiException('NOT_FOUND');
        }

        return Inertia::render('works/book', ['kind' => $kind, 'area' => Kinds::get($kind)['area'], 'projects' => $this->projects(), 'filters' => array_filter($request->only(['project_id', 'status', 'party_id', 'ref_id', 'new', 'from_id']), is_string(...))]);
    }

    public function record(Record $record, Show $show): Response
    {
        return Inertia::render('works/record', ['area' => Kinds::get($record->kind)['area'], 'record' => $show->full($record), 'projects' => $this->projects()]);
    }

    public function figurePage(Request $request, string $name): Response
    {
        $filters = array_filter($request->only(['project_id', 'from', 'to', 'subject_id']), is_string(...));
        $list = $this->figures->list();
        $about = collect($list)->firstWhere('name', $name) ?? throw new ApiException(isset(Figures::ALL[$name]) ? 'FORBIDDEN' : 'NOT_FOUND');
        $figure = $problem = null;
        try {
            foreach (['project_id', 'subject_id'] as $id) {
                $filters = isset($filters[$id]) && ! Str::isUuid($filters[$id]) ? array_diff_key($filters, [$id => 1]) : $filters;
            }
            foreach (['from', 'to'] as $day) {
                $filters = isset($filters[$day]) && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters[$day]) ? array_diff_key($filters, [$day => 1]) : $filters;
            }
            $figure = $this->figures->of($name, $filters['project_id'] ?? null, $filters['from'] ?? null, $filters['to'] ?? null, $filters['subject_id'] ?? null);
        } catch (ApiException $refusal) {
            // A package without this report shows what the report is about.
            if ($refusal->errorCode !== 'FEATURE_NOT_IN_PLAN') {
                throw $refusal;
            }
            $problem = $refusal->text();
        }

        return Inertia::render('works/figure', ['area' => $about['group'] === 'home' ? null : $about['group'], 'about' => $about, 'figure' => $figure, 'problem' => $problem, 'filters' => (object) $filters, 'projects' => $this->projects()]);
    }

    public function schedule(Request $request): Response
    {
        return Inertia::render('works/schedule', ['projects' => $this->projects(), 'project' => $this->asked($request), 'templates' => Templates::names()['projects']]);
    }

    public function attendance(Request $request): Response
    {
        return Inertia::render('works/attendance', ['projects' => $this->projects(), 'project' => $this->asked($request), 'today' => now('Asia/Dhaka')->toDateString()]);
    }

    public function calculator(Request $request): Response
    {
        return Inertia::render('works/calculator', ['projects' => $this->projects(), 'project' => $this->asked($request)]);
    }

    public function boq(Request $request): Response
    {
        return Inertia::render('works/boq-import', ['projects' => $this->projects(), 'project' => $this->asked($request)]);
    }

    public function drawing(Record $record, Show $show, Records $records): Response
    {
        if ($record->kind !== 'drawing') {
            throw new ApiException('NOT_FOUND');
        }
        $pins = $this->plans->has($this->tenant->company(), 'snag') ? $records->query('snag')->with(['project', 'author:id,name'])->where('ref_id', $record->id)->limit(500)->get()->toBase() : collect();

        return Inertia::render('works/drawing', ['area' => 'papers', 'record' => $show->full($record), 'pins' => $show->lines($pins)]);
    }

    public function timeline(Request $request): Response
    {
        return Inertia::render('works/timeline', ['projects' => $this->projects(), 'project' => $this->asked($request)]);
    }

    /** Rates, limits and mails, and what other people and programs may see. */
    public function connect(): Response
    {
        $this->tenant->authorize('company.manage');

        return Inertia::render('settings/connect', ['projects' => $this->projects(), 'parts' => Portals::PARTS]);
    }

    /** @return array<string, mixed>|null */
    private function figure(string $name, ?string $project): ?array
    {
        return $this->plans->has($this->tenant->company(), 'dashboard') ? $this->figures->of($name, $project) : null;
    }

    private function asked(Request $request): ?string
    {
        $id = $request->query('project_id');

        return is_string($id) && Str::isUuid($id) ? $id : null;
    }

    /** @return list<array<string, mixed>> */
    private function projects(): array
    {
        return Project::query()->visible()->orderBy('status')->orderBy('created_at')->get()->map(fn (Project $project): array => $project->only(['id', 'code', 'name_bn', 'name_en', 'status']))->all();
    }
}
