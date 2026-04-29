<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\GrowingArea;

class Garden extends Model
{
    protected $fillable = [
        'name',
        'location',
        'garden_type',
        'soil_type',
        'climate_note',
        'size',
    ];

    public function growingAreas()
    {
        return $this->hasMany(GrowingArea::class);
    }
}
