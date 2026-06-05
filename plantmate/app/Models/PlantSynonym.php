<?php

namespace App\Models;

use App\Support\PlantNameNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PlantSynonym extends Model
{
    protected $fillable = [
        'plant_id',
        'local_name',
        'search_name',
        'provider_search_name',
        'display_name',
        'alias_type',
        'source',
        'language',
    ];

    protected static function booted(): void
    {
        static::saving(function (PlantSynonym $synonym) {
            $synonym->local_name = static::normalizeLocalName($synonym->local_name);
            $synonym->search_name = static::normalizeName($synonym->search_name ?: $synonym->local_name);
            $synonym->provider_search_name = static::normalizeName(
                $synonym->provider_search_name ?: $synonym->search_name
            );
            $synonym->display_name = static::normalizeDisplayName($synonym->display_name);
        });
    }

    public static function normalizeName(?string $value): string
    {
        return PlantNameNormalizer::normalizeSearch($value);
    }

    public static function normalizeLocalName(?string $value): string
    {
        return PlantNameNormalizer::normalizeLocal($value);
    }

    public static function normalizeDisplayName(?string $value): ?string
    {
        $trimmed = Str::of(PlantNameNormalizer::repairDisplayText((string) $value))
            ->replace('?', ' ')
            ->squish()
            ->value();

        if ($trimmed === '') {
            return null;
        }

        $preferred = static::preferredDisplayName($trimmed);

        if ($preferred) {
            return $preferred;
        }

        return mb_convert_case($trimmed, MB_CASE_TITLE, 'UTF-8');
    }

    public static function preferredDisplayName(?string $value): ?string
    {
        $normalized = static::normalizeName($value);

        return [
            'sargarepa' => 'Šargarepa',
            'patlidzan' => 'Patlidžan',
            'grasak' => 'Grašak',
            'persun' => 'Peršun',
            'spanac' => 'Spanać',
            'maticnjak' => 'Matičnjak',
            'cesnjak' => 'Češnjak',
            'rotkvica' => 'Rotkvica',
            'blitva' => 'Blitva',
            'krastavac' => 'Krastavac',
            'tikvica' => 'Tikvica',
            'paradajz' => 'Paradajz',
            'bosiljak' => 'Bosiljak',
            'paprika' => 'Paprika',
            'mrkva' => 'Mrkva',
            'kupus' => 'Kupus',
            'krompir' => 'Krompir',
            'djumbir' => 'Đumbir',
        ][$normalized] ?? null;
    }

    public function plant(): BelongsTo
    {
        return $this->belongsTo(Plant::class);
    }
}
