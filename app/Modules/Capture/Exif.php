<?php

namespace App\Modules\Capture;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Reads only the time and the rotation from a JPEG. The place is never read, and the stored copy keeps nothing of this.
 * Written here because the exif extension is not on every host.
 */
final readonly class Exif
{
    private const ORIENTATION = 0x0112;

    private const EXIF_POINTER = 0x8769;

    private const TAKEN = 0x9003;

    private const OFFSET = 0x9011;

    public function __construct(public ?CarbonImmutable $takenAt = null, public int $orientation = 1) {}

    public static function read(string $jpeg): self
    {
        try {
            $tiff = self::block($jpeg);

            return $tiff === null ? new self : self::parse($tiff);
        } catch (Throwable) {
            // A damaged header only costs us the time.
            return new self;
        }
    }

    private static function block(string $jpeg): ?string
    {
        $at = 2;
        while (substr($jpeg, 0, 2) === "\xFF\xD8" && $at + 4 < strlen($jpeg) && $jpeg[$at] === "\xFF") {
            $marker = ord($jpeg[$at + 1]);
            $length = unpack('n', $jpeg, $at + 2)[1];
            if ($marker === 0xE1 && substr($jpeg, $at + 4, 6) === "Exif\0\0") {
                return substr($jpeg, $at + 10, $length - 8);
            }
            if ($marker === 0xDA || $length < 2) {
                break;
            }
            $at += 2 + $length;
        }

        return null;
    }

    private static function parse(string $tiff): self
    {
        $little = str_starts_with($tiff, 'II');
        [$short, $long] = $little ? ['v', 'V'] : ['n', 'N'];
        $entries = function (int $at) use ($tiff, $short, $long): array {
            $found = [];
            $count = min(200, unpack($short, $tiff, $at)[1]);
            for ($i = 0; $i < $count; $i++) {
                $entry = $at + 2 + $i * 12;
                $type = unpack($short, $tiff, $entry + 2)[1];
                $size = unpack($long, $tiff, $entry + 4)[1];
                $found[unpack($short, $tiff, $entry)[1]] = match (true) {
                    $type === 3 => unpack($short, $tiff, $entry + 8)[1],
                    $type === 4 => unpack($long, $tiff, $entry + 8)[1],
                    $type === 2 && $size <= 64 => rtrim($size <= 4 ? substr($tiff, $entry + 8, $size) : substr($tiff, unpack($long, $tiff, $entry + 8)[1], $size), "\0 "),
                    default => null,
                };
            }

            return $found;
        };
        $main = $entries(unpack($long, $tiff, 4)[1]);
        $photo = is_int($main[self::EXIF_POINTER] ?? null) ? $entries($main[self::EXIF_POINTER]) : [];
        $orientation = $main[self::ORIENTATION] ?? 1;

        return new self(self::time($photo[self::TAKEN] ?? null, $photo[self::OFFSET] ?? null), $orientation >= 1 && $orientation <= 8 ? $orientation : 1);
    }

    /** Cameras write local time. Without a zone in the file it is Bangladesh time. */
    private static function time(?string $text, ?string $zone): ?CarbonImmutable
    {
        if ($text === null || ! preg_match('/^(\d{4}):(\d\d):(\d\d) (\d\d:\d\d:\d\d)$/', $text, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }
        $time = CarbonImmutable::parse("$m[1]-$m[2]-$m[3] $m[4]", $zone !== null && preg_match('/^[+-]\d\d:\d\d$/', $zone) ? $zone : 'Asia/Dhaka')->utc();

        return $time->isAfter('2000-01-01') && $time->isBefore(now()->addDay()) ? $time : null;
    }
}
