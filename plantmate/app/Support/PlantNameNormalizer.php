<?php

namespace App\Support;

use Illuminate\Support\Str;

class PlantNameNormalizer
{
    /**
     * @return array<string, string>
     */
    private static function cyrillicToLatinMap(): array
    {
        return [
            'Љ' => 'Lj',
            'Њ' => 'Nj',
            'Џ' => 'Dž',
            'Ђ' => 'Đ',
            'Ж' => 'Ž',
            'Ч' => 'Č',
            'Ћ' => 'Ć',
            'Ш' => 'Š',
            'А' => 'A',
            'Б' => 'B',
            'В' => 'V',
            'Г' => 'G',
            'Д' => 'D',
            'Е' => 'E',
            'З' => 'Z',
            'И' => 'I',
            'Ј' => 'J',
            'К' => 'K',
            'Л' => 'L',
            'М' => 'M',
            'Н' => 'N',
            'О' => 'O',
            'П' => 'P',
            'Р' => 'R',
            'С' => 'S',
            'Т' => 'T',
            'У' => 'U',
            'Ф' => 'F',
            'Х' => 'H',
            'Ц' => 'C',
            'љ' => 'lj',
            'њ' => 'nj',
            'џ' => 'dž',
            'ђ' => 'đ',
            'ж' => 'ž',
            'ч' => 'č',
            'ћ' => 'ć',
            'ш' => 'š',
            'а' => 'a',
            'б' => 'b',
            'в' => 'v',
            'г' => 'g',
            'д' => 'd',
            'е' => 'e',
            'з' => 'z',
            'и' => 'i',
            'ј' => 'j',
            'к' => 'k',
            'л' => 'l',
            'м' => 'm',
            'н' => 'n',
            'о' => 'o',
            'п' => 'p',
            'р' => 'r',
            'с' => 's',
            'т' => 't',
            'у' => 'u',
            'ф' => 'f',
            'х' => 'h',
            'ц' => 'c',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function latinToCyrillicMap(): array
    {
        return [
            'Dž' => 'Џ',
            'DŽ' => 'Џ',
            'dž' => 'џ',
            'Lj' => 'Љ',
            'LJ' => 'Љ',
            'lj' => 'љ',
            'Nj' => 'Њ',
            'NJ' => 'Њ',
            'nj' => 'њ',
            'Đ' => 'Ђ',
            'đ' => 'ђ',
            'Ž' => 'Ж',
            'ž' => 'ж',
            'Č' => 'Ч',
            'č' => 'ч',
            'Ć' => 'Ћ',
            'ć' => 'ћ',
            'Š' => 'Ш',
            'š' => 'ш',
            'A' => 'А',
            'a' => 'а',
            'B' => 'Б',
            'b' => 'б',
            'V' => 'В',
            'v' => 'в',
            'G' => 'Г',
            'g' => 'г',
            'D' => 'Д',
            'd' => 'д',
            'E' => 'Е',
            'e' => 'е',
            'Z' => 'З',
            'z' => 'з',
            'I' => 'И',
            'i' => 'и',
            'J' => 'Ј',
            'j' => 'ј',
            'K' => 'К',
            'k' => 'к',
            'L' => 'Л',
            'l' => 'л',
            'M' => 'М',
            'm' => 'м',
            'N' => 'Н',
            'n' => 'н',
            'O' => 'О',
            'o' => 'о',
            'P' => 'П',
            'p' => 'п',
            'R' => 'Р',
            'r' => 'р',
            'S' => 'С',
            's' => 'с',
            'T' => 'Т',
            't' => 'т',
            'U' => 'У',
            'u' => 'у',
            'F' => 'Ф',
            'f' => 'ф',
            'H' => 'Х',
            'h' => 'х',
            'C' => 'Ц',
            'c' => 'ц',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function asciiMap(): array
    {
        return [
            "d\u{017E}" => 'dz',
            "\u{0111}" => 'dj',
            "\u{010D}" => 'c',
            "\u{0107}" => 'c',
            "\u{0161}" => 's',
            "\u{017E}" => 'z',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function unicodeEscapeMap(): array
    {
        return [
            '\u0107' => "\u{0107}",
            '\u010d' => "\u{010D}",
            '\u0111' => "\u{0111}",
            '\u0161' => "\u{0161}",
            '\u017e' => "\u{017E}",
            '\u0106' => "\u{0106}",
            '\u010C' => "\u{010C}",
            '\u0110' => "\u{0110}",
            '\u0160' => "\u{0160}",
            '\u017D' => "\u{017D}",
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function mojibakeMap(): array
    {
        return [
            'Ãƒâ€¦Ã‚Â¾' => 'ž',
            'Ãƒâ€¦Ã‚Â¡' => 'š',
            'Ãƒâ€žÃ‚Â' => 'č',
            'Ãƒâ€žÃ¢â‚¬Â¡' => 'ć',
            'Ãƒâ€žÃ¢â‚¬Ëœ' => 'đ',
            'Ã…Â¾' => 'ž',
            'Ã…Â¡' => 'š',
            'Ã„Â' => 'č',
            'Ã„â€¡' => 'ć',
            'Ã„â€˜' => 'đ',
            'Ãƒâ€¦Ã‚Â½' => 'Ž',
            'Ãƒâ€¦Ã‚Â ' => 'Š',
            'Ãƒâ€žÃ‚Å’' => 'Č',
            'Ãƒâ€žÃ¢â‚¬Â ' => 'Ć',
            'Ãƒâ€žÂ' => 'Đ',
            'Ã…Â½' => 'Ž',
            'Ã…Â ' => 'Š',
            'Ã„Å’' => 'Č',
            'Ã„â€ ' => 'Ć',
            'Ã„Â' => 'Đ',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function lookupTerms(?string $value): array
    {
        return array_values(array_unique(array_filter([
            static::normalizeLocal($value),
            static::normalizeSearch($value),
        ], static fn (string $term) => $term !== '')));
    }

    public static function normalizeSearch(?string $value): string
    {
        $normalized = static::normalizeLocal($value);

        if ($normalized === '') {
            return '';
        }

        return strtr($normalized, static::asciiMap());
    }

    public static function normalizeSerbianLookup(?string $value): string
    {
        return static::normalizeSearch(static::transliterateSerbianToLatin($value));
    }

    public static function normalizeLocal(?string $value): string
    {
        return Str::of(static::transliterateSerbianToLatin(static::repairDisplayText((string) $value)))
            ->replace('?', ' ')
            ->squish()
            ->lower()
            ->value();
    }

    public static function transliterateSerbianToLatin(?string $value): string
    {
        return strtr(static::repairDisplayText((string) $value), static::cyrillicToLatinMap());
    }

    public static function transliterateSerbianToCyrillic(?string $value): string
    {
        return strtr(static::repairDisplayText((string) $value), static::latinToCyrillicMap());
    }

    public static function repairDisplayText(?string $value): string
    {
        $repaired = strtr((string) $value, static::unicodeEscapeMap());
        $repaired = preg_replace_callback(
            '/\\\\u\{([0-9a-fA-F]+)\}|\\\\u([0-9a-fA-F]{4})/u',
            static function (array $matches): string {
                $hex = $matches[1] ?: $matches[2] ?: null;

                if (!$hex) {
                    return $matches[0];
                }

                return mb_chr(hexdec($hex), 'UTF-8');
            },
            $repaired,
        ) ?: $repaired;
        $repaired = strtr($repaired, static::mojibakeMap());

        if (function_exists('mb_check_encoding') && !mb_check_encoding($repaired, 'UTF-8')) {
            $repaired = mb_convert_encoding($repaired, 'UTF-8', 'UTF-8');
        }

        return $repaired;
    }
}
