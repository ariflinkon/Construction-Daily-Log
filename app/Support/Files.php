<?php

namespace App\Support;

use App\Modules\Companies\Tenant;
use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\File;

/** The private files of a company. Names are made here, never taken from a person. */
final class Files
{
    public function __construct(private Tenant $tenant) {}

    public function disk(): Filesystem
    {
        return Storage::disk(config('sitelog.disk'));
    }

    public function put(string $folder, string $extension, string $bytes): string
    {
        $path = 'companies/'.$this->tenant->idOrFail()."/$folder/".Str::uuid7().".$extension";
        if (! $this->disk()->put($path, $bytes)) {
            throw new ApiException('SERVER_ERROR');
        }

        return $path;
    }

    public function delete(?string ...$paths): void
    {
        $this->disk()->delete(array_values(array_filter($paths)));
    }

    public function read(string $path): string
    {
        return $this->disk()->get($path) ?? throw new ApiException('NOT_FOUND');
    }

    /** A file on this machine with the same content. Remote ones are copied for the length of the request. */
    public function local(string $path): string
    {
        $disk = $this->disk();
        if (! $disk->exists($path)) {
            throw new ApiException('NOT_FOUND');
        }
        if (config('filesystems.disks.'.config('sitelog.disk').'.driver') === 'local') {
            return $disk->path($path);
        }
        $copy = tempnam(sys_get_temp_dir(), 'slg');
        file_put_contents($copy, $disk->readStream($path));
        register_shutdown_function(fn () => @unlink($copy));

        return $copy;
    }

    /** Sends a private file. Range requests work, so sound can start in the middle. */
    public function send(string $path, string $type, ?string $download = null, bool $inline = true): BinaryFileResponse
    {
        $response = new BinaryFileResponse(new File($this->local($path)), 200, ['Content-Type' => $type, 'Cache-Control' => 'private, max-age=0, must-revalidate', 'X-Robots-Tag' => 'noindex, nofollow'], false, null, true);
        if ($download !== null) {
            $response->setContentDisposition($inline ? 'inline' : 'attachment', $download, Str::ascii($download));
        }

        return $response->prepare(app(Request::class));
    }

    /** Draws an uploaded image again as a PNG that fits the width. Transparency stays. */
    public function storePng(string $bytes, string $folder, int $width): string
    {
        $image = self::image($bytes, ['image/png', 'image/jpeg', 'image/webp'], 16_000_000);
        if (imagesx($image) > $width) {
            $image = imagescale($image, $width, -1, IMG_BICUBIC);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);
        ob_start();
        imagepng($image, null, 9);

        return $this->put($folder, 'png', (string) ob_get_clean());
    }

    /**
     * Opens an image by what it is, not by its name. The size is checked before anything is unpacked.
     *
     * @param  list<string>  $types
     */
    public static function image(string $bytes, array $types, int $pixels): GdImage
    {
        $size = @getimagesizefromstring($bytes);
        if ($size === false || ! in_array($size['mime'], $types, true)) {
            throw new ApiException('WRONG_FILE_TYPE');
        }
        if ($size[0] < 8 || $size[1] < 8 || $pixels < $size[0] * $size[1]) {
            throw new ApiException('FILE_TOO_LARGE', ['reason' => 'pixels']);
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new ApiException('WRONG_FILE_TYPE');
        }
        imagepalettetotruecolor($image);

        return $image;
    }
}
