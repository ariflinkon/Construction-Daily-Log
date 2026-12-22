<?php

namespace App\Modules\Capture;

use App\Support\ApiException;

/**
 * What a sound file really is, by its first bytes, and how long it plays, by its own frames.
 * The AI provider reads MP3, AAC, FLAC and WAV. WebM and Opus are refused: the web app turns them into MP3 before it uploads.
 */
final readonly class AudioFile
{
    private const MP3_RATES = [
        3 => [44100, 48000, 32000], 2 => [22050, 24000, 16000], 0 => [11025, 12000, 8000],
    ];

    /** kbit/s of layer 3 */
    private const MP3_BITS = [
        3 => [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320], 2 => [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160],
    ];

    private const AAC_RATES = [96000, 88200, 64000, 48000, 44100, 32000, 24000, 22050, 16000, 12000, 11025, 8000, 7350];

    private function __construct(public string $mime, public string $extension, public int $milliseconds) {}

    public static function read(string $bytes): self
    {
        $file = match (true) {
            str_starts_with($bytes, 'fLaC') => self::flac($bytes),
            str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WAVE' => self::wav($bytes),
            default => self::frames($bytes),
        };

        return $file !== null && $file->milliseconds > 0 ? $file : throw new ApiException('WRONG_FILE_TYPE');
    }

    private static function frames(string $bytes): ?self
    {
        $at = 0;
        if (str_starts_with($bytes, 'ID3') && strlen($bytes) > 10) {
            $size = 0;
            foreach (str_split(substr($bytes, 6, 4)) as $byte) {
                $size = $size * 128 + (ord($byte) & 127);
            }
            $at = 10 + $size;
        }
        $end = strlen($bytes);
        $seconds = 0.0;
        $frames = 0;
        $kind = null;
        while ($at + 7 <= $end) {
            [$b0, $b1, $b2] = [ord($bytes[$at]), ord($bytes[$at + 1]), ord($bytes[$at + 2])];
            if ($b0 !== 0xFF || ($b1 & 0xE0) !== 0xE0) {
                break;
            }
            $layer = ($b1 >> 1) & 3;
            if (($b1 & 0xF6) === 0xF0) {
                $rate = self::AAC_RATES[($b2 >> 2) & 15] ?? null;
                $length = ((ord($bytes[$at + 3]) & 3) << 11) | (ord($bytes[$at + 4]) << 3) | (ord($bytes[$at + 5]) >> 5);
                $samples = 1024 * ((ord($bytes[$at + 6]) & 3) + 1);
                $found = 'aac';
            } elseif ($layer === 1) {
                $version = ($b1 >> 3) & 3;
                $rate = self::MP3_RATES[$version][($b2 >> 2) & 3] ?? null;
                $bits = (self::MP3_BITS[$version === 3 ? 3 : 2][$b2 >> 4] ?? 0) * 1000;
                $samples = $version === 3 ? 1152 : 576;
                $length = $rate === null || $bits === 0 ? 0 : intdiv(intdiv($samples, 8) * $bits, $rate) + (($b2 >> 1) & 1);
                $found = 'mp3';
            } else {
                break;
            }
            if ($rate === null || $length < 7 || ($kind !== null && $kind !== $found)) {
                break;
            }
            $kind = $found;
            $seconds += $samples / $rate;
            $frames++;
            $at += $length;
        }
        // Random bytes can look like one frame, never like many in a row. A tag of up to 1 KB may follow the last one.
        if ($frames < 8 || $end - $at > 1024 + 227) {
            return null;
        }

        return new self($kind === 'aac' ? 'audio/aac' : 'audio/mpeg', $kind, (int) round($seconds * 1000));
    }

    private static function flac(string $bytes): ?self
    {
        if (strlen($bytes) < 42 || (ord($bytes[4]) & 127) !== 0) {
            return null;
        }
        $rate = (ord($bytes[18]) << 12) | (ord($bytes[19]) << 4) | (ord($bytes[20]) >> 4);
        $samples = ((ord($bytes[21]) & 15) << 32) | unpack('N', $bytes, 22)[1];

        return $rate === 0 || $samples === 0 ? null : new self('audio/flac', 'flac', (int) round($samples * 1000 / $rate));
    }

    private static function wav(string $bytes): ?self
    {
        $at = 12;
        $perSecond = 0;
        while ($at + 8 <= strlen($bytes)) {
            $name = substr($bytes, $at, 4);
            $size = unpack('V', $bytes, $at + 4)[1];
            if ($name === 'fmt ' && $size >= 16) {
                // Only plain samples. Anything packed inside a WAV is not what the provider documents.
                if (unpack('v', $bytes, $at + 8)[1] !== 1) {
                    return null;
                }
                $perSecond = unpack('V', $bytes, $at + 16)[1];
            }
            if ($name === 'data' && $perSecond > 0) {
                return new self('audio/wav', 'wav', (int) round(min($size, strlen($bytes) - $at - 8) * 1000 / $perSecond));
            }
            $at += 8 + $size + ($size & 1);
        }

        return null;
    }
}
