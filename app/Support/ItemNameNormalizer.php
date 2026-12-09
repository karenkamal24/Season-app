<?php

namespace App\Support;

class ItemNameNormalizer
{
    public static function normalize(string $name): string
    {
        $name = trim(mb_strtolower($name, 'UTF-8'));
        $name = preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $name) ?? $name;
        $name = strtr($name, [
            'أ' => 'ا',
            'إ' => 'ا',
            'آ' => 'ا',
            'ة' => 'ه',
            'ى' => 'ي',
        ]);

        return preg_replace('/\s+/u', ' ', $name) ?? $name;
    }
}
