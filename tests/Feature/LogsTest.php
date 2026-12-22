<?php

use App\Models\LogItem;
use App\Models\LogRevision;
use App\Models\Report;
use App\Modules\Ai\Drivers\Fake;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->owner = owner();
    $this->project = project($this->owner, ['code' => 'PRJ']);
});

it('keeps one log for a project, a date and a shift', function (): void {
    $log = newLog($this->owner, $this->project);
    $again = ['project_id' => $this->project->id, 'date' => $log->log_date->toDateString()];
    api($this->owner, 'post', 'logs', $again)->assertStatus(409)->assertJsonPath('error.code', 'LOG_EXISTS')->assertJsonPath('error.details.log_id', $log->id);
    expect(newLog($this->owner, $this->project, ['shift' => 'night'])->number)->toBe(2);
    api($this->owner, 'post', 'logs', ['date' => now('Asia/Dhaka')->addDays(2)->toDateString()] + $again)->assertUnprocessable()->assertJsonPath('error.details.fields.date.0', 'তারিখটি এখনো আসেনি।');
});

it('repeats an answer instead of the work when a request is sent twice', function (): void {
    $data = ['project_id' => $this->project->id, 'date' => '2026-10-01'];
    $first = api($this->owner, 'post', 'logs', $data, ['Idempotency-Key' => 'phone-request-1'])->assertCreated()->json('data');
    $second = api($this->owner, 'post', 'logs', $data, ['Idempotency-Key' => 'phone-request-1'])->assertCreated()->json('data');
    expect($second['id'])->toBe($first['id']);
    api($this->owner, 'post', 'logs', ['date' => '2026-10-02'] + $data, ['Idempotency-Key' => 'phone-request-1'])->assertUnprocessable()->assertJsonPath('error.code', 'IDEMPOTENCY_MISMATCH');
    api($this->owner, 'post', 'logs', $data, ['Idempotency-Key' => ''])->assertStatus(400)->assertJsonPath('error.code', 'IDEMPOTENCY_KEY_REQUIRED');
});

it('keeps the names an app gave to a log and a row without a network', function (): void {
    [$log, $row] = [(string) Str::uuid7(), (string) Str::uuid7()];
    $data = ['id' => $log, 'project_id' => $this->project->id, 'date' => '2026-10-01', 'manual' => true];
    api($this->owner, 'post', 'logs', $data)->assertCreated()->assertJsonPath('data.id', $log);
    // The answer was lost and the key is forgotten: the app learns that its own log is there.
    api($this->owner, 'post', 'logs', $data)->assertStatus(409)->assertJsonPath('error.details.log_id', $log);
    $line = ['id' => $row, 'section' => 'manpower', 'data' => ['trade' => 'রাজমিস্ত্রি', 'count' => 8]];
    foreach ([1, 2] as $try) {
        api($this->owner, 'post', "logs/$log/items", $line)->assertCreated()->assertJsonCount(1, 'data.items.manpower')->assertJsonPath('data.items.manpower.0.id', $row);
    }

    // Another company cannot take a name, or learn whose it is.
    $other = owner();
    $theirs = project($other);
    api($other, 'post', 'logs', ['project_id' => $theirs->id] + $data)->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_FAILED');
    $mine = newLog($other, $theirs);
    api($other, 'post', "logs/{$mine->id}/items", $line)->assertUnprocessable();
    api($this->owner, 'post', 'logs', ['id' => (string) Str::uuid(), 'date' => '2026-10-02'] + $data)->assertUnprocessable();
});

it('writes a day without work without the AI', function (): void {
    $log = newLog($this->owner, $this->project, ['log_type' => 'no_work', 'no_work_reason' => 'weather', 'hours_lost' => 8]);
    expect($log->status)->toBe('review');
    api($this->owner, 'post', "logs/{$log->id}/approve", ['lock_version' => $log->lock_version])->assertOk()->assertJsonPath('data.status', 'approved');
    expect(Fake::$calls)->toBe([]);
    api($this->owner, 'post', 'logs', ['project_id' => $this->project->id, 'date' => '2026-10-03', 'log_type' => 'no_work'])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['fields' => ['no_work_reason']]]]);
});

it('refuses to save over a newer version', function (): void {
    $log = drafted($this->owner, $this->project);
    api($this->owner, 'patch', "logs/{$log->id}", ['summary_bn' => 'নতুন', 'lock_version' => $log->lock_version])->assertOk()->assertJsonPath('data.summary_bn', 'নতুন');
    api($this->owner, 'patch', "logs/{$log->id}", ['summary_bn' => 'পুরনো', 'lock_version' => $log->lock_version])->assertStatus(409)->assertJsonPath('error.code', 'CONFLICT')->assertJsonPath('error.details.current.summary_bn', 'নতুন');
    $item = logOf($this->owner, $log->id)['items']['manpower'][0];
    api($this->owner, 'patch', "items/{$item['id']}", ['data' => ['count' => 9], 'lock_version' => 1])->assertOk();
    api($this->owner, 'patch', "items/{$item['id']}", ['data' => ['count' => 10], 'lock_version' => 1])->assertStatus(409)->assertJsonPath('error.details.current.data.count', 9);
});

it('changes, adds, orders and removes rows', function (): void {
    $log = drafted($this->owner, $this->project);
    $items = logOf($this->owner, $log->id)['items'];
    $row = api($this->owner, 'patch', "items/{$items['materials'][0]['id']}", ['data' => ['used' => 12.5], 'lock_version' => 1])->assertOk()->json('data.items.materials.0');
    expect($row['data'])->toMatchArray(['received' => 30, 'used' => 12.5])->and($row['needs_check'])->toBeFalse();
    api($this->owner, 'patch', "items/{$row['id']}", ['data' => ['received' => -4], 'lock_version' => 2])->assertUnprocessable();
    api($this->owner, 'post', "logs/{$log->id}/items", ['section' => 'visitors', 'data' => ['name' => 'ইঞ্জি. হাসান', 'secret' => 'x']])->assertCreated()->assertJsonPath('data.items.visitors.0.data', ['name' => 'ইঞ্জি. হাসান', 'organisation' => null, 'purpose' => null, 'instruction' => null]);
    api($this->owner, 'post', "logs/{$log->id}/items", ['section' => 'visitors', 'data' => ['organisation' => 'x']])->assertUnprocessable();
    $ids = array_reverse(array_column($items['manpower'], 'id'));
    $after = api($this->owner, 'put', "logs/{$log->id}/items/order", ['section' => 'manpower', 'ids' => $ids])->assertOk()->json('data.items.manpower');
    expect(array_column($after, 'id'))->toBe($ids);
    api($this->owner, 'delete', "items/{$ids[0]}")->assertOk()->assertJsonCount(1, 'data.items.manpower');
});

it('keeps what a person wrote when the AI reads the log again', function (): void {
    $log = drafted($this->owner, $this->project);
    $item = logOf($this->owner, $log->id)['items']['manpower'][0];
    api($this->owner, 'patch', "items/{$item['id']}", ['data' => ['count' => 11], 'lock_version' => 1])->assertOk();
    $log->refresh();
    api($this->owner, 'patch', "logs/{$log->id}", ['capture_notes' => 'বিকেলে রডের কাজ শুরু হয়েছে', 'lock_version' => $log->lock_version])->assertOk();
    api($this->owner, 'post', "logs/{$log->id}/process")->assertStatus(202);
    $counts = array_column(array_column(logOf($this->owner, $log->id)['items']['manpower'], 'data'), 'count');
    expect($counts)->toContain(11)->and(array_count_values(array_column(Fake::$calls, 'step'))['transcribe'])->toBe(1);
});

it('carries yesterday forward for checking', function (): void {
    $yesterday = drafted($this->owner, $this->project, ['date' => now('Asia/Dhaka')->subDay()->toDateString()]);
    $issue = logOf($this->owner, $yesterday->id)['items']['issues'][0];
    $today = now('Asia/Dhaka')->toDateString();
    $preview = api($this->owner, 'get', "projects/{$this->project->id}/carry-forward?date=$today")->assertOk()->json('data');
    expect($preview['log_id'])->toBe($yesterday->id)->and($preview['manpower'])->toHaveCount(2)->and($preview['next_day'][0]['data']['plan'])->toBe('কলামের শাটারিং শুরু');

    $log = newLog($this->owner, $this->project, ['carry_forward' => true, 'manual' => true]);
    $copy = logOf($this->owner, $log->id);
    expect($copy['carried_from'])->toBe($yesterday->id)->and($copy['items']['manpower'])->toHaveCount(2)->and($copy['items']['issues'])->toHaveCount(1)->and($copy['items']['next_day'])->toBe([])
        ->and($copy['items']['manpower'][0]['needs_check'])->toBeTrue();

    // A problem that is over is not carried on.
    api($this->owner, 'patch', "items/{$issue['id']}", ['data' => ['resolved' => true], 'lock_version' => 1])->assertOk();
    expect(api($this->owner, 'get', "projects/{$this->project->id}/carry-forward?date=".now('Asia/Dhaka')->addDay()->toDateString())->json('data.log_id'))->toBe($log->id)
        ->and(newLog($this->owner, $this->project, ['date' => $today, 'shift' => 'night', 'carry_forward' => true])->items()->withoutGlobalScope('company')->where('section', 'issues')->count())->toBe(0);
});

it('lets today\'s words replace yesterday\'s copied rows', function (): void {
    drafted($this->owner, $this->project, ['date' => now('Asia/Dhaka')->subDay()->toDateString()]);
    $log = newLog($this->owner, $this->project, ['carry_forward' => true]);
    upload($this->owner, $log, 'voice', mp3(26));
    api($this->owner, 'post', "logs/{$log->id}/process");
    expect(logOf($this->owner, $log->id)['items']['manpower'])->toHaveCount(2)->each(fn ($row) => $row->source->type->toBe('voice'));
});

it('moves a log only along the allowed way', function (): void {
    $engineer = member($this->owner, 'engineer', [$this->project]);
    $log = drafted($engineer, $this->project);
    api($this->owner, 'post', "logs/{$log->id}/return", ['lock_version' => $log->lock_version, 'note' => 'সিমেন্ট দেখুন'])->assertStatus(409)->assertJsonPath('error.code', 'WRONG_STATE');
    $log = tap($log)->update([]);
    $sent = api($engineer, 'post', "logs/{$log->id}/submit", ['lock_version' => $log->lock_version])->assertOk()->json('data');
    api($engineer, 'patch', "logs/{$log->id}", ['summary_bn' => 'x', 'lock_version' => $sent['lock_version']])->assertStatus(409)->assertJsonPath('error.code', 'LOG_LOCKED');
    $back = api($this->owner, 'post', "logs/{$log->id}/return", ['lock_version' => $sent['lock_version'], 'note' => 'সিমেন্ট দেখুন'])->assertOk()->json('data');
    expect($back)->toMatchArray(['status' => 'review', 'return_note' => 'সিমেন্ট দেখুন']);
    api($engineer, 'get', 'notifications')->assertJsonPath('data.items.0.type', 'log_returned');
    $sent = api($engineer, 'post', "logs/{$log->id}/submit", ['lock_version' => $back['lock_version']])->json('data');
    $done = api($this->owner, 'post', "logs/{$log->id}/approve", ['lock_version' => $sent['lock_version']])->assertOk()->json('data');
    foreach ([['patch', "logs/{$log->id}", ['summary_bn' => 'x', 'lock_version' => $done['lock_version']]], ['delete', "logs/{$log->id}", []], ['post', "logs/{$log->id}/items", ['section' => 'next_day', 'data' => ['plan' => 'x']]], ['patch', "items/{$done['items']['manpower'][0]['id']}", ['data' => ['count' => 1], 'lock_version' => 1]]] as [$method, $path, $data]) {
        api($this->owner, $method, $path, $data)->assertStatus(409)->assertJsonPath('error.code', 'LOG_LOCKED');
    }
    upload($this->owner, $log, 'photo', jpeg())->assertJsonPath('error.code', 'LOG_LOCKED');
});

it('starts a new revision and leaves the old PDF as it was', function (): void {
    $log = approved($this->owner, $this->project);
    $first = api($this->owner, 'post', "logs/{$log->id}/reports", ['language' => 'bn'])->json('data');
    $bytes = api($this->owner, 'get', "reports/{$first['id']}/file")->assertOk()->baseResponse->getFile()->getContent();
    $open = api($this->owner, 'post', "logs/{$log->id}/reopen", ['lock_version' => $log->lock_version])->assertOk()->json('data');
    expect($open)->toMatchArray(['status' => 'review', 'revision' => 2]);
    api($this->owner, 'patch', "items/{$open['items']['manpower'][0]['id']}", ['data' => ['count' => 20], 'lock_version' => $open['items']['manpower'][0]['lock_version']])->assertOk();
    api($this->owner, 'post', "logs/{$log->id}/approve", ['lock_version' => $log->fresh()->lock_version])->assertOk();
    $second = api($this->owner, 'post', "logs/{$log->id}/reports", ['language' => 'bn'])->json('data');
    expect($second['file_name'])->toContain('_R2_')->and($second['id'])->not->toBe($first['id'])->and(within($this->owner, fn () => LogRevision::query()->count()))->toBe(2);
    $old = within($this->owner, fn () => Report::query()->find($first['id']));
    expect(Storage::disk('local')->get($old->path))->toBe($bytes)->and($old->content['items']['manpower'][0]['count'])->toBe(8);
    $this->get($first['verify_url'])->assertOk()->assertSee('Superseded by R2');
    $this->get($second['verify_url'])->assertSee('বৈধ / Valid');
});

it('will not approve an empty log', function (): void {
    $log = newLog($this->owner, $this->project, ['manual' => true]);
    api($this->owner, 'post', "logs/{$log->id}/approve", ['lock_version' => $log->lock_version])->assertUnprocessable()->assertJsonPath('error.code', 'EMPTY_LOG');
});

it('lists logs page by page and by filter', function (): void {
    foreach (range(1, 32) as $day) {
        newLog($this->owner, $this->project, ['date' => now()->subDays($day)->toDateString(), 'manual' => true]);
    }
    $first = api($this->owner, 'get', 'logs')->assertOk()->json('data');
    $second = api($this->owner, 'get', 'logs?cursor='.$first['next_cursor'])->json('data');
    expect($first['items'])->toHaveCount(30)->and($second['items'])->toHaveCount(2)->and($second['next_cursor'])->toBeNull()->and(array_intersect(array_column($first['items'], 'id'), array_column($second['items'], 'id')))->toBe([]);
    api($this->owner, 'get', 'logs?from='.now()->subDays(3)->toDateString())->assertJsonCount(3, 'data.items');
    api($this->owner, 'get', 'logs?status=approved')->assertJsonCount(0, 'data.items');
});

it('gives each role exactly what the table of roles says', function (): void {
    $other = project($this->owner);
    $people = [
        'owner' => $this->owner, 'manager' => member($this->owner, 'manager'), 'engineer' => member($this->owner, 'engineer', [$this->project]),
        'approver' => member($this->owner, 'engineer', [$this->project], approves: true), 'viewer' => member($this->owner, 'viewer', [$this->project]),
    ];
    $can = [];
    foreach ($people as $name => $person) {
        $log = newLog($this->owner, $this->project, ['date' => now()->subDays(count($can) + 1)->toDateString(), 'manual' => true, 'capture_notes' => 'x']);
        within($this->owner, fn () => LogItem::query()->create(['daily_log_id' => $log->id, 'section' => 'next_day', 'position' => 1, 'data' => ['plan' => 'x'], 'source_type' => 'user']));
        $ok = fn ($response): bool => $response->isSuccessful();
        $can[$name] = [
            'branding' => $ok(api($person, 'patch', 'company', ['footer' => 'x', 'lock_version' => companyOf($this->owner)->profile->lock_version])),
            'invite' => $ok(api($person, 'post', 'company/invitations', ['email' => "$name@example.com", 'role' => 'viewer'])),
            'project' => $ok(api($person, 'post', 'projects', ['name_bn' => $name])),
            'write' => $ok(api($person, 'patch', "logs/{$log->id}", ['summary_bn' => $name, 'lock_version' => $log->fresh()->lock_version])),
            'submit' => $ok(api($person, 'post', "logs/{$log->id}/submit", ['lock_version' => $log->fresh()->lock_version])),
            'approve' => $ok(api($person, 'post', "logs/{$log->id}/approve", ['lock_version' => $log->fresh()->lock_version])),
            'summary' => ! api($person, 'post', "projects/{$this->project->id}/summary-reports", ['type' => 'weekly', 'from' => '2026-01-01', 'to' => '2026-01-02', 'language' => 'bn'])->isForbidden(),
            'read' => $ok(api($person, 'get', "logs/{$log->id}")), 'ledger' => $ok(api($person, 'get', "projects/{$this->project->id}/materials-ledger")),
            'other project' => $ok(api($person, 'get', "projects/{$other->id}")),
        ];
    }
    $all = array_fill_keys(array_keys($can['owner']), true);
    expect($can)->toBe([
        'owner' => $all, 'manager' => ['branding' => false, 'invite' => false] + $all,
        'engineer' => ['branding' => false, 'invite' => false, 'project' => false, 'write' => true, 'submit' => true, 'approve' => false, 'summary' => false, 'read' => true, 'ledger' => true, 'other project' => false],
        'approver' => ['branding' => false, 'invite' => false, 'project' => false, 'write' => true, 'submit' => true, 'approve' => true, 'summary' => false, 'read' => true, 'ledger' => true, 'other project' => false],
        'viewer' => ['branding' => false, 'invite' => false, 'project' => false, 'write' => false, 'submit' => false, 'approve' => false, 'summary' => false, 'read' => true, 'ledger' => true, 'other project' => false],
    ]);
});
