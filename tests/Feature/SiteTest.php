<?php

use App\Models\Company;
use App\Models\Project;
use App\Models\User;
use App\Modules\Site\Entitlements;
use App\Modules\Site\MainSite;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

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

it('opens from the button of geckox.net, which leads to /dashboard in every tool', function (): void {
    $this->get('/dashboard')->assertRedirect('/login');
    $this->actingAs(owner())->get('/dashboard')->assertRedirect('/today');
});

/** What geckox.net sends about a customer who is setting up. @return array<string, mixed> */
function setupCall(?array $access, array $answers = []): array
{
    return ['user' => signInAnswer()['user'], 'access' => $access, 'locale' => 'en'] + ($answers === [] ? [] : ['answers' => $answers]);
}

it('is set up on geckox.net and then opens on the page that was asked for', function (): void {
    $trial = licence(['trial' => true]);
    fromSite('site/setup', setupCall($trial))->assertOk()->assertJsonPath('ready', false)->assertJsonPath('member', false)->assertJsonPath('fields.0.label', 'Name of your first project')->assertJsonPath('fields.1.options.1.value', 'en');
    $user = User::query()->where('geckox_id', 77)->sole();
    $this->actingAs($user)->get('/history')->assertRedirect('/start');
    $this->get('/start')->assertRedirect('https://geckox.test/tools/geckox-sitelog/start');

    $answers = ['company' => 'নির্মাণ', 'project' => 'গুলশান টাওয়ার', 'report_language' => 'bn'];
    fromSite('site/setup/save', setupCall($trial, ['project' => ''] + $answers))->assertUnprocessable()->assertJsonPath('errors', fn (array $errors): bool => array_keys($errors) === ['answers.project']);
    fromSite('site/setup/save', setupCall($trial, $answers))->assertOk()->assertExactJson(['ok' => true]);
    // One licence is one company, also when the answers come twice.
    fromSite('site/setup/save', setupCall($trial, $answers))->assertOk();
    $company = companyOf($user->fresh());
    expect(Company::query()->count())->toBe(1)->and($company->owner_id)->toBe($user->id)->and($company->name)->toBe('নির্মাণ')->and(within($user->fresh(), fn () => Project::query()->sole()->name_bn))->toBe('গুলশান টাওয়ার');
    fromSite('site/setup', setupCall($trial))->assertExactJson(['ready' => true]);
    $this->get('/login?as=77')->assertRedirect('/history');
    $this->get('/start')->assertRedirect('/today');
});

it('sets nothing up for a stranger or without a plan', function (): void {
    fromSite('site/setup', setupCall(licence()), ['secret' => 'other'])->assertUnauthorized();
    fromSite('site/setup/save', setupCall(licence()), ['secret' => 'other'])->assertUnauthorized();
    expect(User::query()->count())->toBe(0);
    fromSite('site/setup/save', setupCall(null, ['company' => 'x', 'project' => 'x', 'report_language' => 'bn']))->assertForbidden();
    expect(Company::query()->count())->toBe(0);
});

it('opens the company of the team for a member, who may still start one with a plan', function (): void {
    fromSite('site/setup', setupCall(null))->assertJsonPath('ready', false);
    companyOf(owner())->users()->attach(User::query()->where('geckox_id', 77)->sole(), ['role' => 'engineer']);
    fromSite('site/setup', setupCall(null))->assertExactJson(['ready' => true]);
    fromSite('site/setup', setupCall(licence()))->assertJsonPath('ready', false)->assertJsonPath('member', true);
});

it('signs in again when geckox.net names somebody else', function (): void {
    $user = owner();
    $this->actingAs($user)->get("/login?as={$user->geckox_id}")->assertRedirect('/today');
    $this->get('/login?as=999999')->assertRedirectContains('https://geckox.test/tools/geckox-sitelog/open?state=');
    $this->assertGuest();
});

it('believes a signed push and nothing else', function (): void {
    $owner = owner();
    $good = ['user' => $owner->geckox_id];
    // A minute is allowed. The time ahead comes nearer while the test runs, so it needs a few seconds more.
    foreach ([['secret' => 'other'], ['direction' => 'tool-to-site'], ['time' => (string) (time() - 61)], ['time' => (string) (time() + 65)], ['signed_body' => '{"user":1}'], ['signature' => ''], ['time' => 'x']] as $change) {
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
