<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Runtime;

/** A compact subset of CLDR plural rules (cardinals) for the most common languages. */
final class PluralRules
{
    public static function category(string $locale, int|float $n): string
    {
        $lang = strtolower(preg_replace('/[_-].*$/', '', $locale) ?? $locale);
        $n = abs($n);
        $isInt = floor($n) == $n;
        $i = (int)$n;
        $m10 = $i % 10;
        $m100 = $i % 100;
        switch ($lang) {
            case 'ja': case 'zh': case 'ko': case 'vi': case 'th': case 'id': case 'ms':
                return 'other';
            case 'fr': case 'pt':
                return $n < 2 ? 'one' : 'other';
            case 'ru': case 'uk': case 'be':
                if (!$isInt) {
                    return 'other';
                }
                if ($m10 === 1 && $m100 !== 11) {
                    return 'one';
                }
                if ($m10 >= 2 && $m10 <= 4 && !($m100 >= 12 && $m100 <= 14)) {
                    return 'few';
                }
                return 'many';
            case 'pl':
                if (!$isInt) {
                    return 'other';
                }
                if ($i === 1) {
                    return 'one';
                }
                if ($m10 >= 2 && $m10 <= 4 && !($m100 >= 12 && $m100 <= 14)) {
                    return 'few';
                }
                return 'many';
            case 'cs': case 'sk':
                if (!$isInt) {
                    return 'many';
                }
                return $i === 1 ? 'one' : ($i >= 2 && $i <= 4 ? 'few' : 'other');
            case 'ar':
                if (!$isInt) {
                    return 'other';
                }
                if ($i === 0) {
                    return 'zero';
                }
                if ($i === 1) {
                    return 'one';
                }
                if ($i === 2) {
                    return 'two';
                }
                if ($m100 >= 3 && $m100 <= 10) {
                    return 'few';
                }
                return $m100 >= 11 ? 'many' : 'other';
            case 'he': case 'iw':
                return $i === 1 && $isInt ? 'one' : ($i === 2 && $isInt ? 'two' : 'other');
            default:
                return $isInt && $i === 1 ? 'one' : 'other';
        }
    }
}
