<?php

namespace App\Modules\Ai\Contracts;

use App\Modules\Ai\Answer;
use App\Modules\Ai\Step;

interface ReportTranslator
{
    /**
     * Answer data: {texts: [{id, text}]}.
     *
     * @param  array<string, string>  $texts  id => sentence
     * @param  list<string>  $hints
     */
    public function translate(Step $step, array $texts, string $to, array $hints): Answer;
}
