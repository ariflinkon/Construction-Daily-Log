<?php

use App\Models\DailyLog;
use App\Models\Photo;
use App\Models\Project;
use App\Models\User;
use App\Modules\Ai\AiFailure;
use App\Modules\Ai\Drivers\Fake;
use App\Modules\Billing\Access;
use App\Modules\Billing\Quota;
use App\Support\ApiException;
use Illuminate\Support\Carbon;

function used(User $owner, string $feature): int
{
    return app(Quota::class)->used(companyOf($owner), $feature);
}

it('works out the state from the last answer about the licence', function (?array $change, string $state): void {
    $owner = owner($change === null ? null : licence($change));
    if ($change === null) {
        $owner->forceFill(['access' => null])->save();
    }
    expect(app(Access::class)->state(companyOf($owner)))->toBe($state);
})->with([
    'trial' => [['trial' => true], 'trial'],
    'active' => [[], 'active'],
    'grace' => [fn () => ['active' => false, 'status' => 'grace', 'ends_at' => time() - 60, 'grace_until' => time() + 3600], 'grace'],
    'grace over' => [fn () => ['active' => false, 'status' => 'grace', 'ends_at' => time() - 7200, 'grace_until' => time() - 60], 'read_only'],
    'ended while the main site was silent' => [fn () => ['ends_at' => time() - 1], 'read_only'],
    'expired' => [fn () => ['active' => false, 'status' => 'expired', 'ends_at' => time() - 60], 'read_only'],
    'revoked' => [['active' => false, 'status' => 'revoked'], 'read_only'],
    'suspended' => [['active' => false, 'status' => 'suspended'], 'suspended'],
    'never bought' => [null, 'read_only'],
]);

it('lets a lapsed customer read, download and export, and nothing new', function (string $status, string $code): void {
    $owner = owner();
    $project = project($owner);
    $log = approved($owner, $project);
    $report = api($owner, 'post', "logs/{$log->id}/reports", ['language' => 'bn'])->json('data.id');
    $owner->forceFill(['access' => licence(['active' => false, 'status' => $status, 'ends_at' => time() - 60])])->save();

    api($owner, 'get', "logs/{$log->id}")->assertOk();
    api($owner, 'get', "reports/$report/file")->assertOk();
    api($owner, 'post', "logs/{$log->id}/reports", ['language' => 'en'])->assertCreated();
    api($owner, 'get', "projects/{$project->id}/materials-ledger")->assertOk();
    api($owner, 'post', 'exports')->assertCreated();
    foreach ([['post', 'logs', ['project_id' => $project->id, 'date' => '2026-01-01']], ['post', 'projects', ['name_bn' => 'নতুন']], ['post', "logs/{$log->id}/reopen", ['lock_version' => $log->lock_version]], ['patch', 'company', ['name' => 'x', 'lock_version' => 1]]] as [$method, $path, $data]) {
        api($owner, $method, $path, $data)->assertForbidden()->assertJsonPath('error.code', $code);
    }
    // Paying brings everything back at once.
    $owner->forceFill(['access' => licence()])->save();
    api($owner, 'post', 'projects', ['name_bn' => 'নতুন'])->assertCreated();
})->with([['expired', 'READ_ONLY'], ['suspended', 'SUSPENDED']]);

it('stops at each limit and not before', function (): void {
    $owner = owner(licence(limits: ['max_projects' => 2, 'max_users' => 2, 'max_photos_per_log' => 2]));
    api($owner, 'post', 'projects', ['name_bn' => 'এক'])->assertCreated();
    $two = api($owner, 'post', 'projects', ['name_bn' => 'দুই'])->assertCreated()->json('data');
    api($owner, 'post', 'projects', ['name_bn' => 'তিন'])->assertUnprocessable()->assertJsonPath('error.code', 'PROJECT_LIMIT_REACHED')->assertJsonPath('error.details.limit', 2);
    // Archiving makes room, and coming back takes it again.
    $two = api($owner, 'patch', "projects/{$two['id']}", ['status' => 'archived', 'lock_version' => $two['lock_version']])->assertOk()->json('data');
    api($owner, 'post', 'projects', ['name_bn' => 'তিন'])->assertCreated();
    api($owner, 'patch', "projects/{$two['id']}", ['status' => 'active', 'lock_version' => $two['lock_version']])->assertJsonPath('error.code', 'PROJECT_LIMIT_REACHED');

    api($owner, 'post', 'company/invitations', ['email' => 'one@example.com', 'role' => 'engineer'])->assertCreated();
    api($owner, 'post', 'company/invitations', ['email' => 'two@example.com', 'role' => 'engineer'])->assertJsonPath('error.code', 'USER_LIMIT_REACHED');

    $log = newLog($owner, within($owner, fn () => Project::query()->where('status', 'active')->firstOrFail()));
    upload($owner, $log, 'photo', jpeg())->assertOk();
    upload($owner, $log, 'photo', jpeg())->assertOk();
    upload($owner, $log, 'photo', jpeg())->assertUnprocessable()->assertJsonPath('error.code', 'PHOTO_LIMIT_REACHED');
    expect(Photo::query()->withoutGlobalScope('company')->count())->toBe(2);
});

it('treats a missing entitlement as nothing and null as no limit', function (): void {
    $access = licence(limits: ['max_projects' => null]);
    unset($access['entitlements']['ai_logs_month'], $access['entitlements']['summary_reports']);
    $company = companyOf(owner($access));
    expect(app(Access::class)->limit($company, 'max_projects'))->toBeNull()->and(app(Access::class)->limit($company, 'ai_logs_month'))->toBe(0)->and(app(Access::class)->flag($company, 'summary_reports'))->toBeFalse();
    app(Quota::class)->take($company, Quota::AI_LOGS, 1, 'process');
})->throws(ApiException::class, 'AI_QUOTA_REACHED');

it('counts one AI log for a log, however often it is read again', function (): void {
    $owner = owner(licence(limits: ['ai_logs_month' => 1]));
    $project = project($owner);
    $log = drafted($owner, $project);
    expect(used($owner, Quota::AI_LOGS))->toBe(1)->and(used($owner, Quota::VOICE))->toBe(26);
    api($owner, 'post', "logs/{$log->id}/process")->assertStatus(202);
    expect(used($owner, Quota::AI_LOGS))->toBe(1)->and(used($owner, Quota::VOICE))->toBe(26);

    $next = newLog($owner, $project, ['date' => now()->subDays(3)->toDateString(), 'capture_notes' => 'রডের কাজ চলছে']);
    api($owner, 'post', "logs/{$next->id}/process")->assertUnprocessable()->assertJsonPath('error.code', 'AI_QUOTA_REACHED');
    expect($next->fresh()->status)->toBe('draft');
    // Writing by hand and a day without work never need the AI.
    api($owner, 'post', "logs/{$next->id}/write")->assertOk()->assertJsonPath('data.status', 'review');
    newLog($owner, $project, ['date' => now()->subDays(4)->toDateString(), 'log_type' => 'no_work', 'no_work_reason' => 'holiday']);
    expect(used($owner, Quota::AI_LOGS))->toBe(1);
});

it('refuses voice above the minutes that are left and takes nothing', function (): void {
    $owner = owner(licence(limits: ['voice_minutes_month' => 1]));
    $log = newLog($owner, project($owner));
    upload($owner, $log, 'voice', mp3(40))->assertOk();
    upload($owner, $log, 'voice', mp3(40))->assertOk();
    api($owner, 'post', "logs/{$log->id}/process")->assertJsonPath('error.code', 'VOICE_QUOTA_REACHED');
    expect(used($owner, Quota::VOICE))->toBe(0)->and(used($owner, Quota::AI_LOGS))->toBe(0)->and($log->fresh()->status)->toBe('draft');
});

it('gives everything back when the AI fails', function (): void {
    $owner = owner();
    $log = newLog($owner, project($owner));
    upload($owner, $log, 'voice', mp3(26));
    Fake::$next['transcribe'] = [new AiFailure('REFUSED')];
    api($owner, 'post', "logs/{$log->id}/process")->assertStatus(202);
    expect($log->fresh())->status->toBe('review')->problem->toBe('voice_failed')->process_count->toBe(0)
        ->and(used($owner, Quota::AI_LOGS))->toBe(0)->and(used($owner, Quota::VOICE))->toBe(0);
    api($owner, 'post', "logs/{$log->id}/process")->assertStatus(202);
    expect($log->fresh()->problem)->toBeNull()->and(used($owner, Quota::AI_LOGS))->toBe(1)->and(used($owner, Quota::VOICE))->toBe(26);
});

it('starts a new month at midnight in Dhaka, and a trial never starts again', function (): void {
    $quota = app(Quota::class);
    $paid = companyOf(owner(licence(['ends_at' => strtotime('2027-06-01')])));
    $trial = companyOf(owner(licence(['trial' => true, 'ends_at' => strtotime('2027-06-01')])));
    Carbon::setTestNow('2027-01-31 17:59:59 UTC');
    $quota->take($paid, Quota::AI_LOGS, 3, 'process');
    $quota->take($trial, Quota::AI_LOGS, 3, 'process');
    expect($quota->used($paid, Quota::AI_LOGS))->toBe(3)->and($quota->limit($trial, Quota::AI_LOGS))->toBe(15);
    Carbon::setTestNow('2027-01-31 18:00:00 UTC');
    expect($quota->used($paid, Quota::AI_LOGS))->toBe(0)->and($quota->period($paid, Quota::AI_LOGS))->toBe('2027-02')->and($quota->used($trial, Quota::AI_LOGS))->toBe(3);
});

it('follows a change of plan at once', function (): void {
    $owner = owner(licence(['plan' => 'starter'], ['ai_logs_month' => 1, 'summary_reports' => false]));
    $project = project($owner);
    approved($owner, $project);
    $week = ['type' => 'weekly', 'from' => now('Asia/Dhaka')->subDays(6)->toDateString(), 'to' => now('Asia/Dhaka')->toDateString(), 'language' => 'bn'];
    api($owner, 'post', "projects/{$project->id}/summary-reports", $week)->assertForbidden()->assertJsonPath('error.code', 'FEATURE_NOT_IN_PLAN');
    $owner->forceFill(['access' => licence(['plan' => 'business'])])->save();
    api($owner, 'post', "projects/{$project->id}/summary-reports", $week)->assertCreated();
    expect(app(Quota::class)->limit(companyOf($owner), Quota::AI_LOGS))->toBe(300);
    // A smaller plan keeps everything that is there.
    $owner->forceFill(['access' => licence(['plan' => 'starter'], ['max_projects' => 0])])->save();
    api($owner, 'get', "projects/{$project->id}")->assertOk();
});

it('counts storage and gives it back when a file goes', function (): void {
    $owner = owner();
    $log = newLog($owner, project($owner));
    $photo = upload($owner, $log, 'photo', jpeg())->json('data.photo');
    expect(used($owner, Quota::STORAGE))->toBe($photo['bytes']);
    api($owner, 'delete', "photos/{$photo['id']}")->assertOk();
    expect(used($owner, Quota::STORAGE))->toBe(0);
    upload($owner, $log, 'voice', mp3(5));
    api($owner, 'delete', "logs/{$log->id}")->assertOk();
    expect(used($owner, Quota::STORAGE))->toBe(0)->and(DailyLog::query()->withoutGlobalScope('company')->count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);

    $owner->forceFill(['access' => licence(limits: ['storage_gb' => 0])])->save();
    $log = newLog($owner, project($owner));
    upload($owner, $log, 'photo', jpeg())->assertJsonPath('error.code', 'STORAGE_FULL');
});
