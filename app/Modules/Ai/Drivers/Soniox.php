<?php

namespace App\Modules\Ai\Drivers;

use App\Modules\Ai\AiFailure;
use App\Modules\Ai\Answer;
use App\Modules\Ai\Contracts\SpeechToText;
use App\Modules\Ai\Step;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Soniox, an optional second provider for speech: https://docs.soniox.com/stt/async/async-transcription
 * It works in the background, so one job sends the sound and waits a little; a later try picks up the same work.
 */
final class Soniox implements SpeechToText
{
    private const URL = 'https://api.soniox.com/v1';

    private const WAIT_SECONDS = 20;

    /** A pause this long starts a new segment, and so does this much text. */
    private const PAUSE_MS = 900;

    private const SEGMENT_MS = 15_000;

    public static function ready(): bool
    {
        return filled(config('sitelog.ai.soniox_key'));
    }

    public function transcribe(Step $step, string $bytes, string $mime, int $milliseconds, array $hints): Answer
    {
        if (! self::ready()) {
            throw new AiFailure('KEY');
        }
        try {
            $memory = "soniox:{$step->key}";
            $work = Cache::get($memory);
            if ($work === null) {
                $file = $this->check($this->http()->attach('file', $bytes, 'voice.'.($mime === 'audio/mpeg' ? 'mp3' : explode('/', $mime)[1]))->post(self::URL.'/files'))->json('id');
                $job = $this->check($this->http()->post(self::URL.'/transcriptions', [
                    'model' => $step->model, 'file_id' => $file, 'language_hints' => ['bn', 'en'], 'enable_language_identification' => true, ...($hints === [] ? [] : ['context' => ['terms' => $hints]]),
                ]))->json('id');
                Cache::put($memory, $work = ['file' => $file, 'job' => $job], now()->addDay());
            }
            for ($waited = 0; ; $waited += 2) {
                $status = $this->check($this->http()->get(self::URL."/transcriptions/{$work['job']}"))->json('status');
                if ($status === 'completed' || $status === 'error' || $status === 'failed') {
                    break;
                }
                if ($waited >= self::WAIT_SECONDS) {
                    throw new AiFailure('STILL_WORKING');
                }
                Sleep::for(2)->seconds();
            }
            $tokens = $status === 'completed' ? $this->check($this->http()->get(self::URL."/transcriptions/{$work['job']}/transcript"))->json('tokens') : null;
            Cache::forget($memory);
            // Nothing of the customer stays at the provider.
            rescue(fn () => $this->http()->delete(self::URL."/transcriptions/{$work['job']}"), report: false);
            rescue(fn () => $this->http()->delete(self::URL."/files/{$work['file']}"), report: false);
        } catch (ConnectionException) {
            throw new AiFailure('TIMEOUT');
        }
        if (! is_array($tokens)) {
            throw new AiFailure('BAD_REQUEST');
        }

        return new Answer(self::segments($tokens), audioSeconds: $milliseconds / 1000);
    }

    /** Is the key accepted? Costs nothing. */
    public function ping(): void
    {
        self::ready() ? $this->check($this->http()->get(self::URL.'/transcriptions', ['limit' => 1])) : throw new AiFailure('KEY');
    }

    /**
     * @param  list<array<string, mixed>>  $tokens
     * @return array<string, mixed>
     */
    private static function segments(array $tokens): array
    {
        $segments = [];
        $languages = [];
        foreach ($tokens as $token) {
            if (isset($token['language'])) {
                $languages[$token['language']] = true;
            }
            $last = array_key_last($segments);
            $new = $last === null || $token['start_ms'] - $segments[$last]['end_ms'] > self::PAUSE_MS || ($token['end_ms'] - $segments[$last]['start_ms'] > self::SEGMENT_MS && str_starts_with($token['text'], ' '));
            $new ? $segments[] = ['start_ms' => (int) $token['start_ms'], 'end_ms' => (int) $token['end_ms'], 'text' => $token['text']]
                : $segments[$last] = ['start_ms' => $segments[$last]['start_ms'], 'end_ms' => (int) $token['end_ms'], 'text' => $segments[$last]['text'].$token['text']];
        }

        return ['language' => count($languages) > 1 ? 'mixed' : (array_key_first($languages) === 'en' ? 'en' : 'bn'), 'segments' => array_map(fn (array $s): array => ['text' => trim($s['text'])] + $s, $segments)];
    }

    private function http(): PendingRequest
    {
        return Http::withToken(config('sitelog.ai.soniox_key'))->connectTimeout(5)->timeout(12)->acceptJson();
    }

    private function check(Response $response): Response
    {
        if ($response->failed()) {
            throw new AiFailure(match (true) {
                $response->status() === 429 => 'RATE_LIMITED', $response->serverError() => 'PROVIDER_DOWN', in_array($response->status(), [401, 403], true) => 'KEY', default => 'BAD_REQUEST',
            }, detail: 'HTTP '.$response->status());
        }

        return $response;
    }
}
