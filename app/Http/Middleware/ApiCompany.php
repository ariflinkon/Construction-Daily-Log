<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Modules\Billing\Access;
use App\Modules\Billing\Plans;
use App\Modules\Companies\Tenant;
use App\Modules\Site\Entitlements;
use App\Support\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the company of the request, and stops new work when the plan has ended.
 * Routes with "company:always" work without a running plan: reading, exporting, signing out, removing people.
 */
class ApiCompany
{
    public function __construct(private Tenant $tenant, private Access $access, private Entitlements $entitlements, private Plans $plans) {}

    public function handle(Request $request, Closure $next, string $mode = ''): Response
    {
        $user = $request->user() ?? throw new ApiException('UNAUTHENTICATED');
        app()->setLocale($user->locale);
        $session = $request->attributes->get('app_session');
        $key = $request->attributes->get('api_key');
        // An app installation and a key belong to one company. The web app follows the company chosen on the page.
        $company = $key !== null ? $user->companies()->find($key->company_id) : ($session === null
            ? $user->companies()->find($user->current_company_id) ?? $user->companies()->first()
            : $user->companies()->find($session->company_id));
        if (! $company instanceof Company) {
            throw new ApiException($key !== null ? 'UNAUTHENTICATED' : ($session === null ? 'NO_COMPANY' : 'SESSION_ENDED'));
        }
        $company->load('owner');
        $this->entitlements->refresh($company->owner);
        $this->tenant->set($company, $user);
        if ($key !== null) {
            $this->plans->require($company, 'api');
        }
        $platform = $session->device->platform ?? 'web';
        if (! $request->isMethodSafe() && $mode !== 'always') {
            $this->access->assertRunning($company, $platform);
        }
        if ($company->last_active_at === null || $company->last_active_at->lt(now()->subHour())) {
            Company::query()->whereKey($company->id)->update(['last_active_at' => now()]);
        }

        return $next($request);
    }
}
