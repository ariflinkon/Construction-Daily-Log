<?php

use App\Modules\Ai\AiFailure;
use App\Modules\Ai\Drivers\Gemini;
use App\Modules\Ai\Drivers\Soniox;
use App\Modules\Ai\Engine;
use App\Modules\Ai\Material;
use App\Modules\Ai\Schemas;
use App\Modules\Ai\Step;
use App\Modules\System\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/** The frame is the one in Google's documentation. The words inside are written by hand, not recorded from the service. */
function gemini(array|string $answer, string $finish = 'STOP', array $change = []): array
{
    return $change + [
        'candidates' => [['content' => ['parts' => [['text' => 'thinking...', 'thought' => true], ['text' => is_string($answer) ? $answer : json_encode($answer, JSON_UNESCAPED_UNICODE)]], 'role' => 'model'], 'finishReason' => $finish, 'index' => 0]],
        'usageMetadata' => ['promptTokenCount' => 1500, 'candidatesTokenCount' => 200, 'thoughtsTokenCount' => 50, 'totalTokenCount' => 1750], 'modelVersion' => 'gemini-3.8-flash',
    ];
}

beforeEach(function (): void {
    config(['sitelog.ai.gemini_key' => 'secret-key', 'sitelog.ai.soniox_key' => 'soniox-key']);
    $this->step = new Step('transcribe', 'gemini', 'gemini-3.8-flash', 'low', 'work-1');
});

it('sends sound to Gemini with the schema and reads the answer', function (): void {
    $answer = ['language' => 'bn', 'segments' => [['start_ms' => 0, 'end_ms' => 900, 'text' => 'রড এসেছে']]];
    Http::fake(['*' => Http::response(gemini($answer))]);
    $got = app(Gemini::class)->transcribe($this->step, 'sound', 'audio/mpeg', 2000, ['গ্রিড সি-৪']);
    expect($got)->data->toBe($answer)->inputTokens->toBe(1500)->outputTokens->toBe(250)->audioSeconds->toBe(2.0)
        ->and(app(Engine::class)->cost('gemini-3.8-flash', $got))->toBe(now()->year < 2027 ? 0.0020625 : 0.004125);
    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.8-flash:generateContent' && $request->header('x-goog-api-key') === ['secret-key']
            && $request['contents'][0]['parts'][0]['inlineData'] === ['mimeType' => 'audio/mp3', 'data' => base64_encode('sound')] && $request['generationConfig']['responseFormat']['text']['schema'] === Schemas::transcribe()
            && $request['generationConfig']['thinkingConfig'] === ['thinkingLevel' => 'low'] && str_contains($request['systemInstruction']['parts'][0]['text'], 'গ্রিড সি-৪');
    });
});

it('names every kind of failure', function (mixed $response, string $reason): void {
    Http::fake(['*' => $response]);
    try {
        app(Gemini::class)->translate($this->step, ['a' => 'x'], 'en', []);
        test()->fail('No failure came.');
    } catch (AiFailure $failure) {
        expect($failure->reason)->toBe($reason)->and($failure->getMessage())->not->toContain('secret-key');
    }
})->with([
    [fn () => Http::failedConnection(), 'TIMEOUT'], [fn () => Http::response([], 429), 'RATE_LIMITED'], [fn () => Http::response([], 500), 'PROVIDER_DOWN'], [fn () => Http::response([], 503), 'PROVIDER_DOWN'], [fn () => Http::response([], 403), 'KEY'], [fn () => Http::response([], 400), 'BAD_REQUEST'],
    [fn () => Http::response(gemini('{"texts": [')), 'BAD_ANSWER'], [fn () => Http::response(gemini('{}', 'MAX_TOKENS')), 'BAD_ANSWER'], [fn () => Http::response(gemini('{}', 'SAFETY')), 'REFUSED'], [fn () => Http::response(['promptFeedback' => ['blockReason' => 'OTHER']]), 'REFUSED'],
]);

it('sends photos by name and the log as data', function (): void {
    Http::fake(['*' => Http::response(gemini(['photos' => []]))]);
    app(Gemini::class)->read($this->step, ['id-1' => 'jpeg'], []);
    app(Gemini::class)->extract($this->step, new Material('bn', '2026-12-22', ['V1' => ['id' => 'v', 'segments' => [], 'text' => 'রড', 'milliseconds' => 10]], null, [], []), 'answer.x is missing');
    $sent = Http::recorded()->map(fn (array $pair): array => $pair[0]['contents'][0]['parts']);
    expect($sent[0])->toBe([['text' => 'ref: id-1'], ['inlineData' => ['mimeType' => 'image/jpeg', 'data' => base64_encode('jpeg')]]])
        ->and(json_decode($sent[1][0]['text'], true)['voice_notes'][0])->toBe(['source' => 'V1', 'text' => 'রড'])->and($sent[1][1]['text'])->toContain('answer.x is missing');
});

it('takes the price of the day', function (): void {
    Carbon::setTestNow('2026-12-31 12:00');
    expect(app(Engine::class)->price('gemini-3.8-flash')['input'])->toBe(0.75);
    Carbon::setTestNow('2027-01-01 00:00');
    expect(app(Engine::class)->price('gemini-3.8-flash')['input'])->toBe(1.5)->and(app(Engine::class)->price('unknown'))->toBeNull();
    app(Settings::class)->set('ai_steps', ['transcribe' => ['provider' => 'gemini', 'model' => 'no-price']] + config('sitelog.settings.ai_steps'));
    config(['sitelog.ai.fake' => false]);
    expect(app(Engine::class)->obstacle())->toBe('price');
});

it('hears through Soniox and leaves nothing there', function (): void {
    Sleep::fake();
    $asked = 0;
    Http::fake([
        '*/v1/files' => Http::response(['id' => 'f1']), '*/v1/transcriptions' => Http::response(['id' => 't1', 'status' => 'queued']),
        '*/v1/transcriptions/t1' => function (Request $request) use (&$asked) {
            return $request->method() === 'DELETE' ? Http::response('', 204) : Http::response(['id' => 't1', 'status' => $asked++ === 0 ? 'processing' : 'completed']);
        },
        '*/v1/transcriptions/t1/transcript' => Http::response(['tokens' => [
            ['text' => 'রড', 'start_ms' => 100, 'end_ms' => 300, 'language' => 'bn'], ['text' => ' এসেছে', 'start_ms' => 300, 'end_ms' => 700, 'language' => 'bn'], ['text' => 'slab', 'start_ms' => 2000, 'end_ms' => 2400, 'language' => 'en'],
        ]]), '*/v1/files/f1' => Http::response('', 204),
    ]);
    $answer = app(Soniox::class)->transcribe(new Step('transcribe', 'soniox', 'stt-async-v6', 'low', 'k'), 'sound', 'audio/mpeg', 60000, ['রড']);
    expect($answer->data)->toMatchArray(['language' => 'mixed'])->and(array_column($answer->data['segments'], 'text'))->toBe(['রড এসেছে', 'slab'])->and(Schemas::problem(Schemas::transcribe(), $answer->data))->toBeNull();
    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && str_ends_with($request->url(), '/files/f1'));
});

it('comes back later to a Soniox job that is still working', function (): void {
    Sleep::fake();
    Http::fake(['*/v1/files' => Http::response(['id' => 'f1']), '*/v1/transcriptions' => Http::response(['id' => 't1']), '*/v1/transcriptions/t1' => Http::response(['status' => 'processing'])]);
    $ask = fn () => app(Soniox::class)->transcribe(new Step('transcribe', 'soniox', 'stt-async-v6', 'low', 'same'), 'sound', 'audio/mpeg', 60000, []);
    expect($ask)->toThrow(AiFailure::class, 'STILL_WORKING')->and($ask)->toThrow(AiFailure::class, 'STILL_WORKING');
    // The sound was sent once.
    expect(Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/files')))->toHaveCount(1);
});
