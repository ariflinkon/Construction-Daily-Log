<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The app was served from another folder before (config sitelog.old_base_path). Printed QR codes, shared links and icons on phones still lead
 * there, so people are sent on for good. Installed apps, pages that were open and geckox.net do not follow a redirect: they are answered in place.
 */
class OldAddress
{
    public function handle(Request $request, Closure $next): Response
    {
        [$old, $new] = ['/'.config('sitelog.old_base_path'), rtrim('/'.config('sitelog.base_path'), '/')];
        $path = $request->getPathInfo();
        if ($old === '/' || $old === $new || ! str_starts_with("$path/", "$old/")) {
            return $next($request);
        }
        $rest = substr($path, strlen($old));
        if ($rest === '/worker.js') {
            return response(str_replace('__NEW__', $new, (string) file_get_contents(resource_path('js/worker/moved.js'))), 200, ['Content-Type' => 'text/javascript', 'Cache-Control' => 'no-cache']);
        }
        $query = (string) $request->server('QUERY_STRING');
        $target = $new.($rest === '' ? '/' : $rest).($query === '' ? '' : "?$query");
        if ($request->isMethodSafe() && ! str_starts_with($rest, '/api/')) {
            // A page that is open already asks for data. This answer makes it load the new address as a whole.
            return $request->headers->has('X-Inertia')
                ? response('', 409, ['X-Inertia-Location' => $target, 'Vary' => 'X-Inertia'])
                : response('', 301, ['Location' => $target, 'Vary' => 'X-Inertia']);
        }
        $response = $next($request->duplicate(server: ['REQUEST_URI' => $target] + $request->server->all()));
        // An app from before the move knows its own pages only under the old address.
        if (str_starts_with($rest, '/api/') && str_starts_with((string) $response->headers->get('Content-Type'), 'application/json')) {
            $links = fn (string $base): array => ['"href":"'.$base.'/', '"href":"'.str_replace('/', '\\/', $base.'/')];
            $response->setContent(str_replace($links($new), $links($old), (string) $response->getContent()));
        }

        return $response;
    }
}
