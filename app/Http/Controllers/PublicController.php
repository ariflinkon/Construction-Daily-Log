<?php

namespace App\Http\Controllers;

use App\Models\Report;
use App\Modules\Reports\Sharing;
use App\Modules\Reports\Words;
use App\Modules\System\Settings;
use App\Support\Brand;
use App\Support\Files;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Pages anyone may open: a shared report, the check behind a QR code, and the health of the app. */
class PublicController extends Controller
{
    public function __construct(private Sharing $sharing) {}

    public function home(Request $request): RedirectResponse
    {
        return redirect()->route($request->user() === null ? 'login' : 'dashboard');
    }

    public function share(string $token): Response
    {
        $link = $this->sharing->open($token);
        if ($link === null) {
            return $this->page('share-gone', [], 404);
        }
        $link->increment('views');

        return $this->page('share', $this->facts($link->report) + ['token' => $token, 'receipts' => $link->acknowledgements, 'done' => session('acknowledged')]);
    }

    public function shareFile(Request $request, string $token, Files $files): HttpResponse
    {
        $link = $this->sharing->open($token);
        abort_if($link === null || $link->report->status !== 'ready', 404);

        return $files->send($link->report->path, 'application/pdf', $link->report->file_name, ! $request->boolean('download'));
    }

    public function acknowledge(Request $request, string $token): RedirectResponse|Response
    {
        $link = $this->sharing->open($token);
        if ($link === null) {
            return $this->page('share-gone', [], 404);
        }
        $this->sharing->acknowledge($link, $request->validate(['name' => 'required|string|max:120', 'organisation' => 'nullable|string|max:160', 'note' => 'nullable|string|max:500']));

        return redirect()->route('share', $token)->with('acknowledged', true);
    }

    public function verify(string $hash): Response
    {
        $facts = $this->sharing->verify($hash);

        return $facts === null ? $this->page('verify-unknown', [], 404) : $this->page('verify', $facts + ['words' => ['bn' => new Words('bn', 'bn'), 'en' => new Words('en')]]);
    }

    /** The two pages that the app stores ask for. The app opens them in the language it shows. */
    public function privacy(Request $request): Response
    {
        return $this->explain($request, 'privacy');
    }

    public function deleteAccount(Request $request): Response
    {
        return $this->explain($request, 'delete-account');
    }

    private function explain(Request $request, string $view): Response
    {
        if (in_array($request->query('lang'), ['bn', 'en'], true)) {
            app()->setLocale($request->query('lang'));
        }

        return $this->page($view, ['bn' => app()->getLocale() === 'bn', 'support' => config('sitelog.support_email'), 'days' => (int) app(Settings::class)->get('audio_days'), 'backup' => (int) config('sitelog.backup.keep_days')]);
    }

    public function language(Request $request): RedirectResponse
    {
        $locale = $request->validate(['locale' => 'required|in:bn,en'])['locale'];
        $request->session()->put(['locale' => $locale, 'digits' => $locale]);
        $request->user()?->update(['locale' => $locale, 'digits' => $locale]);

        return back();
    }

    public function manifest(): JsonResponse
    {
        return response()->json(Brand::manifest() + [
            'start_url' => route('dashboard', absolute: false), 'scope' => rtrim(route('home', absolute: false), '/').'/', 'display' => 'standalone', 'lang' => 'bn',
            'icons' => [['src' => asset('icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'], ['src' => asset('icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png']],
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }

    /** Keeps the app's own files on the phone, so it opens without a network. */
    public function worker(): Response
    {
        // Every file of the build, also the ones that only the recorder asks for: they are needed on the day there is no network.
        // Drawings need the server anyway, so their large reader is left out.
        $files = collect(glob(public_path('build/assets/*')) ?: [])->map(fn (string $path): string => 'assets/'.basename($path))->reject(fn (string $file): bool => str_contains($file, 'latin-ext') || str_contains($file, 'pdf'))->values();
        $script = strtr((string) file_get_contents(resource_path('js/worker/offline.js')), ['__NAME__' => str_replace(["'", '"', '`', '<', '$', '\\'], '', Brand::title('bn')), '__VERSION__' => substr(hash('sha256', $files->join(',')), 0, 12), '__FILES__' => $files->map(fn (string $file): string => asset("build/$file"))->toJson(JSON_UNESCAPED_SLASHES), '__BASE__' => rtrim(route('home', absolute: false), '/')]);

        return response($script, 200, ['Content-Type' => 'text/javascript', 'Cache-Control' => 'no-cache']);
    }

    public function health(): JsonResponse
    {
        try {
            DB::table('settings')->limit(1)->count();
        } catch (\Throwable) {
            return response()->json(['ok' => false], 503);
        }

        return response()->json(['ok' => true]);
    }

    /** @return array<string, mixed> */
    private function facts(Report $report): array
    {
        $brand = $report->content['brand'];

        return ['report' => $report, 'company' => $brand['name_bn'] ?? $brand['name_en'] ?? $brand['name'], 'project' => $report->content['project'], 'words' => ['bn' => new Words('bn', 'bn'), 'en' => new Words('en')]];
    }

    /** @param array<string, mixed> $data */
    private function page(string $view, array $data, int $status = 200): Response
    {
        return response()->view("public.$view", $data, $status)->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }
}
