<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyLog;
use App\Models\Photo;
use App\Models\Project;
use App\Models\WeatherDay;
use App\Modules\Billing\Plans;
use App\Modules\Companies\Tenant;
use App\Modules\Logs\Marks;
use App\Modules\Weather\Weather;
use App\Support\Api;
use App\Support\ApiException;
use App\Support\Files;
use App\Support\Resources;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Photos over time, notes drawn on photos, and the weather of a site. */
class SiteViewController extends Controller
{
    public function __construct(private Tenant $tenant, private Plans $plans) {}

    public function timeline(Request $request): JsonResponse
    {
        $data = $request->validate(['project_id' => 'required|uuid', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d', 'category' => ['nullable', Rule::in(Photo::CATEGORIES)], 'cursor' => 'nullable|string|max:500']);
        $this->plans->require($this->tenant->company(), 'timeline');
        if (Project::query()->visible()->whereKey($data['project_id'])->doesntExist()) {
            throw new ApiException('NOT_FOUND');
        }
        $page = Photo::query()->join('daily_logs', 'daily_logs.id', '=', 'photos.daily_log_id')->select('photos.*', 'daily_logs.log_date')
            ->whereIn('photos.daily_log_id', DailyLog::query()->visible()->where('project_id', $data['project_id'])->select('daily_logs.id'))
            ->when($data['from'] ?? null, fn ($q, string $day) => $q->whereDate('daily_logs.log_date', '>=', $day))->when($data['to'] ?? null, fn ($q, string $day) => $q->whereDate('daily_logs.log_date', '<=', $day))->when($data['category'] ?? null, fn ($q, string $name) => $q->where('photos.category', $name))
            ->orderBy('daily_logs.log_date')->orderBy('photos.id')->cursorPaginate(60);

        return Api::page($page, fn (Photo $photo): array => Resources::photo($photo) + ['date' => substr((string) $photo->getAttribute('log_date'), 0, 10)]);
    }

    public function mark(Request $request, Photo $photo, Marks $marks): JsonResponse
    {
        $data = $request->validate(['file' => 'required|file|max:12288', 'shapes' => 'required|json|max:60000']);

        return Api::ok(Resources::photo($marks->keep($photo, $data['file']->getContent(), array_slice((array) json_decode($data['shapes'], true), 0, 200))), 201);
    }

    public function unmark(Photo $photo, Marks $marks): JsonResponse
    {
        return Api::ok(Resources::photo($marks->remove($photo)));
    }

    public function marks(Photo $photo): JsonResponse
    {
        return Api::ok(['shapes' => $photo->marks ?? []]);
    }

    public function marked(Photo $photo, Files $files): Response
    {
        return $files->send($photo->marked_path ?? throw new ApiException('NOT_FOUND'), 'image/jpeg');
    }

    public function weather(Request $request): JsonResponse
    {
        $data = $request->validate(['project_id' => 'required|uuid', 'from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from']);
        $project = Project::query()->visible()->find($data['project_id']) ?? throw new ApiException('NOT_FOUND');
        $days = WeatherDay::query()->where('project_id', $project->id)->whereDate('on_date', '>=', $data['from'])->whereDate('on_date', '<=', $data['to'])->orderBy('on_date')->limit(400)->get();

        return Api::ok(['place' => $project->latitude !== null, 'source' => 'MET Norway', 'days' => $days->map(fn (WeatherDay $day): array => ['date' => $day->on_date->toDateString(), 'condition' => Weather::condition($day->data)] + array_intersect_key($day->data, array_flip(['rain', 'wet_hours', 'high', 'low', 'wind'])))->all()]);
    }
}
