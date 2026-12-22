<?php

namespace App\Modules\Devices;

use App\Models\AppDevice;
use App\Models\AppSession;
use App\Models\Company;
use App\Models\User;
use App\Modules\Billing\Access;
use App\Modules\Companies\Tenant;
use App\Modules\Site\Entitlements;
use App\Modules\Site\MainSite;
use App\Modules\System\AuditLogger;
use App\Support\ApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sign-in for the phone and desktop apps: authorization code with PKCE in the system browser, then short access
 * tokens and refresh tokens that work once. An app never sees a password.
 */
final class AppSessions
{
    private const CODE_SECONDS = 120;

    public function __construct(private Tenant $tenant, private Access $access, private Entitlements $entitlements, private MainSite $site, private AuditLogger $audit) {}

    /** The person agreed in the browser. Returns the address that hands the one-time code to the app. */
    public function authorize(User $user, Company $company, string $client, string $redirect, string $challenge, string $state): string
    {
        $this->access->assertRunning($company, $this->clientPlatform($company, $client));
        $code = Str::random(64);
        DB::table('app_auth_codes')->insert([
            'id' => (string) Str::uuid7(), 'code_hash' => hash('sha256', $code), 'company_id' => $company->id, 'user_id' => $user->id, 'client_id' => $client,
            'redirect_uri' => $redirect, 'challenge' => $challenge, 'expires_at' => now()->addSeconds(self::CODE_SECONDS), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $redirect.'?'.http_build_query(['code' => $code, 'state' => $state]);
    }

    public static function redirectAllowed(string $client, string $redirect): bool
    {
        $pattern = config('sitelog.app.clients')[$client]['redirect'] ?? null;

        return $pattern !== null && preg_match($pattern, $redirect) === 1;
    }

    /**
     * Swaps the code for tokens. The device gets its slot in the License Panel first.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function exchange(Request $request, array $data): array
    {
        $key = DeviceKey::from($data['device']['public_key']);
        $key->assertSigned($request, '/auth/token');
        $row = DB::table('app_auth_codes')->where('code_hash', hash('sha256', $data['code']))->first();
        // One UPDATE, so the same code sent twice at once works for one of them only.
        $fresh = $row !== null && DB::table('app_auth_codes')->where('id', $row->id)->whereNull('used_at')->where('expires_at', '>', now())->update(['used_at' => now()]) === 1;
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $data['code_verifier'], true)), '+/', '-_'), '=');
        if (! $fresh || $row->client_id !== $data['client_id'] || $row->redirect_uri !== $data['redirect_uri'] || ! hash_equals($row->challenge, $challenge)) {
            throw new ApiException('INVALID_GRANT');
        }
        $platform = $data['device']['platform'];
        if (! in_array($platform, config('sitelog.app.clients')[$row->client_id]['platforms'], true)) {
            throw new ApiException('PLATFORM_NOT_ALLOWED', ['platform' => $platform]);
        }
        $user = User::query()->findOrFail($row->user_id);
        $company = $user->companies()->with('owner')->find($row->company_id) ?? throw new ApiException('INVALID_GRANT');
        // The licence may have changed since the last look, and a slot depends on it.
        $this->entitlements->refresh($company->owner, now: true);
        $this->access->assertRunning($company, $platform);

        return $this->tenant->run($company, function () use ($company, $user, $key, $platform, $data): array {
            $device = AppDevice::query()->where('device_id', $key->id())->first();
            if ($device !== null && $device->user_id !== $user->id) {
                $this->endDevice($device, 'other_user');
            }
            $licence = (string) $this->access->licence($company)['license'];
            $answer = $this->site->registerDevice($company->owner->geckox_id, $licence, [
                'device_id' => $key->id(), 'public_key' => $key->public, 'platform' => $platform, 'name' => $data['device']['name'], 'app_version' => $data['device']['app_version'] ?? null,
            ]);
            $device = AppDevice::query()->updateOrCreate(['device_id' => $key->id()], [
                'user_id' => $user->id, 'public_key' => $key->public, 'platform' => $platform, 'name' => $data['device']['name'], 'app_version' => $data['device']['app_version'] ?? null,
                'panel_device' => $answer['device']['id'] ?? null, 'last_seen_at' => now(), 'signed_out_at' => null,
            ]);
            $access = Str::random(64);
            $session = AppSession::query()->create([
                'user_id' => $user->id, 'app_device_id' => $device->id, 'access_hash' => hash('sha256', $access), 'access_expires_at' => now()->addMinutes(config('sitelog.app.access_minutes')),
            ]);
            $this->audit->record('app.signed_in', ['platform' => $platform], $user->id);

            return $this->tokens($session, $access);
        });
    }

    /**
     * A phone on a weak network may lose the answer. It then sends the same token with the same attempt again, and the
     * tokens of the lost answer stop working. A used token with any other attempt was copied.
     *
     * @return array<string, mixed>
     */
    public function refresh(Request $request, string $token, ?string $attempt = null): array
    {
        $attempt = $attempt === null ? null : hash('sha256', $attempt);
        $row = DB::table('app_refresh_tokens')->where('token_hash', hash('sha256', $token))->first();
        $session = $row === null ? null : AppSession::query()->withoutGlobalScope('company')->with(['user', 'device' => fn ($query) => $query->withoutGlobalScope('company')])->find($row->app_session_id);
        if ($session === null) {
            throw new ApiException('INVALID_GRANT');
        }
        DeviceKey::from($session->device->public_key)->assertSigned($request, '/auth/refresh');
        if ($session->ended_at !== null || now()->parse($row->expires_at)->isPast()) {
            throw new ApiException('SESSION_ENDED');
        }
        if (DB::table('app_refresh_tokens')->where('id', $row->id)->whereNull('used_at')->update(['used_at' => now(), 'attempt_hash' => $attempt]) !== 1 && ! $this->answerWasLost($row->id, $attempt)) {
            // Someone else has a copy of this token, so nobody may go on with this session.
            $this->end($session, 'token_reused');
            throw new ApiException('TOKEN_REUSED');
        }
        if (! $session->user->companies()->whereKey($session->company_id)->exists()) {
            $this->end($session, 'removed');
            throw new ApiException('SESSION_ENDED');
        }
        $access = Str::random(64);
        $session->update(['access_hash' => hash('sha256', $access), 'access_expires_at' => now()->addMinutes(config('sitelog.app.access_minutes'))]);

        return $this->tokens($session, $access);
    }

    private function answerWasLost(string $id, ?string $attempt): bool
    {
        $row = DB::table('app_refresh_tokens')->find($id);
        // Nobody has used the next token, so its answer never arrived.
        if ($attempt === null || $row->attempt_hash === null || ! hash_equals($row->attempt_hash, $attempt)
            || DB::table('app_refresh_tokens')->where('app_session_id', $row->app_session_id)->whereNotNull('used_at')->where('id', '>', $id)->exists()) {
            return false;
        }
        DB::table('app_refresh_tokens')->where('app_session_id', $row->app_session_id)->whereNull('used_at')->delete();

        return true;
    }

    public function find(string $token): AppSession
    {
        $session = AppSession::query()->withoutGlobalScope('company')->with(['user', 'device' => fn ($query) => $query->withoutGlobalScope('company')])->where('access_hash', hash('sha256', $token))->first();
        if ($session === null || $session->access_expires_at->isPast()) {
            throw new ApiException('UNAUTHENTICATED');
        }
        if ($session->ended_at !== null) {
            throw new ApiException('SESSION_ENDED');
        }
        if ($session->device->last_seen_at?->lt(now()->subMinutes(15)) ?? true) {
            $session->device->forceFill(['last_seen_at' => now()])->save();
        }

        return $session;
    }

    /** The app signs out by itself. This gives the slot back and does not count as a release by the owner. */
    public function signOut(AppSession $session): void
    {
        $device = $session->device;
        $this->endDevice($device, 'signed_out');
        $company = Company::query()->with('owner')->findOrFail($session->company_id);
        $licence = $this->access->licence($company)['license'] ?? null;
        if ($device->panel_device !== null && $licence !== null) {
            // The person is signed out here either way. The owner can still free the slot from the devices page.
            rescue(fn () => $this->site->signOutDevice($company->owner->geckox_id, $licence, $device->panel_device), report: false);
        }
    }

    /** The owner takes a slot back from the devices page. */
    public function release(AppDevice $device): void
    {
        $this->tenant->authorize('company.manage');
        $this->giveBack($this->tenant->company()->load('owner'), $device);
        $this->audit->record('device.released', ['device' => $device->id]);
    }

    /** An administrator does it for them. */
    public function releaseBySupport(Company $company, AppDevice $device): void
    {
        $this->giveBack($company, $device);
    }

    private function giveBack(Company $company, AppDevice $device): void
    {
        $licence = $this->access->licence($company)['license'] ?? null;
        if ($device->signed_out_at === null && $device->panel_device !== null && $licence !== null) {
            $this->site->releaseDevice($company->owner->geckox_id, $licence, $device->panel_device);
        }
        $this->endDevice($device, 'released');
    }

    public function endAll(string $companyId, string $userId, string $reason): void
    {
        AppSession::query()->withoutGlobalScope('company')->where(['company_id' => $companyId, 'user_id' => $userId])->whereNull('ended_at')->update(['ended_at' => now(), 'ended_reason' => $reason]);
    }

    private function endDevice(AppDevice $device, string $reason): void
    {
        AppSession::query()->withoutGlobalScope('company')->where('app_device_id', $device->id)->whereNull('ended_at')->update(['ended_at' => now(), 'ended_reason' => $reason]);
        $device->forceFill(['signed_out_at' => now()])->save();
    }

    private function end(AppSession $session, string $reason): void
    {
        $session->update(['ended_at' => now(), 'ended_reason' => $reason]);
        $this->audit->record('app.session_ended', ['reason' => $reason], $session->user_id, $session->company_id);
    }

    /** @return array<string, mixed> */
    private function tokens(AppSession $session, string $access): array
    {
        $refresh = Str::random(64);
        DB::table('app_refresh_tokens')->insert([
            'id' => (string) Str::uuid7(), 'app_session_id' => $session->id, 'token_hash' => hash('sha256', $refresh), 'expires_at' => now()->addDays(config('sitelog.app.refresh_days')), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['token_type' => 'Bearer', 'access_token' => $access, 'expires_in' => config('sitelog.app.access_minutes') * 60, 'refresh_token' => $refresh, 'device_id' => $session->app_device_id];
    }

    /** A client covers two platforms. The exact one is checked when the device is known. */
    private function clientPlatform(Company $company, string $client): string
    {
        $platforms = config('sitelog.app.clients')[$client]['platforms'];

        return array_values(array_intersect($platforms, $this->access->list($company, 'platforms')))[0] ?? $platforms[0];
    }
}
