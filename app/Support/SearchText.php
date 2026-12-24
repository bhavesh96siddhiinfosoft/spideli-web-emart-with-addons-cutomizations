<?php

namespace App\Support;

/**
 * F87 (client, 24 Dec 2026): search that ignores case and accents ("bûche" = "buche" = "BUCHE"). Only for comparing;
 * names are always shown as they are written.
 */
class SearchText
{
    /** Lowercase, accents removed, spaces trimmed. */
    public static function norm($text)
    {
        $s = mb_strtolower(trim((string)$text), 'UTF-8');
        if (class_exists('\Normalizer')) {
            $d = \Normalizer::normalize($s, \Normalizer::FORM_D);
            if (is_string($d)) {
                return preg_replace('/\p{Mn}+/u', '', $d);
            }
        }
        // without the intl extension: the accented letters of French, Spanish, Portuguese and German
        return strtr($s, [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ù' => 'u',
            'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'œ' => 'oe', 'æ' => 'ae',
        ]);
    }

    /** Whether $haystack contains $needle, ignoring case and accents ('' = yes). */
    public static function contains($haystack, $needle)
    {
        $n = self::norm($needle);
        return $n === '' || mb_strpos(self::norm($haystack), $n) !== false;
    }
}
