<?php

namespace App\Modules\System;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * An encrypted copy of the database, one JSON row per line. It needs no shell command, which the host may refuse.
 * Short-lived tables are left out, and so are the photos and the sound, which the host copies. Set BACKUP_DISK to storage outside this hosting account.
 */
final class Backup
{
    private const SKIP = ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'migrations', 'idempotency_keys', 'app_auth_codes'];

    private const PIECE = 1_048_576;

    public function __construct(private Alarm $alarm) {}

    public function run(): ?string
    {
        try {
            $file = 'backups/sitelog-'.now()->format('Ymd-His').'.bak';
            $temp = tempnam(sys_get_temp_dir(), 'bak');
            $out = fopen($temp, 'wb');
            $buffer = '';
            $piece = 0;
            foreach (Schema::getTableListing(Schema::getCurrentSchemaListing(), false) as $table) {
                if (in_array($table, self::SKIP, true)) {
                    continue;
                }
                foreach (DB::table($table)->cursor() as $row) {
                    $buffer .= json_encode([$table, $row], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
                    if (strlen($buffer) > self::PIECE) {
                        fwrite($out, $this->seal($buffer, $piece++, false));
                        $buffer = '';
                    }
                }
            }
            fwrite($out, $this->seal($buffer, $piece, true));
            fclose($out);
            $stream = fopen($temp, 'rb');
            Storage::disk(config('sitelog.backup.disk'))->put($file, $stream);
            fclose($stream);
            unlink($temp);
            $this->prune();

            return $file;
        } catch (Throwable $error) {
            report($error);
            $this->alarm->raise('backup', 'The database backup of today was not made. The log says why.');

            return null;
        }
    }

    /** Checks the whole file before it changes anything. */
    public function restore(string $file): int
    {
        $rows = [];
        $in = Storage::disk(config('sitelog.backup.disk'))->readStream($file) ?? throw new RuntimeException('No such backup');
        $complete = false;
        for ($piece = 0; ($length = fread($in, 4)) !== '' && $length !== false; $piece++) {
            $sealed = stream_get_contents($in, unpack('N', $length)[1]);
            foreach ([false, true] as $last) {
                $plain = openssl_decrypt(substr($sealed, 28), 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, substr($sealed, 0, 12), substr($sealed, 12, 16), $piece.($last ? 'end' : ''));
                if ($plain !== false) {
                    break;
                }
            }
            if ($plain === false) {
                throw new RuntimeException('Wrong key, or the file is damaged');
            }
            $complete = $last;
            foreach (array_filter(explode("\n", (string) gzdecode($plain))) as $line) {
                [$table, $row] = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                $rows[$table][] = $row;
            }
        }
        if (! $complete) {
            throw new RuntimeException('The file is cut short');
        }

        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($rows): void {
                foreach (Schema::getTableListing(Schema::getCurrentSchemaListing(), false) as $table) {
                    if (! in_array($table, self::SKIP, true)) {
                        DB::table($table)->delete();
                    }
                }
                foreach ($rows as $table => $items) {
                    foreach (array_chunk($items, 50) as $chunk) {
                        DB::table($table)->insert($chunk);
                    }
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        return array_sum(array_map(count(...), $rows));
    }

    /** The piece number and an end mark are signed too, so pieces cannot be dropped or reordered. */
    private function seal(string $plain, int $piece, bool $last): string
    {
        $iv = random_bytes(12);
        $cipher = openssl_encrypt((string) gzencode($plain), 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag, $piece.($last ? 'end' : ''));
        $sealed = $iv.$tag.$cipher;

        return pack('N', strlen($sealed)).$sealed;
    }

    private function key(): string
    {
        // With or without the "base64:" that deploy/configure.php and `key:generate --show` put in front.
        $key = (string) base64_decode(preg_replace('/^base64:/', '', (string) config('sitelog.backup.key')), true);

        return strlen($key) === 32 ? $key : throw new RuntimeException('BACKUP_KEY must be 32 bytes in Base64');
    }

    private function prune(): void
    {
        $disk = Storage::disk(config('sitelog.backup.disk'));
        foreach ($disk->files('backups') as $file) {
            if ($disk->lastModified($file) < now()->subDays(config('sitelog.backup.keep_days'))->timestamp) {
                $disk->delete($file);
            }
        }
    }
}
