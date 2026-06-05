<?php

namespace App\Models;

use App\Support\PlantNameNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlantAlias extends Model
{
    protected $fillable = [
        'plant_id',
        'locale',
        'alias',
        'normalized_alias',
        'source',
    ];

    protected static function booted(): void
    {
        static::saving(function (PlantAlias $alias) {
            $alias->locale = trim((string) ($alias->locale ?: 'sr')) ?: 'sr';
            $alias->alias = trim(PlantNameNormalizer::repairDisplayText((string) $alias->alias));
            $alias->normalized_alias = PlantNameNormalizer::normalizeSearch(
                $alias->normalized_alias ?: $alias->alias
            );
            $alias->source = is_string($alias->source) && trim($alias->source) !== ''
                ? trim($alias->source)
                : null;
        });
    }

    public function plant(): BelongsTo
    {
        return $this->belongsTo(Plant::class);
    }
}
