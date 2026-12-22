<?php

namespace App\Modules\Ai;

use RuntimeException;

/** A provider did not give a usable answer. The code goes to the AI log; the words of the provider do not. */
final class AiFailure extends RuntimeException
{
    /** Worth asking again: slow, busy or down. A refusal or a wrong key gives the same answer next time. */
    private const AGAIN = ['TIMEOUT', 'RATE_LIMITED', 'PROVIDER_DOWN', 'STILL_WORKING'];

    public function __construct(public readonly string $reason, public readonly ?Answer $used = null, string $detail = '')
    {
        parent::__construct($detail === '' ? $reason : "$reason: $detail");
    }

    public function again(): bool
    {
        return in_array($this->reason, self::AGAIN, true);
    }
}
