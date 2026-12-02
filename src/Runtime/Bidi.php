<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Runtime;

/** Bidirectional text helpers (a port of the word-count heuristic from soyutils bidi). */
final class Bidi
{
    private const RTL = '\x{0590}-\x{08FF}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFC}\x{10800}-\x{10FFF}\x{1E800}-\x{1EFFF}';
    private const LTR = 'A-Za-z\x{00C0}-\x{00D6}\x{00D8}-\x{00F6}\x{00F8}-\x{02B8}\x{0300}-\x{0590}\x{0900}-\x{1FFF}\x{200E}\x{2C00}-\x{FB1C}\x{FE00}-\x{FE6F}\x{FEFD}-\x{FFFF}';

    public static function globalDir(): int
    {
        return Environment::isRtl() ? -1 : 1;
    }

    public static function mark(): string
    {
        return Environment::isRtl() ? "\u{200F}" : "\u{200E}";
    }

    /** @return int 1 = LTR, -1 = RTL, 0 = neutral */
    public static function textDir(string $text, bool $isHtml = false): int
    {
        if ($isHtml) {
            $text = preg_replace('/<[^>]*>|&[^;\s]+;/', ' ', $text) ?? $text;
        }
        $text = preg_replace('#\bhttps?://\S+#i', ' ', $text) ?? $text;
        $rtl = 0;
        $total = 0;
        foreach (preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $tok) {
            if (preg_match('/[' . self::RTL . ']/u', $tok)) {
                $rtl++;
                $total++;
            } elseif (preg_match('/[' . self::LTR . ']/u', $tok)) {
                $total++;
            }
        }
        if ($total === 0) {
            return 0;
        }
        return $rtl / $total > 0.4 ? -1 : 1;
    }

    public static function dirAttr(string $text, bool $isHtml = false): string
    {
        $d = self::textDir($text, $isHtml);
        if ($d !== 0 && $d !== self::globalDir()) {
            return $d < 0 ? 'dir=rtl' : 'dir=ltr';
        }
        return '';
    }

    /** Direction of the last strongly directional character. */
    private static function exitDir(string $text, bool $isHtml): int
    {
        if ($isHtml) {
            $text = preg_replace('/<[^>]*>|&[^;\s]+;/', ' ', $text) ?? $text;
        }
        if (preg_match('/[' . self::RTL . self::LTR . '](?=[^' . self::RTL . self::LTR . ']*\z)/u', $text, $m)) {
            return preg_match('/[' . self::RTL . ']/u', $m[0]) ? -1 : 1;
        }
        return 0;
    }

    public static function markAfter(string $text, bool $isHtml = false): string
    {
        $g = self::globalDir();
        $exit = self::exitDir($text, $isHtml);
        if ($exit !== 0 && $exit !== $g) {
            return $g < 0 ? "\u{200F}" : "\u{200E}";
        }
        return '';
    }
}
