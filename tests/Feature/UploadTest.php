<?php

use App\Models\Photo;
use App\Models\Upload;
use App\Models\VoiceNote;
use App\Modules\Capture\Uploads;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->owner = owner();
    $this->log = newLog($this->owner, project($this->owner));
    $this->start = fn (string $kind, string $bytes, array $change = []) => api($this->owner, 'post', 'uploads', $change + ['log_id' => $this->log->id, 'kind' => $kind, 'bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes)]);
});

it('goes on after a lost part', function (): void {
    $sound = mp3(290);
    $upload = ($this->start)('voice', $sound)->assertCreated()->json('data');
    $parts = str_split($sound, $upload['part_bytes']);
    expect($upload['parts'])->toBe(count($parts))->toBeGreaterThan(2);
    // The parts come in any order, and one twice.
    sendPart($this->owner, $upload['id'], 3, $parts[2])->assertOk()->assertJsonPath('data.received', [3]);
    sendPart($this->owner, $upload['id'], 1, $parts[0])->assertOk();
    sendPart($this->owner, $upload['id'], 1, $parts[0])->assertOk()->assertJsonPath('data.received', [1, 3]);
    api($this->owner, 'post', "uploads/{$upload['id']}/complete")->assertStatus(409)->assertJsonPath('error.code', 'UPLOAD_INCOMPLETE')->assertJsonPath('error.details.missing', [2]);
    // After a restart the app asks what has arrived.
    api($this->owner, 'get', "uploads/{$upload['id']}")->assertJsonPath('data.received', [1, 3]);
    sendPart($this->owner, $upload['id'], 2, $parts[1])->assertOk();
    $note = api($this->owner, 'post', "uploads/{$upload['id']}/complete")->assertOk()->json('data.voice_note');
    expect(api($this->owner, 'post', "uploads/{$upload['id']}/complete")->assertOk()->json('data.voice_note.id'))->toBe($note['id'])
        ->and(VoiceNote::query()->withoutGlobalScope('company')->sole()->sha256)->toBe(hash('sha256', $sound))
        ->and(File::exists(storage_path('app/uploads/'.$upload['id'])))->toBeFalse();
});

it('takes the AAC with ADTS headers that phones record', function (): void {
    $sound = file_get_contents(base_path('clients/core/test/five_seconds.aac'));
    $upload = ($this->start)('voice', $sound)->assertCreated()->json('data');
    sendPart($this->owner, $upload['id'], 1, $sound)->assertOk();
    $note = api($this->owner, 'post', "uploads/{$upload['id']}/complete")->assertOk()->json('data.voice_note');
    expect($note['duration_ms'])->toBeGreaterThan(4900)->toBeLessThan(5300);
});

it('refuses damaged parts and files', function (): void {
    $sound = mp3(20);
    $upload = ($this->start)('voice', $sound)->json('data');
    sendPart($this->owner, $upload['id'], 1, $sound, str_repeat('0', 64))->assertUnprocessable()->assertJsonPath('error.code', 'WRONG_CHECKSUM');
    sendPart($this->owner, $upload['id'], 1, substr($sound, 1))->assertUnprocessable();
    sendPart($this->owner, $upload['id'], 2, 'x')->assertNotFound();
    $upload = ($this->start)('voice', $sound, ['sha256' => str_repeat('b', 64)])->json('data');
    sendPart($this->owner, $upload['id'], 1, $sound)->assertOk();
    api($this->owner, 'post', "uploads/{$upload['id']}/complete")->assertUnprocessable()->assertJsonPath('error.code', 'WRONG_CHECKSUM');
    api($this->owner, 'get', "uploads/{$upload['id']}")->assertJsonPath('data.received', [])->assertJsonPath('data.status', 'open');
});

it('looks at what a file is, not at what it says it is', function (string $kind, Closure $bytes, string $code): void {
    upload($this->owner, $this->log, $kind, $bytes())->assertUnprocessable()->assertJsonPath('error.code', $code);
    expect(Photo::query()->withoutGlobalScope('company')->count() + VoiceNote::query()->withoutGlobalScope('company')->count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'a script called a photo' => ['photo', fn () => '<?php echo 1; ?>'.str_repeat(' ', 200), 'WRONG_FILE_TYPE'],
    'a page called a photo' => ['photo', fn () => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'WRONG_FILE_TYPE'],
    'a GIF' => ['photo', fn () => base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'), 'WRONG_FILE_TYPE'],
    'a JPEG head on nothing' => ['photo', fn () => substr(jpeg(), 0, 160).str_repeat('nothing ', 400), 'WRONG_FILE_TYPE'],
    'a sound called a photo' => ['photo', fn () => mp3(5), 'WRONG_FILE_TYPE'],
    'a photo called a sound' => ['voice', fn () => jpeg(), 'WRONG_FILE_TYPE'],
    'a browser recording that is not MP3' => ['voice', fn () => "\x1A\x45\xDF\xA3".random_bytes(4000), 'WRONG_FILE_TYPE'],
    'sound with a file hidden behind it' => ['voice', fn () => mp3(5).str_repeat('PK', 5000), 'WRONG_FILE_TYPE'],
    'a picture that would fill the memory' => ['photo', fn () => pngHeader(30000, 30000), 'FILE_TOO_LARGE'],
    'six minutes of sound' => ['voice', fn () => mp3(360), 'VOICE_TOO_LONG'],
]);

/** A PNG that says it is huge. Only its head is there. */
function pngHeader(int $width, int $height): string
{
    $head = 'IHDR'.pack('N2', $width, $height)."\x08\x02\0\0\0";

    return "\x89PNG\r\n\x1a\n".pack('N', 13).$head.pack('N', crc32($head)).pack('N', 0).'IEND'.pack('N', crc32('IEND'));
}

it('checks the size before the first byte', function (): void {
    foreach ([['voice', 8 * 1024 ** 2 + 1], ['photo', 12 * 1024 ** 2 + 1]] as [$kind, $bytes]) {
        api($this->owner, 'post', 'uploads', ['log_id' => $this->log->id, 'kind' => $kind, 'bytes' => $bytes, 'sha256' => str_repeat('a', 64)])->assertUnprocessable()->assertJsonPath('error.code', 'FILE_TOO_LARGE');
    }
    foreach (['../../etc/passwd', 'photo/../../x', ''] as $kind) {
        api($this->owner, 'post', 'uploads', ['log_id' => $this->log->id, 'kind' => $kind, 'bytes' => 5, 'sha256' => str_repeat('a', 64), 'name' => '../../evil.php'])->assertUnprocessable()->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }
    api($this->owner, 'get', 'uploads/..%2F..%2Fetc%2Fpasswd')->assertNotFound();
});

it('keeps the time a photo was taken and throws the place away', function (): void {
    $photo = upload($this->owner, $this->log, 'photo', jpegWithExif('2026:12:20 09:15:30'))->assertOk()->json('data.photo');
    // The camera said 09:15 in Dhaka, and was held upright.
    expect($photo)->taken_at->toBe('2026-12-20T03:15:30Z')->taken_from->toBe('exif')->width->toBe(900)->height->toBe(1200);
    foreach (Storage::disk('local')->allFiles() as $file) {
        $bytes = Storage::disk('local')->get($file);
        expect(str_contains($bytes, 'Exif'))->toBeFalse()->and(@exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes))['GPSLatitude'] ?? null)->toBeNull();
    }
    $plain = upload($this->owner, $this->log, 'photo', jpeg(), ['captured_at' => '2026-12-21T04:00:00Z'])->json('data.photo');
    expect($plain)->taken_at->toBe('2026-12-21T04:00:00Z')->taken_from->toBe('phone');
});

it('makes large photos smaller and never larger', function (): void {
    expect(upload($this->owner, $this->log, 'photo', jpeg(3000, 2000))->json('data.photo'))->width->toBe(1600)->height->toBe(1067);
    expect(upload($this->owner, $this->log, 'photo', jpeg(640, 480))->json('data.photo'))->width->toBe(640);
});

it('leaves an upload to the person who started it', function (): void {
    $upload = ($this->start)('voice', mp3(5))->json('data.id');
    $manager = member($this->owner, 'manager');
    sendPart($manager, $upload, 1, mp3(5))->assertNotFound();
    api($manager, 'post', "uploads/$upload/complete")->assertNotFound();
});

it('drops uploads nobody finished', function (): void {
    $sound = mp3(290);
    $upload = ($this->start)('voice', $sound)->json('data');
    sendPart($this->owner, $upload['id'], 1, substr($sound, 0, $upload['part_bytes']));
    app(Uploads::class)->prune();
    expect(Upload::query()->withoutGlobalScope('company')->count())->toBe(1);
    $this->travel(8)->days();
    app(Uploads::class)->prune();
    expect(Upload::query()->withoutGlobalScope('company')->count())->toBe(0)->and(File::exists(storage_path('app/uploads/'.$upload['id'])))->toBeFalse();
});

it('plays sound from the middle', function (): void {
    $note = upload($this->owner, $this->log, 'voice', mp3(20))->json('data.voice_note.id');
    api($this->owner, 'get', "voice-notes/$note/file", headers: ['Range' => 'bytes=1000-1999'])->assertStatus(206)->assertHeader('Content-Range', 'bytes 1000-1999/'.strlen(mp3(20)));
});
