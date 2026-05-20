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
    ];

    protected $casts = [
        'has_space' => 'boolean',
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
}
