<?php

namespace App\Modules\Capture;

use App\Support\Files;

/** A photo drawn again: upright, at most 1,600 px, JPEG. Drawing it again drops the place and everything else hidden in the file. */
final readonly class Picture
{
    private const SIDE = 1600;

    private const THUMB = 400;

    private function __construct(public string $jpeg, public string $thumb, public int $width, public int $height) {}

    public static function from(string $bytes, int $orientation): self
    {
        $image = Files::image($bytes, ['image/jpeg', 'image/png', 'image/webp'], config('sitelog.upload.photo_pixels'));
        $image = self::fit($image, self::SIDE);
        $image = match ($orientation) {
            3, 4 => imagerotate($image, 180, 0), 5, 6 => imagerotate($image, -90, 0), 7, 8 => imagerotate($image, 90, 0), default => $image,
        };
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return new self(self::jpeg($image, 82), self::jpeg(self::fit($image, self::THUMB), 75), imagesx($image), imagesy($image));
    }

    private static function fit(\GdImage $image, int $side): \GdImage
    {
        [$width, $height] = [imagesx($image), imagesy($image)];
        $scale = min(1, $side / max($width, $height));
        [$w, $h] = [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
        $canvas = imagecreatetruecolor($w, $h);
        // A see-through PNG gets white paper, not black.
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $w, $h, $width, $height);

        return $canvas;
    }

    private static function jpeg(\GdImage $image, int $quality): string
    {
        ob_start();
        imagejpeg($image, null, $quality);

        return (string) ob_get_clean();
    }
}
