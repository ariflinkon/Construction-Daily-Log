<?php

namespace App\Modules\Capture;

use App\Models\DailyLog;
use App\Models\Photo;
use App\Models\Upload;
use App\Models\VoiceNote;
use App\Modules\Billing\Access;
use App\Modules\Billing\Quota;
use App\Modules\Companies\Tenant;
use App\Support\ApiException;
use App\Support\Files;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Files arrive in 1 MB parts, so a weak connection only repeats a part. Parts wait on this machine;
 * the finished file goes to the private disk. Every limit is checked here, whatever the app said.
 */
final class Uploads
{
    public function __construct(private Tenant $tenant, private Access $access, private Quota $quota, private Files $files) {}

    /** @param array<string, mixed> $data */
    public function start(DailyLog $log, array $data): Upload
    {
        $this->tenant->authorize('logs.write');
        $this->assertOpen($log);
        $limit = config("sitelog.upload.{$data['kind']}_bytes");
        if ($data['bytes'] > $limit) {
            throw new ApiException('FILE_TOO_LARGE', ['limit_mb' => intdiv($limit, 1024 ** 2)]);
        }
        $this->assertRoom($log, $data['kind']);
        $company = $this->tenant->company();
        $storage = $this->quota->limit($company, Quota::STORAGE);
        if ($storage !== null && $this->quota->used($company, Quota::STORAGE) + $data['bytes'] > $storage) {
            throw new ApiException('STORAGE_FULL', ['used' => $this->quota->used($company, Quota::STORAGE), 'limit' => $storage]);
        }
        if (Upload::query()->where(['user_id' => $this->tenant->user()->id, 'status' => 'open'])->where('expires_at', '>', now())->count() >= config('sitelog.upload.open_uploads')) {
            throw new ApiException('RATE_LIMITED', ['retry_after' => 60]);
        }

        return Upload::query()->create([
            'daily_log_id' => $log->id, 'user_id' => $this->tenant->user()->id, 'kind' => $data['kind'], 'bytes' => $data['bytes'], 'sha256' => strtolower($data['sha256']),
            'parts' => (int) ceil($data['bytes'] / config('sitelog.upload.part_bytes')), 'received' => [], 'status' => 'open', 'expires_at' => now()->addDays(7),
            'meta' => ['at' => $data['captured_at'] ?? null, 'position' => $data['position'] ?? null],
        ]);
    }

    /** Sending the same part again replaces it. */
    public function part(Upload $upload, int $number, string $bytes, ?string $sha256): Upload
    {
        $this->assertMine($upload);
        if ($upload->status !== 'open') {
            return $upload;
        }
        if ($number < 1 || $number > $upload->parts) {
            throw new ApiException('NOT_FOUND');
        }
        $size = config('sitelog.upload.part_bytes');
        $expected = $number < $upload->parts ? $size : $upload->bytes - $size * ($upload->parts - 1);
        if (strlen($bytes) !== $expected || ($sha256 !== null && ! hash_equals(strtolower($sha256), hash('sha256', $bytes)))) {
            throw new ApiException('WRONG_CHECKSUM', ['part' => $number]);
        }
        File::ensureDirectoryExists($this->folder($upload), 0700);
        // Written beside and moved, so a cut connection never leaves half a part.
        $path = $this->folder($upload)."/$number";
        file_put_contents("$path.new", $bytes);
        rename("$path.new", $path);

        return DB::transaction(function () use ($upload, $number): Upload {
            $upload = Upload::query()->lockForUpdate()->findOrFail($upload->id);
            $received = array_values(array_unique([...$upload->received, $number]));
            sort($received);
            $upload->update(['received' => $received]);

            return $upload;
        });
    }

    /** Puts the parts together and makes the voice note or photo. Doing it twice gives the same record. */
    public function complete(Upload $upload): VoiceNote|Photo
    {
        $this->assertMine($upload);
        if ($upload->status === 'open') {
            $missing = array_values(array_diff(range(1, $upload->parts), $upload->received));
            if ($missing !== []) {
                throw new ApiException('UPLOAD_INCOMPLETE', ['missing' => $missing]);
            }
            $bytes = '';
            for ($n = 1; $n <= $upload->parts; $n++) {
                $bytes .= (string) @file_get_contents($this->folder($upload)."/$n");
            }
            if (! hash_equals($upload->sha256, hash('sha256', $bytes))) {
                // The parts are of no use together. The app sends them all again.
                $upload->update(['received' => []]);
                File::deleteDirectory($this->folder($upload));
                throw new ApiException('WRONG_CHECKSUM');
            }
            try {
                $upload->kind === 'voice' ? $this->voice($upload, $bytes) : $this->photo($upload, $bytes);
            } catch (ApiException $refusal) {
                if (in_array($refusal->errorCode, ['WRONG_FILE_TYPE', 'VOICE_TOO_LONG', 'FILE_TOO_LARGE'], true)) {
                    $upload->update(['status' => 'refused']);
                    File::deleteDirectory($this->folder($upload));
                }
                throw $refusal;
            }
            File::deleteDirectory($this->folder($upload));
            $upload->refresh();
        }
        if ($upload->status !== 'done') {
            throw new ApiException('GONE');
        }

        return ($upload->kind === 'voice' ? VoiceNote::query() : Photo::query())->find($upload->media_id) ?? throw new ApiException('GONE');
    }

    /** Uploads nobody finished within a week. The phone still has the recording. */
    public function prune(): void
    {
        foreach (Upload::query()->withoutGlobalScope('company')->where('expires_at', '<', now())->limit(500)->get() as $upload) {
            File::deleteDirectory($this->folder($upload));
            $upload->delete();
        }
    }

    private function voice(Upload $upload, string $bytes): void
    {
        $audio = AudioFile::read($bytes);
        // The encoder adds a little silence at both ends.
        if ($audio->milliseconds > config('sitelog.upload.voice_seconds') * 1000 + 1500) {
            throw new ApiException('VOICE_TOO_LONG', ['minutes' => intdiv(config('sitelog.upload.voice_seconds'), 60)]);
        }
        $path = $this->files->put('voice', $audio->extension, $bytes);
        $this->finish($upload, [$path], strlen($bytes), fn (DailyLog $log) => VoiceNote::query()->create([
            'daily_log_id' => $log->id, 'created_by' => $upload->user_id, 'position' => $upload->meta['position'] ?? (int) $log->voiceNotes()->max('position') + 1,
            'path' => $path, 'mime' => $audio->mime, 'bytes' => strlen($bytes), 'duration_ms' => $audio->milliseconds, 'sha256' => $upload->sha256, 'recorded_at' => $this->time($upload) ?? now(),
        ]));
    }

    private function photo(Upload $upload, string $bytes): void
    {
        $exif = Exif::read($bytes);
        $picture = Picture::from($bytes, $exif->orientation);
        [$paths, $size] = [[$this->files->put('photos', 'jpg', $picture->jpeg), $this->files->put('thumbs', 'jpg', $picture->thumb)], strlen($picture->jpeg) + strlen($picture->thumb)];
        $said = $this->time($upload);
        $this->finish($upload, $paths, $size, fn (DailyLog $log) => Photo::query()->create([
            'daily_log_id' => $log->id, 'created_by' => $upload->user_id, 'position' => $upload->meta['position'] ?? (int) $log->photos()->max('position') + 1,
            'path' => $paths[0], 'thumb_path' => $paths[1], 'bytes' => $size, 'width' => $picture->width, 'height' => $picture->height, 'sha256' => hash('sha256', $picture->jpeg),
            'taken_at' => $exif->takenAt ?? $said ?? now(), 'taken_from' => $exif->takenAt !== null ? 'exif' : ($said !== null ? 'phone' : 'upload'),
        ]));
    }

    /**
     * The record, the storage it uses and the end of the upload are one step.
     *
     * @param  list<string>  $paths
     * @param  callable(DailyLog): (VoiceNote|Photo)  $create
     */
    private function finish(Upload $upload, array $paths, int $size, callable $create): void
    {
        try {
            $made = DB::transaction(function () use ($upload, $size, $create): bool {
                $log = DailyLog::query()->lockForUpdate()->findOrFail($upload->daily_log_id);
                if (Upload::query()->lockForUpdate()->findOrFail($upload->id)->status !== 'open') {
                    return false;
                }
                $this->assertOpen($log);
                $this->assertRoom($log, $upload->kind);
                $this->quota->take($this->tenant->company(), Quota::STORAGE, $size, $upload->kind, $upload->id);
                $media = $create($log);
                $upload->update(['status' => 'done', 'media_id' => $media->id]);
                $log->lock_version++;
                $log->save();

                return true;
            });
        } catch (\Throwable $error) {
            $this->files->delete(...$paths);
            throw $error;
        }
        if (! $made) {
            // The same upload was finished by another request at this moment.
            $this->files->delete(...$paths);
        }
    }

    private function assertRoom(DailyLog $log, string $kind): void
    {
        [$used, $limit, $code] = $kind === 'photo'
            ? [$log->photos()->count(), $this->access->limit($this->tenant->company(), 'max_photos_per_log'), 'PHOTO_LIMIT_REACHED']
            : [$log->voiceNotes()->count(), config('sitelog.upload.voice_notes_per_log'), 'VOICE_NOTE_LIMIT_REACHED'];
        if ($limit !== null && $used >= $limit) {
            throw new ApiException($code, ['used' => $used, 'limit' => $limit]);
        }
    }

    private function assertOpen(DailyLog $log): void
    {
        if (! $log->open()) {
            throw new ApiException('LOG_LOCKED', ['status' => $log->status]);
        }
    }

    private function assertMine(Upload $upload): void
    {
        $this->tenant->authorize('logs.write');
        if ($upload->user_id !== $this->tenant->user()?->id) {
            throw new ApiException('NOT_FOUND');
        }
    }

    private function time(Upload $upload): ?CarbonImmutable
    {
        $time = isset($upload->meta['at']) ? rescue(fn () => CarbonImmutable::parse($upload->meta['at'])->utc(), null, false) : null;

        return $time !== null && $time->isAfter('2000-01-01') && $time->isBefore(now()->addDay()) ? $time : null;
    }

    private function folder(Upload $upload): string
    {
        return storage_path('app/uploads/'.$upload->id);
    }
}
