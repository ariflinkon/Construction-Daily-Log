<?php

namespace App\Modules\Admin;

use App\Models\AppDevice;
use App\Models\Company;
use App\Models\DailyLog;
use App\Models\UsageCounter;
use App\Modules\Billing\Access;
use App\Modules\Billing\Quota;
use App\Modules\Companies\Tenant;
use App\Modules\Devices\AppSessions;
use App\Modules\Site\Entitlements;
use App\Support\ApiException;
use App\Support\Resources;

/** Customers as the administrator sees them at geckox.net/panel. What they wrote and photographed stays closed. */
final class Customers
{
    public function __construct(private Tenant $tenant, private Access $access, private Quota $quota, private Entitlements $entitlements) {}

    /**
     * @param  array{search?: string|null, state?: string|null, page: int, per_page: int}  $filter
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function list(array $filter): array
    {
        $search = trim((string) ($filter['search'] ?? ''));
        $found = Company::query()->with('owner')
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', "%$search%")->orWhereHas('owner', fn ($query) => $query->where('email', 'like', "%$search%")->orWhere('name', 'like', "%$search%"))))
            ->orderByDesc('last_active_at')->orderBy('id')->get();
        // The state depends on the time and on the last answer about the licence, so it is worked out here.
        if (filled($filter['state'] ?? null)) {
            $found = $found->filter(fn (Company $company): bool => $this->access->state($company) === $filter['state'])->values();
        }

        return ['items' => $found->forPage($filter['page'], $filter['per_page'])->map($this->line(...))->values()->all(), 'total' => $found->count()];
    }

    /** @return array<string, mixed> */
    public function line(Company $company): array
    {
        $summary = $this->quota->summary($company);

        return [
            'id' => $company->id, 'name' => $company->name, 'owner' => $company->owner->only(['geckox_id', 'name', 'email']), 'license' => $this->access->licence($company)['license'] ?? null,
            'state' => $summary['state'], 'plan_name' => $summary['plan_name'], 'trial' => $summary['trial'], 'ends_at' => $summary['ends_at'], 'usage' => $summary['usage'],
            'checked_at' => Resources::time($company->owner->access_checked_at), 'last_active_at' => Resources::time($company->last_active_at), 'created_at' => Resources::time($company->created_at),
            'suspended_reason' => $company->suspended_reason, 'support_until' => $company->support_until?->isFuture() ? Resources::time($company->support_until) : null, 'delete_requested_at' => Resources::time($company->delete_requested_at),
        ];
    }

    /** @return array<string, mixed> */
    public function one(Company $company): array
    {
        return $this->line($company) + ['devices' => $this->tenant->run($company, fn (): array => AppDevice::query()->with('user:id,name')->whereNull('signed_out_at')->orderByDesc('last_seen_at')->get()->map(Resources::device(...))->all())];
    }

    public function suspend(Company $company, bool $suspend, string $reason): void
    {
        $company->update(['suspended_at' => $suspend ? now() : null, 'suspended_reason' => $suspend ? mb_substr($reason, 0, 250) : null]);
    }

    public function recheck(Company $company): bool
    {
        return $this->entitlements->refresh($company->owner, now: true);
    }

    /** More units until the period ends. The plan itself is changed in the License Panel. */
    public function extra(Company $company, string $feature, int $amount): void
    {
        $period = $this->quota->period($company, $feature);
        $counter = UsageCounter::query()->withoutGlobalScope('company')->firstOrCreate(['company_id' => $company->id, 'feature' => $feature, 'period' => $period]);
        $counter->increment('extra', $amount);
    }

    public function releaseDevice(Company $company, string $device): void
    {
        $this->tenant->run($company, function () use ($company, $device): void {
            $device = AppDevice::query()->with('user')->find($device) ?? throw new ApiException('NOT_FOUND');
            app(AppSessions::class)->releaseBySupport($company, $device);
        });
    }

    /** Only while the customer lets support look. @return list<array<string, mixed>> */
    public function logs(Company $company): array
    {
        if (! $company->support_until?->isFuture()) {
            throw new ApiException('FORBIDDEN');
        }

        return $this->tenant->run($company, fn (): array => DailyLog::query()->with(Resources::LOG)->latest('updated_at')->limit(20)->get()->map(Resources::log(...))->all());
    }
}
