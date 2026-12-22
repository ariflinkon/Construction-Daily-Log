<?php

namespace App\Modules\Ai\Contracts;

use App\Modules\Ai\Answer;
use App\Modules\Ai\Step;

interface PhotoReader
{
    /**
     * Only what can be seen. Answer data: {photos: [{ref, category, caption_bn, caption_en, confidence}]}.
     *
     * @param  array<string, string>  $photos  ref => JPEG bytes, at most six
     * @param  list<string>  $hints
     */
    public function read(Step $step, array $photos, array $hints): Answer;
}
