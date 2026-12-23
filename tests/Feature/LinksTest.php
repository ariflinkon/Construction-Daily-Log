<?php

use App\Models\AiRun;
use App\Models\Notification;
use App\Models\Photo;
use App\Models\Project;
use App\Models\Record;
use App\Models\Report;
use App\Models\User;
use App\Models\WeatherDay;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Modules\Ai\Drivers\Fake;
use App\Modules\Ai\Schemas;
use App\Modules\Logs\Sections;
use App\Modules\Records\Kinds;
use App\Modules\Records\Options;
use App\Modules\System\Remind;
use App\Modules\System\Reminders;
use App\Modules\Weather\MetNorway;
use App\Modules\Weather\Source;
use App\Modules\Weather\Weather;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** @param array<string, mixed> $data */
function form(User $user, string $path, array $data): TestResponse
{
    return test()->actingAs($user->fresh())->post("/api/v1/$path", $data, ['Accept' => 'application/json', 'Idempotency-Key' => (string) Str::uuid()]);
}

function sheet(string $bytes, string $name): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $bytes);
}

it('keeps the usual rates of a company, for the owner only', function () {
    $me = builder();
    api($me, 'get', 'options')->assertOk()->assertJsonPath('data.options.tds', null)->assertJsonPath('data.options.missing_log_at', '19:00');
    api($me, 'put', 'options', ['tds' => 7, 'mail_weekly' => ['boss@example.com']])->assertOk()->assertJsonPath('data.options.tds', 7)->assertJsonPath('data.options.mail_weekly.0', 'boss@example.com');
    api($me, 'put', 'options', ['missing_log_at' => '20:30'])->assertOk()->assertJsonPath('data.options.tds', 7);
    api($me, 'put', 'options', ['tds' => 200])->assertUnprocessable();
    api(member($me, 'accountant'), 'put', 'options', ['tds' => 1])->assertForbidden();
    api(member($me, 'viewer'), 'get', 'options')->assertForbidden();
    // Mails by themselves are part of the largest package.
    api(owner(), 'put', 'options', ['mail_daily' => ['x@example.com']])->assertForbidden()->assertJsonPath('error.code', 'FEATURE_NOT_IN_PLAN');
});

it('opens a page for the client with a PIN, and never shows what the work costs', function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    $w = works();
    [$me, $site, $r] = [$w['owner'], $w['project'], $w['r']];
    $log = approved($me, $site);
    upload($me, newLog($me, $site, ['date' => now('Asia/Dhaka')->subDay()->toDateString()]), 'photo', jpeg())->assertOk();
    move($me, $r['client_request'], 'sent');
    $made = api($me, 'post', 'portals', ['project_id' => $site->id, 'name' => 'গণপূর্ত', 'pin' => '4821', 'parts' => ['progress', 'reports', 'photos', 'bills', 'requests']])->assertCreated()->json('data');
    api($me, 'post', 'portals', ['project_id' => $site->id, 'name' => 'x', 'pin' => 'abcd', 'parts' => ['progress']])->assertUnprocessable();
    api(member($me, 'manager'), 'post', 'portals', ['project_id' => $site->id, 'name' => 'x', 'pin' => '1234', 'parts' => ['progress']])->assertForbidden();
    auth()->logout();
    $path = parse_url($made['url'], PHP_URL_PATH);
    $this->get($path)->assertOk()->assertDontSee('ছয়তলা আবাসিক ভবন')->assertHeader('X-Robots-Tag');
    $this->get("$path/reports/{$log->id}.pdf")->assertNotFound();
    $this->post($path, ['pin' => '0000'])->assertRedirect()->assertSessionHasErrors('pin');
    $this->post($path, ['pin' => '4821'])->assertRedirect();
    $page = $this->get($path)->assertOk()->assertSee('ছয়তলা আবাসিক ভবন')->assertSee('টাইলসের নমুনা')->assertSee('RA-0001')->getContent();
    // What was paid to suppliers, workers and subcontractors stays inside.
    foreach (['রহমান ট্রেডার্স', 'করিম কন্ট্রাক্টর', 'আব্দুল মালেক', '84,040', '৮৪,০৪০'] as $secret) {
        expect($page)->not->toContain($secret);
    }
    expect(missingWords('"'.implode('" "', preg_split('/[<>"\s]+/', $page)).'"'))->toBe([]);
    expect($this->get("$path/reports/{$log->id}.pdf")->assertOk()->headers->get('Content-Type'))->toBe('application/pdf');
    $this->get("$path/bills/{$r['bill']['id']}.pdf")->assertOk();
    // Not their paper, and not another project's.
    $this->get("$path/bills/{$r['subbill']['id']}.pdf")->assertNotFound();
    $this->post("$path/requests/{$r['client_request']['id']}", ['status' => 'accepted', 'name' => 'মো. আলী', 'note' => 'ঠিক আছে'])->assertRedirect();
    $this->post("$path/requests/{$r['client_request']['id']}", ['status' => 'refused', 'name' => 'x'])->assertRedirect()->assertSessionHas('error');
    $seen = api($me, 'get', "records/{$r['client_request']['id']}")->json('data');
    expect($seen['status'])->toBe('accepted');
    expect(collect(api($me, 'get', "records/{$r['client_request']['id']}/history")->json('data.events'))->pluck('by'))->toContain('মো. আলী');
    api($me, 'get', 'portals')->assertOk()->assertJsonPath('data.portals.0.views', 1);
    api($me, 'delete', "portals/{$made['id']}")->assertOk();
    auth()->logout();
    $this->get($path)->assertNotFound();
});

it('locks a client page after five wrong PINs', function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    $me = builder();
    $made = api($me, 'post', 'portals', ['project_id' => project($me)->id, 'name' => 'x', 'pin' => '4821', 'parts' => ['progress']])->json('data');
    auth()->logout();
    $path = parse_url($made['url'], PHP_URL_PATH);
    foreach (range(1, 5) as $n) {
        $this->post($path, ['pin' => '1111'])->assertSessionHasErrors('pin');
    }
    $this->post($path, ['pin' => '4821'])->assertSessionHasErrors('pin');
    $this->travel(16)->minutes();
    $this->post($path, ['pin' => '4821'])->assertSessionHasNoErrors();
    // A package without the page closes it.
    $me->update(['access' => licence()]);
    $this->get($path)->assertNotFound();
});

it('lets a program in with a key, and only where a key may go', function () {
    $w = works();
    $made = api($w['owner'], 'post', 'keys', ['name' => 'ERP', 'can_write' => false])->assertCreated()->json('data');
    $ask = function (string $method, string $path, array $data = []) use (&$made): TestResponse {
        auth()->forgetGuards();

        return test()->json($method, "/api/v1/$path", $data, ['Authorization' => "Bearer {$made['token']}", 'Idempotency-Key' => (string) Str::uuid()]);
    };
    auth()->logout();
    $ask('get', 'records?kind=expense')->assertOk()->assertJsonCount(1, 'data.items');
    $ask('get', 'figures/profit')->assertOk();
    $new = ['kind' => 'party', 'data' => ['name' => 'নতুন', 'type' => 'supplier'], 'lines' => []];
    $ask('post', 'records', $new)->assertForbidden();
    foreach (['me', 'keys', 'company', 'options', 'exports', 'notifications', 'company/members'] as $closed) {
        $ask('get', $closed)->assertForbidden();
    }
    $ask('post', 'auth/logout')->assertForbidden();
    $first = $made;
    $made = api($w['owner'], 'post', 'keys', ['name' => 'ERP 2', 'can_write' => true])->json('data');
    auth()->logout();
    $ask('post', 'records', $new)->assertCreated();
    expect(DB::table('api_keys')->where('id', $made['id'])->value('token_hash'))->not->toContain($made['token']);
    api($w['owner'], 'delete', "keys/{$made['id']}")->assertOk();
    auth()->logout();
    $ask('get', 'records?kind=expense')->assertUnauthorized();
    // A smaller package has no keys.
    $made = $first;
    $w['owner']->update(['access' => licence()]);
    $ask('get', 'records?kind=expense')->assertForbidden();
});

it('tells a program about a change with a signed message, and tries again', function () {
    app()->instance('site-log.resolver', fn (string $host): string => $host === 'inside.example.com' ? '10.0.0.5' : '93.184.216.34');
    $me = builder();
    foreach (['http://example.com/x', 'https://inside.example.com/x', 'https://127.0.0.1/x', 'https://example.com:8443/x'] as $bad) {
        api($me, 'post', 'webhooks', ['url' => $bad, 'events' => ['record.created']])->assertUnprocessable();
    }
    $made = api($me, 'post', 'webhooks', ['url' => 'https://example.com/hook', 'events' => ['record.created']])->assertCreated()->json('data');
    $answers = [500, 200];
    $sent = [];
    Http::fake(function (Request $request) use (&$answers, &$sent) {
        $sent[] = $request;

        return Http::response('', array_shift($answers) ?? 200);
    });
    record($me, 'party', null, ['name' => 'গোপন নাম', 'type' => 'supplier']);
    // Without a queue the second try comes at once.
    expect($sent)->toHaveCount(2);
    $body = $sent[0]->body();
    expect($sent[0]->header('X-SiteLog-Signature')[0])->toBe('sha256='.hash_hmac('sha256', $sent[0]->header('X-SiteLog-Timestamp')[0].'.'.$body, $made['secret']))
        ->and(json_decode($body, true)['event'])->toBe('record.created')->and($body)->not->toContain('গোপন নাম');
    within($me, fn () => expect(WebhookDelivery::query()->first()->only(['status', 'attempts', 'answer']))->toEqual(['status' => 'done', 'attempts' => 2, 'answer' => 200]));
    api($me, 'get', 'webhooks')->assertOk()->assertJsonPath('data.deliveries.0.status', 'done')->assertJsonPath('data.webhooks.0.last_status', 200);
    api($me, 'patch', "webhooks/{$made['id']}", ['active' => false])->assertOk();
    record($me, 'party', null, ['name' => 'আরেকজন', 'type' => 'supplier']);
    expect($sent)->toHaveCount(2);
    api($me, 'delete', "webhooks/{$made['id']}")->assertOk();
    within($me, fn () => expect(Webhook::query()->count())->toBe(0));
});

it('remembers a browser for notifications, only at the push services we know', function () {
    $me = owner();
    expect(strlen(api($me, 'get', 'push-key')->assertOk()->json('data.public_key')))->toBeGreaterThan(80);
    $device = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM', 'auth' => 'tBHItJI5svbpez7KI4CCXg'];
    api($me, 'post', 'push-devices', $device)->assertCreated();
    api($me, 'post', 'push-devices', ['endpoint' => 'https://evil.example.com/x'] + $device)->assertUnprocessable();
    expect(DB::table('push_devices')->count())->toBe(1);
    // The address of a phone is private, so it is not readable in the database.
    expect(DB::table('push_devices')->value('subscription'))->not->toContain('googleapis');
    api($me, 'delete', 'push-devices', ['endpoint' => $device['endpoint']])->assertOk();
    expect(DB::table('push_devices')->count())->toBe(0);
});

it('keeps a marked copy beside the photo, which never changes', function () {
    $me = owner();
    $site = project($me);
    $log = newLog($me, $site);
    $photo = upload($me, $log, 'photo', jpeg())->json('data.photo');
    $before = within($me, fn () => Photo::query()->find($photo['id'])->only(['path', 'sha256', 'bytes']));
    $shapes = json_encode([['type' => 'arrow', 'x1' => 0.1, 'y1' => 0.1, 'x2' => 0.5, 'y2' => 0.5]]);
    $marked = form($me, "photos/{$photo['id']}/marks", ['file' => sheet(jpeg(1200, 900, 'ff0000'), 'x.jpg'), 'shapes' => $shapes])->assertCreated();
    expect($marked->json('data.marked'))->toBeTrue()->and(within($me, fn () => Photo::query()->find($photo['id'])->only(['path', 'sha256', 'bytes'])))->toBe($before);
    api($me, 'get', "photos/{$photo['id']}/marks")->assertOk()->assertJsonPath('data.shapes.0.type', 'arrow');
    api($me, 'get', "photos/{$photo['id']}/marked")->assertOk();
    $path = within($me, fn () => Photo::query()->find($photo['id'])->marked_path);
    form($me, "photos/{$photo['id']}/marks", ['file' => sheet(jpeg(), 'x.jpg'), 'shapes' => '[]'])->assertCreated();
    expect(Storage::disk('local')->exists($path))->toBeFalse();
    api($me, 'get', 'timeline?project_id='.$site->id)->assertOk()->assertJsonPath('data.items.0.marked', true)->assertJsonPath('data.items.0.date', $log->log_date->toDateString());
    api(owner(), 'get', 'timeline?project_id='.$site->id)->assertNotFound();
    api($me, 'delete', "photos/{$photo['id']}/marks")->assertOk()->assertJsonPath('data.marked', false);
    form($me, "photos/{$photo['id']}/marks", ['file' => sheet('not a photo', 'x.jpg'), 'shapes' => '[]'])->assertUnprocessable();
});

it('reads a BOQ from Excel or CSV and keeps the rows the person chose', function () {
    $me = builder();
    $site = project($me);
    $csv = "\xEF\xBB\xBFItem No,Description of item,Unit,Quantity,Rate\n1.1,Earth work in excavation,cum,120,150\n1.2,\"Brick flat soling, single layer\",sqm,80,520\n";
    $read = form($me, 'boq/read', ['file' => sheet($csv, 'boq.csv')])->assertOk()->json('data');
    expect($read['rows'])->toHaveCount(3)->and($read['head'])->toBe(0)->and($read['columns']['about'])->toBe(1)->and($read['columns']['qty'])->toBe(3)->and($read['columns']['rate'])->toBe(4);
    $rows = array_map(fn (array $row): array => ['item_no' => (string) $row[0], 'about' => $row[1], 'unit' => $row[2], 'qty' => $row[3], 'rate' => $row[4]], array_slice($read['rows'], 1));
    api($me, 'post', "projects/{$site->id}/boq", ['rows' => $rows])->assertCreated()->assertJsonPath('data.made', 2);
    expect(within($me, fn () => Record::query()->where('kind', 'boq')->sum('amount')))->toEqual(120 * 150 + 80 * 520);
    // One bad row and nothing is kept.
    $rows[1]['qty'] = 'অনেক';
    api($me, 'post', "projects/{$site->id}/boq", ['rows' => $rows])->assertUnprocessable();
    expect(within($me, fn () => Record::query()->where('kind', 'boq')->count()))->toBe(2);
    form($me, 'boq/read', ['file' => sheet('%PDF-1.7', 'x.pdf')])->assertUnprocessable();
});

it('fills an empty schedule with a ready plan', function () {
    $me = owner();
    $site = project($me);
    $names = api($me, 'get', 'templates')->assertOk()->json('data.projects');
    foreach ($names as $name) {
        $one = project($me);
        expect(api($me, 'post', "projects/{$one->id}/template", ['template' => $name['value'], 'starts' => '2027-01-01'])->assertCreated()->json('data.made'))->toBeGreaterThan(10);
        api($me, 'post', "projects/{$one->id}/template", ['template' => $name['value'], 'starts' => '2027-01-01'])->assertConflict();
    }
    api($me, 'post', "projects/{$site->id}/template", ['template' => 'nothing', 'starts' => '2027-01-01'])->assertNotFound();
});

it('reads the weather of a site and says what kind of day it was', function () {
    $me = owner();
    $site = project($me, ['latitude' => 23.7925, 'longitude' => 90.4078]);
    project($me);
    $hours = [];
    foreach (range(0, 11) as $n) {
        $hours[] = ['time' => now()->startOfDay()->addHours($n)->toIso8601ZuluString(), 'data' => ['instant' => ['details' => ['air_temperature' => 24 + $n % 5, 'wind_speed' => 3]], 'next_1_hours' => ['summary' => ['symbol_code' => $n < 4 ? 'rain' : 'cloudy'], 'details' => ['precipitation_amount' => $n < 4 ? 4 : 0]]]];
    }
    Http::fake(['api.met.no/*' => Http::response(['properties' => ['timeseries' => $hours]])]);
    expect(app(Weather::class)->fetchAll())->toBe(1);
    // Rounded, so the exact place of the site stays with us.
    Http::assertSent(fn (Request $request): bool => $request['lat'] === 23.79 && $request['lon'] === 90.41 && str_contains($request->header('User-Agent')[0], 'Site-Log'));
    $day = now()->timezone('Asia/Dhaka')->startOfDay();
    $days = api($me, 'get', "weather?project_id={$site->id}&from={$day->subDay()->toDateString()}&to={$day->addDay()->toDateString()}")->assertOk()->json('data.days');
    expect(array_sum(array_column($days, 'rain')))->toEqual(16)->and(collect($days)->firstWhere('rain', '>', 0)['condition'])->toBe('rain');
    // No answer changes nothing, and never stops the round.
    app()->instance(Source::class, new class implements Source
    {
        public function hours(float $latitude, float $longitude): array
        {
            throw new RuntimeException('silent');
        }
    });
    expect(app()->make(Weather::class)->fetchAll())->toBe(0)->and(within($me, fn () => WeatherDay::query()->count()))->toBe(count($days))->and(app(MetNorway::class))->toBeObject();
});

it('reminds people in time, each thing once', function () {
    $w = works();
    $me = $w['owner'];
    Mail::fake();
    within($me, fn () => Notification::query()->delete());
    within($me, fn () => app(Reminders::class)->morning());
    $what = within($me, fn () => Notification::query()->where('user_id', $me->id)->where('type', 'alert')->get()->map(fn (Notification $one): string => $one->data['what'])->all());
    expect($what)->toContain('security_expires', 'document_expires', 'cheque_due', 'instalment_due', 'fuel_high', 'service_due');
    foreach (api($me, 'get', 'notifications')->assertOk()->json('data.items') as $one) {
        expect($one['text_bn'].$one['text_en'])->not->toContain('records.')->not->toMatch('/:[a-z]/');
    }
    within($me, fn () => app(Reminders::class)->morning());
    expect(within($me, fn () => Notification::query()->where('user_id', $me->id)->count()))->toBe(count($what));
    // A viewer hears nothing about money.
    expect($what)->not->toContain('missing_log');
});

it('says in the evening which site has no log', function () {
    $me = owner();
    [$quiet, $new] = [project($me), project($me)];
    approved($me, $quiet, ['date' => now('Asia/Dhaka')->subDay()->toDateString()]);
    $this->travelTo(now('Asia/Dhaka')->setTime(18, 0));
    Remind::everyone('evening');
    $alerts = fn (): array => within($me, fn () => Notification::query()->where('type', 'alert')->get()->map(fn (Notification $one): string => $one->data['title'])->all());
    expect($alerts())->toBe([]);
    $this->travelTo(now('Asia/Dhaka')->setTime(19, 5));
    Remind::everyone('evening');
    Remind::everyone('evening');
    expect($alerts())->toHaveCount(1)->and($alerts()[0])->toContain($quiet->code);
});

it('mails the reports of a week to the people chosen', function () {
    $me = builder();
    $site = project($me);
    approved($me, $site, ['date' => now('Asia/Dhaka')->subDay()->toDateString()]);
    within($me, fn () => app(Options::class)->set(['mail_weekly' => ['boss@example.com']]));
    Mail::shouldReceive('raw')->once()->andReturnNull();
    Remind::everyone('weekly');
});

it('reads a receipt and a delivery note into a form, and saves nothing', function () {
    $w = works();
    $me = $w['owner'];
    api($me, 'patch', 'me', ['ai_consent' => true])->assertOk();
    $expense = form($me, 'papers/read', ['kind' => 'expense', 'file' => sheet(jpeg(), 'r.jpg')])->assertOk()->json('data');
    expect($expense['data'])->toMatchArray(['date' => '2026-12-20', 'amount' => 26000, 'voucher' => 'CH-1042', 'party' => $w['r']['supplier']['id']])->and($expense['check'])->toBe([]);
    $grn = form($me, 'papers/read', ['kind' => 'grn', 'file' => sheet(jpeg(), 'r.jpg')])->assertOk()->json('data');
    expect($grn['lines']['items'][0])->toMatchArray(['item' => $w['r']['item']['id'], 'qty' => 50, 'rate' => 520]);
    expect(DB::table('records')->where('kind', 'expense')->count())->toBe(1)->and((float) DB::table('paper_reads')->sum('cost_usd'))->toBeGreaterThan(0);
    Fake::$next['paper'] = [['supplier' => 'অচেনা দোকান', 'number' => null, 'date' => '2099-01-01', 'truck' => null, 'total' => null, 'confidence' => 0.4, 'items' => []]];
    $unsure = form($me, 'papers/read', ['kind' => 'expense', 'file' => sheet(jpeg(), 'r.jpg')])->assertOk()->json('data');
    expect($unsure['data'])->not->toHaveKey('amount')->not->toHaveKey('date')->and($unsure['check'])->toBe(['supplier', 'date', 'total', 'items']);
});

it('adds what was said later to the rows that are there', function () {
    $me = owner();
    $log = drafted($me, project($me));
    $items = logOf($me, $log->id)['items'];
    // The person put a number right and took a row away.
    $row = $items['manpower'][0];
    api($me, 'patch', "items/{$row['id']}", ['data' => ['count' => 9] + $row['data'], 'lock_version' => $row['lock_version']])->assertOk();
    api($me, 'delete', "items/{$items['issues'][0]['id']}", ['lock_version' => $items['issues'][0]['lock_version']])->assertOk();
    $empty = array_fill_keys(Sections::names(), []);
    Fake::$next['extract'] = [['log_type' => 'normal', 'no_work_reason' => Schemas::UNKNOWN, 'summary' => 'বিকেলে ইট এসেছে।', 'weather' => ['condition' => Schemas::UNKNOWN, 'note' => null, 'hours_lost' => null], ...$empty,
        'materials' => [['name' => 'ইট', 'received' => 2000, 'used' => null, 'unit' => 'pcs', 'supplier' => null, 'note' => null, 'source' => 'V1', 'start_ms' => 0, 'end_ms' => 3000, 'spoken' => 'দুই হাজার ইট', 'confidence' => 0.9, 'needs_check' => false]], 'photos' => [], 'open_questions' => []]];
    upload($me, $log, 'voice', mp3(20))->assertOk();
    api($me, 'post', "logs/{$log->id}/process")->assertStatus(202);
    $after = logOf($me, $log->id);
    $last = collect(Fake::$calls)->where('step', 'extract')->last()['input']['material'];
    expect($last->voices)->toHaveCount(1);
    expect($after['items']['manpower'])->toHaveCount(2)->and($after['items']['manpower'][0]['data']['count'])->toBe(9)->and($after['items']['issues'])->toBe([])
        ->and(array_column(array_column($after['items']['materials'], 'data'), 'name'))->toBe(['সিমেন্ট', 'ইট'])->and($after['summary_bn'])->toContain('ছাদ ঢালাই')->toContain('ইট এসেছে');
    expect(within($me, fn () => AiRun::query()->where('step', 'extract')->count()))->toBe(2);
});

it('gives the books and papers with the export of the company', function () {
    $w = works();
    $id = api($w['owner'], 'post', 'exports')->assertCreated()->json('data.id');
    $files = collect(api($w['owner'], 'get', 'exports')->json('data.exports'))->firstWhere('id', $id)['files'];
    $names = '';
    foreach (array_keys($files) as $n) {
        $zip = new ZipArchive;
        $zip->open(api($w['owner'], 'get', "exports/$id/files/".($n + 1))->assertOk()->baseResponse->getFile()->getPathname());
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names .= $zip->getNameIndex($i).' ';
            if ($zip->getNameIndex($i) === 'records/expense.json') {
                expect(json_decode($zip->getFromIndex($i), true))->toHaveCount(1);
            }
        }
    }
    expect($names)->toContain('records/expense.json')->toContain('.xlsx');
});

it('opens every page of the works', function () {
    $w = works();
    [$me, $site, $r] = [$w['owner'], $w['project'], $w['r']];
    foreach (['menu', 'areas/money', "areas/schedule?project_id={$site->id}", 'overview', "projects/{$site->id}", 'books/expense', "records/{$r['bill']['id']}", "drawings/{$r['drawing']['id']}", 'figures/profit', "figures/boq?project_id={$site->id}", 'figures/boq?project_id=x', 'schedule', 'attendance', 'calculator', 'boq/import', 'timeline', 'connect'] as $page) {
        expect($this->actingAs($me)->get("/$page")->status())->toBe(200, $page);
    }
    $this->actingAs($me)->get('/books/nothing')->assertNotFound();
    $this->actingAs($me)->get('/figures/nothing')->assertNotFound();
    $viewer = member($me, 'viewer', [$site]);
    $this->actingAs($viewer)->get('/connect')->assertForbidden();
    $this->actingAs($viewer)->get('/figures/profit')->assertForbidden();
    // The menu holds nothing that would be refused, and keeps its one order.
    $areas = fn ($user) => array_column($this->actingAs($user)->get('/today')->viewData('page')['props']['company']['areas'], 'area');
    expect($areas($me))->toBe(Kinds::AREAS);
    foreach (Kinds::AREAS as $area) {
        $this->actingAs($viewer)->get("/areas/$area")->assertStatus(in_array($area, $areas($viewer), true) ? 200 : 403);
    }
    $this->actingAs($me)->get('/areas/nothing')->assertNotFound();
    // A small package sees what the report is about, and not an error.
    $small = owner(licence(['plan' => 'starter']));
    $this->actingAs($small)->get('/figures/profit')->assertOk();
});

it('puts the schedule, the BOQ and the bills into the monthly report, and keeps the bills from those without money rights', function () {
    $w = works();
    [$me, $site] = [$w['owner'], $w['project']];
    approved($me, $site);
    $day = now('Asia/Dhaka');
    $made = api($me, 'post', "projects/{$site->id}/summary-reports", ['type' => 'monthly', 'from' => $day->startOfMonth()->toDateString(), 'to' => $day->toDateString(), 'language' => 'bn'])->assertSuccessful()->json('data');
    $content = within($me, fn () => Report::query()->find($made['id']));
    expect($content->status)->toBe('ready')->and($content->has_money)->toBeTrue()->and($content->content['bills'][0]['paper'])->toBe('RA-0001')->and($content->content['schedule'])->toHaveCount(2)->and($content->content['boq'][0]['done'])->toEqual(250);
    $engineer = member($me, 'engineer', [$site]);
    api($engineer, 'get', "reports/{$made['id']}")->assertNotFound();
    $this->actingAs($engineer)->get('/summaries');
    api($me, 'get', "reports/{$made['id']}/file")->assertOk();
    // The plan for two weeks says which goods the work needs.
    $goods = collect(figure($w, 'lookahead', ['project_id' => $site->id])['tables'])->first(fn (array $table): bool => isset($table['rows'][0]['needed']));
    expect($goods['rows'][0]['needed'])->toBeGreaterThan(0);
});
