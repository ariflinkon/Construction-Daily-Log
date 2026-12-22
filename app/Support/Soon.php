<?php

namespace App\Support;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/**
 * Puts work in the queue, and lets the request that asked for it start on the queue after its answer has been sent.
 * The host starts a worker only once a minute, and nobody should wait for that.
 */
final class Soon
{
    private const WORKERS = 2;

    private static bool $planned = false;

    public static function push(ShouldQueue $job, int $minutes = 0): void
    {
        dispatch($job)->delay($minutes === 0 ? null : now()->addMinutes($minutes))->afterCommit();
        if ($minutes > 0 || self::$planned || ! config('sitelog.work_after_response') || app()->runningInConsole() || config('queue.default') === 'sync') {
            return;
        }
        self::$planned = true;
        app()->terminating(function (): void {
            self::$planned = false;
            self::work();
        });
    }

    private static function work(): void
    {
        // The answer must be out of the door first, or the person would wait for the work.
        if (! function_exists('fastcgi_finish_request') && ! function_exists('litespeed_finish_request')) {
            return;
        }
        for ($n = 1; $n <= self::WORKERS; $n++) {
            $lock = Cache::lock("work-after-response:$n", 60);
            if ($lock->get()) {
                try {
                    ignore_user_abort(true);
                    @set_time_limit(90);
                    Artisan::call('queue:work', ['--stop-when-empty' => true, '--max-time' => 40, '--tries' => 1]);
                } finally {
                    $lock->release();
                }

                return;
            }
        }
    }
}
