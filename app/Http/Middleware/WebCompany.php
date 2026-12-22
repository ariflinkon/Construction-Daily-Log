<?php

namespace App\Http\Middleware;

use App\Modules\Companies\Tenant;
use App\Modules\Site\Entitlements;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The company of a page. Pages only read; every change goes through the API. */
class WebCompany
{
    public function __construct(private Tenant $tenant, private Entitlements $entitlements) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $company = $user->companies()->find($user->current_company_id) ?? $user->companies()->first();
        if ($company === null) {
            return redirect()->guest(route('start'));
        }
        $this->entitlements->refresh($company->load('owner')->owner);
        $this->tenant->set($company, $user);

        return $next($request);
    }
}
