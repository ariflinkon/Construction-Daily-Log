<?php

use App\Models\AppDevice;
use App\Modules\Ai\AiFailure;
use App\Modules\Ai\Drivers\Fake;
use App\Modules\Billing\Quota;
use App\Modules\System\Settings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

function adminLog(string $action): ?array
{
    $row = DB::table('audit_logs')->where('action', "admin.$action")->latest('id')->first();

    return $row === null ? null : ['company' => $row->company_id] + json_decode($row->details, true);
}

it('answers nobody without a good signature', function (string $path): void {
    $this->postJson("/site/admin/$path")->assertStatus(401);
    fromSite("site/admin/$path", ['page' => 1], ['secret' => 'wrong'])->assertStatus(401);
    fromSite("site/admin/$path", ['page' => 1], ['direction' => 'tool-to-site'])->assertStatus(401);
    fromSite("site/admin/$path", ['page' => 1], ['time' => (string) (time() - 120)])->assertStatus(401);
    fromSite("site/admin/$path", ['page' => 1], ['signed_body' => '{}'])->assertStatus(401);
})->with(['overview', 'customers', 'customer', 'customer/logs', 'customer/recheck', 'customer/suspend', 'customer/extra', 'customer/release-device', 'ai-runs', 'ai-runs/retry', 'settings', 'settings/save', 'settings/test', 'audit']);

it('shows the numbers and the customers without a word from their logs', function (): void {
    $owner = owner();
    drafted($owner, project($owner));
    owner(licence(['status' => 'expired', 'active' => false, 'ends_at' => time() - 86400]));
    $overview = admin('overview')->assertOk()->json();
    expect($overview['states'])->toMatchArray(['active' => 1, 'read_only' => 1])->and($overview['days'])->toHaveCount(14)->and($overview['days'][13]['logs'])->toBe(1)
        ->and($overview['ai']['runs'])->toBeGreaterThan(0)->and($overview['ai_state'])->toBe('on')->and($overview['missing'])->toBeArray()->and(json_encode($overview))->not->toContain('test-secret');

    $list = admin('customers', ['state' => 'active'])->assertOk()->json();
    expect($list['total'])->toBe(1)->and($list['items'][0]['owner']['email'])->toBe($owner->email)->and($list['items'][0]['usage']['ai_logs']['used'])->toBe(1);
    expect(admin('customers', ['search' => $owner->email])->json('total'))->toBe(1)->and(admin('customers', ['search' => 'no such one'])->json('total'))->toBe(0);
    $one = admin('customer', ['company' => $owner->current_company_id])->assertOk();
    expect($one->json('devices'))->toBe([])->and(str_contains($one->getContent().json_encode($overview), 'ঢালাই'))->toBeFalse();
    admin('customer', ['company' => (string) Str::uuid()])->assertNotFound()->assertJsonPath('ok', false);
});

it('stops and starts a company with a reason, once per request', function (): void {
    $owner = owner();
    $project = project($owner);
    $call = ['company' => $owner->current_company_id, 'suspend' => true, 'request' => (string) Str::uuid()];
    admin('customer/suspend', ['reason' => ''] + $call)->assertStatus(422);
    expect(companyOf($owner)->suspended_at)->toBeNull();
    admin('customer/suspend', $call)->assertOk()->assertJsonPath('customer.state', 'suspended');
    admin('customer/suspend', ['suspend' => false] + $call)->assertStatus(409);
    expect(adminLog('company.suspended'))->toMatchArray(['company' => $owner->current_company_id, 'admin' => 1, 'reason' => 'গ্রাহক ফোন করেছিলেন', 'suspend' => true]);
    api($owner, 'post', 'logs', ['project_id' => $project->id, 'date' => now('Asia/Dhaka')->toDateString()])->assertForbidden();
    api($owner, 'get', 'logs')->assertOk();
    admin('customer/suspend', ['company' => $owner->current_company_id, 'suspend' => false])->assertOk()->assertJsonPath('customer.state', 'active');
    newLog($owner, $project);
});

it('gives extra units for this period only', function (): void {
    $owner = owner(licence(limits: ['ai_logs_month' => 1]));
    $project = project($owner);
    drafted($owner, $project);
    $next = newLog($owner, $project, ['date' => now('Asia/Dhaka')->subDay()->toDateString()]);
    upload($owner, $next, 'voice', mp3(5));
    api($owner, 'post', "logs/{$next->id}/process")->assertStatus(422)->assertJsonPath('error.code', 'AI_QUOTA_REACHED');
    admin('customer/extra', ['company' => $owner->current_company_id, 'feature' => 'storage_bytes', 'amount' => 5])->assertStatus(422);
    admin('customer/extra', ['company' => $owner->current_company_id, 'feature' => Quota::AI_LOGS, 'amount' => 2])->assertOk()->assertJsonPath('customer.usage.ai_logs.limit', 3);
    api($owner, 'post', "logs/{$next->id}/process")->assertStatus(202);
    expect(adminLog('quota.extra'))->toMatchArray(['feature' => 'ai_logs', 'amount' => 2]);
    $this->travel(40)->days();
    expect(within($owner, fn () => app(Quota::class)->summary(companyOf($owner)))['usage']['ai_logs']['limit'])->toBe(1);
});

it('frees a device in the panel too', function (): void {
    Http::fake(['*/devices/release' => Http::response(['ok' => true, 'found' => true])]);
    $owner = owner();
    $device = within($owner, fn () => AppDevice::query()->create(['user_id' => $owner->id, 'device_id' => str_repeat('A', 26), 'public_key' => str_repeat('A', 86), 'platform' => 'android', 'name' => 'Redmi', 'app_version' => '1.0.0', 'last_seen_at' => now(), 'panel_device' => 12]));
    expect(admin('customer', ['company' => $owner->current_company_id])->json('devices.0.name'))->toBe('Redmi');
    // A device of another company is not found.
    admin('customer/release-device', ['company' => owner()->current_company_id, 'device' => $device->id])->assertNotFound();
    admin('customer/release-device', ['company' => $owner->current_company_id, 'device' => $device->id])->assertOk();
    expect($device->fresh()->signed_out_at)->not->toBeNull();
    Http::assertSentCount(1);
});

it('reads logs only while the customer allows it', function (): void {
    $owner = owner();
    drafted($owner, project($owner));
    admin('customer/logs', ['company' => $owner->current_company_id])->assertForbidden();
    api($owner, 'post', 'company/support', ['hours' => 24])->assertSuccessful();
    expect(admin('customer/logs', ['company' => $owner->current_company_id])->assertOk()->json('items'))->toHaveCount(1);
    expect(adminLog('support.read'))->not->toBeNull();
    $this->travel(25)->hours();
    admin('customer/logs', ['company' => $owner->current_company_id])->assertForbidden();
});

it('asks the main site again about a licence', function (): void {
    $owner = owner();
    Http::fake(['*/access' => Http::sequence()->push(['ok' => true, 'exists' => true, 'access' => licence(['plan' => 'business', 'plan_name' => 'Business'])])->pushStatus(500)]);
    admin('customer/recheck', ['company' => $owner->current_company_id])->assertOk()->assertJsonPath('fresh', true)->assertJsonPath('customer.plan_name', 'Business');
    admin('customer/recheck', ['company' => $owner->current_company_id])->assertOk()->assertJsonPath('fresh', false)->assertJsonPath('customer.plan_name', 'Business');
});

it('lists AI work and tries a failed one again without charging twice', function (): void {
    $owner = owner();
    Fake::$next['extract'] = [new AiFailure('KEY')];
    $log = drafted($owner, project($owner));
    expect($log->problem)->not->toBeNull();
    $failed = admin('ai-runs', ['status' => 'failed'])->assertOk()->json('items.0');
    expect($failed)->toMatchArray(['step' => 'extract', 'error_code' => 'KEY'])->and($failed)->not->toHaveKey('result');
    admin('ai-runs/retry', ['run' => $failed['id']])->assertOk();
    expect($log->fresh()->status)->toBe('review')->and(admin('ai-runs', ['status' => 'failed'])->json('total'))->toBe(0)->and(adminLog('ai.retried')['company'])->toBe($owner->current_company_id);
    expect(admin('ai-runs', ['step' => 'transcribe'])->json('total'))->toBe(1);
});

it('changes the settings of the AI and never shows a key', function (): void {
    config(['sitelog.ai.gemini_key' => 'AIza-very-secret']);
    $page = admin('settings')->assertOk();
    expect($page->json('providers.gemini.key'))->toBe('set')->and($page->getContent())->not->toContain('AIza');
    $steps = $page->json('settings.ai_steps');
    admin('settings/save', ['settings' => ['ai_steps' => ['extract' => ['provider' => 'soniox'] + $steps['extract']] + $steps]])->assertStatus(422);
    admin('settings/save', ['settings' => ['ai_on' => false, 'ai_budget_day_usd' => 7.5, 'audio_days' => 60, 'announcement' => ['text_bn' => 'আজ রাতে কাজ চলবে', 'text_en' => 'Work tonight', 'ends_at' => now()->addDay()->toIso8601String()]]])->assertOk()
        ->assertJsonPath('settings.ai_on', false)->assertJsonPath('obstacle', 'off')->assertJsonPath('announcement.text_en', 'Work tonight');
    expect(app(Settings::class)->get('ai_budget_day_usd'))->toEqual(7.5)->and(adminLog('settings.changed')['settings']['audio_days'])->toBe(60);
    admin('settings/save', ['settings' => ['announcement' => null]])->assertOk()->assertJsonPath('announcement', null);
    admin('settings/save', ['settings' => ['audio_days' => 1]])->assertStatus(422);
    expect(admin('audit')->assertOk()->json('total'))->toBe(2);
});

it('tests a step and names what is wrong', function (): void {
    admin('settings/test', ['step' => 'translate'])->assertOk()->assertJsonPath('works', true);
    Fake::$next['translate'] = [new AiFailure('KEY')];
    admin('settings/test', ['step' => 'translate'])->assertOk()->assertJsonPath('works', false)->assertJsonPath('reason', 'KEY');
});
