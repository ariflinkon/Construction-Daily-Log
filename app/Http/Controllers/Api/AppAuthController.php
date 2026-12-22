<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Access;
use App\Modules\Devices\AppSessions;
use App\Support\Api;
use App\Support\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Tokens of the phone and desktop apps. */
class AppAuthController extends Controller
{
    public function __construct(private AppSessions $sessions) {}

    public function token(Request $request): JsonResponse
    {
        $data = $request->validate([
            'client_id' => ['required', Rule::in(array_keys(config('sitelog.app.clients')))], 'code' => 'required|string|max:100', 'code_verifier' => ['required', 'string', 'regex:/^[A-Za-z0-9._~-]{43,128}$/'], 'redirect_uri' => 'required|string|max:200',
            'device' => 'required|array', 'device.public_key' => 'required|string|max:90', 'device.platform' => ['required', Rule::in(array_diff(Access::PLATFORMS, ['web']))], 'device.name' => 'required|string|max:120', 'device.app_version' => 'nullable|string|max:20',
        ]);

        return Api::ok($this->sessions->exchange($request, $data))->withHeaders(['Cache-Control' => 'no-store']);
    }

    public function refresh(Request $request): JsonResponse
    {
        $data = $request->validate(['refresh_token' => 'required|string|max:100', 'attempt' => ['sometimes', 'string', 'regex:/^[\\w-]{16,64}$/']]);

        return Api::ok($this->sessions->refresh($request, $data['refresh_token'], $data['attempt'] ?? null))->withHeaders(['Cache-Control' => 'no-store']);
    }

    /** Only for apps. The web app signs out through its own page. */
    public function logout(Request $request): JsonResponse
    {
        $this->sessions->signOut($request->attributes->get('app_session') ?? throw new ApiException('UNAUTHENTICATED'));

        return Api::ok();
    }
}
