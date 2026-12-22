<?php

use App\Models\DailyLog;
use App\Models\Report;
use App\Modules\Billing\Quota;
use Illuminate\Support\Facades\Storage;

it('takes a day on site from the voice to a shared PDF', function (): void {
    $owner = owner();
    $project = project($owner, ['code' => 'GHB', 'glossary_terms' => ['গ্রিড সি-৪']]);
    $engineer = member($owner, 'engineer', [$project]);

    $log = newLog($engineer, $project);
    expect($log->status)->toBe('draft')->and($log->number)->toBe(1);
    upload($engineer, $log, 'voice', mp3(26))->assertOk()->assertJsonPath('data.voice_note.duration_ms', 25992);
    upload($engineer, $log, 'photo', jpeg())->assertOk()->assertJsonPath('data.photo.width', 1200);

    api($engineer, 'post', "logs/{$log->id}/process")->assertStatus(202);
    $draft = logOf($engineer, $log->id);
    expect($draft['status'])->toBe('review')->and($draft['problem'])->toBeNull()
        ->and($draft['weather'])->toBe('rain')->and($draft['hours_lost'])->toEqual(2)
        ->and(array_column(array_column($draft['items']['manpower'], 'data'), 'count'))->toBe([8, 12])
        ->and($draft['items']['materials'][0]['data']['received'])->toBe(30)->and($draft['items']['materials'][0]['needs_check'])->toBeTrue()
        ->and($draft['items']['work_done'][0]['source'])->toMatchArray(['type' => 'voice', 'start_ms' => 0, 'end_ms' => 6000])
        ->and($draft['items']['work_done'][0]['data']['quantity'])->toBe(350)
        ->and($draft['photos'][0]['caption_bn'])->toBe('ছাদের রডের কাজ দেখা যাচ্ছে')
        ->and($draft['voice_notes'][0]['segments'])->toHaveCount(5);

    api($engineer, 'post', "logs/{$log->id}/approve", ['lock_version' => $draft['lock_version']])->assertForbidden();
    $sent = api($engineer, 'post', "logs/{$log->id}/submit", ['lock_version' => $draft['lock_version']])->assertOk()->json('data');
    expect($sent['status'])->toBe('pending_approval');
    api($owner, 'get', 'notifications')->assertOk()->assertJsonPath('data.items.0.type', 'log_submitted');

    $done = api($owner, 'post', "logs/{$log->id}/approve", ['lock_version' => $sent['lock_version']])->assertOk()->json('data');
    expect($done['status'])->toBe('approved')->and($done['items']['materials'][0]['needs_check'])->toBeFalse();

    foreach (['bn', 'en'] as $language) {
        $report = api($owner, 'post', "logs/{$log->id}/reports", ['language' => $language])->assertCreated()->json('data');
        $report = api($owner, 'get', "reports/{$report['id']}")->assertOk()->json('data');
        expect($report)->toMatchArray(['status' => 'ready', 'draft' => false, 'file_name' => 'GHB_'.now('Asia/Dhaka')->toDateString()."_R1_$language.pdf", 'translated' => true]);
        Storage::disk('local')->assertExists(Report::query()->withoutGlobalScope('company')->find($report['id'])->path);
    }
    // The same content gives the same file.
    expect(api($owner, 'post', "logs/{$log->id}/reports", ['language' => 'en'])->json('data.id'))->toBe($report['id']);

    $share = api($owner, 'post', "reports/{$report['id']}/share-links")->assertCreated()->json('data');
    auth()->logout();
    $this->get($share['url'])->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('GHB');
    $this->get($share['url'].'/report.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->post($share['url'].'/acknowledge', ['name' => 'Karim, Client'])->assertRedirect();
    expect(api($owner, 'get', "reports/{$report['id']}/share-links")->json('data.share_links.0.acknowledgements.0.name'))->toBe('Karim, Client');
    $this->get($report['verify_url'])->assertOk()->assertSee('বৈধ / Valid')->assertDontSee('Mason');

    expect(within($owner, fn () => app(Quota::class)->used(companyOf($owner), Quota::AI_LOGS)))->toBe(1)
        ->and(DailyLog::query()->withoutGlobalScope('company')->count())->toBe(1);
});
