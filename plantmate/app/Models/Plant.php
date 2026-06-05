<?php

namespace App\Models;

use App\Support\PlantNameNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Schema;

class Plant extends Model
{
    use SoftDeletes;

    protected static bool $supportsSoftDeletes;

    public static function bootSoftDeletes(): void
    {
        if (static::supportsSoftDeletes()) {
            static::addGlobalScope(new SoftDeletingScope());
        }
    }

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
        'sun_level',
        'water_level',
        'soil_level',
        'companion_good',
        'companion_bad',
        'rotation_family',
        'source',
        'submitted_by_user',
        'submitted_by_user_id',
        'submitted_from_garden_id',
        'submitted_at',
        'external_id',
        'enrichment_status',
        'last_enriched_at',
        'enrichment_source',
        'validation_status',
        'is_duplicate',
        'duplicate_of_plant_id',
        'last_enrichment_error',
        'image_url',
        'reference_url',
        'sowing_months',
        'harvest_months',
        'harvest_timing',
        'common_pests',
        'common_diseases',
        'fertilization_notes',
        'care_notes',
    ];

    protected $casts = [
        'companion_good' => 'array',
        'companion_bad' => 'array',
        'is_duplicate' => 'boolean',
        'submitted_by_user' => 'boolean',
        'submitted_by_user_id' => 'integer',
        'submitted_from_garden_id' => 'integer',
        'submitted_at' => 'datetime',
        'duplicate_of_plant_id' => 'integer',
        'last_enriched_at' => 'datetime',
        'sun_level' => 'integer',
        'water_level' => 'integer',
        'soil_level' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (Plant $plant) {
            $plant->name = trim(PlantNameNormalizer::repairDisplayText((string) $plant->name));
            $plant->latin_name = $plant->latin_name !== null
                ? trim(PlantNameNormalizer::repairDisplayText((string) $plant->latin_name))
                : null;
            $plant->normalized_name = static::normalizeName($plant->name);

            foreach ([
                'category',
                'description',
                'sun_needs',
                'sun_requirement',
                'water_needs',
                'water_requirement',
                'soil_preference',
                'sun_level',
                'water_level',
                'soil_level',
                'rotation_family',
                'source',
                'external_id',
                'enrichment_status',
                'enrichment_source',
                'validation_status',
                'last_enrichment_error',
                'image_url',
                'reference_url',
                'harvest_timing',
                'fertilization_notes',
                'care_notes',
            ] as $field) {
                if (is_string($plant->{$field})) {
                    $plant->{$field} = trim(PlantNameNormalizer::repairDisplayText($plant->{$field}));
                }
            }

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

        static::saved(function (Plant $plant) {
            $defaultName = trim((string) $plant->name);

            if ($defaultName === '') {
                return;
            }

            $plant->translations()->updateOrCreate(
                ['locale' => 'sr'],
                [
                    'name' => $plant->translations()
                        ->where('locale', 'sr')
                        ->value('name') ?: $defaultName,
                    'is_primary' => true,
                ],
            );

            $plant->aliases()->firstOrCreate(
                [
                    'locale' => 'sr',
                    'normalized_alias' => static::normalizeName($defaultName),
                ],
                [
                    'alias' => $defaultName,
                    'source' => 'repair',
                ],
            );
        });
    }

    public static function normalizeName(?string $name): string
    {
        return PlantNameNormalizer::normalizeSearch($name);
    }

    public static function supportsSoftDeletes(): bool
    {
        return static::$supportsSoftDeletes ??= Schema::hasColumn((new static())->getTable(), 'deleted_at');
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

    public function translations(): HasMany
    {
        return $this->hasMany(PlantTranslation::class);
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(PlantAlias::class);
    }

    public function duplicateOfPlant(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_plant_id');
    }
}
