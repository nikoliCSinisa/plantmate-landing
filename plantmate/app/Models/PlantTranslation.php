<?php

namespace App\Models;

use App\Support\PlantNameNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlantTranslation extends Model
{
    protected $fillable = [
        'plant_id',
        'locale',
        'name',
        'is_primary',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (PlantTranslation $translation) {
            $translation->locale = trim((string) ($translation->locale ?: 'sr')) ?: 'sr';
            $translation->name = trim(PlantNameNormalizer::repairDisplayText((string) $translation->name));
        });
    }

    public function plant(): BelongsTo
    {
        return $this->belongsTo(Plant::class);
    }
}
