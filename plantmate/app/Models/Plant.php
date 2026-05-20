<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plant extends Model
{
    protected $fillable = [
        'name',
        'normalized_name',
        'latin_name',
        'category',
        'description',
        'sun_needs',
        'sun_requirement',
        'water_needs',
        'water_requirement',
        'soil_preference',
        'companion_good',
        'companion_bad',
        'rotation_family',
        'source',
        'external_id',
        'sowing_months',
        'harvest_months',
        'common_pests',
        'common_diseases',
    ];

    protected $casts = [
        'companion_good' => 'array',
        'companion_bad' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (Plant $plant) {
            $plant->normalized_name = static::normalizeName($plant->name);

            if (!$plant->sun_requirement && $plant->sun_needs) {
                $plant->sun_requirement = $plant->sun_needs;
            }

            if (!$plant->sun_needs && $plant->sun_requirement) {
                $plant->sun_needs = $plant->sun_requirement;
            }

            if (!$plant->water_requirement && $plant->water_needs) {
                $plant->water_requirement = $plant->water_needs;
            }

            if (!$plant->water_needs && $plant->water_requirement) {
                $plant->water_needs = $plant->water_requirement;
            }
        });
    }

    public static function normalizeName(?string $name): string
    {
        return trim(mb_strtolower((string) $name));
    }

    public function plantings(): HasMany
    {
        return $this->hasMany(Planting::class);
    }

    public function gardenLibraryEntries(): HasMany
    {
        return $this->hasMany(GardenPlantLibrary::class);
    }

    public function synonyms(): HasMany
    {
        return $this->hasMany(PlantSynonym::class);
    }
}
