<?php

use App\Models\CompanyProfile;
use App\Models\DailyLog;
use App\Models\LogItem;
use App\Models\Photo;
use App\Models\Project;
use App\Models\Report;
use App\Models\Signatory;
use App\Models\User;
use App\Modules\Reports\Pdf;
use App\Support\Files;
use Illuminate\Support\Facades\Storage;

/** A normal day with every section filled and this many photos, without AI. @param array<string, mixed> $data */
function fullDay(User $owner, Project $project, int $photos = 0, array $data = [], int $rows = 3): DailyLog
{
    $log = newLog($owner, $project, $data + ['manual' => true]);

    return within($owner, function () use ($log, $photos, $rows): DailyLog {
        $log = DailyLog::query()->findOrFail($log->id);
        $lists = [
            'work_done' => ['activity' => 'তৃতীয় তলার কলাম ঢালাই ও শাটারিং', 'location' => 'গ্রিড সি-৪ থেকে সি-৯', 'quantity' => 350.5, 'unit' => 'sft', 'progress_percent' => 60, 'status' => 'in_progress'],
            'manpower' => ['trade' => 'রাজমিস্ত্রি', 'count' => 8, 'hours' => 8, 'contractor' => 'মেসার্স ভাই ভাই'],
            'equipment' => ['name' => 'কংক্রিট মিক্সার', 'count' => 1, 'hours' => 4, 'condition' => 'broken'],
            'materials' => ['name' => 'সিমেন্ট', 'received' => 120, 'used' => 85, 'unit' => 'bag', 'supplier' => 'আকিজ', 'note' => 'শুকনো জায়গায় রাখা'],
            'issues' => ['type' => 'delay', 'description' => 'বৃষ্টির কারণে দুই ঘণ্টা কাজ বন্ধ ছিল', 'impact' => 'ঢালাই পিছিয়েছে', 'action' => 'ত্রিপল আনা হয়েছে', 'owner' => 'সাইট ইঞ্জিনিয়ার'],
            'safety' => ['type' => 'toolbox_talk', 'description' => 'হেলমেট ও সেফটি বেল্ট নিয়ে আলোচনা', 'action' => null],
            'visitors' => ['name' => 'প্রকৌশলী করিম', 'organisation' => 'কনসালট্যান্ট', 'purpose' => 'রড পরীক্ষা', 'instruction' => 'ঢালাইয়ের আগে রডের ছবি রাখতে হবে'],
            'next_day' => ['plan' => 'বিমের শাটারিং শুরু', 'needs' => 'আরও দুইজন কাঠমিস্ত্রি'],
        ];
        foreach ($lists as $section => $row) {
            for ($n = 1; $n <= $rows; $n++) {
                LogItem::query()->create(['daily_log_id' => $log->id, 'section' => $section, 'position' => $n, 'data' => $row, 'source_type' => 'user']);
            }
        }
        for ($n = 1; $n <= $photos; $n++) {
            $path = app(Files::class)->put('photos', 'jpg', $bytes = jpeg($n % 4 === 0 ? 1200 : 1600, $n % 4 === 0 ? 1600 : 1200));
            Photo::query()->create(['daily_log_id' => $log->id, 'position' => $n, 'path' => $path, 'thumb_path' => $path, 'bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes), 'width' => $n % 4 === 0 ? 1200 : 1600, 'height' => $n % 4 === 0 ? 1600 : 1200,
                'caption_bn' => "ছাদের রডের কাজ দেখা যাচ্ছে $n", 'taken_at' => now()->subHours(3), 'include_in_report' => true]);
        }
        $log->update(['summary_bn' => 'তৃতীয় তলার কলাম ঢালাই চলছে। বৃষ্টির কারণে দুই ঘণ্টা কাজ বন্ধ ছিল।', 'weather' => 'rain', 'hours_lost' => 2]);

        return $log->fresh();
    });
}

function approve(User $user, DailyLog $log): DailyLog
{
    api($user, 'post', "logs/{$log->id}/approve", ['lock_version' => $log->fresh()->lock_version])->assertOk();

    return $log->fresh();
}

/** The finished report record and its bytes. @return array{Report, string} */
function reportOf(User $user, DailyLog $log, string $language = 'bn', array $more = []): array
{
    $id = api($user, 'post', "logs/{$log->id}/reports", ['language' => $language] + $more)->assertCreated()->json('data.id');
    $report = Report::query()->withoutGlobalScope('company')->findOrFail($id);
    expect($report->status)->toBe('ready', (string) $report->problem);

    return [$report, Storage::disk('local')->get($report->path)];
}

/** Keeps a picture of the first pages when somebody wants to look: SITELOG_KEEP=/tmp/x */
function keep(string $name, string $pdf): void
{
    if (is_string($folder = getenv('SITELOG_KEEP')) && $folder !== '') {
        file_put_contents("$folder/$name.pdf", $pdf);
    }
}

it('draws a daily report with any number of photos', function (int $photos, int $most): void {
    $owner = owner();
    $log = approve($owner, fullDay($owner, project($owner, ['client' => 'গৃহায়ন কর্তৃপক্ষ', 'location' => 'মিরপুর ১২, ঢাকা', 'consultant' => 'শেলটেক']), $photos));
    memory_reset_peak_usage();
    $before = memory_get_usage();
    [$report, $pdf] = reportOf($owner, $log);
    keep("photos-$photos", $pdf);
    expect(substr($pdf, 0, 5))->toBe('%PDF-')->and($report->pages)->toBeLessThanOrEqual($most)->and($report->bytes)->toBe(strlen($pdf))
        ->and(substr_count($pdf, '/Subtype /Image'))->toBe($photos)
        ->and((memory_get_peak_usage() - $before) / 1048576)->toBeLessThan(100);
})->with([[0, 3], [1, 3], [10, 5], [30, 11]]);

it('gives the same file for the same content and a new one for new content', function (): void {
    $owner = owner();
    $log = approve($owner, fullDay($owner, $project = project($owner)));
    [$one] = reportOf($owner, $log);
    [$two] = reportOf($owner, $log);
    expect($two->id)->toBe($one->id)->and($two->path)->toBe($one->path);

    within($owner, fn () => CompanyProfile::query()->first()->update(['footer' => 'নতুন ফুটার']));
    [$three] = reportOf($owner, $log);
    expect($three->id)->not->toBe($one->id);
    // The first one is still there as it was.
    api($owner, 'get', "reports/{$one->id}/file")->assertOk();
});

it('draws a day without work', function (): void {
    $owner = owner();
    $log = approve($owner, newLog($owner, project($owner), ['log_type' => 'no_work', 'no_work_reason' => 'weather']));
    foreach (['bn', 'en'] as $language) {
        [$report, $pdf] = reportOf($owner, $log, $language);
        keep("no-work-$language", $pdf);
        expect($report->pages)->toBe(1);
    }
});

it('marks what nobody approved as a draft and keeps the signature off it', function (): void {
    $owner = owner();
    $log = fullDay($owner, project($owner));
    within($owner, function (): void {
        $png = function (): string {
            $image = imagecreatetruecolor(300, 120);
            imagesavealpha($image, true);
            imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
            imagesetthickness($image, 5);
            imagearc($image, 150, 60, 220, 70, 20, 320, imagecolorallocate($image, 20, 40, 140));
            ob_start();
            imagepng($image);

            return (string) ob_get_clean();
        };
        foreach (Signatory::SLOTS as $slot) {
            Signatory::query()->updateOrCreate(['slot' => $slot], ['name' => 'মোঃ আব্দুল্লাহ আল মামুন', 'title' => 'প্রকল্প ব্যবস্থাপক', 'signature_path' => app(Files::class)->put('brand', 'png', $png())]);
        }
        CompanyProfile::query()->first()->update(['seal_path' => app(Files::class)->put('brand', 'png', $png()), 'logo_path' => app(Files::class)->put('brand', 'png', $png()), 'photo_date_stamp' => true]);
    });
    [$draft, $pdf] = reportOf($owner, $log);
    keep('draft', $pdf);
    expect($draft->draft)->toBeTrue()->and(substr_count($pdf, '/Subtype /Image'))->toBeLessThanOrEqual(2);
    api($owner, 'post', "reports/{$draft->id}/share-links")->assertStatus(409);
    $this->get(route('verify', $draft->verification_hash))->assertNotFound();

    [$real, $signed] = reportOf($owner, approve($owner, $log));
    keep('signed', $signed);
    expect($real->draft)->toBeFalse()->and($real->id)->not->toBe($draft->id)->and(substr_count($signed, '/Subtype /Image'))->toBeGreaterThan(substr_count($pdf, '/Subtype /Image'));
});

it('writes the date on the copy in the report and leaves the photo clean', function (): void {
    $owner = owner();
    $log = fullDay($owner, project($owner), 1, [], 1);
    within($owner, fn () => CompanyProfile::query()->first()->update(['photo_date_stamp' => true]));
    $photo = within($owner, fn () => Photo::query()->first());
    $before = Storage::disk('local')->get($photo->path);
    [, $stamped] = reportOf($owner, approve($owner, $log));
    keep('stamped', $stamped);
    expect(Storage::disk('local')->get($photo->path))->toBe($before)->and(str_contains($stamped, $before))->toBeFalse()->and(glob(sys_get_temp_dir().'/stamp-*'))->toBe([]);
});

it('holds very long names and many rows', function (): void {
    $owner = owner();
    $long = str_repeat('বঙ্গবন্ধু শেখ মুজিব সড়ক সংলগ্ন ', 5);
    within($owner, fn () => CompanyProfile::query()->first()->update(['name_bn' => $long, 'address_bn' => $long]));
    $log = fullDay($owner, project($owner, ['name_bn' => $long, 'client' => $long, 'code' => 'A VERY/LONG-CODE']), 0, [], 40);
    [$report, $pdf] = reportOf($owner, approve($owner, $log));
    keep('long', $pdf);
    expect($report->pages)->toBeGreaterThan(5)->toBeLessThan(25)->and($report->file_name)->toStartWith('A-VERY-LONG-CODE_');
});

it('makes a second revision and says on the first that a newer one exists', function (): void {
    $owner = owner();
    $log = approve($owner, fullDay($owner, project($owner), 1));
    [$first] = reportOf($owner, $log);
    $this->get(route('verify', $first->verification_hash))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('বৈধ / Valid')->assertDontSee('রাজমিস্ত্রি')->assertDontSee('সিমেন্ট')->assertDontSee('ছাদের রডের কাজ');

    api($owner, 'post', "logs/{$log->id}/reopen", ['lock_version' => $log->lock_version, 'reason' => 'সংখ্যা ভুল ছিল'])->assertOk();
    // A photo of an approved report stays on the disk when it leaves the open log.
    $photo = within($owner, fn () => Photo::query()->first());
    api($owner, 'delete', "photos/{$photo->id}")->assertOk();
    Storage::disk('local')->assertExists($photo->path);
    $log = approve($owner, $log);
    [$second] = reportOf($owner, $log);
    expect($second->revision)->toBe(2)->and($second->file_name)->toContain('_R2_bn.pdf');
    [$old] = reportOf($owner, $log, 'bn', ['revision' => 1]);
    expect($old->id)->toBe($first->id);
    $this->get(route('verify', $first->verification_hash))->assertSee('R2')->assertDontSee('বৈধ / Valid');
    $this->get(route('verify', $second->verification_hash))->assertSee('বৈধ / Valid');

    api($owner, 'post', "reports/{$second->id}/revoke")->assertOk();
    $this->get(route('verify', $second->verification_hash))->assertSee('বাতিল / Revoked');
    api($owner, 'post', "logs/{$log->id}/reports", ['language' => 'bn'])->assertStatus(410);
    $this->get('/verify/'.str_repeat('x', 43))->assertNotFound();
});

it('stops a share link that ended, was taken back or belongs to a revoked report', function (): void {
    $owner = owner();
    [$report] = reportOf($owner, approve($owner, fullDay($owner, project($owner))));
    $share = fn (int $days = 30): array => api($owner, 'post', "reports/{$report->id}/share-links", ['days' => $days])->assertCreated()->json('data');
    [$short, $taken, $kept] = [$share(1), $share(), $share()];
    expect(DB::table('share_links')->pluck('token_hash')->contains(basename($short['url'])))->toBeFalse();
    api($owner, 'delete', "share-links/{$taken['id']}")->assertOk();
    $this->get($taken['url'])->assertNotFound();
    $this->get($taken['url'].'/report.pdf')->assertNotFound();
    $this->travel(2)->days();
    $this->get($short['url'])->assertNotFound();
    $this->get($kept['url'])->assertOk();
    api($owner, 'post', "reports/{$report->id}/revoke")->assertOk();
    $this->get($kept['url'])->assertNotFound();
    $this->post($kept['url'].'/acknowledge', ['name' => 'Karim'])->assertNotFound();
});

it('adds approved days up for a week and a month', function (): void {
    $owner = owner();
    $project = project($owner);
    $day = fn (int $ago): string => now('Asia/Dhaka')->subDays($ago)->toDateString();
    foreach ([5, 4, 3] as $ago) {
        approve($owner, fullDay($owner, $project, 3, ['date' => $day($ago)], 1));
    }
    approve($owner, newLog($owner, $project, ['date' => $day(2), 'log_type' => 'no_work', 'no_work_reason' => 'weather']));
    // Not approved, so it does not count.
    fullDay($owner, $project, 0, ['date' => $day(1)]);

    foreach ([['weekly', 6], ['monthly', 30]] as [$type, $back]) {
        $id = api($owner, 'post', "projects/{$project->id}/summary-reports", ['type' => $type, 'from' => $day($back), 'to' => $day(0), 'language' => 'bn'])->assertCreated()->json('data.id');
        $report = Report::query()->withoutGlobalScope('company')->findOrFail($id);
        keep($type, Storage::disk('local')->get($report->path));
        expect($report->status)->toBe('ready')->and($report->file_name)->toEndWith("{$day($back)}_to_{$day(0)}_summary_bn.pdf")
            ->and($report->content['days'])->toMatchArray(['calendar' => $back + 1, 'logs' => 4, 'worked' => 3, 'no_work' => 1, 'weather' => 1, 'hours_lost' => 6])
            ->and($report->content['people'][0])->toMatchArray(['trade' => 'রাজমিস্ত্রি', 'days' => 24])
            ->and($report->content['materials'][0])->toMatchArray(['received' => 360, 'used' => 255, 'balance' => 105])
            ->and($report->content['issues'])->toHaveCount(1)->and($report->content['photos'])->toHaveCount(8);
    }
    api($owner, 'post', "projects/{$project->id}/summary-reports", ['type' => 'weekly', 'from' => $day(8), 'to' => $day(0), 'language' => 'bn'])->assertStatus(422);
    $owner->update(['access' => licence(limits: ['summary_reports' => false])]);
    api($owner, 'post', "projects/{$project->id}/summary-reports", ['type' => 'weekly', 'from' => $day(6), 'to' => $day(0), 'language' => 'bn'])->assertStatus(403)->assertJsonPath('error.code', 'FEATURE_NOT_IN_PLAN');
});

it('says so when a PDF could not be built, and builds it on the next request', function (): void {
    $owner = owner();
    $log = approve($owner, fullDay($owner, project($owner)));
    View::composer('pdf.daily', fn () => throw new RuntimeException('no paper'));
    $id = api($owner, 'post', "logs/{$log->id}/reports", ['language' => 'bn'])->assertCreated()->assertJsonPath('data.status', 'failed')->json('data.id');
    api($owner, 'get', "reports/$id/file")->assertStatus(409);
    app('events')->forget('composing: pdf.daily');
    expect(reportOf($owner, $log)[0]->id)->toBe($id);
});

it('has a test page for the host', fn () => expect(app(Pdf::class)->test())->toStartWith('%PDF-'));

it('writes a WhatsApp message with a share address of this app only', function (): void {
    $user = owner();
    $log = approved($user, project($user));
    $link = route('share', 'abcDEF123');
    $text = api($user, 'get', "logs/{$log->id}/whatsapp-summary?lang=bn&link=".urlencode($link))->assertOk()->json('data.text');
    expect($text)->toContain($link)->toContain('মোট জনবল');
    api($user, 'get', "logs/{$log->id}/whatsapp-summary?lang=bn&link=".urlencode('https://example.com/s/x'))->assertUnprocessable();
});
