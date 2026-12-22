<?php

namespace App\Modules\System;

use App\Models\Report;
use App\Support\Files;
use Illuminate\Support\Facades\DB;

/** Every night: rows that did their work. Nothing here belongs to a customer's record. */
final class Cleaning
{
    public function __construct(private Files $files, private Settings $settings) {}

    public function run(): void
    {
        DB::table('idempotency_keys')->where('created_at', '<', now()->subDays(7))->delete();
        DB::table('app_auth_codes')->where('expires_at', '<', now()->subDay())->delete();
        DB::table('app_refresh_tokens')->where('expires_at', '<', now()->subDay())->delete();
        DB::table('app_sessions')->where('ended_at', '<', now()->subDays(60))->delete();
        DB::table('sessions')->where('last_activity', '<', now()->subDays(30)->timestamp)->delete();
        DB::table('cache')->where('expiration', '<', now()->timestamp)->delete();
        DB::table('notifications')->where('created_at', '<', now()->subDays(180))->delete();
        DB::table('webhook_deliveries')->where('created_at', '<', now()->subDays(30))->delete();
        DB::table('alert_marks')->where('created_at', '<', now()->subDays(400))->delete();
        DB::table('alert_marks')->where('mark', 'like', 'round:%')->where('created_at', '<', now()->subDays(3))->delete();
        DB::table('access_snapshots')->where('created_at', '<', now()->subDays(400))->delete();
        // The newest change of every record stays, because a new app reads the feed from its start. Only the notes that
        // something is gone are dropped, and an app that was away for longer than that loads everything again.
        $old = DB::table('change_feed')->where('change', '!=', 'upsert')->where('created_at', '<', now()->subDays(180));
        if (($last = (clone $old)->max('id')) !== null) {
            $old->delete();
            $this->settings->set('feed_starts_at', max((int) $last, (int) $this->settings->get('feed_starts_at')));
        }
        // The words are in the log. The cost and the timing stay for the statistics.
        DB::table('ai_runs')->whereIn('status', ['done', 'failed'])->where('finished_at', '<', now()->subDays(30))->update(['result' => null]);
        foreach (Report::query()->withoutGlobalScope('company')->where('draft', true)->where('created_at', '<', now()->subDays(7))->get() as $report) {
            $this->files->delete($report->path);
            $report->delete();
        }
    }
}
