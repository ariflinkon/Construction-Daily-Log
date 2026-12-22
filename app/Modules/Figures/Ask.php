<?php

namespace App\Modules\Figures;

use App\Models\Project;
use App\Models\Record;
use Carbon\CarbonImmutable;

/** What a person wants to see: which project, which days and about whom. */
final readonly class Ask
{
    public function __construct(public ?Project $project, public CarbonImmutable $from, public CarbonImmutable $to, public ?Record $subject = null) {}

    public function period(): string
    {
        return $this->from->toDateString().' – '.$this->to->toDateString();
    }
}
