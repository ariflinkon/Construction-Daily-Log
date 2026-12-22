<?php

use App\Models\Company;
use App\Models\DailyLog;
use App\Models\Project;
use App\Models\User;
use App\Modules\Companies\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
pest()->extend(TestCase::class)->in('Unit');

/**
 * The answer of the main site about a licence.
 *
 * @param  array<string, mixed>  $change
 * @param  array<string, mixed>  $limits
 * @return array<string, mixed>
 */
function licence(array $change = [], array $limits = []): array
{
    return $change + [
        'license' => 'GX-TEST-'.Str::upper(Str::random(8)), 'plan' => 'pro', 'plan_name' => 'Pro', 'trial' => false, 'active' => true, 'status' => 'active', 'starts_at' => time() - 86400, 'ends_at' => time() + 30 * 86400, 'grace_until' => null,
        'entitlements' => $limits + [
            'max_users' => 10, 'max_projects' => 15, 'ai_logs_month' => 300, 'voice_minutes_month' => 900, 'trial_ai_logs' => 15, 'trial_voice_minutes' => 60, 'max_photos_per_log' => 30, 'storage_gb' => 25,
            'max_mobile_devices' => 10, 'max_desktop_devices' => 2, 'platforms' => ['web', 'android', 'ios', 'windows', 'macos'], 'summary_reports' => true, 'hide_geckox_mark' => false,
        ],
    ];
}

/** An owner with a company. */
function owner(?array $access = null): User
{
    $user = User::factory()->create(['access' => $access ?? licence()]);
    $company = Company::query()->create(['owner_id' => $user->id, 'name' => fake()->company()]);
    $company->users()->attach($user, ['role' => 'owner']);
    $company->profile()->create(['name_bn' => 'মেসার্স নির্মাণ ট্রেডার্স', 'name_en' => 'Nirman Traders']);
    $user->update(['current_company_id' => $company->id]);

    return $user;
}

function companyOf(User $user): Company
{
    return Company::query()->with('owner')->findOrFail($user->current_company_id);
}

/** Someone who works in the company of this owner, in the projects given. */
function member(User $owner, string $role, array $projects = [], bool $approves = false): User
{
    $company = companyOf($owner);
    $user = User::factory()->create(['current_company_id' => $company->id]);
    $company->users()->attach($user, ['role' => $role, 'can_approve' => $approves]);
    foreach ($projects as $project) {
        DB::table('project_user')->insert(['project_id' => $project->id, 'user_id' => $user->id, 'company_id' => $company->id]);
    }

    return $user;
}

/** Something done inside a company, without a request. */
function within(User $user, Closure $work): mixed
{
    return app(Tenant::class)->run(companyOf($user), $work);
}

/** @param array<string, mixed> $data */
function project(User $owner, array $data = []): Project
{
    return within($owner, fn () => Project::query()->create($data + ['code' => Str::upper(Str::random(5)), 'name_bn' => 'ছয়তলা আবাসিক ভবন', 'status' => 'active']));
}

/** A log through the API. @param array<string, mixed> $data */
function newLog(User $user, Project $project, array $data = []): DailyLog
{
    $id = api($user, 'post', 'logs', $data + ['project_id' => $project->id, 'date' => now('Asia/Dhaka')->toDateString()])->assertCreated()->json('data.id');

    return DailyLog::query()->withoutGlobalScope('company')->findOrFail($id);
}

/** @param array<string, mixed> $data */
function api(User $user, string $method, string $path, array $data = [], array $headers = []): TestResponse
{
    $test = test();
    $test->actingAs($user->fresh());

    return $test->json($method, '/api/v1/'.$path, $data, $headers + ['Idempotency-Key' => (string) Str::uuid()]);
}

/** Sends a file in parts, as the apps do, and gives the finished record. */
function upload(User $user, DailyLog $log, string $kind, string $bytes, array $more = []): TestResponse
{
    $start = api($user, 'post', 'uploads', $more + ['log_id' => $log->id, 'kind' => $kind, 'bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes)]);
    if ($start->status() !== 201) {
        return $start;
    }
    $id = $start->json('data.id');
    foreach (str_split($bytes, $start->json('data.part_bytes')) as $n => $part) {
        sendPart($user, $id, $n + 1, $part)->assertOk();
    }

    return api($user, 'post', "uploads/$id/complete");
}

function sendPart(User $user, string $upload, int $number, string $bytes, ?string $sha = null): TestResponse
{
    return test()->actingAs($user->fresh())->call('PUT', "/api/v1/uploads/$upload/parts/$number", server: ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_PART_SHA256' => $sha ?? hash('sha256', $bytes)], content: $bytes);
}

/** Silence as a real MP3: 32 kHz, 64 kbit/s, mono, 36 ms in a frame. */
function mp3(float $seconds): string
{
    return str_repeat("\xFF\xFB\x58\xC0".str_repeat("\0", 284), max(1, (int) round($seconds / 0.036)));
}

function jpeg(int $width = 1200, int $height = 900, string $colour = '6b7f73'): string
{
    $image = imagecreatetruecolor($width, $height);
    [$r, $g, $b] = sscanf($colour, '%02x%02x%02x');
    imagefill($image, 0, 0, imagecolorallocate($image, $r, $g, $b));
    imagefilledellipse($image, random_int(0, $width), random_int(0, $height), 300, 200, imagecolorallocate($image, 200, 160, 90));
    ob_start();
    imagejpeg($image, null, 85);

    return (string) ob_get_clean();
}

/** The same photo with a camera time, a direction and a place in it. */
function jpegWithExif(string $taken = '2026:12:20 09:15:30', int $orientation = 6): string
{
    $entry = fn (int $tag, int $type, int $count, string $value): string => pack('vvV', $tag, $type, $count).str_pad($value, 4, "\0");
    // Header 8, IFD0 at 8 (3 entries = 42), Exif IFD at 50 (1 entry = 18), GPS IFD at 68 (2 entries = 30), data at 98.
    $tiff = "II*\0".pack('V', 8)
        .pack('v', 3).$entry(0x0112, 3, 1, pack('v', $orientation)).$entry(0x8769, 4, 1, pack('V', 50)).$entry(0x8825, 4, 1, pack('V', 68)).pack('V', 0)
        .pack('v', 1).$entry(0x9003, 2, 20, pack('V', 98)).pack('V', 0)
        .pack('v', 2).$entry(1, 2, 2, "N\0").$entry(2, 5, 3, pack('V', 118)).pack('V', 0)
        .$taken."\0".pack('V6', 23, 1, 48, 1, 37, 1);
    $app1 = "Exif\0\0".$tiff;
    $jpeg = jpeg();

    return "\xFF\xD8\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2);
}

/** The answer of the last API call as a log. */
function logOf(User $user, string $id): array
{
    return api($user, 'get', "logs/$id")->assertOk()->json('data');
}

/** A log with an AI draft, ready for a person. */
function drafted(User $user, Project $project, array $data = []): DailyLog
{
    $log = newLog($user, $project, $data);
    upload($user, $log, 'voice', mp3(26))->assertOk();
    api($user, 'post', "logs/{$log->id}/process")->assertStatus(202);

    return $log->fresh();
}

function approved(User $user, Project $project, array $data = []): DailyLog
{
    $log = drafted($user, $project, $data);
    api($user, 'post', "logs/{$log->id}/approve", ['lock_version' => $log->lock_version])->assertOk();

    return $log->fresh();
}

/** A signed call as geckox.net makes it. @param array<string, mixed> $data */
function fromSite(string $path, array $data, array $change = []): TestResponse
{
    $body = json_encode((object) $data);
    $time = $change['time'] ?? (string) time();
    $signature = $change['signature'] ?? hash_hmac('sha256', implode("\n", [$change['direction'] ?? 'site-to-tool', "/$path", $time, hash('sha256', $change['signed_body'] ?? $body)]), $change['secret'] ?? 'test-secret');

    return test()->call('POST', "/$path", server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_GX_TIMESTAMP' => $time, 'HTTP_X_GX_SIGNATURE' => $signature], content: $body);
}

/** A signed call of an administrator, with who and why. @param array<string, mixed> $data */
function admin(string $path, array $data = []): TestResponse
{
    return fromSite("site/admin/$path", $data + ['admin' => 1, 'reason' => 'গ্রাহক ফোন করেছিলেন', 'request' => (string) Str::uuid(), 'page' => 1, 'per_page' => 20]);
}
