<?php

namespace App\Modules\Billing;

use App\Models\Company;
use App\Support\ApiException;
use Carbon\CarbonImmutable;

/**
 * What a company may do now. Every number comes from the licence of its owner, as the main site last gave it.
 * A missing entitlement means "not allowed"; null means "no limit".
 */
final class Access
{
    public const STATES = ['trial', 'active', 'grace', 'read_only', 'suspended'];

    public const PLATFORMS = ['web', 'android', 'ios', 'windows', 'macos'];

    public function state(Company $company): string
    {
        $access = $this->licence($company);
        if ($company->suspended_at !== null || ($access['status'] ?? null) === 'suspended') {
            return 'suspended';
        }
        if ($access === null || $company->delete_requested_at !== null) {
            return 'read_only';
        }

        return match (true) {
            $access['status'] === 'active' && $this->future($access['ends_at'] ?? null) => ($access['trial'] ?? false) ? 'trial' : 'active',
            $access['status'] === 'grace' && $this->future($access['grace_until'] ?? null) => 'grace',
            default => 'read_only',
        };
    }

    public function running(Company $company): bool
    {
        return in_array($this->state($company), ['trial', 'active', 'grace'], true);
    }

    /** Stops new work when the plan has ended. Reading, downloading and exporting never come here. */
    public function assertRunning(Company $company, string $platform = 'web'): void
    {
        $state = $this->state($company);
        if ($state === 'suspended') {
            throw new ApiException('SUSPENDED');
        }
        if ($state === 'read_only') {
            throw new ApiException('READ_ONLY');
        }
        $this->assertPlatform($company, $platform);
    }

    public function assertPlatform(Company $company, string $platform): void
    {
        if (! in_array($platform, $this->list($company, 'platforms'), true)) {
            throw new ApiException('PLATFORM_NOT_ALLOWED', ['platform' => $platform]);
        }
    }

    public function limit(Company $company, string $key): ?int
    {
        $all = $this->entitlements($company);

        return match (true) {
            ! array_key_exists($key, $all) => 0,
            $all[$key] === null => null,
            default => max(0, (int) $all[$key]),
        };
    }

    public function flag(Company $company, string $key): bool
    {
        return ($this->entitlements($company)[$key] ?? false) === true;
    }

    /** @return list<string> */
    public function list(Company $company, string $key): array
    {
        $all = $this->entitlements($company);
        if (array_key_exists($key, $all) && $all[$key] === null) {
            return self::PLATFORMS;
        }

        return array_values(array_filter((array) ($all[$key] ?? []), 'is_string'));
    }

    /** @return array<string, mixed>|null */
    public function licence(Company $company): ?array
    {
        return $company->loadMissing('owner')->owner->access;
    }

    /** @return array<string, mixed> */
    private function entitlements(Company $company): array
    {
        return (array) ($this->licence($company)['entitlements'] ?? []);
    }

    private function future(?int $timestamp): bool
    {
        return $timestamp !== null && CarbonImmutable::createFromTimestamp($timestamp)->isFuture();
    }
}
