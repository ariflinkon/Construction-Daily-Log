<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\Day;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One effect of a record on one of the books. */
class Posting extends Model
{
    use BelongsToCompany;

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['on_date' => Day::class, 'qty' => 'float', 'amount' => 'float'];
    }

    /** @return BelongsTo<Record, $this> */
    public function record(): BelongsTo
    {
        return $this->belongsTo(Record::class);
    }
}
