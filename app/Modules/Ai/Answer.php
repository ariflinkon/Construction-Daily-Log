<?php

namespace App\Modules\Ai;

/** What a provider answered and what it used. */
final readonly class Answer
{
    /** @param array<string, mixed> $data */
    public function __construct(public array $data, public int $inputTokens = 0, public int $outputTokens = 0, public float $audioSeconds = 0) {}
}
