<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\GrowingArea;
use App\Models\Plant;

class Planting extends Model
{
    protected $fillable = [
        'growing_area_id',
        'plant_id',
        'season_id',
        'planted_at',
        'expected_harvest_at',
        'status',
        'notes',
    ];

    public function growingArea()
    {
        return $this->belongsTo(GrowingArea::class);
    }

    public function plant()
    {
        return $this->belongsTo(Plant::class);
    }

    public function season()
    {
        return $this->belongsTo(Season::class);
    }
}
