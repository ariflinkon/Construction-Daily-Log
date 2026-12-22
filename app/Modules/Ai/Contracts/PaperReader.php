<?php

namespace App\Modules\Ai\Contracts;

use App\Modules\Ai\Answer;
use App\Modules\Ai\Step;

interface PaperReader
{
    /** Answer data follows Schemas::paper(). What cannot be read is null. */
    public function paper(Step $step, string $jpeg): Answer;
}
