<?php

namespace App\Models;
use App\Models\Garden;

use Illuminate\Database\Eloquent\Model;

class Season extends Model
{
    protected $fillable = [
        'garden_id',
        'name',
        'start_date',
        'end_date',
        'status',
    ];

    public function garden()
    {
        return $this->belongsTo(Garden::class);
    }
}
