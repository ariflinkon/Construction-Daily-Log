<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyLog;
use App\Models\Project;
use App\Models\Report;
use App\Models\ShareLink;
use App\Modules\Reports\Reports;
use App\Modules\Reports\Sharing;
use App\Support\Api;
use App\Support\ApiException;
use App\Support\Files;
use App\Support\Resources;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function __construct(private Reports $reports, private Sharing $sharing) {}

    public function index(DailyLog $log): JsonResponse
    {
        return Api::ok(['reports' => $log->reports()->limit(50)->get()->map(Resources::report(...))->all()]);
    }

    public function store(Request $request, DailyLog $log): JsonResponse
    {
        $data = $request->validate(['language' => 'required|in:bn,en', 'revision' => 'nullable|integer|min:1']);

        return Api::ok(Resources::report($this->reports->forLog($log->load('project'), $data['language'], $data['revision'] ?? null)), 201);
    }

    public function summary(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate(['type' => 'required|in:weekly,monthly', 'from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from', 'language' => 'required|in:bn,en']);
        if (CarbonImmutable::parse($data['from'])->diffInDays($data['to']) + 1 > ($data['type'] === 'weekly' ? 7 : 31)) {
            throw ValidationException::withMessages(['to' => __('app.period_too_long')]);
        }

        return Api::ok(Resources::report($this->reports->summary($project, $data['type'], $data['from'], $data['to'], $data['language'])), 201);
    }

    public function show(Report $report): JsonResponse
    {
        return Api::ok(Resources::report($report));
    }

    public function file(Request $request, Report $report, Files $files): Response
    {
        return $files->send($this->ready($report)->path, 'application/pdf', $report->file_name, ! $request->boolean('download'));
    }

    public function link(Report $report): JsonResponse
    {
        return Api::ok(MediaController::link('report', $this->ready($report)->id));
    }

    public function revoke(Report $report): JsonResponse
    {
        return Api::ok(Resources::report($this->reports->revoke($report)));
    }

    public function shareLinks(Report $report): JsonResponse
    {
        return Api::ok(['share_links' => $report->shareLinks()->with('acknowledgements')->latest()->get()->map(Resources::shareLink(...))->all()]);
    }

    public function share(Request $request, Report $report): JsonResponse
    {
        $data = $request->validate(['days' => 'nullable|integer|min:1|max:365']);
        [$link, $url] = $this->sharing->create($report, $data['days'] ?? 30);

        return Api::ok(Resources::shareLink($link) + ['url' => $url], 201);
    }

    public function unshare(ShareLink $share): JsonResponse
    {
        return Api::ok(Resources::shareLink($this->sharing->revoke($share)));
    }

    private function ready(Report $report): Report
    {
        return $report->status === 'ready' ? $report : throw new ApiException('NOT_READY', ['status' => $report->status]);
    }
}
