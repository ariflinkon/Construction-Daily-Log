<?php

namespace App\Modules\Site;

use App\Models\AccessSnapshot;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Keeps the last answer of the main site about what an owner bought. It never decides anything itself. */
final class Entitlements
{
    /** Minutes an answer is trusted. Someone without a running plan may be back from paying, so that is asked sooner. */
    private const RUNNING = 15;

    private const NOT_RUNNING = 1;

    public function __construct(private MainSite $site) {}

    /** Asks again when the last answer is old. The last answer stays when the main site is silent. */
    public function refresh(User $owner, bool $now = false): bool
    {
        $minutes = ($owner->access['active'] ?? false) ? self::RUNNING : self::NOT_RUNNING;
        if (! $this->site->ready() || (! $now && $owner->access_checked_at?->gt(now()->subMinutes($minutes)))) {
            return false;
        }
        // One question at a time, and a pause after a silent one, so pages stay quick.
        if (! $now && ! Cache::add("access-question:{$owner->id}", true, 60)) {
            return false;
        }
        try {
            $answer = $this->site->access($owner->geckox_id);
        } catch (Throwable $error) {
            logger()->warning('Access was not refreshed: '.$error::class);

            return false;
        }
        $owner->admin = (bool) ($answer['admin'] ?? false);
        $this->store($owner, $answer['access'] ?? null);

        return true;
    }

    /** @param array<string, mixed>|null $access */
    public function store(User $user, ?array $access): void
    {
        if ($user->access != $access || $user->access_checked_at === null) {
            AccessSnapshot::query()->create(['user_id' => $user->id, 'access' => $access]);
        }
        $user->forceFill(['access' => $access, 'access_checked_at' => now()])->save();
    }

    /** For owners who have not opened the app, so an ended plan is noticed before their team works. */
    public function refreshAll(int $seconds = 40): void
    {
        $until = now()->addSeconds($seconds);
        User::query()->whereIn('id', Company::query()->select('owner_id'))->where(fn ($query) => $query->whereNull('access_checked_at')->orWhere('access_checked_at', '<', now()->subHours(6)))
            ->orderBy('access_checked_at')->limit(300)->get()->takeUntil(fn (): bool => now()->gt($until))->each(fn (User $user) => $this->refresh($user, now: true));
    }
}
