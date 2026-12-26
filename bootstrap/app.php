<?php

use App\Http\Middleware\ApiCompany;
use App\Http\Middleware\ApiSession;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\Idempotent;
use App\Http\Middleware\OldAddress;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\WebCompany;
use App\Support\Api;
use App\Support\ApiException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        using: function (): void {
            $base = config('sitelog.base_path');
            Route::middleware('api')->prefix("$base/api/v1")->name('api.')->group(base_path('routes/api.php'));
            Route::middleware('web')->prefix($base)->group(base_path('routes/web.php'));
        },
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(OldAddress::class);
        $middleware->encryptCookies(except: ['appearance']);
        $middleware->web(append: [SecurityHeaders::class, SetLocale::class, HandleAppearance::class, HandleInertiaRequests::class]);
        $middleware->api(prepend: [SecurityHeaders::class]);
        $middleware->alias(['company' => ApiCompany::class, 'person' => ApiSession::class, 'idempotent' => Idempotent::class, 'page.company' => WebCompany::class]);
        // The person and the company must be known before route models load, because their queries depend on them.
        foreach ([ApiSession::class, ApiCompany::class, WebCompany::class] as $step) {
            $middleware->prependToPriorityList(SubstituteBindings::class, $step);
        }
        // Limits count per person, so they come after the person is known.
        $middleware->prependToPriorityList(ThrottleRequests::class, ApiSession::class);
        $middleware->validateCsrfTokens(except: ['*site/face', '*site/access-changed', '*site/setup', '*site/setup/save', '*site/admin/*']);
        $middleware->redirectGuestsTo(fn (): string => route('login'));
        $middleware->redirectUsersTo(fn (): string => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['code', 'code_verifier', 'refresh_token', 'token']);
        $exceptions->render(function (Throwable $error, Request $request) {
            if (Api::wants($request)) {
                return Api::error($error, $request);
            }
            if ($error instanceof ApiException) {
                return $request->isMethodSafe() ? abort($error->status()) : back()->with('error', $error->text());
            }

            return null;
        });
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $status = $response->getStatusCode();
            if ($status === 419) {
                return back()->with('error', __('app.page_expired'));
            }
            if (Api::wants($request) || $request->is('*site/admin/*', '*site/setup', '*site/setup/save', '*site/access-changed') || $request->expectsJson() || (config('app.debug') && $status === 500) || ! in_array($status, [403, 404, 410, 429, 500, 503], true)) {
                return $response;
            }

            return Inertia::render('error', ['status' => $status])->toResponse($request)->setStatusCode($status);
        });
    })->create();
