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

/** An owner with the largest package, who has every part of the app. */
function builder(array $change = []): User
{
    return owner(licence($change + ['plan' => 'business', 'plan_name' => 'Business']));
}

/**
 * A record through the API.
 *
 * @param  array<string, mixed>  $data
 * @param  array<string, mixed>  $lines
 * @return array<string, mixed>
 */
function record(User $user, string $kind, ?Project $project, array $data, array $lines = []): array
{
    $answer = api($user, 'post', 'records', ['kind' => $kind, 'project_id' => $project?->id, 'data' => $data, 'lines' => $lines]);
    expect($answer->status())->toBe(201, "$kind: ".$answer->content());

    return $answer->json('data');
}

/** Takes a record through steps. @param array<string, mixed> $record @return array<string, mixed> */
function move(User $user, array $record, string ...$steps): array
{
    foreach ($steps as $step) {
        $answer = api($user, 'post', "records/{$record['id']}/move", ['status' => $step, 'lock_version' => $record['lock_version']]);
        expect($answer->status())->toBe(200, "{$record['kind']} $step: ".$answer->content());
        $record = $answer->json('data');
    }

    return $record;
}

/** What a book holds. */
function book(User $user, string $book, ?string $subject = null, ?string $project = null, string $column = 'amount'): float
{
    return (float) DB::table('postings')->where('company_id', $user->current_company_id)->where('book', $book)->when($subject, fn ($q) => $q->where('subject_id', $subject))->when($project, fn ($q) => $q->where('project_id', $project))->sum($column);
}

/**
 * A whole small company at work: one of every kind of record.
 *
 * @return array{owner: User, project: Project, r: array<string, array<string, mixed>>}
 */
function works(): array
{
    $me = builder();
    $site = project($me, ['code' => 'GUL-06', 'starts_on' => '2026-10-01', 'ends_on' => '2027-09-30', 'location' => 'গুলশান, ঢাকা']);
    $day = now('Asia/Dhaka')->toDateString();
    $r = [];
    $r['client'] = record($me, 'party', null, ['name' => 'গণপূর্ত বিভাগ-২', 'type' => 'client', 'address' => 'ঢাকা']);
    $r['supplier'] = record($me, 'party', null, ['name' => 'রহমান ট্রেডার্স', 'type' => 'supplier']);
    $r['sub'] = record($me, 'party', null, ['name' => 'করিম কন্ট্রাক্টর', 'type' => 'subcontractor']);
    $r['partner'] = record($me, 'party', null, ['name' => 'হাসান সাহেব', 'type' => 'partner', 'share' => 40]);
    $r['bank'] = record($me, 'account', null, ['name' => 'সোনালী ব্যাংক', 'type' => 'bank', 'opening' => 500000]);
    $r['petty'] = record($me, 'account', $site, ['name' => 'সাইটের টাকা', 'type' => 'petty']);
    $r['contract'] = record($me, 'contract', $site, ['party' => $r['client']['id'], 'number' => 'WO/2026/77', 'date' => '2026-09-20', 'amount' => 5000000, 'starts' => '2026-10-01', 'days' => 365, 'retention' => 10, 'advance' => 10, 'advance_cut' => 10, 'tds' => 5, 'vds' => 7.5, 'defect_months' => 12]);
    $r['phase'] = record($me, 'phase', $site, ['name' => 'নিচতলা', 'type' => 'floor', 'place' => 1, 'deadline' => '2027-01-31', 'weight' => 2]);
    $r['boq'] = record($me, 'boq', $site, ['item_no' => '3.1', 'group' => 'আরসিসি', 'about' => 'কলাম ঢালাই ১:২:৪', 'unit' => 'cft', 'qty' => 1000, 'rate' => 350, 'phase' => $r['phase']['id']]);
    $r['boq2'] = record($me, 'boq', $site, ['item_no' => '5.2', 'about' => 'ইটের গাঁথুনি ৫ ইঞ্চি', 'unit' => 'sft', 'qty' => 4000, 'rate' => 60]);
    $r['transfer'] = record($me, 'transfer', null, ['date' => $day, 'account' => $r['bank']['id'], 'to_account' => $r['petty']['id'], 'amount' => 50000]);
    $r['expense'] = record($me, 'expense', $site, ['date' => $day, 'category' => 'transport', 'amount' => 1500, 'about' => 'বালু আনার ভাড়া', 'pay' => 'paid', 'account' => $r['petty']['id']]);
    $r['collection'] = record($me, 'collection', $site, ['date' => $day, 'party' => $r['client']['id'], 'purpose' => 'advance', 'amount' => 500000, 'account' => $r['bank']['id']]);
    $r['cheque'] = record($me, 'cheque', $site, ['way' => 'issued', 'party' => $r['supplier']['id'], 'amount' => 40000, 'account' => $r['bank']['id'], 'number' => '0042', 'date' => $day, 'cash_on' => $day]);
    $r['budget'] = record($me, 'budget', $site, ['category' => 'material', 'amount' => 100000]);
    $r['invoice'] = record($me, 'invoice', $site, ['date' => $day, 'party' => $r['client']['id'], 'about' => 'ড্রয়িং তৈরি', 'vat' => 15, 'discount' => 1000], ['work' => [['about' => 'ড্রয়িং', 'qty' => 1, 'rate' => 21000]], 'plan' => [['title' => '১ম কিস্তি', 'due' => $day, 'amount' => 23000]]]);
    $r['tax_paper'] = record($me, 'tax_paper', $site, ['type' => 'tds_deposit', 'number' => 'A-Chalan 5', 'date' => $day, 'amount' => 100, 'account' => $r['bank']['id']]);
    $r['partner_entry'] = record($me, 'partner_entry', null, ['date' => $day, 'party' => $r['partner']['id'], 'type' => 'invest', 'amount' => 200000, 'account' => $r['bank']['id']]);
    $r['worker'] = record($me, 'worker', $site, ['name' => 'আব্দুল মালেক', 'trade' => 'রাজমিস্ত্রি', 'wage' => 800, 'overtime' => 120, 'active' => true]);
    $r['worker2'] = record($me, 'worker', null, ['name' => 'সালাম', 'trade' => 'হেলপার', 'wage' => 600, 'active' => true]);
    $r['attendance'] = record($me, 'attendance', $site, ['date' => $day], ['workers' => [['worker' => $r['worker']['id'], 'day' => 'full', 'overtime' => 2], ['worker' => $r['worker2']['id'], 'day' => 'half']]]);
    $r['advance'] = record($me, 'advance', $site, ['date' => $day, 'party' => $r['worker']['id'], 'type' => 'khoraki', 'amount' => 200, 'account' => $r['petty']['id']]);
    $r['staff'] = record($me, 'staff', null, ['name' => 'ইঞ্জিনিয়ার তানভীর', 'post' => 'সাইট ইঞ্জিনিয়ার', 'salary' => 45000, 'allowance' => 5000, 'active' => true]);
    $r['checkin'] = record($me, 'checkin', $site, ['latitude' => 23.79, 'longitude' => 90.41, 'accuracy' => 12]);
    $r['leave'] = record($me, 'leave', null, ['party' => $r['staff']['id'], 'type' => 'unpaid', 'date' => $day, 'until' => $day, 'days' => 1]);
    $r['payroll'] = record($me, 'payroll', null, ['month' => substr($day, 0, 7), 'date' => $day], ['people' => [['staff' => $r['staff']['id'], 'project' => $site->id, 'basic' => 45000, 'allowance' => 5000, 'deduct' => 1500, 'absent' => 1]]]);
    $r['item'] = record($me, 'item', null, ['name' => 'সিমেন্ট', 'unit' => 'bag', 'low' => 20, 'rate' => 520]);
    $r['requisition'] = record($me, 'requisition', $site, ['date' => $day, 'needed' => $day, 'about' => 'ছাদ ঢালাইয়ের সিমেন্ট'], ['items' => [['item' => $r['item']['id'], 'qty' => 200]]]);
    $r['quote'] = record($me, 'quote', $site, ['requisition' => $r['requisition']['id'], 'party' => $r['supplier']['id'], 'date' => $day, 'transport' => 1000], ['items' => [['item' => $r['item']['id'], 'qty' => 200, 'rate' => 510]]]);
    $r['order'] = move($me, record($me, 'order', $site, ['date' => $day, 'party' => $r['supplier']['id'], 'requisition' => $r['requisition']['id'], 'delivery_on' => $day], ['items' => [['item' => $r['item']['id'], 'qty' => 200, 'rate' => 510]]]), 'approved');
    $r['grn'] = record($me, 'grn', $site, ['date' => $day, 'party' => $r['supplier']['id'], 'order' => $r['order']['id'], 'challan' => 'C-12', 'transport' => 500], ['items' => [['item' => $r['item']['id'], 'sent' => 100, 'qty' => 98, 'bad' => 2]]]);
    $r['stock_move'] = record($me, 'stock_move', $site, ['date' => $day, 'type' => 'issue', 'boq' => $r['boq']['id'], 'receiver' => 'মালেক'], ['items' => [['item' => $r['item']['id'], 'qty' => 60]]]);
    $r['norm'] = record($me, 'norm', $site, ['boq' => $r['boq']['id'], 'item' => $r['item']['id'], 'per_unit' => 0.18, 'waste' => 5]);
    $r['subcontract'] = move($me, record($me, 'subcontract', $site, ['date' => $day, 'party' => $r['sub']['id'], 'about' => 'ইটের গাঁথুনি', 'retention' => 5], ['work' => [['about' => '৫ ইঞ্চি গাঁথুনি', 'boq' => $r['boq2']['id'], 'unit' => 'sft', 'qty' => 4000, 'rate' => 25]]]), 'approved');
    $r['subbill'] = move($me, record($me, 'subbill', $site, ['date' => $day, 'subcontract' => $r['subcontract']['id'], 'tds' => 5], ['work' => [['about' => '৫ ইঞ্চি গাঁথুনি', 'source' => $r['subcontract']['lines']['work'][0]['id'], 'unit' => 'sft', 'qty' => 1000, 'rate' => 25]]]), 'approved');
    $r['payment'] = move($me, record($me, 'payment', $site, ['date' => $day, 'party' => $r['sub']['id'], 'purpose' => 'for_bill', 'amount' => 20000, 'account' => $r['bank']['id'], 'against' => $r['subbill']['id']]), 'approved', 'paid');
    $r['score'] = record($me, 'score', $site, ['date' => $day, 'party' => $r['sub']['id'], 'quality' => 4, 'speed' => 3, 'safety' => 5, 'manners' => 4]);
    $r['equipment'] = record($me, 'equipment', null, ['name' => 'মিক্সার', 'number' => 'MX-1', 'own' => 'rented', 'party' => $r['supplier']['id'], 'rent' => 300, 'rent_per' => 'hour', 'fuel_per_hour' => 2, 'service_every' => 100]);
    $r['equipment_use'] = record($me, 'equipment_use', $site, ['date' => $day, 'equipment' => $r['equipment']['id'], 'hours' => 8, 'idle' => 1]);
    $r['fuel'] = record($me, 'fuel', $site, ['date' => $day, 'equipment' => $r['equipment']['id'], 'litres' => 24, 'rate' => 105, 'pay' => 'paid', 'account' => $r['petty']['id']]);
    $r['service'] = record($me, 'service', $site, ['date' => $day, 'equipment' => $r['equipment']['id'], 'about' => 'তেল বদল', 'amount' => 800, 'account' => $r['petty']['id'], 'next_on' => $day]);
    $r['security'] = record($me, 'security', $site, ['type' => 'performance_security', 'number' => 'BG-9', 'issuer' => 'জনতা ব্যাংক', 'party' => $r['client']['id'], 'amount' => 500000, 'date' => '2026-09-20', 'expires' => now('Asia/Dhaka')->addDays(7)->toDateString()]);
    $r['variation'] = move($me, record($me, 'variation', $site, ['date' => $day, 'about' => 'বাড়তি দেয়াল', 'days' => 5], ['work' => [['about' => 'দেয়াল', 'unit' => 'sft', 'qty' => 100, 'rate' => 60]]]), 'approved');
    $r['eot'] = record($me, 'eot', $site, ['date' => $day, 'about' => 'বৃষ্টির কারণে সময় বৃদ্ধি', 'from' => '2026-10-01', 'to' => $day, 'days' => 12]);
    $r['rate_analysis'] = record($me, 'rate_analysis', $site, ['about' => 'কলাম ঢালাই', 'boq' => $r['boq']['id'], 'output' => 100, 'unit' => 'cft', 'overhead' => 5, 'profit' => 10], ['parts' => [['type' => 'material', 'about' => 'সিমেন্ট', 'unit' => 'bag', 'qty' => 18, 'rate' => 520], ['type' => 'labour', 'about' => 'শ্রমিক', 'qty' => 1, 'rate' => 9000]]]);
    $r['measurement'] = move($me, record($me, 'measurement', $site, ['date' => $day, 'boq' => $r['boq']['id'], 'place' => 'কলাম C1 থেকে C8'], ['rows' => [['about' => 'কলাম', 'number' => 8, 'length' => 1.5, 'width' => 1, 'height' => 10], ['about' => 'বাদ', 'minus' => true, 'number' => 1, 'length' => 20]]]), 'approved');
    $r['rebar'] = record($me, 'rebar', $site, ['date' => $day, 'about' => 'কলামের রড', 'waste' => 5], ['bars' => [['mark' => 'C1-a', 'dia' => 16, 'members' => 8, 'bars' => 8, 'length' => 3.6]]]);
    $r['quotation'] = record($me, 'quotation', null, ['date' => $day, 'party' => $r['client']['id'], 'about' => 'নতুন ভবন', 'valid' => $day, 'vat' => 7.5], ['work' => [['about' => 'কাঠামো', 'unit' => 'sft', 'qty' => 1000, 'rate' => 1200]]]);
    $r['bill'] = move($me, record($me, 'bill', $site, ['date' => $day, 'party' => $r['client']['id'], 'retention' => 10, 'tds' => 5, 'vds' => 7.5, 'advance_cut' => 3500, 'due_on' => $day], ['work' => [['boq' => $r['boq']['id'], 'about' => 'কলাম ঢালাই', 'qty' => 100, 'rate' => 350]]]), 'submitted', 'certified');
    $r['price_adjustment'] = record($me, 'price_adjustment', $site, ['date' => $day, 'party' => $r['client']['id'], 'bill' => $r['bill']['id'], 'base' => 35000, 'fixed' => 0.2], ['parts' => [['about' => 'সিমেন্ট', 'weight' => 0.5, 'index_then' => 100, 'index_now' => 110], ['about' => 'রড', 'weight' => 0.3, 'index_then' => 100, 'index_now' => 100]]]);
    $r['activity'] = record($me, 'activity', $site, ['name' => 'কলাম ঢালাই', 'phase' => $r['phase']['id'], 'boq' => $r['boq']['id'], 'starts' => '2026-12-01', 'days' => 20, 'weight' => 3]);
    $r['activity2'] = record($me, 'activity', $site, ['name' => 'গাঁথুনি', 'starts' => '2026-12-10', 'days' => 30, 'after' => [$r['activity']['id']], 'progress' => 10]);
    $r['milestone'] = record($me, 'milestone', $site, ['name' => 'নিচতলা শেষ', 'date' => '2027-01-31']);
    $r['task'] = record($me, 'task', $site, ['name' => 'রডের অর্ডার দিন', 'person' => $me->id, 'due_on' => $day, 'urgency' => 'high']);
    $r['progress'] = move($me, record($me, 'progress', $site, ['date' => $day, 'about' => 'কলাম ঢালাই', 'boq' => $r['boq']['id'], 'phase' => $r['phase']['id'], 'qty' => 250]), 'approved');
    $r['checklist_form'] = record($me, 'checklist_form', null, ['name' => 'ঢালাইয়ের আগে'], ['points' => [['about' => 'শাটার শক্ত'], ['about' => 'কভার ব্লক আছে']]]);
    $r['checklist'] = record($me, 'checklist', $site, ['date' => $day, 'form' => $r['checklist_form']['id'], 'name' => 'ঢালাইয়ের আগে', 'place' => 'নিচতলা', 'signed_by' => 'তানভীর'], ['points' => [['about' => 'শাটার শক্ত', 'answer' => 'yes'], ['about' => 'কভার ব্লক আছে', 'answer' => 'no', 'note' => 'দুই জায়গায় নেই']]]);
    $r['lab_test'] = record($me, 'lab_test', $site, ['type' => 'cylinder', 'sample' => 'S-1', 'date' => $day, 'place' => 'কলাম', 'required' => 21, 'unit' => 'MPa'], ['tests' => [['age' => 7], ['age' => 28]]]);
    $r['drawing'] = record($me, 'drawing', $site, ['number' => 'S-101', 'name' => 'কলাম লেআউট', 'part' => 'structure', 'revision' => 'R0', 'date' => $day]);
    $r['snag'] = record($me, 'snag', $site, ['type' => 'snag', 'about' => 'দেয়ালে ফাটল', 'date' => $day, 'due_on' => $day, 'party' => $r['sub']['id'], 'drawing' => $r['drawing']['id'], 'x' => 0.25, 'y' => 0.4]);
    $r['defect'] = record($me, 'defect', $site, ['date' => $day, 'about' => 'ছাদ চুঁইয়ে পানি', 'told_by' => 'বাসিন্দা']);
    $r['safety'] = record($me, 'safety', $site, ['date' => $day, 'type' => 'toolbox', 'about' => 'উঁচু জায়গার কাজ', 'people' => 22]);
    $r['issue'] = record($me, 'issue', $site, ['date' => $day, 'about' => 'বিদ্যুৎ নেই', 'urgency' => 'high']);
    $r['rfi'] = record($me, 'rfi', $site, ['type' => 'rfi', 'subject' => 'বিমের গভীরতা', 'question' => 'ড্রয়িংয়ে দুই রকম মাপ আছে।', 'date' => $day, 'days' => 5]);
    $r['letter'] = record($me, 'letter', $site, ['template' => 'blank', 'language' => 'bn', 'date' => $day, 'to' => "নির্বাহী প্রকৌশলী\nগণপূর্ত বিভাগ", 'subject' => 'কাজের অগ্রগতি', 'body' => "মহোদয়,\n\nকাজ চলছে।", 'signer' => 'হাসান']);
    $r['document'] = record($me, 'document', null, ['name' => 'ট্রেড লাইসেন্স ২০২৬-২৭', 'type' => 'trade_licence', 'expires' => now('Asia/Dhaka')->addDays(30)->toDateString()]);
    $r['client_request'] = record($me, 'client_request', $site, ['name' => 'টাইলসের নমুনা', 'date' => $day, 'question' => 'এই টাইলস লাগানো যাবে?']);
    $r['unit'] = record($me, 'unit', $site, ['name' => 'A-3', 'floor' => '৩য়', 'size' => 1450, 'holder' => 'company_share', 'price' => 9000000]);
    $r['buyer'] = record($me, 'party', null, ['name' => 'সেলিনা আক্তার', 'type' => 'buyer']);
    $r['sale'] = record($me, 'sale', $site, ['unit' => $r['unit']['id'], 'party' => $r['buyer']['id'], 'date' => $day, 'amount' => 8800000, 'booking' => 500000], ['plan' => [['title' => 'বুকিং', 'due' => $day, 'amount' => 800000], ['title' => 'বাকি', 'due' => '2027-06-30', 'amount' => 8000000]]]);
    $r['saved_report'] = record($me, 'saved_report', $site, ['name' => 'খরচের তালিকা', 'source' => 'expense', 'columns' => ['date', 'category', 'amount'], 'group' => 'category']);

    return ['owner' => $me, 'project' => $site, 'r' => $r];
}

/** Names of words that were never written show up as "figures.x.y". @return list<string> */
function missingWords(string $text): array
{
    preg_match_all('/"((?:figures|records|app|portal|letters)\.[a-z_0-9.]+)"/', $text, $found);

    return array_values(array_unique($found[1]));
}

/** @return array<string, mixed> */
function figure(array $w, string $name, array $query = []): array
{
    $answer = api($w['owner'], 'get', "figures/$name?".http_build_query($query));
    expect($answer->status())->toBe(200, "$name: ".mb_substr($answer->content(), 0, 1500));

    return $answer->json('data');
}
