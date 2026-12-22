<?php

namespace App\Modules\Ai\Contracts;

use App\Modules\Ai\Answer;
use App\Modules\Ai\Material;
use App\Modules\Ai\Step;

interface LogExtractor
{
    /** Answer data follows Schemas::extract(). $wrong tells what was wrong with the first answer, when this is the second try. */
    public function extract(Step $step, Material $material, ?string $wrong): Answer;
}
