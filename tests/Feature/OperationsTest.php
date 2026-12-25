<?php

use App\Models\Company;
use App\Models\DailyLog;
use App\Models\Export;
use App\Models\Photo;
use App\Models\User;
use App\Models\VoiceNote;
use App\Modules\Billing\Quota;
use App\Modules\System\Backup;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Runs one of the timed jobs by its name. */
function scheduled(string $name): void
{
    test()->artisan('schedule:test', ['--name' => $name])->assertExitCode(0);
}

it('restores a backup exactly, and refuses a wrong key or a damaged file', function (): void {
    config(['sitelog.backup.key' => 'base64:'.base64_encode(random_bytes(32))]);
    $owner = owner();
    approved($owner, project($owner));
    $all = fn (): array => collect(Schema::getTableListing(Schema::getCurrentSchemaListing(), false))->reject(fn (string $t): bool => in_array($t, ['cache', 'cache_locks', 'sessions', 'jobs', 'migrations', 'idempotency_keys'], true))->mapWithKeys(fn (string $t): array => [$t => DB::table($t)->get()->map(fn ($row) => (array) $row)->all()])->all();
    $before = $all();
    $file = app(Backup::class)->run();
    $sealed = Storage::disk('local')->get($file);
    expect($sealed)->not->toContain($owner->email)->not->toContain('daily_logs');

    DB::table('log_items')->delete();
    DB::table('projects')->update(['client' => 'changed']);
    $damaged = $sealed;
    $damaged[200] = chr(ord($damaged[200]) ^ 1);
    foreach (['backups/damaged.bak' => $damaged, 'backups/short.bak' => substr($sealed, 0, 3)] as $name => $bytes) {
        Storage::disk('local')->put($name, $bytes);
        expect(fn () => app(Backup::class)->restore($name))->toThrow(Exception::class);
    }
    // A refused restore changed nothing.
    expect(DB::table('projects')->value('client'))->toBe('changed');
    // SQLite cannot switch its checks off inside the transaction of a test. It can wait with them.
    DB::getDriverName() === 'sqlite' && DB::statement('PRAGMA defer_foreign_keys = ON');
    app(Backup::class)->restore($file);
    expect($all())->toEqual($before);

    config(['sitelog.backup.key' => base64_encode(random_bytes(32))]);
    expect(fn () => app(Backup::class)->restore($file))->toThrow(RuntimeException::class, 'Wrong key');
});

it('raises an alarm when no backup could be made', function (): void {
    config(['sitelog.backup.key' => 'short']);
    expect(app(Backup::class)->run())->toBeNull();
    $this->artisan('backup:run')->assertExitCode(1);
    expect(json_encode(admin('overview')->json('alarms')))->toContain('backup');
});

it('drops old sound but keeps its words, and sound nobody wrote down', function (): void {
    $owner = owner();
    $log = drafted($owner, project($owner));
    $silent = newLog($owner, project($owner));
    upload($owner, $silent, 'voice', mp3(5));
    [$written, $unwritten] = within($owner, fn (): array => [VoiceNote::query()->where('daily_log_id', $log->id)->sole(), VoiceNote::query()->where('daily_log_id', $silent->id)->sole()]);
    $used = fn (): int => within($owner, fn () => app(Quota::class)->used(companyOf($owner), Quota::STORAGE));
    $before = $used();
    $this->travel(89)->days();
    scheduled('clean');
    Storage::disk('local')->assertExists($written->path);
    $this->travel(2)->days();
    scheduled('clean');
    Storage::disk('local')->assertMissing($written->path)->assertExists($unwritten->path);
    expect($written->fresh())->path->toBeNull()->transcript->not->toBeNull()->and($used())->toBe($before - $written->bytes);
    scheduled('clean');
    expect($used())->toBe($before - $written->bytes);
});

it('deletes an account 30 days after the person asked, and an owner takes their company along', function (): void {
    Mail::fake();
    [$owner, $other] = [owner(), owner()];
    $project = project($other);
    $engineer = member($other, 'engineer', [$project]);
    $log = newLog($engineer, $project);
    foreach ([$owner, $engineer] as $user) {
        api($user, 'post', 'me/deletion')->assertSuccessful()->assertJsonPath('data.delete_requested_at', fn ($at) => $at !== null);
    }
    expect(companyOf($owner)->fresh()->delete_requested_at)->not->toBeNull()->and(companyOf($other)->fresh()->delete_requested_at)->toBeNull();
    api($owner, 'delete', 'me/deletion')->assertSuccessful()->assertJsonPath('data.delete_requested_at', null);
    expect(companyOf($owner)->fresh()->delete_requested_at)->toBeNull();
    api($owner, 'post', 'me/deletion')->assertSuccessful();
    // Keeping the company keeps the person who owns it.
    api($owner, 'delete', 'company/deletion')->assertSuccessful();
    expect($owner->fresh()->delete_requested_at)->toBeNull();
    api($owner, 'post', 'me/deletion')->assertSuccessful();
    $this->travel(29)->days();
    scheduled('clean');
    expect(User::query()->count())->toBe(3);
    $this->travel(2)->days();
    scheduled('clean');
    expect(User::query()->pluck('id')->all())->toBe([$other->id])
        ->and(Company::query()->pluck('id')->all())->toBe([$other->current_company_id])
        ->and($log->fresh()->created_by)->toBeNull();
    api($other, 'get', "logs/{$log->id}")->assertSuccessful()->assertJsonPath('data.author', null);
});

it('explains privacy and how to delete an account to anyone, in both languages', function (): void {
    foreach (['privacy' => ['গোপনীয়তা', 'What we keep'], 'delete-account' => ['অ্যাকাউন্ট মুছুন', 'What happens']] as $page => [$bn, $en]) {
        $this->get(route($page))->assertOk()->assertSee(config('brand.name'))->assertDontSee('GeckoX Site Log')->assertSee($bn);
        $this->get(route($page, ['lang' => 'en']))->assertOk()->assertSee($en)->assertDontSee($bn);
    }
});

it('removes a company 30 days after its owner asked, and nothing of another', function (): void {
    [$goes, $stays] = [owner(), owner()];
    foreach ([$goes, $stays] as $owner) {
        $log = newLog($owner, project($owner));
        upload($owner, $log, 'photo', jpeg());
    }
    $path = within($goes, fn () => Photo::query()->sole()->path);
    api($goes, 'post', 'company/deletion', ['confirm' => 'wrong'])->assertStatus(422);
    api($goes, 'post', 'company/deletion', ['confirm' => companyOf($goes)->name])->assertSuccessful();
    $this->travel(29)->days();
    scheduled('clean');
    expect(Company::query()->count())->toBe(2);
    $this->travel(2)->days();
    scheduled('clean');
    expect(Company::query()->pluck('id')->all())->toBe([$stays->current_company_id]);
    Storage::disk('local')->assertMissing($path);
    foreach (Schema::getTableListing(Schema::getCurrentSchemaListing(), false) as $table) {
        if (Schema::hasColumn($table, 'company_id') && $table !== 'audit_logs') {
            expect(DB::table($table)->where('company_id', $goes->current_company_id)->count())->toBe(0, $table);
        }
    }
    expect(within($stays, fn () => Photo::query()->count()))->toBe(1);
});

it('gives a company everything it has in files that open anywhere', function (): void {
    $owner = owner();
    $project = project($owner, ['code' => 'GHB']);
    $log = drafted($owner, $project);
    upload($owner, $log, 'photo', $photo = jpeg());
    within($owner, fn () => DailyLog::query()->first()->update(['summary_bn' => '=HYPERLINK("x")']));
    // Also after the plan has ended.
    $owner->update(['access' => licence(['status' => 'expired', 'active' => false, 'ends_at' => time() - 86400])]);
    api(member($owner, 'manager'), 'post', 'exports')->assertForbidden();
    $id = api($owner, 'post', 'exports')->assertCreated()->json('data.id');
    $export = Export::query()->withoutGlobalScope('company')->findOrFail($id);
    expect($export->status)->toBe('ready')->and($export->files)->toHaveCount(3);
    $names = [];
    foreach ($export->files as $n => $file) {
        $bytes = api($owner, 'get', "exports/$id/files/".($n + 1))->assertOk()->streamedContent();
        file_put_contents($temporary = tempnam(sys_get_temp_dir(), 'zip'), $bytes);
        $zip = new ZipArchive;
        expect($zip->open($temporary))->toBeTrue();
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
    }
    expect(array_keys($names))->toContain('company.json', 'people.json', 'projects.json', 'logs.csv')
        ->and($names['logs.csv'])->toStartWith("\xEF\xBB\xBF")->toContain("'=HYPERLINK")
        ->and(count(preg_grep('~^photos/GHB/.+\.jpg$~', array_keys($names))))->toBe(1)->and(count(preg_grep('~^voice/GHB/.+\.mp3$~', array_keys($names))))->toBe(1)
        ->and(json_decode($names[array_values(preg_grep('~^logs/GHB/~', array_keys($names)))[0]], true)['items']['manpower'])->toHaveCount(2);
    api(owner(), 'get', "exports/$id/files/1")->assertNotFound();
    $this->travel(8)->days();
    scheduled('clean');
    Storage::disk('local')->assertMissing($export->files[0]['path']);
});

it('sees a cron that stopped and work that hangs', function (): void {
    $this->artisan('sitelog:status')->expectsOutputToContain('NEVER')->assertExitCode(0);
    $owner = owner();
    $log = newLog($owner, project($owner));
    $log->forceFill(['status' => 'processing', 'processing_since' => now()->subHours(2)])->save();
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => time() - 2000, 'created_at' => time() - 2000]);
    scheduled('watch');
    scheduled('heartbeat');
    Artisan::call('sitelog:status');
    expect(Artisan::output())->toContain('Logs processing for over an hour')->not->toContain('NEVER')->and(json_encode(admin('overview')->json('alarms')))->toContain('queue')->toContain('stuck');
});

it('says before the start what is missing', function (): void {
    Http::fake(['*' => Http::response(['ok' => true, 'exists' => false, 'access' => null])]);
    config(['sitelog.ai.gemini_key' => null, 'sitelog.backup.key' => null]);
    Artisan::call('sitelog:smoke');
    expect(Artisan::output())->toContain('WRONG settings')->toContain('GEMINI_API_KEY')->toContain('BACKUP_KEY')->toContain('ok    pdf')->toContain('ok    private files')->toContain('ok    geckox.net')->toContain('ok    database');
});

it('asks the AI for a translation and with a sound file of the apps when that is wanted', function (): void {
    Http::fake(['*' => Http::response(['ok' => true, 'exists' => false, 'access' => null])]);
    Artisan::call('sitelog:smoke');
    expect(Artisan::output())->toContain('ok    sound of the apps  not asked');
    Artisan::call('sitelog:smoke', ['--live' => true]);
    expect(Artisan::output())->toContain('ok    ai  answered')->toContain('ok    sound of the apps  AAC was accepted');
});
