<?php

namespace App\Http\Middleware;

use App\Models\Announcement;
use App\Models\Notification;
use App\Modules\Ai\Allowance;
use App\Modules\Billing\Quota;
use App\Modules\Companies\Tenant;
use App\Modules\Records\Menu;
use App\Modules\Site\MainSite;
use App\Support\Brand;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = $request->user();
        $tenant = app(Tenant::class);

        return [
            ...parent::share($request),
            'locale' => fn () => app()->getLocale(),
            'digits' => $user->digits ?? $request->session()->get('digits', app()->getLocale()),
            'brand' => Brand::shown(...),
            'site' => MainSite::url(),
            'supportEmail' => config('sitelog.support_email'),
            'flash' => fn () => ['success' => $request->session()->get('success'), 'error' => $request->session()->get('error')],
            'me' => $user === null ? null : ['id' => $user->id, 'name' => $user->name, 'consented' => app(Allowance::class)->agreed($user)],
            // Evaluated when the page renders, after the company is known.
            'company' => fn () => $user === null || ($company = $tenant->get()) === null ? null : [
                'id' => $company->id, 'name' => $company->name, 'role' => $tenant->role(), 'rights' => $tenant->rights(), 'access' => app(Quota::class)->summary($company), 'areas' => app(Menu::class)->subjects(),
                'deleting' => $company->delete_requested_at !== null, 'all' => $user->companies()->get(['companies.id', 'name'])->map->only(['id', 'name']),
            ],
            'unread' => fn () => $user === null || $tenant->id() === null ? 0 : Notification::query()->where('user_id', $user->id)->whereNull('read_at')->count(),
            'announcement' => fn () => $user === null ? null : Announcement::query()->where('starts_at', '<=', now())
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))->latest('starts_at')->first(['id', 'text_bn', 'text_en']),
        ];
    }
}
