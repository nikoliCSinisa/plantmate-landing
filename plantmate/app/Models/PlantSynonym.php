<?php

namespace App\Models;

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
        'language',
    ];

    protected static function booted(): void
    {
        static::saving(function (PlantSynonym $synonym) {
            $synonym->local_name = static::normalizeName($synonym->local_name);
            $synonym->search_name = static::normalizeName($synonym->search_name);
            $synonym->provider_search_name = static::normalizeName(
                $synonym->provider_search_name ?: $synonym->search_name
            );
            $synonym->display_name = static::normalizeDisplayName($synonym->display_name);
        });
    }

    public static function normalizeName(?string $value): string
    {
        $normalized = trim(mb_strtolower((string) $value));

        return Str::lower(Str::ascii($normalized));
    }

    public static function normalizeDisplayName(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }

    public function plant(): BelongsTo
    {
        return $this->belongsTo(Plant::class);
    }
}
