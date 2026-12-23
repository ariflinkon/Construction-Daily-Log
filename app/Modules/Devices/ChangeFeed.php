<?php

namespace App\Modules\Devices;

use App\Models\Company;
use App\Models\DailyLog;
use App\Models\Project;
use App\Models\Report;
use App\Modules\Companies\Tenant;
use App\Modules\System\Settings;
use App\Support\ApiException;
use App\Support\Resources;
use Illuminate\Support\Facades\DB;

/**
 * What changed since an app last asked. Only the newest change of a record is kept, so the feed read from its start
 * is a full copy and stays small.
 */
final class ChangeFeed
{
    private const PAGE = 100;

    /** Two saves at once may finish out of order. A change is given out only when nothing older can still appear. */
    private const SETTLE_SECONDS = 2;

    public function record(Project|DailyLog|Report $model, string $change): void
    {
        if ($model->company_id === null || ($change === 'upsert' && ! Company::query()->whereKey($model->company_id)->exists())) {
            return;
        }
        DB::table('change_feed')->where(['entity' => $model->syncName(), 'entity_id' => $model->id])->whereNull('user_id')->delete();
        DB::table('change_feed')->insert([
            'company_id' => $model->company_id, 'project_id' => $model->syncProject(), 'entity' => $model->syncName(), 'entity_id' => $model->id,
            'change' => $change, 'created_at' => now()->format('Y-m-d H:i:s.v'),
        ]);
    }

    /** One person was given a project or lost it, so their copy must start again. */
    public function reset(string $companyId, string $userId): void
    {
        DB::table('change_feed')->where(['company_id' => $companyId, 'user_id' => $userId])->delete();
        DB::table('change_feed')->insert([
            'company_id' => $companyId, 'user_id' => $userId, 'entity' => 'reset', 'entity_id' => $userId, 'change' => 'reset', 'created_at' => now()->format('Y-m-d H:i:s.v'),
        ]);
    }

    /** @return array{changes: list<array<string, mixed>>, cursor: string, has_more: bool} */
    public function since(Tenant $tenant, ?string $cursor): array
    {
        $after = $this->position($cursor);
        $user = $tenant->user();
        $rows = DB::table('change_feed')->where('company_id', $tenant->idOrFail())->where('id', '>', $after)
            ->where('created_at', '<=', now()->subSeconds(self::SETTLE_SECONDS)->format('Y-m-d H:i:s.v'))
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $user?->id))
            ->when(! $tenant->seesEverything(), fn ($query) => $query->where(fn ($q) => $q->whereNull('project_id')->orWhereIn('project_id', $tenant->assignedProjects())))
            ->orderBy('id')->limit(self::PAGE + 1)->get();
        $more = $rows->count() > self::PAGE;
        $rows = $rows->take(self::PAGE);
        // A new copy has nothing to throw away.
        $changes = $rows->reject(fn ($row): bool => $after === 0 && ($row->change !== 'upsert'))->values();
        $found = [
            'project' => Project::query()->visible()->with('members')->findMany($changes->where('entity', 'project')->pluck('entity_id'))->keyBy('id'),
            'log' => DailyLog::query()->visible()->with(Resources::LOG)->findMany($changes->where('entity', 'log')->pluck('entity_id'))->keyBy('id'),
            'report' => Report::query()->visible()->with(['project', 'log'])->findMany($changes->where('entity', 'report')->pluck('entity_id'))->keyBy('id'),
        ];
        $list = $changes->map(function ($row) use ($found): ?array {
            if ($row->change !== 'upsert') {
                return ['entity' => $row->entity, 'id' => $row->entity_id, 'change' => $row->change, 'data' => null];
            }
            $record = $found[$row->entity][$row->entity_id] ?? null;

            return $record === null ? null : ['entity' => $row->entity, 'id' => $row->entity_id, 'change' => 'upsert', 'data' => match ($row->entity) {
                'project' => Resources::project($record), 'log' => Resources::log($record), default => Resources::report($record),
            }];
        })->filter()->values()->all();

        return ['changes' => $list, 'cursor' => $this->cursor((int) ($rows->last()->id ?? $after)), 'has_more' => $more];
    }

    private function cursor(int $id): string
    {
        return rtrim(strtr(base64_encode("c1:$id"), '+/', '-_'), '=');
    }

    private function position(?string $cursor): int
    {
        if ($cursor === null || $cursor === '') {
            return 0;
        }
        $text = base64_decode(strtr($cursor, '-_', '+/'), true);
        if ($text === false || ! preg_match('/^c1:(\d{1,18})$/', $text, $match)) {
            throw new ApiException('BAD_CURSOR');
        }

        $position = (int) $match[1];
        // Notes about deleted records before this point are gone, so this copy could keep something it should not.
        if ($position > 0 && $position < (int) app(Settings::class)->get('feed_starts_at')) {
            throw new ApiException('BAD_CURSOR');
        }

        return $position;
    }
}
