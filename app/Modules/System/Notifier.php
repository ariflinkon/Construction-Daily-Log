<?php

namespace App\Modules\System;

use App\Models\DailyLog;
use App\Models\Notification;
use App\Models\Report;
use App\Models\User;
use App\Modules\Companies\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** News inside the app. The sentence is written in the reader's language when it is read. */
final class Notifier
{
    public function __construct(private Tenant $tenant) {}

    /** Everyone who may approve this log, except the person who sent it. */
    public function approvers(DailyLog $log, string $type): void
    {
        $assigned = DB::table('project_user')->where('project_id', $log->project_id)->pluck('user_id')->flip();
        $this->send($this->tenant->company()->users()->get()->filter(fn (User $user): bool => in_array($user->pivot->role, ['owner', 'manager'], true)
            || ($user->pivot->role === 'engineer' && $user->pivot->can_approve && $assigned->has($user->id))), $type, $log);
    }

    /** The people who wrote and submitted this log. */
    public function writers(DailyLog $log, string $type): void
    {
        $this->send($this->tenant->company()->users()->whereIn('users.id', array_filter([$log->created_by, $log->submitted_by]))->get(), $type, $log);
    }

    public function receipt(Report $report, string $name): void
    {
        $log = $report->log;
        $people = $this->tenant->company()->users()->get()->filter(fn (User $user): bool => in_array($user->pivot->role, ['owner', 'manager'], true) || in_array($user->id, [$report->created_by, $log?->submitted_by], true));
        $this->send($people, 'receipt', $log, ['name' => $name, 'file' => $report->file_name]);
    }

    /**
     * @param  Collection<int, User>  $people
     * @param  array<string, string>  $data
     */
    private function send(Collection $people, string $type, ?DailyLog $log, array $data = []): void
    {
        $by = $this->tenant->user();
        foreach ($people->reject(fn (User $user): bool => $user->id === $by?->id) as $user) {
            Notification::query()->create([
                'user_id' => $user->id, 'type' => $type, 'daily_log_id' => $log?->id,
                'data' => $data + ($log === null ? [] : ['project' => $log->project->code, 'date' => $log->log_date->format('d/m/Y')]) + ['by' => $by->name ?? ''],
            ]);
        }
    }
}
