<?php

namespace App\Modules\Ai;

use App\Models\AiRun;
use App\Models\DailyLog;

/** The steps a person sees while the AI works. Each one is what really happens now. */
final class Progress
{
    /** @return array{steps: list<array{step: string, state: string, done: int, total: int}>, waiting_for: string|null}|null */
    public function of(DailyLog $log): ?array
    {
        if ($log->status !== 'processing') {
            return null;
        }
        $runs = $log->aiRuns->filter(fn (AiRun $run): bool => $run->step !== 'translate' && ($run->updated_at?->gte($log->processing_since) || in_array($run->status, ['waiting', 'running', 'budget'], true)));
        $steps = [];
        foreach (['transcribe', 'photos', 'extract'] as $name) {
            $own = $runs->where('step', $name);
            if ($name !== 'extract' && $own->isEmpty()) {
                continue;
            }
            $done = $own->whereIn('status', ['done', 'failed'])->count();
            $steps[] = ['step' => $name, 'done' => $done, 'total' => max(1, $own->count()), 'state' => match (true) {
                $own->isEmpty() => 'next', $done === $own->count() => $own->contains('status', 'failed') ? 'failed' : 'done', $own->contains('status', 'running') => 'running', default => 'waiting',
            }];
        }

        return ['steps' => $steps, 'waiting_for' => $runs->contains('status', 'budget') ? 'budget' : ($runs->contains(fn (AiRun $run): bool => $run->status === 'waiting' && $run->attempts > 0) ? 'provider' : null)];
    }
}
