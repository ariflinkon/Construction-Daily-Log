<?php

namespace App\Modules\Site;

use App\Support\ApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * geckox.net, where the account, the packages and the payments are. Calls between the two servers are signed.
 * The contract is docs/online-tools.md in the GeckoX-Business-Hub repository.
 */
final class MainSite
{
    private const WINDOW = 60;

    public static function url(string $path = ''): string
    {
        return rtrim((string) config('sitelog.site.url'), '/').'/'.ltrim($path, '/');
    }

    /** A page or call of the main site that belongs to this tool. */
    public static function tool(string $path): string
    {
        return 'tools/'.config('sitelog.site.tool').'/'.$path;
    }

    public function ready(): bool
    {
        return filled(config('sitelog.site.secret'));
    }

    /** Where a visitor signs in. They come back to /sso with a one-time code and this state. */
    public function signInUrl(string $state): string
    {
        return self::url(self::tool('open')).'?'.http_build_query(['state' => $state]);
    }

    /** Ends the main site's session too, so one sign-out is enough on a shared computer. */
    public function signOutUrl(int $userId): string
    {
        $time = (string) time();

        return self::url(self::tool('close')).'?'.http_build_query(['time' => $time, 'signature' => $this->sign('tool-to-site', "close/$userId", $time, '')]);
    }

    /**
     * Swaps the one-time code for the account and what it may use.
     *
     * @return array{user: array<string, mixed>, access: array<string, mixed>|null}|null null when the code is not valid
     */
    public function account(string $code): ?array
    {
        return $this->call('session', ['code' => $code]);
    }

    /** @return array{exists: bool, admin: bool, access: array<string, mixed>|null} */
    public function access(int $userId): array
    {
        return $this->call('access', ['user' => $userId]) ?? throw new RuntimeException('The main site refused the access question.');
    }

    /** A signed call from the main site to this app. The path leaves out the folder the app lives in. */
    public function sent(Request $request): bool
    {
        $time = (string) $request->header('X-GX-Timestamp');
        $path = '/'.ltrim(Str::after('/'.$request->path(), rtrim('/'.config('sitelog.base_path'), '/')), '/');

        return $this->ready() && ctype_digit($time) && abs(time() - (int) $time) <= self::WINDOW
            && hash_equals($this->sign('site-to-tool', $path, $time, $request->getContent()), strtolower((string) $request->header('X-GX-Signature')));
    }

    public function sign(string $direction, string $path, string $time, string $body): string
    {
        return hash_hmac('sha256', implode("\n", [$direction, $path, $time, hash('sha256', $body)]), (string) config('sitelog.site.secret'));
    }

    /**
     * Gives an app installation a slot of the owner's licence. The License Panel decides.
     *
     * @param  array{device_id: string, public_key: string, platform: string, name: string, app_version: string|null}  $device
     * @return array<string, mixed>
     */
    public function registerDevice(int $userId, string $license, array $device): array
    {
        return $this->deviceCall('devices', ['user' => $userId, 'license' => $license] + $device);
    }

    /** @return array<string, mixed> */
    public function signOutDevice(int $userId, string $license, int $device): array
    {
        return $this->deviceCall('devices/sign-out', ['user' => $userId, 'license' => $license, 'device' => $device]);
    }

    /** @return array<string, mixed> */
    public function releaseDevice(int $userId, string $license, int $device): array
    {
        return $this->deviceCall('devices/release', ['user' => $userId, 'license' => $license, 'device' => $device]);
    }

    /** @return array<string, array<string, mixed>> platform => newest published release */
    public function releases(): array
    {
        return $this->call('releases', [])['releases'] ?? [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function deviceCall(string $name, array $data): array
    {
        try {
            $response = $this->send($name, $data);
        } catch (ConnectionException) {
            throw new ApiException('MAIN_SITE_SILENT');
        }
        $answer = $response->json();
        if ($response->successful() && ($answer['ok'] ?? false) === true) {
            return $answer;
        }
        $error = is_array($answer['error'] ?? null) ? $answer['error'] : [];
        logger()->warning('A device call was refused.', ['call' => $name, 'status' => $response->status(), 'code' => $error['code'] ?? null]);
        throw match ($error['code'] ?? null) {
            'PLATFORM_NOT_ALLOWED' => new ApiException('PLATFORM_NOT_ALLOWED'),
            'DEVICE_LIMIT_REACHED' => new ApiException('DEVICE_LIMIT_REACHED', ['used' => (int) ($error['active_devices'] ?? 0), 'limit' => (int) ($error['max_devices'] ?? 0)]),
            'LICENSE_SUSPENDED' => new ApiException('SUSPENDED'),
            'LICENSE_REVOKED', 'LICENSE_EXPIRED' => new ApiException('READ_ONLY'),
            'LIMIT_REACHED' => new ApiException('DEVICE_RELEASE_LIMIT', ['limit' => (int) ($error['limit'] ?? 0)]),
            'CONFLICT' => new ApiException('DEVICE_IN_USE'),
            'NOT_FOUND' => new ApiException('NOT_FOUND'),
            default => new ApiException('MAIN_SITE_SILENT'),
        };
    }

    /** @param array<string, mixed> $data */
    private function send(string $name, array $data): Response
    {
        $path = '/api/'.self::tool($name);
        $body = json_encode((object) $data, JSON_THROW_ON_ERROR);
        $time = (string) time();

        return Http::timeout(8)->connectTimeout(3)->acceptJson()
            ->withHeaders(['X-GX-Timestamp' => $time, 'X-GX-Signature' => $this->sign('tool-to-site', $path, $time, $body)])
            ->withBody($body, 'application/json')->post(self::url($path));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    private function call(string $name, array $data): ?array
    {
        $response = $this->send($name, $data);
        if ($response->status() === 422) {
            return null;
        }
        $answer = $response->throw()->json();
        if (! is_array($answer) || ($answer['ok'] ?? false) !== true) {
            throw new RuntimeException('The main site gave an unreadable answer.');
        }
        Cache::put('main-site:last-answer', now()->toIso8601String(), now()->addMonth());

        return $answer;
    }
}
