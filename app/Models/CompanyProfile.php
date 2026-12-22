<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class CompanyProfile extends Model
{
    use BelongsToCompany;

    protected $primaryKey = 'company_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected $attributes = ['color' => '#2A4E45', 'report_language' => 'bn', 'report_digits' => 'bn', 'photo_date_stamp' => false, 'lock_version' => 1];

    protected function casts(): array
    {
        return ['photo_date_stamp' => 'boolean', 'lock_version' => 'integer'];
    }
}
