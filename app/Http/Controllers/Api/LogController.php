<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyLog;
use App\Models\Project;
use App\Modules\Ai\Pipeline;
use App\Modules\Logs\Approval;
use App\Modules\Logs\Logs;
use App\Modules\Logs\LogSearch;
use App\Modules\Reports\WhatsApp;
use App\Support\Api;
use App\Support\ApiException;
use App\Support\Resources;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LogController extends Controller
{
    public function __construct(private Logs $logs, private Approval $approval) {}

    public function index(Request $request, LogSearch $search): JsonResponse
    {
        return Api::page($search->query($request->validate(LogSearch::RULES))->cursorPaginate(30), Resources::logLine(...));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            // An app that made the log without a network has already given it a name.
            'id' => 'sometimes|uuid:7', 'project_id' => 'required|uuid', 'date' => 'required|date_format:Y-m-d|after:2000-01-01', 'shift' => ['sometimes', Rule::in(DailyLog::SHIFTS)], 'language' => 'sometimes|in:bn,en', 'log_type' => ['sometimes', Rule::in(DailyLog::TYPES)],
            'no_work_reason' => ['required_if:log_type,no_work', 'nullable', Rule::in(DailyLog::NO_WORK_REASONS)], 'hours_lost' => 'nullable|numeric|min:0|max:24', 'capture_notes' => 'nullable|string|max:5000', 'carry_forward' => 'sometimes|boolean', 'manual' => 'sometimes|boolean',
        ]);
        $project = Project::query()->visible()->find($data['project_id']) ?? throw new ApiException('NOT_FOUND');

        return Api::ok(Resources::log($this->logs->create($project, $data)), 201);
    }

    public function show(DailyLog $log): JsonResponse
    {
        return $this->answer($log);
    }

    public function update(Request $request, DailyLog $log): JsonResponse
    {
        $data = $request->validate([
            'date' => 'sometimes|date_format:Y-m-d|after:2000-01-01', 'shift' => ['sometimes', Rule::in(DailyLog::SHIFTS)], 'language' => 'sometimes|in:bn,en', 'log_type' => ['sometimes', Rule::in(DailyLog::TYPES)], 'no_work_reason' => ['nullable', Rule::in(DailyLog::NO_WORK_REASONS)],
            'summary_bn' => 'nullable|string|max:3000', 'summary_en' => 'nullable|string|max:3000', 'weather' => ['nullable', Rule::in(DailyLog::WEATHER)], 'weather_note' => 'nullable|string|max:300', 'hours_lost' => 'nullable|numeric|min:0|max:24',
            'capture_notes' => 'nullable|string|max:5000', 'open_questions' => 'sometimes|array|max:10', 'open_questions.*' => 'required|string|max:300', 'lock_version' => 'required|integer',
        ]);

        return Api::ok(Resources::log($this->logs->update($log, $data)));
    }

    public function destroy(DailyLog $log): JsonResponse
    {
        $this->logs->delete($log);

        return Api::ok();
    }

    public function process(DailyLog $log, Pipeline $pipeline): JsonResponse
    {
        return Api::ok(Resources::log($pipeline->process($log)), 202);
    }

    /** Opens the log for writing by hand, without the AI. */
    public function write(DailyLog $log): JsonResponse
    {
        return Api::ok(Resources::log($this->logs->openByHand($log)));
    }

    public function submit(Request $request, DailyLog $log): JsonResponse
    {
        return Api::ok(Resources::log($this->approval->submit($log, $this->version($request))));
    }

    public function sendBack(Request $request, DailyLog $log): JsonResponse
    {
        $note = $request->validate(['note' => 'required|string|max:500'])['note'];

        return Api::ok(Resources::log($this->approval->sendBack($log, $this->version($request), $note)));
    }

    public function approve(Request $request, DailyLog $log): JsonResponse
    {
        return Api::ok(Resources::log($this->approval->approve($log, $this->version($request))));
    }

    public function reopen(Request $request, DailyLog $log): JsonResponse
    {
        return Api::ok(Resources::log($this->approval->reopen($log, $this->version($request))));
    }

    public function whatsapp(Request $request, DailyLog $log, WhatsApp $message): JsonResponse
    {
        // Only a share address of this app goes into the message. An app may still hold one from before the move.
        $data = $request->validate(['lang' => 'required|in:bn,en', 'link' => ['nullable', 'string', 'max:300', 'starts_with:'.Str::beforeLast(route('share', 'x'), 'x').','.url(config('sitelog.old_base_path').'/s').'/']]);

        return Api::ok(['text' => $message->text($log, $data['lang'], $data['link'] ?? null)]);
    }

    private function answer(DailyLog $log): JsonResponse
    {
        return Api::ok(Resources::log($log->load(Resources::LOG)));
    }

    /** What the person saw when they decided. A log that changed since then is shown again first. */
    private function version(Request $request): int
    {
        return $request->validate(['lock_version' => 'required|integer'])['lock_version'];
    }
}
