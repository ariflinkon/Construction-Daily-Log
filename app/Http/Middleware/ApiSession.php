<?php

namespace App\Http\Middleware;

use App\Modules\Companies\ApiKeys;
use App\Modules\Devices\AppSessions;
use Closure;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * Who is asking. An app sends a Bearer token, and so does a program with a key of the company. The web app sends its session cookie and the CSRF header.
 * A request with a token never reads or starts a session.
 */
class ApiSession
{
    public function __construct(private AppSessions $sessions, private ApiKeys $keys) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (($token = $request->bearerToken()) !== null && str_starts_with($token, ApiKeys::PREFIX)) {
            $key = $this->keys->find($token);
            $this->keys->check($key, $request);
            $request->attributes->set('api_key', $key);
            $request->setUserResolver(fn () => $key->user);

            return $next($request);
        }
        if ($token !== null) {
            $session = $this->sessions->find($token);
            $request->attributes->set('app_session', $session);
            $request->setUserResolver(fn () => $session->user);

            return $next($request);
        }

        return app(Pipeline::class)->send($request)
            ->through([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, PreventRequestForgery::class])
            ->then($next);
    }
}
