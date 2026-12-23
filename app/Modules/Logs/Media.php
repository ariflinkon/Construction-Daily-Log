<?php

namespace App\Modules\Logs;

use App\Models\DailyLog;
use App\Models\LogRevision;
use App\Models\Photo;
use App\Models\VoiceNote;
use App\Modules\Billing\Quota;
use App\Modules\Companies\Tenant;
use App\Support\ApiException;
use App\Support\Files;
use App\Support\Resources;

/** Captions, transcripts, order and removal of what was captured. */
final class Media
{
    public function __construct(private Tenant $tenant, private Logs $logs, private Quota $quota, private Files $files) {}

    /** @param array<string, mixed> $data */
    public function updatePhoto(Photo $photo, array $data): DailyLog
    {
        return $this->logs->change($photo->log, null, function () use ($photo, $data): void {
            $photo = Photo::query()->lockForUpdate()->findOrFail($photo->id);
            if ($data['lock_version'] !== $photo->lock_version) {
                throw new ApiException('CONFLICT', ['current' => Resources::photo($photo)]);
            }
            $photo->fill(array_diff_key($data, ['lock_version' => 1]));
            if (array_intersect(['caption_bn', 'caption_en', 'category'], array_keys($data)) !== []) {
                $photo->fill(['caption_edited' => true, 'needs_check' => false]);
            }
            $photo->lock_version++;
            $photo->save();
        });
    }

    public function updateTranscript(VoiceNote $note, string $transcript, int $version): DailyLog
    {
        return $this->logs->change($note->log, null, function () use ($note, $transcript, $version): void {
            $note = VoiceNote::query()->lockForUpdate()->findOrFail($note->id);
            if ($version !== $note->lock_version) {
                throw new ApiException('CONFLICT', ['current' => Resources::voiceNote($note)]);
            }
            $note->update(['transcript' => $transcript, 'transcript_edited' => true, 'lock_version' => $note->lock_version + 1]);
        });
    }

    public function delete(Photo|VoiceNote $media): DailyLog
    {
        // An approved revision shows this photo for ever, so its file stays and keeps counting.
        $keep = $media instanceof Photo && LogRevision::query()->where('daily_log_id', $media->daily_log_id)->get()->contains(fn (LogRevision $revision): bool => in_array($media->id, array_column($revision->content['photos'], 'id'), true));
        $log = $this->logs->change($media->log, null, function () use ($media, $keep): void {
            if (! $keep) {
                $this->quota->giveBack($this->tenant->company(), Quota::STORAGE, $media->path === null ? 0 : $media->bytes + ($media instanceof Photo ? (int) $media->marked_bytes : 0), 'all', 'deleted', $media->id);
            }
            $media->delete();
        });
        if ($keep) {
            return $log;
        }
        $this->files->delete($media->path, ...$media instanceof Photo ? [$media->thumb_path, $media->marked_path] : []);

        return $log;
    }

    /** @param list<string> $ids */
    public function order(DailyLog $log, string $kind, array $ids): DailyLog
    {
        return $this->logs->change($log, null, function (DailyLog $log) use ($kind, $ids): void {
            foreach (($kind === 'photos' ? $log->photos() : $log->voiceNotes())->get() as $media) {
                $place = array_search($media->id, $ids, true);
                $media->update(['position' => $place === false ? count($ids) + 1 : $place + 1]);
            }
        });
    }

    /** Before a whole log goes, its files stop counting. */
    public function freeStorage(DailyLog $log): void
    {
        $bytes = (int) $log->photos()->sum('bytes') + (int) $log->photos()->sum('marked_bytes') + (int) $log->voiceNotes()->whereNotNull('path')->sum('bytes');
        if ($bytes > 0) {
            $this->quota->giveBack($this->tenant->company(), Quota::STORAGE, $bytes, 'all', 'deleted', $log->id);
        }
    }
}
