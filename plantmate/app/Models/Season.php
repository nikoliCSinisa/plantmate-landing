<?php

namespace App\Models;
use App\Models\Garden;
use App\Models\Note;
use App\Models\Planting;

use Illuminate\Database\Eloquent\Model;

class Season extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
        'garden_id',
        'name',
        'start_date',
        'end_date',
        'status',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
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

    public static function statuses(): array
    {
        return [
            self::STATUS_ACTIVE,
            self::STATUS_INACTIVE,
            self::STATUS_ARCHIVED,
        ];
    }
}
