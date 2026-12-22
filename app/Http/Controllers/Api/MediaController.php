<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\DailyLog;
use App\Models\Export;
use App\Models\Photo;
use App\Models\Report;
use App\Models\VoiceNote;
use App\Modules\Companies\Tenant;
use App\Modules\Logs\Media;
use App\Modules\Logs\Sections;
use App\Support\Api;
use App\Support\ApiException;
use App\Support\Files;
use App\Support\Resources;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class MediaController extends Controller
{
    private const LINK_MINUTES = 15;

    public function __construct(private Media $media, private Files $files) {}

    public function voice(VoiceNote $voice): Response
    {
        return $this->files->send($voice->path ?? throw new ApiException('GONE'), $voice->mime);
    }

    public function photo(Request $request, Photo $photo): Response
    {
        return $this->files->send($request->query('size') === 'thumb' ? $photo->thumb_path : $photo->path, 'image/jpeg');
    }

    public function voiceLink(VoiceNote $voice): JsonResponse
    {
        return Api::ok(self::link('voice', $voice->id));
    }

    public function photoLink(Request $request, Photo $photo): JsonResponse
    {
        return Api::ok(self::link($request->query('size') === 'thumb' ? 'thumb' : 'photo', $photo->id));
    }

    /** @return array{url: string, expires_at: string} */
    public static function link(string $kind, string $id, array $more = []): array
    {
        $until = now()->addMinutes(self::LINK_MINUTES);

        return ['url' => URL::temporarySignedRoute('api.files', $until, ['kind' => $kind, 'id' => $id] + $more), 'expires_at' => (string) Resources::time($until)];
    }

    /** The signature is the permission. It was given to somebody who may see this file, and it ends soon. */
    public function signed(Request $request, Tenant $tenant, string $kind, string $id): Response
    {
        $model = match ($kind) {
            'voice' => VoiceNote::class, 'report' => Report::class, 'export' => Export::class, default => Photo::class
        };
        $record = $model::query()->withoutGlobalScope('company')->find($id) ?? throw new ApiException('NOT_FOUND');
        $tenant->set(Company::query()->findOrFail($record->company_id));

        return match ($kind) {
            'voice' => $this->files->send($record->path ?? throw new ApiException('GONE'), $record->mime),
            'photo' => $this->files->send($record->path, 'image/jpeg'), 'thumb' => $this->files->send($record->thumb_path, 'image/jpeg'),
            'report' => $this->files->send($record->path ?? throw new ApiException('NOT_READY'), 'application/pdf', $record->file_name),
            'export' => ExportController::send($this->files, $record, (int) $request->query('number')),
        };
    }

    public function updateVoice(Request $request, VoiceNote $voice): JsonResponse
    {
        $data = $request->validate(['transcript' => 'present|nullable|string|max:20000', 'lock_version' => 'required|integer']);

        return Api::ok(Resources::log($this->media->updateTranscript($voice->load('log'), (string) $data['transcript'], $data['lock_version'])));
    }

    public function updatePhoto(Request $request, Photo $photo): JsonResponse
    {
        $data = $request->validate([
            'caption_bn' => 'nullable|string|max:500', 'caption_en' => 'nullable|string|max:500', 'category' => ['nullable', Rule::in(Photo::CATEGORIES)], 'related_section' => ['nullable', Rule::in(Sections::names())], 'include_in_report' => 'sometimes|required|boolean', 'lock_version' => 'required|integer',
        ]);

        return Api::ok(Resources::log($this->media->updatePhoto($photo->load('log'), $data)));
    }

    public function deleteVoice(VoiceNote $voice): JsonResponse
    {
        return Api::ok(Resources::log($this->media->delete($voice->load('log'))));
    }

    public function deletePhoto(Photo $photo): JsonResponse
    {
        return Api::ok(Resources::log($this->media->delete($photo->load('log'))));
    }

    public function order(Request $request, DailyLog $log): JsonResponse
    {
        $data = $request->validate(['kind' => 'required|in:photos,voice_notes', 'ids' => 'required|array|max:100', 'ids.*' => 'uuid']);

        return Api::ok(Resources::log($this->media->order($log, $data['kind'], $data['ids'])));
    }
}
