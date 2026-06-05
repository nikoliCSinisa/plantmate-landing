<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IgnoredDuplicateGroup extends Model
{
    protected $fillable = [
        'group_signature',
        'group_key',
        'plant_ids',
        'signals',
    ];

    protected $casts = [
        'plant_ids' => 'array',
        'signals' => 'array',
    ];
}
