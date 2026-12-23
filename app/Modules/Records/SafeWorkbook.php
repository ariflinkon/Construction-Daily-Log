<?php

namespace App\Modules\Records;

use ZipArchive;

/**
 * Looks through an Excel file before a reader opens it. A crafted file can hold one tag of a gigabyte, or unpack to one, and take all the
 * memory of the server (GHSA-84qc-g7hh-cwgg). The library's own fix needs PHP 8.4, and the live host answers with 8.3.
 */
final class SafeWorkbook
{
    /** Everything in the file together, unpacked. */
    private const UNPACKED = 80_000_000;

    /** From one "<" to the next. XML allows none inside a tag, so no tag is longer. A cell holds at most 32,767 letters. */
    private const RUN = 300_000;

    private const CHUNK = 262_144;

    public static function check(string $path): bool
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }
        try {
            $total = 0;
            for ($n = 0; $n < $zip->numFiles; $n++) {
                // The sizes written in the file may lie, so what comes out is counted.
                $entry = $zip->getStreamIndex($n);
                if ($entry === false || ! self::entry($entry, $total)) {
                    return false;
                }
            }

            return true;
        } finally {
            $zip->close();
        }
    }

    /** @param resource $entry */
    private static function entry($entry, int &$total): bool
    {
        $run = 0;
        $xml = null;
        try {
            while (! feof($entry)) {
                $chunk = fread($entry, self::CHUNK);
                if ($chunk === false) {
                    return false;
                }
                if (($total += strlen($chunk)) > self::UNPACKED) {
                    return false;
                }
                // Pictures and printer settings are never read as XML. In any encoding XML begins with one of these.
                $start = ltrim($chunk);
                $xml ??= $start === '' ? null : preg_match('/^(\x00{0,3}<|\xEF\xBB\xBF|\xFE\xFF|\xFF\xFE|\x4C\x6F\xA7\x94)/', $start) === 1;
                if ($xml === false) {
                    continue;
                }
                // A chunk is shorter than the longest run allowed, so only what goes on from the chunk before can be too long.
                $first = strpos($chunk, '<');
                $longest = $run + ($first === false ? strlen($chunk) : $first);
                $run = $first === false ? $longest : strlen($chunk) - strrpos($chunk, '<');
                if ($longest > self::RUN) {
                    return false;
                }
            }

            return true;
        } finally {
            fclose($entry);
        }
    }
}
