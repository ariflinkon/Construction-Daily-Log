<?php

namespace App\Http\Controllers;

use App\Modules\Site\Accounts;
use App\Modules\Site\Entitlements;
use App\Modules\Site\MainSite;
use App\Modules\System\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

/** Signing in happens on geckox.net. This sends people there and takes them back in. */
class SignInController extends Controller
{
    private const KEEP = 5;

    public function __construct(private MainSite $site) {}

    public function start(Request $request): HttpResponse
    {
        // geckox.net says who is signed in there. Somebody else may still be signed in here, on a shared computer.
        if (Auth::check() && $request->has('as') && (string) $request->user()->geckox_id !== $request->query('as')) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
        }
        if (is_string($to = $request->query('to')) && preg_match('~^/(?![/\\\\])[\w\-./?=&%:]*$~', $to)) {
            $request->session()->put('url.intended', url(config('sitelog.base_path').$to));
        }
        if (Auth::check()) {
            return redirect()->intended(route('dashboard'));
        }
        abort_unless($this->site->ready(), 503);
        $state = Str::random(40);
        // A few at once, for people who open several tabs.
        $request->session()->put('sign_in', array_slice([$state => time()] + $request->session()->get('sign_in', []), 0, self::KEEP, true));

        return Inertia::location($this->site->signInUrl($state))->withHeaders(['Cache-Control' => 'no-store']);
    }

    /** Back from the main site. The state shows that this browser is the one that started. */
    public function finish(Request $request, Accounts $accounts, Entitlements $entitlements, AuditLogger $audit): HttpResponse
    {
        $data = $request->validate(['code' => 'required|string|alpha_num|max:100', 'state' => 'required|string|alpha_num|max:64']);
        $states = $request->session()->get('sign_in', []);
        if (! array_key_exists($data['state'], $states)) {
            return $this->problem('sign_in_expired');
        }
        $request->session()->put('sign_in', array_diff_key($states, [$data['state'] => 1]));
        try {
            $answer = $this->site->account($data['code']);
        } catch (Throwable $error) {
            logger()->error('Sign-in failed: '.$error::class);

            return $this->problem('sign_in_failed');
        }
        if ($answer === null || ($answer['area'] ?? 'app') !== 'app') {
            return $this->problem('sign_in_expired');
        }
        $user = $accounts->sync($answer['user']);
        $entitlements->store($user, $answer['access']);
        Auth::login($user);
        $request->session()->regenerate();
        $audit->record('login', [], $user->id);

        return redirect()->intended(route('dashboard'));
    }

    public function showProblem(Request $request): Response|RedirectResponse
    {
        $reason = $request->session()->get('problem');

        return $reason === null ? redirect()->route('home') : Inertia::render('sign-in-problem', ['message' => __("app.$reason")]);
    }

    public function signOut(Request $request): HttpResponse
    {
        $user = $request->user();
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Inertia::location($user === null || ! $this->site->ready() ? MainSite::url() : $this->site->signOutUrl($user->geckox_id));
    }

    private function problem(string $reason): RedirectResponse
    {
        return redirect()->route('sign-in.problem')->with('problem', $reason);
    }
}
