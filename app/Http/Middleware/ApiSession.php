<?php

namespace App\Http\Middleware;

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
 * Who is asking. An app sends a Bearer token. The web app sends its session cookie and the CSRF header.
 * A request with a token never reads or starts a session.
 */
class ApiSession
{
    public function __construct(private AppSessions $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (($token = $request->bearerToken()) !== null) {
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
