<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Modules\Ai\Allowance;
use App\Modules\Billing\Quota;
use App\Modules\Companies\Removal;
use App\Modules\Companies\Tenant;
use App\Modules\System\AuditLogger;
use App\Support\Api;
use App\Support\Resources;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function __construct(private Tenant $tenant) {}

    public function show(Request $request, Quota $quota): JsonResponse
    {
        $user = $request->user();
        $company = $this->tenant->company();

        return Api::ok([
            'user' => Resources::user($user),
            'company' => ['id' => $company->id, 'name' => $company->name, 'role' => $this->tenant->role(), 'rights' => $this->tenant->rights()],
            'companies' => $user->companies()->get()->map(fn ($company): array => ['id' => $company->id, 'name' => $company->name, 'role' => $company->pivot->role])->all(),
            'access' => $quota->summary($company),
            'unread_notifications_count' => Notification::query()->where('user_id', $user->id)->whereNull('read_at')->count(),
        ]);
    }

    public function update(Request $request, AuditLogger $audit, Allowance $allowance): JsonResponse
    {
        $data = $request->validate(['locale' => 'in:bn,en', 'digits' => 'in:bn,en', 'ai_consent' => 'boolean', 'ai_consent_free' => 'boolean']);
        if (isset($data['ai_consent'])) {
            // Permission is given for the service the person read about, and taken back for all of them. A phone may send it days later.
            $now = $allowance->consent($data['ai_consent_free'] ?? null);
            $data += $data['ai_consent'] ? [$now => $request->user()->$now ?? now()] : ['ai_consent_at' => null, 'ai_consent_free_at' => null];
            $audit->record('ai.consent', ['given' => $data['ai_consent'], 'free' => $now === 'ai_consent_free_at']);
        }
        unset($data['ai_consent'], $data['ai_consent_free']);
        $request->user()->update($data);

        return Api::ok(Resources::user($request->user()));
    }

    public function requestDeletion(Request $request, Removal $removal): JsonResponse
    {
        $removal->request($request->user(), true);

        return Api::ok(Resources::user($request->user()));
    }

    public function cancelDeletion(Request $request, Removal $removal): JsonResponse
    {
        $removal->request($request->user(), false);

        return Api::ok(Resources::user($request->user()));
    }

    public function notifications(Request $request): JsonResponse
    {
        return Api::page(Notification::query()->where('user_id', $request->user()->id)->orderByDesc('id')->cursorPaginate(30), Resources::notification(...));
    }

    public function read(Notification $notification): JsonResponse
    {
        $notification->update(['read_at' => $notification->read_at ?? now()]);

        return Api::ok(Resources::notification($notification));
    }

    public function readAll(Request $request): JsonResponse
    {
        Notification::query()->where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return Api::ok();
    }
}
