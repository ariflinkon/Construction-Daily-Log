<?php

namespace App\Http\Controllers;

use App\Modules\Site\MainSite;
use App\Modules\System\AuditLogger;
use App\Support\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** The look of the software: signed calls from the administrator's Branding page on geckox.net, and the pictures for everybody. */
class BrandController extends Controller
{
    public function __construct(private MainSite $site) {}

    /** For the sign-in and the e-mails of geckox.net. */
    public function face(Request $request): JsonResponse
    {
        abort_unless($this->site->sent($request), 401);

        return response()->json(Brand::face());
    }

    public function show(Request $request): JsonResponse
    {
        abort_unless($this->site->sent($request), 401);

        return response()->json(Brand::page());
    }

    public function save(Request $request): JsonResponse
    {
        $by = $this->administrator($request);
        $colour = ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/D'];
        $data = $request->validate(['name' => 'required|string|max:60', 'name_en' => 'required|string|max:60', 'title' => 'nullable|string|max:80', 'title_en' => 'nullable|string|max:80', 'main' => $colour, 'accent' => $colour,
            'font' => ['nullable', Rule::in(array_keys(Brand::FONTS['font']))], 'font_en' => ['nullable', Rule::in(array_keys(Brand::FONTS['font_en']))], 'pictures' => 'array', 'pictures.*' => 'nullable|string|max:2900000']);
        Brand::save($data, $data['pictures'] ?? []);
        $this->note('admin.brand.save', $by, ['name' => $data['name'], 'main' => Brand::now()['main'], 'accent' => Brand::now()['accent']]);

        return response()->json(Brand::page());
    }

    public function back(Request $request): JsonResponse
    {
        $by = $this->administrator($request);
        if (! Brand::back()) {
            return response()->json(['message' => 'There is no look before this one.'], 422);
        }
        $this->note('admin.brand.back', $by, ['name' => Brand::now()['name']]);

        return response()->json(Brand::page());
    }

    public function picture(string $file): Response
    {
        $bytes = Storage::disk('local')->get("brand/$file");
        abort_if($bytes === null, 404);

        return self::image($bytes, str_ends_with($file, '.png') ? 'image/png' : 'image/svg+xml');
    }

    /** The built-in sign in any two colours. */
    public function mark(string $main, string $accent): Response
    {
        return self::image(Brand::mark("#$main", "#$accent"), 'image/svg+xml');
    }

    private static function image(string $bytes, string $type): Response
    {
        return response($bytes, 200, ['Content-Type' => $type, 'Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox"]);
    }

    /** @return array{admin: int, reason: string} who asks for a change, and why */
    private function administrator(Request $request): array
    {
        abort_unless($this->site->sent($request), 401);
        // That administrator reads English.
        app()->setLocale('en');

        return $request->validate(['admin' => 'required|integer', 'reason' => 'required|string|min:3|max:300']);
    }

    /**
     * @param  array{admin: int, reason: string}  $by
     * @param  array<string, string>  $what
     */
    private function note(string $action, array $by, array $what): void
    {
        app(AuditLogger::class)->record($action, $what + ['geckox_admin' => $by['admin'], 'reason' => $by['reason']]);
    }
}
