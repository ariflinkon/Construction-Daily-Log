<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyLog;
use App\Models\LogItem;
use App\Modules\Logs\Logs;
use App\Modules\Logs\Sections;
use App\Support\Api;
use App\Support\Resources;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Rows of a log. Every answer is the whole log, so the page never shows an old total beside a new row. */
class ItemController extends Controller
{
    public function __construct(private Logs $logs) {}

    public function store(Request $request, DailyLog $log): JsonResponse
    {
        $section = $this->section($request);
        $data = $request->validate(['id' => 'sometimes|uuid:7', 'data' => 'required|array', 'position' => 'nullable|integer|min:0|max:1000'] + Sections::rules($section));

        return Api::ok(Resources::log($this->logs->addItem($log, $section, $data['data'], $data['position'] ?? null, $data['id'] ?? null)), 201);
    }

    public function update(Request $request, LogItem $item): JsonResponse
    {
        $data = $request->validate(['data' => 'sometimes|array', 'needs_check' => 'sometimes|boolean', 'lock_version' => 'required|integer'] + ($request->has('data') ? Sections::rules($item->section, partial: true) : []));

        return Api::ok(Resources::log($this->logs->updateItem($item->load('log'), $data)));
    }

    public function destroy(LogItem $item): JsonResponse
    {
        return Api::ok(Resources::log($this->logs->deleteItem($item->load('log'))));
    }

    public function order(Request $request, DailyLog $log): JsonResponse
    {
        $section = $this->section($request);
        $data = $request->validate(['ids' => 'required|array|max:200', 'ids.*' => 'uuid']);

        return Api::ok(Resources::log($this->logs->orderItems($log, $section, $data['ids'])));
    }

    private function section(Request $request): string
    {
        return $request->validate(['section' => ['required', Rule::in(Sections::names())]])['section'];
    }
}
