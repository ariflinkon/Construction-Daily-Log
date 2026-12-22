<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyLog;
use App\Models\Photo;
use App\Modules\Ai\Vocabulary;
use App\Modules\Companies\Tenant;
use App\Modules\Devices\ChangeFeed;
use App\Modules\Logs\Sections;
use App\Modules\Site\MainSite;
use App\Support\Api;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** What an app needs to start and to keep its copy fresh. */
class SyncController extends Controller
{
    public function config(): JsonResponse
    {
        return Api::ok(self::values());
    }

    /** Lists and limits that the web app and the native apps share. @return array<string, mixed> */
    public static function values(): array
    {
        return [
            'time_zone' => 'Asia/Dhaka', 'languages' => ['bn', 'en'],
            'sections' => array_map(fn (array $fields): array => array_map(fn (array $field, string $name): array => ['name' => $name, 'type' => $field[0], 'required' => $field[2], 'max' => is_numeric($field[1]) ? (int) $field[1] : null, 'options' => is_string($field[1]) ? Sections::ENUMS[$field[1]] : null], $fields, array_keys($fields)), Sections::FIELDS),
            'units' => array_keys(Vocabulary::UNITS), 'shifts' => DailyLog::SHIFTS, 'weather' => DailyLog::WEATHER, 'no_work_reasons' => DailyLog::NO_WORK_REASONS, 'photo_categories' => Photo::CATEGORIES,
            'upload' => ['part_bytes' => config('sitelog.upload.part_bytes'), 'voice_bytes' => config('sitelog.upload.voice_bytes'), 'photo_bytes' => config('sitelog.upload.photo_bytes'), 'voice_seconds' => config('sitelog.upload.voice_seconds'), 'voice_notes_per_log' => config('sitelog.upload.voice_notes_per_log')],
            'support_email' => config('sitelog.support_email'), 'site' => MainSite::url(),
        ];
    }

    /** Is there a newer app, and must it be installed? The main site publishes the apps. */
    public function release(Request $request, MainSite $site): JsonResponse
    {
        $data = $request->validate(['platform' => 'required|in:android,ios,windows,macos', 'build' => 'required|integer|min:0|max:2000000000']);
        // A silent main site is remembered for a minute only.
        $releases = Cache::get('app-releases');
        if ($releases === null) {
            $releases = $site->ready() ? rescue(fn () => $site->releases(), null, false) : null;
            Cache::put('app-releases', $releases ?? [], $releases === null ? 60 : 900);
        }
        $newest = $releases[$data['platform']] ?? null;

        return Api::ok([
            'newest' => $newest === null ? null : ['version' => $newest['version'], 'build' => (int) $newest['build'], 'url' => $newest['url'], 'notes_bn' => $newest['notes']['bn'] ?? null, 'notes_en' => $newest['notes']['en'] ?? null, 'sha256' => $newest['sha256'] ?? null],
            'update' => match (true) {
                $newest === null || (int) $newest['build'] <= $data['build'] => 'none', $data['build'] < (int) ($newest['min_build'] ?? 0) => 'required', default => 'available'
            },
        ]);
    }

    public function changes(Request $request, Tenant $tenant, ChangeFeed $feed): JsonResponse
    {
        $data = $request->validate(['cursor' => 'nullable|string|max:60']);

        return Api::ok($feed->since($tenant, $data['cursor'] ?? null));
    }
}
