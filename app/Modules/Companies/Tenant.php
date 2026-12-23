<?php

namespace App\Modules\Companies;

use App\Models\Company;
use App\Models\User;
use App\Support\ApiException;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;

/** The company this request or job works for, and what the person may do in it (Appendix B of the master prompt, and docs/WORKS.md). */
final class Tenant
{
    /** What each role may do. "assigned" means only in projects the person was given. */
    private const RIGHTS = [
        'company.manage' => ['owner' => true],
        'projects.write' => ['owner' => true, 'manager' => true],
        'logs.write' => ['owner' => true, 'manager' => true, 'engineer' => true],
        'logs.approve' => ['owner' => true, 'manager' => true, 'engineer' => 'allowed'],
        'summaries.create' => ['owner' => true, 'manager' => true],
        'read' => ['owner' => true, 'manager' => true, 'engineer' => true, 'viewer' => true, 'accountant' => true, 'storekeeper' => true],
        // "money" and "allowed" are given to one person at a time by the owner.
        'money.see' => ['owner' => true, 'accountant' => true, 'manager' => 'money', 'engineer' => 'money'],
        'money.approve' => ['owner' => true, 'accountant' => 'allowed', 'manager' => 'money'],
        'records.approve' => ['owner' => true, 'manager' => true, 'engineer' => 'allowed'],
        'plan.write' => ['owner' => true, 'manager' => true],
        'site.write' => ['owner' => true, 'manager' => true, 'engineer' => true],
        'people.write' => ['owner' => true, 'manager' => true, 'engineer' => true, 'accountant' => true],
        'store.write' => ['owner' => true, 'manager' => true, 'engineer' => true, 'storekeeper' => true],
        'store.see' => ['owner' => true, 'manager' => true, 'engineer' => true, 'storekeeper' => true, 'accountant' => true],
        'party.write' => ['owner' => true, 'manager' => true, 'engineer' => true, 'storekeeper' => true, 'accountant' => true],
    ];

    private ?Company $company = null;

    private ?User $user = null;

    private ?string $role = null;

    private bool $mayApprove = false;

    private bool $seesMoney = false;

    public function set(?Company $company, ?User $user = null): void
    {
        $this->company = $company;
        $this->user = $user;
        $member = $company === null || $user === null ? null : DB::table('company_user')->where(['company_id' => $company->id, 'user_id' => $user->id])->first();
        $this->role = $member->role ?? null;
        $this->mayApprove = (bool) ($member->can_approve ?? false);
        $this->seesMoney = (bool) ($member->can_money ?? false);
    }

    public function get(): ?Company
    {
        return $this->company;
    }

    public function company(): Company
    {
        return $this->company ?? throw new LogicException('No current company is set.');
    }

    public function id(): ?string
    {
        return $this->company?->id;
    }

    public function idOrFail(): string
    {
        return $this->company()->id;
    }

    public function user(): ?User
    {
        return $this->user;
    }

    public function role(): ?string
    {
        return $this->role;
    }

    /** Background work has no person, and sees the whole company it was started for. */
    public function seesEverything(): bool
    {
        return $this->company !== null && ($this->user === null || in_array($this->role, ['owner', 'manager', 'accountant'], true));
    }

    /** A query for the projects an engineer or a viewer was given. */
    public function assignedProjects(): Builder
    {
        return DB::table('project_user')->where(['user_id' => $this->user->id ?? '', 'company_id' => $this->id() ?? ''])->select('project_id');
    }

    public function can(string $right): bool
    {
        // Background work has no person and may do what the company may.
        return $this->company !== null && $this->user === null ? isset(self::RIGHTS[$right]) : self::allows($right, $this->role, $this->mayApprove, $this->seesMoney);
    }

    /** The same question about somebody else. */
    public static function allows(string $right, ?string $role, bool $mayApprove, bool $seesMoney): bool
    {
        $answer = self::RIGHTS[$right][$role] ?? false;

        return match ($answer) {
            'allowed' => $mayApprove, 'money' => $seesMoney, default => $answer
        };
    }

    public function authorize(string $right): void
    {
        if (! $this->can($right)) {
            throw new ApiException('FORBIDDEN');
        }
    }

    /** @return array<string, bool> */
    public function rights(): array
    {
        return array_map(fn (string $right): bool => $this->can($right), array_combine($keys = array_keys(self::RIGHTS), $keys));
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function run(Company $company, Closure $work): mixed
    {
        $before = [$this->company, $this->user, $this->role, $this->mayApprove, $this->seesMoney];
        [$this->company, $this->user, $this->role, $this->mayApprove, $this->seesMoney] = [$company, null, null, false, false];
        try {
            return $work();
        } finally {
            [$this->company, $this->user, $this->role, $this->mayApprove, $this->seesMoney] = $before;
        }
    }
}
