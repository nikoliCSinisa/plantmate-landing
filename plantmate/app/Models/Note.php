<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Garden;
use App\Models\GrowingArea;
use App\Models\Planting;
use App\Models\Season;

class Note extends Model
{
    protected $fillable = [
        'garden_id',
        'growing_area_id',
        'planting_id',
        'season_id',
        'title',
        'content',
        'archived_at',
    ];

    public function garden()
    {
        return $this->belongsTo(Garden::class);
    }

    public function growingArea()
    {
        return $this->belongsTo(GrowingArea::class);
    }

    public function planting()
    {
        return $this->belongsTo(Planting::class);
    }

    public function season()
    {
        return $this->belongsTo(Season::class);
    }
}
