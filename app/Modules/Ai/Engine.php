<?php

namespace App\Modules\Ai;

use App\Modules\Ai\Contracts\LogExtractor;
use App\Modules\Ai\Contracts\PaperReader;
use App\Modules\Ai\Contracts\PhotoReader;
use App\Modules\Ai\Contracts\ReportTranslator;
use App\Modules\Ai\Contracts\SpeechToText;
use App\Modules\Ai\Drivers\Fake;
use App\Modules\Ai\Drivers\Gemini;
use App\Modules\Ai\Drivers\Soniox;
use App\Modules\System\Settings;

/** Picks the provider of each step, and knows what an answer costs. */
final class Engine
{
    public const DRIVERS = [
        'gemini' => ['class' => Gemini::class, 'steps' => [...Step::NAMES, 'paper']],
        'soniox' => ['class' => Soniox::class, 'steps' => ['transcribe']],
        'fake' => ['class' => Fake::class, 'steps' => [...Step::NAMES, 'paper']],
    ];

    public function __construct(private Settings $settings) {}

    public function step(string $name): Step
    {
        // Papers are read by the model that looks at photos.
        $step = $this->settings->get('ai_steps')[$name === 'paper' ? 'photos' : $name];

        return self::fake() ? new Step($name, 'fake', 'fake-1', 'low') : new Step($name, $step['provider'], $step['model'], $step['thinking'] ?? 'low');
    }

    public static function fake(): bool
    {
        return config('sitelog.ai.fake') && ! app()->isProduction();
    }

    /** Can voice, photos and text be worked on now? Null when they can, or the reason why not. */
    public function obstacle(): ?string
    {
        return $this->check(['transcribe', 'photos', 'extract'], fn (Step $step): bool => $this->hasKey($step->provider));
    }

    /** The same for a draft from the typed note alone, for which a free key is enough. */
    public function textObstacle(): ?string
    {
        return $this->check(['extract'], $this->mayRead(...));
    }

    /** Is there only a free key? Then Google may use and read what it gets, so it gets the typed note and nothing else. */
    public function free(): bool
    {
        $step = $this->step('extract');

        return ! $this->hasKey($step->provider) && $this->mayRead($step);
    }

    /**
     * @param  list<string>  $names
     * @param  callable(Step): bool  $allowed
     */
    private function check(array $names, callable $allowed): ?string
    {
        if (! $this->settings->get('ai_on')) {
            return 'off';
        }
        foreach ($names as $name) {
            $step = $this->step($name);
            if (! $allowed($step)) {
                return 'key';
            }
            if ($this->price($step->model) === null) {
                return 'price';
            }
        }

        return null;
    }

    /** Whether the key is good enough for this step. A free one is good for the typed note only. */
    private function mayRead(Step $step): bool
    {
        return $this->hasKey($step->provider) || ($step->provider === 'gemini' && Gemini::allows($step));
    }

    public function hasKey(string $provider): bool
    {
        return match ($provider) {
            'gemini' => Gemini::ready(), 'soniox' => Soniox::ready(), 'fake' => self::fake(), default => false
        };
    }

    public function speech(Step $step): SpeechToText
    {
        return $this->driver($step);
    }

    public function photos(Step $step): PhotoReader
    {
        return $this->driver($step);
    }

    public function papers(Step $step): PaperReader
    {
        return $this->driver($step);
    }

    public function extractor(Step $step): LogExtractor
    {
        return $this->driver($step);
    }

    public function translator(Step $step): ReportTranslator
    {
        return $this->driver($step);
    }

    /** US dollars. */
    public function cost(string $model, Answer $answer): float
    {
        $price = $this->price($model) ?? throw new AiFailure('PRICE');

        return round(($answer->inputTokens * ($price['input'] ?? 0) + $answer->outputTokens * ($price['output'] ?? 0)) / 1_000_000 + $answer->audioSeconds / 60 * ($price['minute'] ?? 0), 8);
    }

    /** The price that holds today. A model without one is not used, because the budget could not be kept. @return array<string, mixed>|null */
    public function price(string $model): ?array
    {
        if ($model === 'fake-1' && self::fake()) {
            return ['input' => 1.5, 'output' => 7.5];
        }
        $today = now()->toDateString();

        return collect($this->settings->get('ai_prices')[$model] ?? [])->where('from', '<=', $today)->sortByDesc('from')->first();
    }

    private function driver(Step $step): Gemini|Soniox|Fake
    {
        $driver = self::DRIVERS[$step->provider] ?? null;
        if ($driver === null || ! in_array($step->name, $driver['steps'], true) || ! $this->mayRead($step)) {
            throw new AiFailure('KEY');
        }

        return app($driver['class']);
    }
}
