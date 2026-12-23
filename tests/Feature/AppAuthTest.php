<?php

use App\Models\AppDevice;
use App\Models\AppSession;
use App\Models\User;
use App\Modules\Devices\DeviceKey;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

function b64(string $bytes): string
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

/** An app installation with its own key pair. */
final class PhoneApp
{
    public string $public;

    public string $verifier;

    private OpenSSLAsymmetricKey $key;

    public function __construct(public string $platform = 'android')
    {
        $this->key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $point = openssl_pkey_get_details($this->key)['ec'];
        $this->public = b64(str_pad($point['x'], 32, "\0", STR_PAD_LEFT).str_pad($point['y'], 32, "\0", STR_PAD_LEFT));
        $this->verifier = Str::random(64);
    }

    public function client(): string
    {
        return in_array($this->platform, ['android', 'ios'], true) ? 'net.geckox.sitelog' : 'net.geckox.sitelog.desktop';
    }

    public function redirect(): string
    {
        return $this->client() === 'net.geckox.sitelog' ? 'net.geckox.sitelog://auth' : 'http://127.0.0.1:49152/callback';
    }

    /** @return array<string, string> */
    public function request(): array
    {
        return ['response_type' => 'code', 'client_id' => $this->client(), 'redirect_uri' => $this->redirect(), 'code_challenge' => b64(hash('sha256', $this->verifier, true)), 'code_challenge_method' => 'S256', 'state' => 'state-1234'];
    }

    /** @param array<string, mixed> $data @param array<string, string> $change */
    public function post(string $path, array $data, array $change = []): TestResponse
    {
        $body = json_encode($data);
        [$time, $nonce] = [$change['time'] ?? (string) time(), $change['nonce'] ?? Str::random(24)];
        openssl_sign(DeviceKey::message($change['path'] ?? $path, $time, $nonce, $change['body'] ?? $body), $der, $this->key, OPENSSL_ALGO_SHA256);
        // DER to the plain 64 bytes a phone sends.
        $r = substr($der, 4, $length = ord($der[3]));
        $s = substr($der, 6 + $length);
        $raw = str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT).str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);

        return test()->call('POST', "/api/v1$path", server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_APP_TIME' => $time, 'HTTP_X_APP_NONCE' => $nonce, 'HTTP_X_APP_SIGNATURE' => $change['signature'] ?? b64($raw)], content: $body);
    }

    public function code(User $user): string
    {
        $to = test()->actingAs($user->fresh())->post('/app/authorize', $this->request() + ['company' => $user->fresh()->current_company_id])->headers->get('Location');
        parse_str((string) parse_url((string) $to, PHP_URL_QUERY), $query);
        expect($to)->toStartWith($this->redirect())->and($query['state'])->toBe('state-1234');
        auth()->logout();

        return $query['code'];
    }

    /** @return array<string, mixed> */
    public function exchange(string $code): array
    {
        return ['client_id' => $this->client(), 'code' => $code, 'code_verifier' => $this->verifier, 'redirect_uri' => $this->redirect(), 'device' => ['public_key' => $this->public, 'platform' => $this->platform, 'name' => 'Walton', 'app_version' => '1.0.0']];
    }
}

function withToken(string $token, string $method, string $path, array $data = []): TestResponse
{
    auth()->forgetGuards();

    return test()->json($method, "/api/v1$path", $data, ['Authorization' => "Bearer $token", 'Idempotency-Key' => (string) Str::uuid()]);
}

beforeEach(function (): void {
    $this->answer = licence();
    $this->panel = fn () => Http::response(['ok' => true, 'device' => ['id' => 41]]);
    Http::fake([
        'geckox.test/api/tools/geckox-sitelog/access' => fn () => Http::response(['ok' => true, 'exists' => true, 'admin' => false, 'access' => $this->answer]),
        'geckox.test/api/tools/geckox-sitelog/devices*' => fn () => ($this->panel)(),
    ]);
    $this->owner = owner($this->answer);
});

it('signs a phone in without ever seeing a password', function (): void {
    $phone = new PhoneApp;
    $this->get('/app/authorize?'.http_build_query($phone->request()))->assertRedirect('/login');
    $this->actingAs($this->owner)->get('/app/authorize?'.http_build_query($phone->request()))->assertOk();
    $tokens = $phone->post('/auth/token', $phone->exchange($phone->code($this->owner)))->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('data');
    withToken($tokens['access_token'], 'GET', '/me')->assertOk()->assertJsonPath('data.user.id', $this->owner->id);
    withToken($tokens['access_token'], 'POST', '/projects', ['name_bn' => 'ফোন থেকে'])->assertCreated();
    withToken('wrong', 'GET', '/me')->assertUnauthorized();
    expect(AppDevice::query()->withoutGlobalScope('company')->sole())->panel_device->toBe(41)->platform->toBe('android')->device_id->toHaveLength(26);
    Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/devices') && $request['public_key'] === $phone->public && $request['license'] === $this->answer['license']);
    // Nothing in the database opens the door.
    expect(json_encode(DB::table('app_sessions')->get()).json_encode(DB::table('app_refresh_tokens')->get()))->not->toContain($tokens['access_token'])->not->toContain($tokens['refresh_token']);
});

it('refuses a wrong redirect, client or challenge without following it', function (array $change): void {
    $this->actingAs($this->owner)->get('/app/authorize?'.http_build_query($change + (new PhoneApp)->request()))->assertNotFound();
})->with([
    [['redirect_uri' => 'https://evil.test/auth']], [['redirect_uri' => 'net.geckox.sitelog://auth.evil']], [['client_id' => 'net.geckox.sitelog.desktop']], [['client_id' => 'other']],
    [['client_id' => 'net.geckox.sitelog.desktop', 'redirect_uri' => 'http://127.0.0.1:80/callback']], [['client_id' => 'net.geckox.sitelog.desktop', 'redirect_uri' => 'http://127.0.0.1:49152@evil.test/callback']],
    [['code_challenge_method' => 'plain']], [['code_challenge' => 'short']], [['state' => '']],
]);

it('swaps a code once, for the app that asked', function (): void {
    $phone = new PhoneApp;
    $code = $phone->code($this->owner);
    $other = new PhoneApp;
    $other->post('/auth/token', $other->exchange($code))->assertStatus(400)->assertJsonPath('error.code', 'INVALID_GRANT');
    // The wrong try has used the code up.
    $phone->post('/auth/token', $phone->exchange($code))->assertStatus(400);

    $code = $phone->code($this->owner);
    $this->travel(121)->seconds();
    $phone->post('/auth/token', $phone->exchange($code), ['time' => (string) time()])->assertStatus(400);
});

it('refuses calls that were not signed, are old, changed or sent twice', function (): void {
    $phone = new PhoneApp;
    $data = $phone->exchange($phone->code($this->owner));
    foreach ([['signature' => b64(random_bytes(64))], ['signature' => ''], ['time' => (string) (time() - 61)], ['path' => '/auth/refresh'], ['body' => '{}'], ['nonce' => 'short']] as $change) {
        $phone->post('/auth/token', $data, $change)->assertUnauthorized()->assertJsonPath('error.code', 'BAD_SIGNATURE');
    }
    $phone->post('/auth/token', $data, ['nonce' => 'nonce-nonce-nonce-1'])->assertOk();
    $phone->post('/auth/token', $data, ['nonce' => 'nonce-nonce-nonce-1'])->assertUnauthorized();
});

it('gives new tokens on every refresh and closes the session when an old one comes back', function (): void {
    $phone = new PhoneApp;
    $first = $phone->post('/auth/token', $phone->exchange($phone->code($this->owner)))->json('data');
    $this->travel(61)->minutes();
    withToken($first['access_token'], 'GET', '/me')->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');
    $second = $phone->post('/auth/refresh', ['refresh_token' => $first['refresh_token']])->assertOk()->json('data');
    withToken($second['access_token'], 'GET', '/me')->assertOk();
    // Another phone cannot use it, even with the right words.
    (new PhoneApp)->post('/auth/refresh', ['refresh_token' => $second['refresh_token']])->assertUnauthorized();

    $phone->post('/auth/refresh', ['refresh_token' => $first['refresh_token']])->assertUnauthorized()->assertJsonPath('error.code', 'TOKEN_REUSED');
    withToken($second['access_token'], 'GET', '/me')->assertUnauthorized()->assertJsonPath('error.code', 'SESSION_ENDED');
    $phone->post('/auth/refresh', ['refresh_token' => $second['refresh_token']])->assertUnauthorized();
});

it('gives the answer of a refresh again when a weak network lost it, and only then', function (): void {
    $phone = new PhoneApp;
    $first = $phone->post('/auth/token', $phone->exchange($phone->code($this->owner)))->json('data');
    $try = ['refresh_token' => $first['refresh_token'], 'attempt' => 'attempt-attempt-1'];
    $lost = $phone->post('/auth/refresh', $try)->assertOk()->json('data');
    $second = $phone->post('/auth/refresh', $try)->assertOk()->json('data');
    // What was in the lost answer opens nothing.
    withToken($lost['access_token'], 'GET', '/me')->assertUnauthorized();
    withToken($second['access_token'], 'GET', '/me')->assertOk();
    // The next refresh proves that the second answer arrived. From then on the first token is a copy.
    $third = $phone->post('/auth/refresh', ['refresh_token' => $second['refresh_token'], 'attempt' => 'attempt-attempt-2'])->assertOk()->json('data');
    $phone->post('/auth/refresh', $try)->assertUnauthorized()->assertJsonPath('error.code', 'TOKEN_REUSED');
    withToken($third['access_token'], 'GET', '/me')->assertUnauthorized()->assertJsonPath('error.code', 'SESSION_ENDED');

    $first = $phone->post('/auth/token', $phone->exchange($phone->code($this->owner)))->json('data');
    $phone->post('/auth/refresh', ['attempt' => 'attempt-attempt-3', 'refresh_token' => $first['refresh_token']])->assertOk();
    $phone->post('/auth/refresh', ['attempt' => 'attempt-attempt-4', 'refresh_token' => $first['refresh_token']])->assertUnauthorized()->assertJsonPath('error.code', 'TOKEN_REUSED');
});

it('passes on what the License Panel says about devices', function (int $status, array $error, string $code): void {
    $this->panel = fn () => Http::response(['ok' => false, 'error' => $error], $status);
    $phone = new PhoneApp('windows');
    $phone->post('/auth/token', $phone->exchange($phone->code($this->owner)))->assertJsonPath('error.code', $code);
    expect(AppSession::query()->withoutGlobalScope('company')->count())->toBe(0);
})->with([
    [409, ['code' => 'DEVICE_LIMIT_REACHED', 'active_devices' => 2, 'max_devices' => 2], 'DEVICE_LIMIT_REACHED'], [403, ['code' => 'PLATFORM_NOT_ALLOWED'], 'PLATFORM_NOT_ALLOWED'], [403, ['code' => 'LICENSE_SUSPENDED'], 'SUSPENDED'], [500, [], 'MAIN_SITE_SILENT'],
]);

it('lets in only the platforms of the plan', function (): void {
    $this->answer = licence(limits: ['platforms' => ['web', 'android', 'ios']]);
    $this->owner->forceFill(['access' => $this->answer])->save();
    $phone = new PhoneApp('macos');
    $this->actingAs($this->owner)->post('/app/authorize', $phone->request() + ['company' => $this->owner->current_company_id])->assertRedirect()->assertSessionHas('error');
    $phone = new PhoneApp('ios');
    $tokens = $phone->post('/auth/token', $phone->exchange($phone->code($this->owner)))->assertOk()->json('data');
    // The plan loses phones: the app may read, and not write.
    $this->owner->forceFill(['access' => licence(limits: ['platforms' => ['web']])])->save();
    withToken($tokens['access_token'], 'GET', '/projects')->assertOk();
    withToken($tokens['access_token'], 'POST', '/projects', ['name_bn' => 'x'])->assertForbidden()->assertJsonPath('error.code', 'PLATFORM_NOT_ALLOWED');
});

it('closes the door on a device that signs out, is released, or whose person is removed', function (): void {
    $engineer = member($this->owner, 'engineer');
    $sign = function (User $user): string {
        $phone = new PhoneApp;

        return $phone->post('/auth/token', $phone->exchange($phone->code($user)))->json('data.access_token');
    };
    $token = $sign($this->owner);
    withToken($token, 'POST', '/auth/logout')->assertOk();
    withToken($token, 'GET', '/me')->assertUnauthorized();
    Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/devices/sign-out') && $request['device'] === 41);

    $token = $sign($engineer);
    $device = api($this->owner, 'get', 'company/devices')->assertJsonCount(1, 'data.devices')->json('data.devices.0.id');
    api($engineer, 'delete', "company/devices/$device")->assertForbidden();
    api($this->owner, 'delete', "company/devices/$device")->assertOk();
    withToken($token, 'GET', '/me')->assertUnauthorized()->assertJsonPath('error.code', 'SESSION_ENDED');
    Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/devices/release'));

    $token = $sign($engineer);
    api($this->owner, 'delete', "company/members/{$engineer->id}")->assertOk();
    withToken($token, 'GET', '/me')->assertUnauthorized();
});

it('names a key like the License Panel does', function (): void {
    // Made with Crypto::deviceIdFromKey() of the panel.
    expect(DeviceKey::from('NcCK0qiUiAWMcba2P92Gl56Wpk6m9JvwZ1hpqEtRYFKXPRpA_CadRbErVOpa-xykvequEwYRLRAV9_PicupzGg')->id())->toBe('ENFVDVA385A4RC0S9YVEWJXDVH');
});

it('tells an app about a newer version', function (): void {
    Http::fake(['geckox.test/api/tools/geckox-sitelog/releases' => Http::response(['ok' => true, 'releases' => ['android' => ['version' => '1.2.0', 'build' => 12, 'min_build' => 10, 'url' => 'https://geckox.test/downloads/geckox-sitelog/android', 'notes' => ['bn' => 'নতুন', 'en' => 'New'], 'sha256' => 'x', 'size' => 1]]])]);
    foreach ([9 => 'required', 10 => 'available', 12 => 'none'] as $build => $update) {
        $this->getJson("/api/v1/app/release?platform=android&build=$build")->assertOk()->assertJsonPath('data.update', $update)->assertJsonPath('data.newest.notes_en', 'New');
    }
    $this->getJson('/api/v1/app/release?platform=ios&build=1')->assertJsonPath('data.newest', null)->assertJsonPath('data.update', 'none');
});

it('takes a new person who came from an app through the first questions and back to the app', function (): void {
    $trial = licence(['trial' => true]);
    $user = User::factory()->create(['access' => $trial]);
    $app = '/app/authorize?'.http_build_query((new PhoneApp)->request());
    $this->actingAs($user)->get($app)->assertRedirect('/start');
    $this->get('/start')->assertRedirect('https://geckox.test/tools/geckox-sitelog/start');
    $about = ['id' => $user->geckox_id, 'name' => $user->name, 'email' => $user->email, 'phone' => null, 'email_verified' => true, 'admin' => false, 'locale' => 'bn'];
    fromSite('site/setup/save', ['user' => $about, 'access' => $trial, 'locale' => 'bn', 'answers' => ['company' => 'নির্মাণ', 'project' => 'গুলশান টাওয়ার', 'report_language' => 'bn']])->assertOk();
    $back = $this->get("/login?as={$user->geckox_id}")->headers->get('Location');
    parse_str((string) parse_url($back, PHP_URL_QUERY), $query);
    expect(parse_url($back, PHP_URL_PATH))->toEndWith('/app/authorize')->and($query['client_id'])->toBe('net.geckox.sitelog');
    $this->get($app)->assertOk()->assertInertia(fn ($page) => $page->component('authorize', false)->has('companies', 1));
});
