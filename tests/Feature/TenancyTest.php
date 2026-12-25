<?php

use App\Models\ApiKey;
use App\Models\AppDevice;
use App\Models\Invitation;
use App\Models\Notification;
use App\Models\Portal;
use App\Models\Record;
use App\Models\RecordFile;
use App\Models\Report;
use App\Models\Upload;
use App\Models\User;
use App\Models\Webhook;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Everything company B owns, by the name it has in an address. @return array<string, string> */
function everythingOf(User $owner): array
{
    $project = project($owner);
    $log = drafted($owner, $project);
    $photo = upload($owner, $log, 'photo', jpeg())->json('data.photo.id');
    $open = api($owner, 'post', 'uploads', ['log_id' => $log->id, 'kind' => 'photo', 'bytes' => 10, 'sha256' => str_repeat('a', 64)])->json('data.id');
    $sent = api($owner, 'post', "logs/{$log->id}/approve", ['lock_version' => $log->fresh()->lock_version])->assertOk()->json('data');
    $report = api($owner, 'post', "logs/{$log->id}/reports", ['language' => 'bn'])->json('data.id');
    $share = api($owner, 'post', "reports/$report/share-links")->json('data.id');
    $export = api($owner, 'post', 'exports')->assertCreated()->json('data.id');
    $engineer = member($owner, 'engineer', [$project]);

    // Written past the API, because a small package does not have every kind.
    $record = within($owner, fn () => Record::query()->create(['kind' => 'drawing', 'project_id' => $project->id, 'number' => 1, 'status' => 'current', 'title' => 'x', 'data' => ['number' => 'S-1', 'name' => 'x'], 'created_by' => $owner->id])->id);
    $file = within($owner, fn () => RecordFile::query()->create(['record_id' => $record, 'name' => 'x', 'path' => 'x', 'mime' => 'image/jpeg', 'bytes' => 1])->id);

    return within($owner, fn (): array => [
        'record' => $record, 'file' => $file,
        'project' => $project->id, 'log' => $log->id, 'item' => $sent['items']['manpower'][0]['id'], 'voice' => $sent['voice_notes'][0]['id'], 'photo' => $photo, 'upload' => $open, 'report' => $report, 'share' => $share, 'export' => $export, 'member' => $engineer->id,
        'invitation' => Invitation::query()->create(['email' => 'x@example.com', 'role' => 'viewer', 'token_hash' => Str::random(64), 'expires_at' => now()->addDay()])->id,
        'device' => AppDevice::query()->create(['user_id' => $engineer->id, 'device_id' => Str::random(26), 'public_key' => 'x', 'platform' => 'android', 'name' => 'x'])->id,
        'portal' => Portal::query()->create(['project_id' => $project->id, 'name' => 'x', 'token' => 'x', 'token_hash' => Str::random(64), 'pin_hash' => 'x', 'parts' => ['progress']])->id,
        'key' => ApiKey::query()->create(['user_id' => $owner->id, 'name' => 'x', 'token_hash' => Str::random(64), 'hint' => 'xxxx', 'can_write' => false])->id,
        'webhook' => Webhook::query()->create(['url' => 'https://example.com', 'events' => ['log.approved'], 'secret' => 'x'])->id,
        'notification' => Notification::query()->create(['user_id' => $owner->id, 'type' => 'log_approved', 'data' => []])->id,
    ]);
}

/** A body that would be right for this route, so the refusal is about the company and not about the form. */
function bodyFor(string $name, array $ids): array
{
    return match ($name) {
        'api.projects.members' => ['member_ids' => []], 'api.projects.summary' => ['type' => 'weekly', 'from' => '2026-01-01', 'to' => '2026-01-02', 'language' => 'bn'],
        'api.logs.reports.create' => ['language' => 'bn'], 'api.logs.return' => ['lock_version' => 1, 'note' => 'xyz'], 'api.items.create' => ['section' => 'next_day', 'data' => ['plan' => 'x']],
        'api.items.order' => ['section' => 'manpower', 'ids' => [$ids['item']]], 'api.media.order' => ['kind' => 'photos', 'ids' => [$ids['photo']]], 'api.items.update' => ['data' => ['count' => 1], 'lock_version' => 1],
        'api.members.update' => ['role' => 'viewer'], default => ['lock_version' => 1, 'transcript' => 'x'],
    };
}

it('shows a user of company A nothing of company B, on any route', function (): void {
    $b = owner();
    $ids = everythingOf($b);
    $a = owner();
    $kinds = [];
    $walked = 0;
    foreach (Route::getRoutes() as $route) {
        $names = $route->parameterNames();
        if (! str_starts_with($route->uri(), 'api/v1/') || array_intersect($names, array_keys($ids)) === [] || $route->getName() === 'api.files') {
            continue;
        }
        $path = $route->uri();
        foreach ($names as $name) {
            $path = str_replace('{'.$name.'}', $ids[$name] ?? '1', $path);
        }
        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $response = api($a, $method, Str::after($path, 'api/v1/'), bodyFor($route->getName(), $ids));
            expect($response->status())->toBe(404, "$method {$route->uri()} gave {$response->status()}: ".$response->getContent());
            $walked++;
        }
        $kinds = [...$kinds, ...$names];
    }
    // Pages with an id in the address too.
    foreach (["logs/{$ids['log']}", "logs/{$ids['log']}/report", "projects/{$ids['project']}", "records/{$ids['record']}", "drawings/{$ids['record']}", "figures/project?project_id={$ids['project']}"] as $page) {
        $this->actingAs($a)->get("/$page")->assertNotFound();
    }
    $this->actingAs($a)->post("/companies/{$b->current_company_id}/open")->assertNotFound();
    expect(array_values(array_diff(array_keys($ids), $kinds)))->toBe([])->and($walked)->toBeGreaterThan(40);
});

it('ignores an id of another company inside a body', function (): void {
    $b = owner();
    $ids = everythingOf($b);
    $a = owner();
    $mine = project($a);
    api($a, 'post', 'logs', ['project_id' => $ids['project'], 'date' => '2026-01-01'])->assertNotFound();
    api($a, 'post', 'uploads', ['log_id' => $ids['log'], 'kind' => 'photo', 'bytes' => 5, 'sha256' => str_repeat('a', 64)])->assertNotFound();
    api($a, 'put', "projects/{$mine->id}/members", ['member_ids' => [$ids['member']]])->assertOk()->assertJsonPath('data.member_ids', []);
    // A company in the body never moves the record.
    $log = api($a, 'post', 'logs', ['project_id' => $mine->id, 'date' => '2026-01-01', 'company_id' => $b->current_company_id])->assertCreated()->json('data.id');
    api($a, 'patch', 'company', ['name' => 'মিথ্যা', 'company_id' => $b->current_company_id, 'id' => $b->current_company_id, 'lock_version' => 1])->assertOk();
    expect(DB::table('daily_logs')->where('id', $log)->value('company_id'))->toBe($a->current_company_id)->and(companyOf($b)->name)->not->toBe('মিথ্যা');
});

it('keeps lists, sync, ledgers and exports inside the company', function (): void {
    $b = owner();
    $ids = everythingOf($b);
    $a = owner();
    project($a, ['code' => 'MINE']);
    $this->travel(5)->seconds();
    foreach (['projects', 'logs', 'sync', 'company', 'company/members', 'company/devices', 'exports', 'notifications', 'me'] as $list) {
        $answer = api($a, 'get', $list)->assertOk()->getContent();
        foreach ([...array_values($ids), $b->id, $b->current_company_id] as $id) {
            expect($answer)->not->toContain($id);
        }
    }
    $export = api($a, 'post', 'exports')->assertCreated()->json('data.id');
    $file = api($a, 'get', "exports/$export/files/1")->assertOk()->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive;
    $zip->open($file);
    expect($zip->getFromName('projects.json'))->toContain('MINE')->and($zip->getFromName('logs.csv'))->not->toContain('রাজমিস্ত্রি');
    for ($n = 0; $n < $zip->numFiles; $n++) {
        expect((string) $zip->getFromIndex($n))->not->toContain($ids['project']);
    }
});

it('shows an engineer only the projects they were given', function (): void {
    $owner = owner();
    [$mine, $hidden] = [project($owner), project($owner)];
    $engineer = member($owner, 'engineer', [$mine]);
    $secret = approved($owner, $hidden);
    $report = api($owner, 'post', "logs/{$secret->id}/reports", ['language' => 'bn'])->json('data.id');
    $open = newLog($engineer, $mine);
    $this->travel(5)->seconds();
    foreach (["projects/{$hidden->id}", "logs/{$secret->id}", "reports/$report", "reports/$report/file", "projects/{$hidden->id}/materials-ledger"] as $path) {
        api($engineer, 'get', $path)->assertNotFound();
    }
    expect(array_column(api($engineer, 'get', 'logs')->json('data.items'), 'id'))->toBe([$open->id])
        ->and(collect(api($engineer, 'get', 'sync')->json('data.changes'))->pluck('id')->all())->not->toContain($hidden->id)->not->toContain($secret->id)->not->toContain($report)->toContain($open->id);
});

it('gives private files only through a check', function (): void {
    $owner = owner();
    $ids = everythingOf($owner);
    auth()->logout();
    foreach (["voice-notes/{$ids['voice']}/file", "photos/{$ids['photo']}/file", "reports/{$ids['report']}/file"] as $path) {
        $this->getJson("/api/v1/$path")->assertUnauthorized();
    }
    $link = api($owner, 'get', "photos/{$ids['photo']}/link")->assertOk()->json('data.url');
    auth()->logout();
    $this->get($link)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    // A changed or old link opens nothing.
    $this->get(str_replace($ids['photo'], $ids['voice'], $link))->assertForbidden();
    $this->get(str_replace('/photo/', '/report/', $link))->assertForbidden();
    $this->travel(20)->minutes();
    $this->get($link)->assertForbidden();
    $path = within($owner, fn () => Report::query()->find($ids['report'])->path);
    $this->get('/storage/'.$path)->assertNotFound();
    expect(Storage::disk('local')->exists($path))->toBeTrue();
});

it('does not find a share link or a report by guessing', function (): void {
    everythingOf(owner());
    foreach ([Str::random(43), '..', 'x'] as $guess) {
        $this->get("/s/$guess")->assertNotFound();
        $this->get("/verify/$guess")->assertNotFound();
    }
    $hash = DB::table('share_links')->value('token_hash');
    $this->get("/s/$hash")->assertNotFound();
    // The verify page of a draft does not exist either.
    $owner = owner();
    $log = drafted($owner, project($owner));
    $draft = api($owner, 'post', "logs/{$log->id}/reports", ['language' => 'bn'])->json('data');
    expect($draft['draft'])->toBeTrue()->and($draft['verify_url'])->toBeNull();
    $this->get('/verify/'.within($owner, fn () => Report::query()->find($draft['id'])->verification_hash))->assertNotFound();
    api($owner, 'post', "reports/{$draft['id']}/share-links")->assertStatus(409);
});

it('has a company column and a scope on every table a company owns', function (): void {
    $open = ['users', 'sessions', 'companies', 'migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'settings', 'announcements', 'access_snapshots', 'app_refresh_tokens', 'brand_looks'];
    foreach (Schema::getTableListing(Schema::getCurrentSchemaListing(), false) as $table) {
        expect(in_array($table, $open, true) || Schema::hasColumn($table, 'company_id'))->toBeTrue("$table has no company_id");
    }
    foreach (glob(app_path('Models/*.php')) as $file) {
        $model = 'App\\Models\\'.basename($file, '.php');
        $table = (new $model)->getTable();
        if (Schema::hasColumn($table, 'company_id')) {
            expect((new $model)->hasGlobalScope('company') || array_key_exists('company', (new $model)->getGlobalScopes()))->toBeTrue("$model has no company scope");
        }
    }
    // Without a company the scope finds nothing, and does not find everything.
    everythingOf(owner());
    app()->forgetScopedInstances();
    expect(Upload::query()->count())->toBe(0);
});
