<?php

namespace App\Modules\Ai;

/** Which provider and model do a step, as the administrator set it. */
final readonly class Step
{
    public const NAMES = ['transcribe', 'photos', 'extract', 'translate'];

    public function __construct(public string $name, public string $provider, public string $model, public string $thinking, public string $key = '') {}

    public function with(string $key): self
    {
        return new self($this->name, $this->provider, $this->model, $this->thinking, $key);
    }
}
