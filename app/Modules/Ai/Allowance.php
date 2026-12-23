<?php

namespace App\Modules\Ai;

use App\Models\Company;
use App\Models\User;
use App\Modules\Billing\Access;
use App\Modules\System\Settings;

/**
 * How much of the AI a company may use now. Voice and photos are for the packages the administrator chose. Everyone else
 * may have a draft made from the typed note, if that is switched on.
 */
final class Allowance
{
    public const FULL = 'full';

    public const TEXT = 'text';

    public const NONE = 'none';

    /** Packages the administrator can choose from. "trial" is the free trial, whatever package it shows. */
    public const PLANS = ['trial', 'starter', 'pro', 'business'];

    public function __construct(private Settings $settings, private Engine $engine, private Access $access) {}

    public function level(Company $company): string
    {
        $licence = $this->access->licence($company);
        $plan = ($licence['trial'] ?? false) ? 'trial' : $licence['plan'] ?? null;

        return match (true) {
            in_array($plan, $this->settings->get('ai_plans'), true) && $this->engine->obstacle() === null => self::FULL,
            $this->settings->get('ai_text') && $this->engine->textObstacle() === null => self::TEXT,
            default => self::NONE,
        };
    }

    /** What works now for the administrator: "on", "text", or the reason why nothing does. */
    public function state(): string
    {
        $why = $this->settings->get('ai_plans') === [] ? 'off' : $this->engine->obstacle();

        return match (true) {
            $why === null => 'on',
            $this->settings->get('ai_text') && $this->engine->textObstacle() === null => 'text',
            $why === 'off' && $this->settings->get('ai_text') => $this->engine->textObstacle(),
            default => $why,
        };
    }

    /** Whether this person agreed to what happens to the words now. Agreeing to the paid service says nothing about the free one. */
    public function agreed(User $user): bool
    {
        return $user->{$this->consent()} !== null;
    }

    public function free(): bool
    {
        return $this->engine->free();
    }

    /** The column that holds the permission for the free or the paid service. Without saying which: for the one in use. */
    public function consent(?bool $free = null): string
    {
        return $free ?? $this->engine->free() ? 'ai_consent_free_at' : 'ai_consent_at';
    }
}
