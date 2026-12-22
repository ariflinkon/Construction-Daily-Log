<?php

namespace App\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** The one shape of every answer: {"ok", "data", "request_id"} or {"ok", "error", "request_id"}. */
final class Api
{
    public static function ok(mixed $data = null, int $status = 200): JsonResponse
    {
        return response()->json(['ok' => true, 'data' => $data, 'request_id' => self::requestId(request())], $status, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** @param callable(mixed): array<string, mixed> $resource */
    public static function page(CursorPaginator $page, callable $resource): JsonResponse
    {
        return self::ok(['items' => array_map($resource, $page->items()), 'next_cursor' => $page->nextCursor()?->encode()]);
    }

    public static function requestId(Request $request): string
    {
        if (! $request->attributes->has('request_id')) {
            $request->attributes->set('request_id', bin2hex(random_bytes(8)));
        }

        return $request->attributes->get('request_id');
    }

    public static function wants(Request $request): bool
    {
        return str_starts_with($request->path().'/', ltrim(config('sitelog.base_path').'/api/', '/'));
    }

    public static function error(Throwable $error, Request $request): JsonResponse
    {
        $refusal = self::refusal($error);
        $response = response()->json(['ok' => false, 'error' => $refusal->body(), 'request_id' => self::requestId($request)], $refusal->status(), [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($refusal->errorCode === 'RATE_LIMITED' && isset($refusal->details['retry_after'])) {
            $response->headers->set('Retry-After', (string) $refusal->details['retry_after']);
        }

        return $response;
    }

    private static function refusal(Throwable $error): ApiException
    {
        return match (true) {
            $error instanceof ApiException => $error,
            $error instanceof ValidationException => new ApiException('VALIDATION_FAILED', ['fields' => $error->errors()]),
            $error instanceof AuthenticationException => new ApiException('UNAUTHENTICATED'),
            $error instanceof TokenMismatchException => new ApiException('CSRF'),
            $error instanceof ModelNotFoundException => new ApiException('NOT_FOUND'),
            $error instanceof AuthorizationException => new ApiException('FORBIDDEN'),
            $error instanceof PostTooLargeException => new ApiException('PAYLOAD_TOO_LARGE'),
            $error instanceof ThrottleRequestsException => new ApiException('RATE_LIMITED', ['retry_after' => (int) ($error->getHeaders()['Retry-After'] ?? 60)]),
            $error instanceof HttpExceptionInterface => new ApiException(match ($error->getStatusCode()) {
                401 => 'UNAUTHENTICATED', 403 => 'FORBIDDEN', 404 => 'NOT_FOUND', 405 => 'METHOD_NOT_ALLOWED', 413 => 'PAYLOAD_TOO_LARGE', 419 => 'CSRF', 429 => 'RATE_LIMITED', 503 => 'MAINTENANCE',
                default => 'SERVER_ERROR',
            }),
            default => new ApiException('SERVER_ERROR'),
        };
    }
}
