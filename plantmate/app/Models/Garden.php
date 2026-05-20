<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\GrowingArea;
use App\Models\GardenPlantLibrary;
use App\Models\Note;
use App\Models\Reminder;

class Garden extends Model
{
    protected $fillable = [
        'name',
        'owner_name',
        'owner_email',
        'owner_avatar',
        'owner_gender',
        'location',
        'latitude',
        'longitude',
        'weather_location_label',
        'garden_type',
        'soil_type',
        'climate',
        'climate_note',
        'size',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'size' => 'float',
    ];

    public function growingAreas()
    {
        return $this->hasMany(GrowingArea::class);
    }

    public function notes()
    {
        return $this->hasMany(Note::class);
    }

    public function reminders()
    {
        return $this->hasMany(Reminder::class);
    }

    public function plantLibraryEntries()
    {
        return $this->hasMany(GardenPlantLibrary::class);
    }
}
