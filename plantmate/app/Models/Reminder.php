<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Reminder extends Model
{
    protected $fillable = [
        'garden_id',
        'title',
        'content',
        'reminder_date',
        'is_completed',
        'completed_at',
    ];

    protected $casts = [
        'reminder_date' => 'date',
        'is_completed' => 'boolean',
        'completed_at' => 'datetime',
    ];

    public function garden()
    {
        return $this->belongsTo(Garden::class);
    }
}
