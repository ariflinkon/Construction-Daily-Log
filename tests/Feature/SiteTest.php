<?php

use App\Models\Company;
use App\Models\Project;
use App\Models\User;
use App\Modules\Site\Entitlements;
use App\Modules\Site\MainSite;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/** @param array<string, mixed> $data */
function fromSite(string $path, array $data, array $change = []): TestResponse
{
    $body = json_encode((object) $data);
    $time = $change['time'] ?? (string) time();
    $signature = $change['signature'] ?? hash_hmac('sha256', implode("\n", [$change['direction'] ?? 'site-to-tool', "/$path", $time, hash('sha256', $change['signed_body'] ?? $body)]), $change['secret'] ?? 'test-secret');

    return test()->call('POST', "/$path", server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_GX_TIMESTAMP' => $time, 'HTTP_X_GX_SIGNATURE' => $signature], content: $body);
}

function signInAnswer(array $user = [], ?array $access = null): array
{
    return ['ok' => true, 'area' => 'app', 'user' => $user + ['id' => 77, 'name' => 'Rahim', 'email' => 'Rahim@Example.com', 'phone' => '01700000000', 'locale' => 'bn', 'email_verified' => true, 'admin' => false], 'access' => $access];
}

it('signs people in at geckox.net and takes them back', function (): void {
    Http::fake(['geckox.test/api/tools/geckox-sitelog/session' => Http::response(signInAnswer(access: licence(['trial' => true])))]);
    $to = $this->get('/login?to=/history')->headers->get('Location');
    expect($to)->toStartWith('https://geckox.test/tools/geckox-sitelog/open?state=');
    parse_str((string) parse_url($to, PHP_URL_QUERY), $query);
    $this->get("/sso?code=abc123&state={$query['state']}")->assertRedirect('/history');
    $user = User::query()->where('geckox_id', 77)->sole();
    expect($user)->email->toBe('rahim@example.com')->access->trial->toBeTrue();
    $this->assertAuthenticatedAs($user);
    // Both servers sign the same way.
    Http::assertSent(fn (Request $request): bool => $request->header('X-GX-Signature')[0] === hash_hmac('sha256', implode("\n", ['tool-to-site', '/api/tools/geckox-sitelog/session', $request->header('X-GX-Timestamp')[0], hash('sha256', $request->body())]), 'test-secret'));
    // The state works once.
    $this->post('/logout');
    $this->get("/sso?code=abc123&state={$query['state']}")->assertRedirect('/sign-in-problem');
});

it('never follows an address outside the app after sign-in', function (string $to): void {
    $this->get('/login?to='.urlencode($to));
    expect(session('url.intended'))->toBeNull();
})->with(['https://evil.test', '//evil.test', '/\\evil.test', "/x\r\ny", 'javascript:alert(1)']);

it('explains a sign-in that did not work', function (mixed $answer): void {
    Http::fake(['*' => $answer]);
    parse_str((string) parse_url($this->get('/login')->headers->get('Location'), PHP_URL_QUERY), $query);
    $this->get("/sso?code=abc123&state={$query['state']}")->assertRedirect('/sign-in-problem');
    $this->assertGuest();
    $this->get('/sign-in-problem')->assertOk();
})->with(['used code' => fn () => Http::response(['ok' => false], 422), 'site is down' => fn () => Http::response('', 500), 'unreadable' => fn () => Http::response('<html>'), 'silent' => fn () => Http::failedConnection()]);

it('sends the first visit through three questions', function (): void {
    $user = User::factory()->create(['access' => licence(['trial' => true])]);
    $this->actingAs($user)->get('/today')->assertRedirect('/start');
    $this->post('/start', ['name' => 'নির্মাণ', 'project' => 'গুলশান টাওয়ার', 'report_language' => 'bn'])->assertRedirect('/today');
    $company = companyOf($user->fresh());
    expect($company->owner_id)->toBe($user->id)->and(within($user->fresh(), fn () => Project::query()->sole()->name_bn))->toBe('গুলশান টাওয়ার');
    $this->get('/today')->assertOk();
    // One licence is one company.
    $this->post('/start', ['name' => 'আরেকটি', 'project' => 'x', 'report_language' => 'bn'])->assertRedirect();
    expect(Company::query()->count())->toBe(1);
});

it('shows the plans to someone who bought nothing', function (): void {
    Http::fake(['*' => Http::response(['ok' => true, 'exists' => true, 'admin' => false, 'access' => null])]);
    $user = User::factory()->create(['access_checked_at' => null]);
    $this->actingAs($user)->get('/start')->assertOk()->assertInertia(fn ($page) => $page->component('no-plan', false)->where('plans_url', 'https://geckox.test/tools/geckox-sitelog/plans'));
    $this->post('/start', ['name' => 'x', 'project' => 'x', 'report_language' => 'bn'])->assertRedirect();
    expect(Company::query()->count())->toBe(0);
});

it('believes a signed push and nothing else', function (): void {
    $owner = owner();
    $good = ['user' => $owner->geckox_id];
    foreach ([['secret' => 'other'], ['direction' => 'tool-to-site'], ['time' => (string) (time() - 61)], ['time' => (string) (time() + 61)], ['signed_body' => '{"user":1}'], ['signature' => ''], ['time' => 'x']] as $change) {
        fromSite('site/access-changed', $good, $change)->assertUnauthorized();
    }
    expect($owner->fresh()->access_checked_at)->not->toBeNull();
    fromSite('site/access-changed', $good)->assertOk()->assertExactJson(['ok' => true]);
    expect($owner->fresh()->access_checked_at)->toBeNull();
    fromSite('site/access-changed', ['user' => 999999999])->assertOk();

    // The next request asks again and sees the suspension at once.
    Http::fake(['geckox.test/api/tools/geckox-sitelog/access' => Http::response(['ok' => true, 'exists' => true, 'admin' => false, 'access' => licence(['active' => false, 'status' => 'suspended'])])]);
    api($owner, 'post', 'projects', ['name_bn' => 'x'])->assertForbidden()->assertJsonPath('error.code', 'SUSPENDED');
});

it('goes on with the last answer while the main site is silent', function (): void {
    Http::fake(['*' => Http::failedConnection()]);
    $owner = owner();
    $owner->forceFill(['access_checked_at' => now()->subHour()])->save();
    api($owner, 'post', 'projects', ['name_bn' => 'x'])->assertCreated();
    api($owner, 'get', 'projects')->assertOk();
    // Asked once, then left alone for a minute.
    Http::assertSentCount(1);
    $owner->forceFill(['access' => licence(['ends_at' => time() - 5])])->save();
    api($owner, 'post', 'projects', ['name_bn' => 'y'])->assertForbidden();
});

it('looks at owners who did not open the app', function (): void {
    Http::fake(['*' => Http::response(['ok' => true, 'exists' => true, 'admin' => false, 'access' => licence(['active' => false, 'status' => 'expired'])])]);
    $old = owner();
    $old->forceFill(['access_checked_at' => now()->subDay()])->save();
    $fresh = owner();
    app(Entitlements::class)->refreshAll();
    expect($old->fresh()->access['status'])->toBe('expired')->and($fresh->fresh()->access['status'])->toBe('active');
});

it('signs out here and at the main site', function (): void {
    $owner = owner();
    $to = $this->actingAs($owner)->post('/logout')->headers->get('Location');
    parse_str((string) parse_url($to, PHP_URL_QUERY), $query);
    expect($to)->toStartWith('https://geckox.test/tools/geckox-sitelog/close?')->and($query['signature'])->toBe(app(MainSite::class)->sign('tool-to-site', "close/{$owner->geckox_id}", $query['time'], ''));
    $this->assertGuest();
});

it('takes an invitation only from the address it was sent to', function (): void {
    $owner = owner();
    $link = api($owner, 'post', 'company/invitations', ['email' => 'New@Example.com', 'role' => 'engineer'])->assertCreated()->json('data.link');
    $path = parse_url($link, PHP_URL_PATH);
    $wrong = User::factory()->create(['email' => 'other@example.com']);
    $this->actingAs($wrong)->post($path)->assertRedirect();
    expect($wrong->companies()->count())->toBe(0);
    $unverified = User::factory()->create(['email' => 'new@example.com', 'email_verified' => false]);
    $this->actingAs($unverified)->post($path);
    expect($unverified->companies()->count())->toBe(0);
    $unverified->update(['email_verified' => true]);
    $this->actingAs($unverified)->get($path)->assertOk();
    $this->actingAs($unverified)->post($path)->assertRedirect('/today');
    expect($unverified->companies()->sole()->pivot->role)->toBe('engineer');
    $this->actingAs($wrong)->get($path)->assertNotFound();
});
