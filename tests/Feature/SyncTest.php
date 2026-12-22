<?php

use App\Models\DailyLog;
use App\Modules\System\Cleaning;

it('gives a full copy first and then only what changed', function (): void {
    $owner = owner();
    $project = project($owner);
    $log = drafted($owner, $project);
    $this->travel(5)->seconds();
    $first = api($owner, 'get', 'sync')->assertOk()->json('data');
    expect(array_column($first['changes'], 'entity'))->toEqualCanonicalizing(['project', 'log'])->and($first['has_more'])->toBeFalse();
    expect(api($owner, 'get', 'sync?cursor='.$first['cursor'])->json('data.changes'))->toBe([]);

    api($owner, 'patch', "logs/{$log->id}", ['summary_bn' => 'বদল', 'lock_version' => $log->lock_version])->assertOk();
    api($owner, 'patch', "logs/{$log->id}", ['summary_bn' => 'আবার', 'lock_version' => $log->lock_version + 1])->assertOk();
    $this->travel(5)->seconds();
    $next = api($owner, 'get', 'sync?cursor='.$first['cursor'])->json('data');
    expect($next['changes'])->toHaveCount(1)->and($next['changes'][0]['data']['summary_bn'])->toBe('আবার');

    api($owner, 'delete', "logs/{$log->id}")->assertOk();
    $this->travel(5)->seconds();
    $gone = api($owner, 'get', 'sync?cursor='.$next['cursor'])->json('data');
    expect($gone['changes'])->toBe([['entity' => 'log', 'id' => $log->id, 'change' => 'delete', 'data' => null]]);
    // Somebody new never hears about it.
    expect(array_column(api($owner, 'get', 'sync')->json('data.changes'), 'entity'))->toBe(['project']);

    // Much later the note about it is dropped, and a very old copy has to start again. A new copy is still whole.
    $this->travel(200)->days();
    app(Cleaning::class)->run();
    $owner->forceFill(['access' => licence(['ends_at' => now()->addMonth()->timestamp])])->save();
    api($owner, 'get', 'sync?cursor='.$first['cursor'])->assertStatus(400)->assertJsonPath('error.code', 'BAD_CURSOR');
    expect(array_column(api($owner, 'get', 'sync')->json('data.changes'), 'entity'))->toBe(['project']);
    api($owner, 'get', 'sync?cursor=nonsense')->assertStatus(400);
});

it('gives long copies page by page without a gap', function (): void {
    $owner = owner();
    $project = project($owner);
    foreach (range(1, 120) as $day) {
        within($owner, fn () => DailyLog::query()->create(['project_id' => $project->id, 'number' => $day, 'log_date' => now()->subDays($day), 'created_by' => $owner->id]));
    }
    $this->travel(5)->seconds();
    [$seen, $cursor] = [[], ''];
    do {
        $page = api($owner, 'get', "sync?cursor=$cursor")->json('data');
        $seen = [...$seen, ...array_column($page['changes'], 'id')];
        $cursor = $page['cursor'];
    } while ($page['has_more']);
    expect($seen)->toHaveCount(121)->and(array_unique($seen))->toHaveCount(121);
});

it('starts a copy again when a person gets or loses a project', function (): void {
    $owner = owner();
    [$one, $two] = [project($owner), project($owner)];
    $engineer = member($owner, 'engineer', [$one]);
    $this->travel(5)->seconds();
    $cursor = api($engineer, 'get', 'sync')->json('data.cursor');
    api($owner, 'put', "projects/{$two->id}/members", ['member_ids' => [$engineer->id]])->assertOk();
    $this->travel(5)->seconds();
    expect(array_column(api($engineer, 'get', "sync?cursor=$cursor")->json('data.changes'), 'change'))->toContain('reset')
        ->and(array_column(api($engineer, 'get', 'sync')->json('data.changes'), 'id'))->toEqualCanonicalizing([$one->id, $two->id]);
});
