<?php

namespace App\Modules\System;

use App\Models\Report;
use App\Support\Files;
use Illuminate\Support\Facades\DB;

/** Every night: rows that did their work. Nothing here belongs to a customer's record. */
final class Cleaning
{
    public function __construct(private Files $files) {}

    public function run(): void
    {
        DB::table('idempotency_keys')->where('created_at', '<', now()->subDays(7))->delete();
        DB::table('app_auth_codes')->where('expires_at', '<', now()->subDay())->delete();
        DB::table('app_refresh_tokens')->where('expires_at', '<', now()->subDay())->delete();
        DB::table('app_sessions')->where('ended_at', '<', now()->subDays(60))->delete();
        DB::table('sessions')->where('last_activity', '<', now()->subDays(30)->timestamp)->delete();
        DB::table('cache')->where('expiration', '<', now()->timestamp)->delete();
        DB::table('notifications')->where('created_at', '<', now()->subDays(180))->delete();
        DB::table('access_snapshots')->where('created_at', '<', now()->subDays(400))->delete();
        // An app that was away this long loads everything again.
        DB::table('change_feed')->where('created_at', '<', now()->subDays(60))->delete();
        // The words are in the log. The cost and the timing stay for the statistics.
        DB::table('ai_runs')->whereIn('status', ['done', 'failed'])->where('finished_at', '<', now()->subDays(30))->update(['result' => null]);
        foreach (Report::query()->withoutGlobalScope('company')->where('draft', true)->where('created_at', '<', now()->subDays(7))->get() as $report) {
            $this->files->delete($report->path);
            $report->delete();
        }
    }
}
