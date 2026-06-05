<?php

use App\Support\PlantNameNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('plants')
            ->whereNotNull('reference_url')
            ->orderBy('id')
            ->chunkById(100, function ($plants): void {
                foreach ($plants as $plant) {
                    $normalizedUrl = $this->normalizeReferenceUrl($plant->reference_url);

                    if ($normalizedUrl === null || $normalizedUrl === $plant->reference_url) {
                        continue;
                    }

                    DB::table('plants')
                        ->where('id', $plant->id)
                        ->update(['reference_url' => $normalizedUrl]);
                }
            });
    }

    public function down(): void
    {
        // One-way cleanup only.
    }

    private function normalizeReferenceUrl(?string $url): ?string
    {
        if (!is_string($url) || trim($url) === '') {
            return null;
        }

        $parts = parse_url($url);
        $host = $parts['host'] ?? null;
        $path = $parts['path'] ?? null;

        if (!is_string($host) || !str_ends_with($host, 'sr.wikipedia.org') || !is_string($path)) {
            return $url;
        }

        if (str_starts_with($path, '/sr-el/')) {
            return $url;
        }

        if (str_starts_with($path, '/wiki/')) {
            $slug = urldecode(Str::after($path, '/wiki/'));
        } elseif (str_starts_with($path, '/sr/')) {
            $slug = urldecode(Str::after($path, '/sr/'));
        } else {
            return $url;
        }

        $latinSlug = str_replace(' ', '_', PlantNameNormalizer::transliterateSerbianToLatin($slug));
        $query = isset($parts['query']) ? '?' . $parts['query'] : '';
        $fragment = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';

        return sprintf('https://%s/sr-el/%s%s%s', $host, rawurlencode($latinSlug), $query, $fragment);
    }
};
