<?php

namespace App\Http\Controllers;

use App\Modules\Companies\Companies;
use App\Modules\Companies\Team;
use App\Modules\Devices\AppSessions;
use App\Modules\Site\Entitlements;
use App\Modules\Site\MainSite;
use App\Support\ApiException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** What happens before there is a company: the first three answers, an invitation, and letting an app in. */
class StartController extends Controller
{
    public function show(Request $request, Entitlements $entitlements): HttpResponse|Response
    {
        $user = $request->user();
        if ($user->companies()->wherePivot('role', 'owner')->exists()) {
            return redirect()->route('dashboard');
        }
        $entitlements->refresh($user);

        // Nothing to set up before a trial or a package is chosen on the main site.
        return $user->access === null ? Inertia::render('no-plan', ['plans_url' => MainSite::url(MainSite::tool('plans')), 'has_company' => $user->companies()->exists()]) : Inertia::render('start', ['name' => $user->name]);
    }

    public function store(Request $request, Companies $companies): RedirectResponse
    {
        $companies->start($request->user(), $request->validate(['name' => 'required|string|max:160', 'project' => 'required|string|max:200', 'report_language' => 'required|in:bn,en']));

        // Somebody who came from an app goes back to it.
        return redirect()->intended(route('dashboard'));
    }

    public function switch(Request $request, string $company): RedirectResponse
    {
        abort_unless(Str::isUuid($company) && $request->user()->companies()->whereKey($company)->exists(), 404);
        $request->user()->update(['current_company_id' => $company]);

        return redirect()->route('dashboard');
    }

    public function invitation(Request $request, Team $team, string $token): Response
    {
        $invitation = $team->find($token);

        return Inertia::render('invitation', ['company' => $invitation->company->name, 'email' => $invitation->email, 'role' => $invitation->role, 'token' => $token, 'matches' => Str::lower($request->user()->email) === $invitation->email, 'verified' => $request->user()->email_verified]);
    }

    public function accept(Request $request, Team $team, string $token): RedirectResponse
    {
        $team->accept($token, $request->user());

        return redirect()->route('dashboard');
    }

    /** An app opened this page in the system browser. The person chooses the company and agrees. */
    public function authorizeApp(Request $request, Entitlements $entitlements): HttpResponse|Response
    {
        $this->appRequest($request);
        $companies = $request->user()->companies()->get();
        if ($companies->isEmpty()) {
            $entitlements->refresh($request->user());
            if ($request->user()->access !== null) {
                $request->session()->put('url.intended', $request->fullUrl());

                return redirect()->route('start');
            }
        }

        return Inertia::render('authorize', [
            'desktop' => $request->query('client_id') === 'net.geckox.sitelog.desktop', 'companies' => $companies->map(fn ($company): array => ['id' => $company->id, 'name' => $company->name])->all(), 'current' => $request->user()->current_company_id ?? $companies->first()?->id,
            'request' => $request->only(['response_type', 'client_id', 'redirect_uri', 'code_challenge', 'code_challenge_method', 'state']),
        ]);
    }

    public function approveApp(Request $request, AppSessions $sessions): HttpResponse
    {
        $data = $this->appRequest($request);
        $company = $request->user()->companies()->with('owner')->find((string) $request->input('company')) ?? throw new ApiException('NOT_FOUND');

        return Inertia::location($sessions->authorize($request->user(), $company, $data['client_id'], $data['redirect_uri'], $data['code_challenge'], $data['state']));
    }

    /** A wrong address is never followed, not even to report the mistake. @return array<string, string> */
    private function appRequest(Request $request): array
    {
        $data = validator($request->all(), [
            'response_type' => 'required|in:code', 'client_id' => ['required', Rule::in(array_keys(config('sitelog.app.clients')))], 'redirect_uri' => 'required|string|max:200',
            'code_challenge' => ['required', 'regex:/^[A-Za-z0-9_-]{43}$/'], 'code_challenge_method' => 'required|in:S256', 'state' => ['required', 'regex:/^[A-Za-z0-9._~-]{8,200}$/'],
        ]);
        abort_if($data->fails() || ! AppSessions::redirectAllowed($request->input('client_id'), $request->input('redirect_uri')), 404);

        return $data->validated();
    }
}
