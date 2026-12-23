<?php

namespace App\Modules\Logs;

use App\Models\Photo;
use App\Modules\Billing\Plans;
use App\Modules\Billing\Quota;
use App\Modules\Companies\Tenant;
use App\Support\Files;
use Illuminate\Support\Facades\DB;

/** Arrows, circles and words on a copy of a photo. The photo itself is proof and never changes, so this also works on an approved log. */
final class Marks
{
    private const WIDTH = 1920;

    public function __construct(private Tenant $tenant, private Plans $plans, private Quota $quota, private Files $files) {}

    /** @param list<array<string, mixed>> $shapes what was drawn, so it can be changed later */
    public function keep(Photo $photo, string $jpeg, array $shapes): Photo
    {
        $this->tenant->authorize('logs.write');
        $this->plans->require($this->tenant->company(), 'marks');
        $image = Files::image($jpeg, ['image/jpeg', 'image/png'], (int) config('sitelog.upload.photo_pixels'));
        if (imagesx($image) > self::WIDTH) {
            $image = imagescale($image, self::WIDTH);
        }
        ob_start();
        imagejpeg($image, null, 82);
        $bytes = (string) ob_get_clean();
        $this->quota->take($this->tenant->company(), Quota::STORAGE, strlen($bytes), 'photo_marks', $photo->id);
        [$old, $size] = [$photo->marked_path, (int) $photo->marked_bytes];
        $photo->update(['marked_path' => $this->files->put('photos', 'jpg', $bytes), 'marked_bytes' => strlen($bytes), 'marks' => $shapes]);
        $this->drop($photo, $old, $size);

        return $photo;
    }

    public function remove(Photo $photo): Photo
    {
        $this->tenant->authorize('logs.write');
        [$old, $size] = [$photo->marked_path, (int) $photo->marked_bytes];
        $photo->update(['marked_path' => null, 'marked_bytes' => null, 'marks' => null]);
        $this->drop($photo, $old, $size);

        return $photo;
    }

    private function drop(Photo $photo, ?string $path, int $bytes): void
    {
        if ($path !== null) {
            $this->quota->giveBack($this->tenant->company(), Quota::STORAGE, $bytes, 'all', 'photo_marks_removed', $photo->id);
            DB::afterCommit(fn () => $this->files->delete($path));
        }
    }
}
