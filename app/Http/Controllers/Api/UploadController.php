<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyLog;
use App\Models\Photo;
use App\Models\Upload;
use App\Modules\Capture\Uploads;
use App\Support\Api;
use App\Support\ApiException;
use App\Support\Resources;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UploadController extends Controller
{
    public function __construct(private Uploads $uploads) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'log_id' => 'required|uuid', 'kind' => 'required|in:voice,photo', 'bytes' => 'required|integer|min:1|max:1000000000', 'sha256' => ['required', 'regex:/^[0-9a-fA-F]{64}$/'], 'captured_at' => 'nullable|date', 'position' => 'nullable|integer|min:0|max:10000',
        ]);
        $log = DailyLog::query()->visible()->find($data['log_id']) ?? throw new ApiException('NOT_FOUND');

        return Api::ok(Resources::upload($this->uploads->start($log, $data)), 201);
    }

    public function show(Upload $upload): JsonResponse
    {
        return Api::ok(Resources::upload($upload));
    }

    /** The body is the bytes of the part. */
    public function part(Request $request, Upload $upload, int $number): JsonResponse
    {
        return Api::ok(Resources::upload($this->uploads->part($upload, $number, $request->getContent(), $request->header('X-Part-SHA256'))));
    }

    public function complete(Upload $upload): JsonResponse
    {
        $media = $this->uploads->complete($upload);

        return Api::ok($media instanceof Photo ? ['kind' => 'photo', 'photo' => Resources::photo($media), 'voice_note' => null] : ['kind' => 'voice', 'photo' => null, 'voice_note' => Resources::voiceNote($media)]);
    }
}
