<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyLog;
use App\Models\Project;
use App\Modules\Logs\CarryForward;
use App\Modules\Projects\Projects;
use App\Modules\Reports\Ledger;
use App\Support\Api;
use App\Support\Resources;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ProjectController extends Controller
{
    public function __construct(private Projects $projects) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => 'in:active,archived']);
        $page = Project::query()->visible()->with('members')->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))->orderBy('id')->cursorPaginate(50);

        return Api::page($page, Resources::project(...));
    }

    public function store(Request $request): JsonResponse
    {
        return Api::ok(Resources::project($this->projects->create($request->validate($this->rules()))), 201);
    }

    public function show(Project $project): JsonResponse
    {
        return Api::ok(Resources::project($project->load('members')));
    }

    public function update(Request $request, Project $project): JsonResponse
    {
        $rules = $this->rules();
        $rules['name_bn'] = 'sometimes|'.$rules['name_bn'];
        $rules['code'] = ['sometimes', 'required', ...array_slice($rules['code'], 1)];

        return Api::ok(Resources::project($this->projects->update($project, $request->validate($rules + ['status' => 'sometimes|required|in:active,archived', 'lock_version' => 'required|integer']))));
    }

    public function members(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate(['member_ids' => 'present|array|max:200', 'member_ids.*' => 'uuid']);

        return Api::ok(Resources::project($this->projects->setMembers($project, $data['member_ids'])));
    }

    public function carryForward(Request $request, Project $project, CarryForward $carry): JsonResponse
    {
        $data = $request->validate(['date' => 'required|date_format:Y-m-d']);

        return Api::ok($carry->preview($project, $data['date']));
    }

    public function ledger(Request $request, Project $project, Ledger $ledger): JsonResponse
    {
        $data = $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d'.($request->filled('from') ? '|after_or_equal:from' : '')]);
        $to = CarbonImmutable::parse($data['to'] ?? now('Asia/Dhaka')->toDateString());
        // Without dates: from the first log of the project until today.
        $from = CarbonImmutable::parse($data['from'] ?? max(DailyLog::query()->where('project_id', $project->id)->min('log_date') ?? '', $to->subDays(1100)->toDateString()));
        if ($from->diffInDays($to) > 1100) {
            throw ValidationException::withMessages(['to' => __('app.period_too_long')]);
        }

        return Api::ok($ledger->materials($project, $from, $to));
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'code' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9-]*$/'], 'name_bn' => 'required|string|max:200', 'name_en' => 'nullable|string|max:200', 'client' => 'nullable|string|max:200', 'consultant' => 'nullable|string|max:200',
            'location' => 'nullable|string|max:400', 'starts_on' => 'nullable|date_format:Y-m-d', 'ends_on' => 'nullable|date_format:Y-m-d|after_or_equal:starts_on', 'latitude' => 'nullable|numeric|between:-90,90', 'longitude' => 'nullable|numeric|between:-180,180', 'glossary_terms' => 'nullable|array|max:30', 'glossary_terms.*' => 'required|string|max:60',
        ];
    }
}
