<?php

namespace App\Modules\Companies;

use App\Models\Company;
use App\Models\Invitation;
use App\Models\User;
use App\Modules\Billing\Access;
use App\Modules\Billing\Plans;
use App\Modules\Devices\AppSessions;
use App\Modules\Devices\ChangeFeed;
use App\Modules\System\AuditLogger;
use App\Support\ApiException;
use App\Support\Brand;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

final class Team
{
    public function __construct(private Tenant $tenant, private Access $access, private AuditLogger $audit, private ChangeFeed $feed, private Plans $plans) {}

    /** @return array{Invitation, string} the invitation and its link, which is shown only once */
    public function invite(string $email, string $role): array
    {
        $this->tenant->authorize('company.manage');
        $company = $this->tenant->company();
        $this->assertRole($role);
        $email = Str::lower($email);
        $token = Str::random(48);
        $invitation = DB::transaction(function () use ($company, $email, $role, $token): Invitation {
            Company::query()->whereKey($company->id)->lockForUpdate()->first();
            if ($company->users()->where('email', $email)->exists()) {
                throw new ApiException('CONFLICT', ['reason' => 'member']);
            }
            $this->assertRoom($company, Invitation::query()->where('expires_at', '>', now())->where('email', '!=', $email)->count());

            return Invitation::query()->updateOrCreate(['email' => $email], ['role' => $role, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(7)]);
        });
        $link = route('invitations.show', $token);
        rescue(fn () => Mail::raw(__('app.invite_body', ['company' => $company->name, 'link' => $link]), fn (Message $message) => $message->to($email)->subject(__('app.invite_subject', ['company' => $company->name, 'name' => Brand::name()]))));
        $this->audit->record('team.invited', ['role' => $role]);

        return [$invitation, $link];
    }

    public function find(string $token): Invitation
    {
        return Invitation::query()->withoutGlobalScope('company')->with('company')->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->first() ?? throw new ApiException('NOT_FOUND');
    }

    public function accept(string $token, User $user): void
    {
        $invitation = $this->find($token);
        // The link alone is not enough: it was meant for one address, and geckox.net has checked that address.
        if (Str::lower($user->email) !== $invitation->email || ! $user->email_verified) {
            throw new ApiException('FORBIDDEN');
        }
        DB::transaction(function () use ($invitation, $user): void {
            $company = Company::query()->lockForUpdate()->findOrFail($invitation->company_id);
            $company->load('owner');
            if (! $company->users()->whereKey($user->id)->exists()) {
                $this->assertRoom($company, 0);
                $company->users()->attach($user, ['role' => $invitation->role]);
            }
            $user->update(['current_company_id' => $company->id]);
            Invitation::query()->withoutGlobalScope('company')->whereKey($invitation->id)->delete();
        });
        $this->audit->record('team.joined', [], $user->id, $invitation->company_id);
    }

    public function cancel(string $id): void
    {
        $this->tenant->authorize('company.manage');
        Invitation::query()->findOrFail($id)->delete();
    }

    public function change(string $userId, string $role, bool $canApprove, bool $canMoney = false): User
    {
        $member = $this->other($userId);
        $this->assertRole($role);
        $this->tenant->company()->users()->updateExistingPivot($member->id, ['role' => $role, 'can_approve' => in_array($role, ['engineer', 'accountant'], true) && $canApprove, 'can_money' => in_array($role, ['manager', 'engineer'], true) && $canMoney]);
        // What this person may see has changed, so an app copy starts again.
        $this->feed->reset($this->tenant->idOrFail(), $member->id);
        $this->audit->record('team.changed', ['user' => $member->id, 'role' => $role, 'can_approve' => $canApprove, 'can_money' => $canMoney]);

        return $this->tenant->company()->users()->findOrFail($member->id);
    }

    public function remove(string $userId): void
    {
        $member = $this->other($userId);
        DB::transaction(function () use ($member): void {
            $company = $this->tenant->idOrFail();
            $this->tenant->company()->users()->detach($member->id);
            DB::table('project_user')->where(['company_id' => $company, 'user_id' => $member->id])->delete();
            app(AppSessions::class)->endAll($company, $member->id, 'removed');
        });
        $this->audit->record('team.removed', ['user' => $member->id]);
    }

    private function other(string $userId): User
    {
        $this->tenant->authorize('company.manage');
        $member = $this->tenant->company()->users()->findOrFail($userId);
        if ($member->pivot->role === 'owner') {
            throw new ApiException('FORBIDDEN');
        }

        return $member;
    }

    /** The two office roles are part of the larger packages. */
    private function assertRole(string $role): void
    {
        if (in_array($role, ['accountant', 'storekeeper'], true)) {
            $this->plans->require($this->tenant->company(), 'roles');
        }
    }

    private function assertRoom(Company $company, int $waiting): void
    {
        $limit = $this->access->limit($company, 'max_users');
        $used = DB::table('company_user')->where('company_id', $company->id)->count();
        if ($limit !== null && $used + $waiting >= $limit) {
            throw new ApiException('USER_LIMIT_REACHED', ['used' => $used, 'limit' => $limit]);
        }
    }
}
