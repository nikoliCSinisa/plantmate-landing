<?php

namespace App\Models;
use App\Models\Garden;
use App\Models\Note;
use App\Models\Planting;

use Illuminate\Database\Eloquent\Model;

class GrowingArea extends Model
{
    protected $fillable = [
        'garden_id',
        'name',
        'type',
        'description',
        'has_space',
        'position',
        'merged_into_growing_area_id',
        'merged_at',
    ];

    protected $casts = [
        'has_space' => 'boolean',
        'merged_at' => 'datetime',
    ];
    
    public function garden()
    {
        return $this->belongsTo(Garden::class);
    }

    public function plantings()
    {
        return $this->hasMany(Planting::class);
    }

    public function notes()
    {
        return $this->hasMany(Note::class);
    }

    public function mergedIntoArea()
    {
        return $this->belongsTo(self::class, 'merged_into_growing_area_id');
    }

    public function mergedAreas()
    {
        return $this->hasMany(self::class, 'merged_into_growing_area_id');
    }
}
