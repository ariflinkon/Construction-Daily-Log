<?php

namespace App\Modules\Billing;

use App\Models\Company;
use App\Modules\Records\Kinds;
use App\Support\ApiException;

/** Which package has which part of the app. Every package also has what the smaller ones have. */
final class Plans
{
    public const RANK = ['starter' => 1, 'pro' => 2, 'business' => 3];

    /** Parts that are not a kind of record. A kind says its package itself. */
    public const PARTS = [
        'dashboard' => 'starter', 'wages' => 'starter', 'cashbook' => 'starter', 'alerts' => 'starter', 'weather' => 'starter',
        'schedule' => 'pro', 'ledger' => 'pro', 'excel' => 'pro', 'stock' => 'pro', 'templates' => 'pro', 'calculator' => 'pro', 'roles' => 'pro', 'timeline' => 'pro', 'marks' => 'pro', 'papers_ai' => 'pro', 'checks' => 'pro', 'handover' => 'pro', 'pins' => 'pro',
        'compare' => 'business', 'boq' => 'business', 'bills' => 'business', 'profit' => 'business', 'forecast' => 'business', 'buying' => 'business', 'people' => 'business', 'subcontract' => 'business', 'portal' => 'business', 'mail' => 'business', 'monthly' => 'business', 'custom' => 'business',
        'final_account' => 'business', 'limits' => 'business', 'history' => 'business', 'api' => 'business', 'risk' => 'business', 'tender' => 'business', 'auto_progress' => 'business', 'budget' => 'business',
    ];

    public function __construct(private Access $access) {}

    public function has(Company $company, string $part): bool
    {
        return $this->rank($company) >= self::RANK[$this->needed($part)];
    }

    /** The smallest package that has it. */
    public function needed(string $part): string
    {
        return self::PARTS[$part] ?? Kinds::get($part)['plan'];
    }

    public function require(Company $company, string $part): void
    {
        if (! $this->has($company, $part)) {
            throw new ApiException('FEATURE_NOT_IN_PLAN', ['part' => $part, 'plan' => $this->needed($part)]);
        }
    }

    public function rank(Company $company): int
    {
        // A package with another name than these three has what the smallest one has.
        $plan = $this->access->licence($company)['plan'] ?? null;

        return $plan === null ? 0 : self::RANK[$plan] ?? 1;
    }

    /** @return array<string, bool> every part and kind, for the screens */
    public function all(Company $company): array
    {
        $rank = $this->rank($company);
        $needs = [...array_map(fn (array $kind): string => $kind['plan'], Kinds::all()), ...self::PARTS];

        return array_map(fn (string $plan): bool => $rank >= self::RANK[$plan], $needs);
    }
}
