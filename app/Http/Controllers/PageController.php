<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\SyncController;
use App\Models\DailyLog;
use App\Models\LogRevision;
use App\Models\Notification;
use App\Models\Project;
use App\Models\Report;
use App\Modules\Ai\Engine;
use App\Modules\Billing\Quota;
use App\Modules\Companies\Companies;
use App\Modules\Companies\Exports;
use App\Modules\Companies\Tenant;
use App\Modules\Logs\LogSearch;
use App\Modules\Logs\SampleLog;
use App\Modules\Site\MainSite;
use App\Modules\System\Settings;
use App\Support\ApiException;
use App\Support\Resources;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The first look of every page. The same resources as the API; changes go through the API. */
class PageController extends Controller
{
    public function __construct(private Tenant $tenant) {}

    /** Today: every active project and its log. */
    public function dashboard(): Response
    {
        $today = now('Asia/Dhaka')->toDateString();
        $projects = Project::query()->visible()->where('status', 'active')->orderBy('created_at')->get();
        $logs = DailyLog::query()->visible()->with(Resources::LOG_LINE)->whereDate('log_date', $today)->get();
        $waiting = DailyLog::query()->visible()->where('status', 'pending_approval');

        return Inertia::render('today', [
            'today' => $today,
            'projects' => $projects->map(fn (Project $project): array => Resources::project($project) + ['logs' => $logs->where('project_id', $project->id)->map(Resources::logLine(...))->values()->all()])->all(),
            'pending' => $this->tenant->can('logs.approve') ? (clone $waiting)->with(Resources::LOG_LINE)->orderBy('submitted_at')->limit(20)->get()->map(Resources::logLine(...))->all() : [],
            'open' => DailyLog::query()->visible()->with(Resources::LOG_LINE)->whereIn('status', ['draft', 'processing', 'review'])->whereDate('log_date', '<', $today)->where('log_date', '>=', now()->subDays(14))->orderByDesc('log_date')->limit(10)->get()->map(Resources::logLine(...))->all(),
            'lists' => SyncController::values(),
        ]);
    }

    public function newLog(Request $request): Response
    {
        return Inertia::render('logs/new', [
            'projects' => Project::query()->visible()->where('status', 'active')->orderBy('created_at')->get()->map(Resources::project(...))->all(),
            'project' => Str::isUuid($request->query('project')) ? $request->query('project') : null, 'no_work' => $request->boolean('no_work'), 'today' => now('Asia/Dhaka')->toDateString(),
            'language' => $this->tenant->company()->profile->report_language ?? 'bn', 'lists' => SyncController::values(),
        ]);
    }

    public function log(DailyLog $log, Engine $engine): Response
    {
        return Inertia::render('logs/show', ['log' => Resources::log($log->load(Resources::LOG)), 'lists' => SyncController::values(), 'ai_ready' => $engine->obstacle() === null]);
    }

    public function report(DailyLog $log): Response
    {
        $revisions = LogRevision::query()->where('daily_log_id', $log->id)->orderByDesc('revision')->get(['revision', 'approved_at']);

        return Inertia::render('logs/report', [
            'log' => Resources::logLine($log->load(Resources::LOG_LINE)), 'revisions' => $revisions->map(fn ($r): array => ['revision' => $r->revision, 'approved_at' => Resources::time($r->approved_at)])->all(),
            'language' => $this->tenant->company()->profile->report_language ?? 'bn',
        ]);
    }

    public function history(Request $request, LogSearch $search): Response
    {
        $filters = $request->validate(['month' => 'nullable|date_format:Y-m'] + LogSearch::RULES);
        $month = $filters['month'] ?? now('Asia/Dhaka')->format('Y-m');
        $first = now()->parse("$month-01");
        $page = $search->query($filters)->cursorPaginate(30)->withQueryString();

        return Inertia::render('history', [
            'filters' => $filters, 'month' => $month, 'logs' => array_map(Resources::logLine(...), $page->items()), 'next' => $page->nextCursor()?->encode(),
            'calendar' => $search->query(['from' => $first->toDateString(), 'to' => $first->endOfMonth()->toDateString()] + $filters)->limit(400)->get()->map(Resources::logLine(...))->all(),
            'projects' => $this->projects(), 'people' => $this->tenant->company()->users()->get()->map(fn ($user): array => ['id' => $user->id, 'name' => $user->name])->all(),
        ]);
    }

    public function csv(Request $request, LogSearch $search): StreamedResponse
    {
        $query = $search->query($request->validate(LogSearch::RULES))->with(['items', 'approver:id,name'])->reorder('log_date')->orderBy('id');
        [$company, $user] = [$this->tenant->company(), $this->tenant->user()];

        return response()->streamDownload(function () use ($query, $company, $user): void {
            $this->tenant->set($company, $user);
            $out = fopen('php://output', 'wb');
            Exports::csvHead($out);
            foreach ($query->lazy(200) as $log) {
                Exports::csvRow($out, $log);
            }
        }, 'site-log-'.now('Asia/Dhaka')->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function materials(Request $request): Response
    {
        return Inertia::render('materials', ['projects' => $this->projects(), 'project' => $request->query('project'), 'today' => now('Asia/Dhaka')->toDateString()]);
    }

    public function summaries(): Response
    {
        return Inertia::render('summaries', [
            'projects' => $this->projects(), 'today' => now('Asia/Dhaka')->toDateString(), 'language' => $this->tenant->company()->profile->report_language ?? 'bn',
            'reports' => Report::query()->whereIn('project_id', Project::query()->visible()->select('projects.id'))->whereNull('daily_log_id')->latest()->limit(30)->get()->map(Resources::report(...))->all(),
        ]);
    }

    public function projectList(): Response
    {
        return Inertia::render('projects', ['projects' => Project::query()->visible()->with('members')->orderBy('status')->orderBy('created_at')->get()->map(Resources::project(...))->all(), 'people' => $this->people()]);
    }

    public function team(): Response
    {
        return Inertia::render('team', ['members' => $this->tenant->company()->users()->get()->map(Resources::member(...))->all()]);
    }

    public function branding(Companies $companies): Response
    {
        $this->owner();

        return Inertia::render('settings/branding', ['profile' => Resources::company($this->tenant->company(), $companies->profile())]);
    }

    public function plan(Quota $quota): Response
    {
        return Inertia::render('settings/plan', ['access' => $quota->summary($this->tenant->company()), 'plans_url' => MainSite::url(MainSite::tool('plans'))]);
    }

    public function devices(): Response
    {
        return Inertia::render('settings/devices');
    }

    public function settings(Request $request, Companies $companies): Response
    {
        return Inertia::render('settings/index', ['user' => Resources::user($request->user()), 'profile' => $this->tenant->can('company.manage') ? Resources::company($this->tenant->company(), $companies->profile()) : null, 'audio_days' => app(Settings::class)->get('audio_days')]);
    }

    public function notifications(Request $request): Response
    {
        return Inertia::render('notifications', ['items' => Notification::query()->where('user_id', $request->user()->id)->orderByDesc('id')->limit(60)->get()->map(Resources::notification(...))->all()]);
    }

    /** A finished log to look at before the first real one. It says "উদাহরণ" everywhere and is stored nowhere. */
    public function sample(): Response
    {
        return Inertia::render('sample', ['log' => SampleLog::data(), 'lists' => SyncController::values()]);
    }

    /** @return list<array<string, mixed>> */
    private function projects(): array
    {
        return Project::query()->visible()->orderBy('status')->orderBy('created_at')->get()->map(fn (Project $project): array => $project->only(['id', 'code', 'name_bn', 'name_en', 'status']))->all();
    }

    /** People who are given projects one by one. @return list<array<string, mixed>> */
    private function people(): array
    {
        return $this->tenant->can('projects.write') ? $this->tenant->company()->users()->wherePivotIn('role', ['engineer', 'viewer'])->get()->map(Resources::member(...))->all() : [];
    }

    private function owner(): void
    {
        if (! $this->tenant->can('company.manage')) {
            throw new ApiException('FORBIDDEN');
        }
    }
}
