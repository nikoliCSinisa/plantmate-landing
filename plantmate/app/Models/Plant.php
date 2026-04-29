<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plant extends Model
{
    protected $fillable = [
        'name',
        'latin_name',
        'description',
        'sun_needs',
        'water_needs',
        'soil_preference',
        'sowing_months',
        'harvest_months',
        'common_pests',
        'common_diseases',
    ];
}
