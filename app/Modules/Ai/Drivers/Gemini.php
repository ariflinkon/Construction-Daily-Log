<?php

namespace App\Modules\Ai\Drivers;

use App\Modules\Ai\AiFailure;
use App\Modules\Ai\Answer;
use App\Modules\Ai\Contracts\LogExtractor;
use App\Modules\Ai\Contracts\PaperReader;
use App\Modules\Ai\Contracts\PhotoReader;
use App\Modules\Ai\Contracts\ReportTranslator;
use App\Modules\Ai\Contracts\SpeechToText;
use App\Modules\Ai\Material;
use App\Modules\Ai\Prompts;
use App\Modules\Ai\Schemas;
use App\Modules\Ai\Step;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Google Gemini, https://ai.google.dev/gemini-api/docs/generate-content/structured-output */
final class Gemini implements LogExtractor, PaperReader, PhotoReader, ReportTranslator, SpeechToText
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/models/';

    public static function ready(): bool
    {
        // Only a paid key promises that the customer's voice and photos are not used to improve Google's products.
        return filled(config('sitelog.ai.gemini_key')) && (! app()->isProduction() || config('sitelog.ai.gemini_paid'));
    }

    /** A free key may be used for the typed note, after the person agreed to it (Allowance::agreed). */
    public static function allows(Step $step): bool
    {
        return self::ready() || ($step->name === 'extract' && filled(config('sitelog.ai.gemini_key')));
    }

    public function transcribe(Step $step, string $bytes, string $mime, int $milliseconds, array $hints): Answer
    {
        return $this->ask($step, Prompts::transcribe($hints), [['inlineData' => ['mimeType' => $mime === 'audio/mpeg' ? 'audio/mp3' : $mime, 'data' => base64_encode($bytes)]]], Schemas::transcribe(), $milliseconds / 1000);
    }

    public function read(Step $step, array $photos, array $hints): Answer
    {
        $parts = [];
        foreach ($photos as $ref => $jpeg) {
            array_push($parts, ['text' => "ref: $ref"], ['inlineData' => ['mimeType' => 'image/jpeg', 'data' => base64_encode($jpeg)]]);
        }

        return $this->ask($step, Prompts::photos($hints), $parts, Schemas::photos());
    }

    public function paper(Step $step, string $jpeg): Answer
    {
        return $this->ask($step, Prompts::paper(), [['inlineData' => ['mimeType' => 'image/jpeg', 'data' => base64_encode($jpeg)]]], Schemas::paper());
    }

    public function extract(Step $step, Material $material, ?string $wrong): Answer
    {
        $parts = [['text' => $material->toPrompt()]];
        if ($wrong !== null) {
            $parts[] = ['text' => "Your last answer did not fit the schema: $wrong. Answer again."];
        }

        return $this->ask($step, Prompts::extract(), $parts, Schemas::extract());
    }

    public function translate(Step $step, array $texts, string $to, array $hints): Answer
    {
        $list = array_map(fn (string $id, string $text): array => ['id' => $id, 'text' => $text], array_keys($texts), $texts);

        return $this->ask($step, Prompts::translate($to, $hints), [['text' => json_encode($list, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]], Schemas::translate());
    }

    /**
     * @param  list<array<string, mixed>>  $parts
     * @param  array<string, mixed>  $schema
     */
    private function ask(Step $step, string $system, array $parts, array $schema, float $seconds = 0): Answer
    {
        if (! self::allows($step)) {
            throw new AiFailure('KEY');
        }
        try {
            $response = Http::withHeaders(['x-goog-api-key' => config('sitelog.ai.gemini_key')])->connectTimeout(5)->timeout(config('sitelog.ai.timeout'))->acceptJson()
                ->post(self::URL.rawurlencode($step->model).':generateContent', [
                    'systemInstruction' => ['parts' => [['text' => $system]]],
                    'contents' => [['role' => 'user', 'parts' => $parts]],
                    'generationConfig' => [
                        'responseFormat' => ['text' => ['mimeType' => 'APPLICATION_JSON', 'schema' => $schema]],
                        'thinkingConfig' => ['thinkingLevel' => $step->thinking],
                    ],
                ]);
        } catch (ConnectionException) {
            throw new AiFailure('TIMEOUT');
        }
        if ($response->failed()) {
            throw new AiFailure(match (true) {
                $response->status() === 429 => 'RATE_LIMITED', $response->serverError() || $response->status() === 408 => 'PROVIDER_DOWN', in_array($response->status(), [401, 403], true) => 'KEY',
                default => 'BAD_REQUEST',
            }, detail: 'HTTP '.$response->status());
        }
        $body = (array) $response->json();
        $usage = $body['usageMetadata'] ?? [];
        // Thinking is billed as output.
        $used = fn (array $data): Answer => new Answer($data, (int) ($usage['promptTokenCount'] ?? 0), (int) ($usage['candidatesTokenCount'] ?? 0) + (int) ($usage['thoughtsTokenCount'] ?? 0), $seconds);
        $candidate = $body['candidates'][0] ?? null;
        $finish = $candidate['finishReason'] ?? null;
        if ($candidate === null || isset($body['promptFeedback']['blockReason']) || in_array($finish, ['SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII', 'RECITATION', 'IMAGE_SAFETY'], true)) {
            throw new AiFailure('REFUSED', $used([]));
        }
        // A thinking model may send its thoughts as parts of their own.
        $text = implode('', array_column(array_filter($candidate['content']['parts'] ?? [], fn (array $part): bool => ! ($part['thought'] ?? false)), 'text'));
        $data = json_decode($text, true);
        if ($finish === 'MAX_TOKENS' || ! is_array($data)) {
            throw new AiFailure('BAD_ANSWER', $used([]), $finish === 'MAX_TOKENS' ? 'the answer was cut short' : 'the answer was not JSON');
        }

        return $used($data);
    }
}
