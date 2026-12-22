<?php

namespace App\Modules\Ai\Contracts;

use App\Modules\Ai\Answer;
use App\Modules\Ai\Step;

interface SpeechToText
{
    /**
     * Word for word, in the language that is spoken, with time marks.
     * Answer data: {language, segments: [{start_ms, end_ms, text}]}. Silence gives no segments.
     *
     * @param  list<string>  $hints  names and words of this site
     */
    public function transcribe(Step $step, string $bytes, string $mime, int $milliseconds, array $hints): Answer;
}
