<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Signatory extends Model
{
    use BelongsToCompany, HasUuids;

    public const SLOTS = ['prepared', 'checked', 'approved'];

    protected $guarded = [];
}
