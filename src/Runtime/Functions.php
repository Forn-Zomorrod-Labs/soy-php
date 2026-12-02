<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Runtime;

/** Built-in Soy functions (see documentation/reference/functions.md in the original repository). */
final class Functions
{
    public static function checkNotNull(mixed $v): mixed
    {
        if ($v === null) {
            throw new SoyRuntimeException('checkNotNull() received null');
        }
        return $v;
    }

    public static function length(mixed $list): int
    {
        if (is_array($list)) {
            return count($list);
        }
        if ($list instanceof \Countable) {
            return count($list);
        }
        throw new SoyRuntimeException('length() expects a list');
    }

    public static function concatLists(mixed ...$lists): array
    {
        $out = [];
        foreach ($lists as $l) {
            foreach (Runtime::toList($l) as $v) {
                $out[] = $v;
            }
        }
        return $out;
    }

    public static function listContains(mixed $list, mixed $value): bool
    {
        foreach (Runtime::toList($list) as $v) {
            if (Runtime::eq($v, $value)) {
                return true;
            }
        }
        return false;
    }

    public static function listIndexOf(mixed $list, mixed $value): int
    {
        foreach (Runtime::toList($list) as $i => $v) {
            if (Runtime::eq($v, $value)) {
                return $i;
            }
        }
        return -1;
    }

    public static function join(mixed $list, mixed $sep): string
    {
        return implode(Runtime::str($sep), array_map([Runtime::class, 'str'], Runtime::toList($list)));
    }

    public static function keys(mixed $map): array
    {
        return array_map(static fn($k) => (string)$k, array_keys(Runtime::toData($map)));
    }

    public static function mapKeys(mixed $map): array
    {
        return array_keys(Runtime::toData($map));
    }

    public static function mapToLegacyObjectMap(mixed $map): array
    {
        $out = [];
        foreach (Runtime::toData($map) as $k => $v) {
            $out[(string)$k] = $v;
        }
        return $out;
    }

    public static function legacyObjectMapToMap(mixed $map): array
    {
        return Runtime::toData($map);
    }

    public static function augmentMap(mixed $base, mixed $extra): array
    {
        return array_replace(Runtime::toData($base), Runtime::toData($extra));
    }

    public static function round(mixed $n, mixed $digits = 0): int|float
    {
        $x = Runtime::num($n);
        $d = (int)Runtime::num($digits);
        if (is_nan((float)$x) || is_infinite((float)$x)) {
            return $x;
        }
        if ($d === 0) {
            return (int)\floor($x + 0.5);
        }
        $m = 10 ** $d;
        $r = \floor($x * $m + 0.5) / $m;
        return $d < 0 ? (int)$r : $r;
    }

    public static function floor(mixed $n): int
    {
        return (int)\floor(Runtime::num($n));
    }

    public static function ceiling(mixed $n): int
    {
        return (int)\ceil(Runtime::num($n));
    }

    public static function min(mixed $a, mixed $b): int|float
    {
        return \min(Runtime::num($a), Runtime::num($b));
    }

    public static function max(mixed $a, mixed $b): int|float
    {
        return \max(Runtime::num($a), Runtime::num($b));
    }

    public static function abs(mixed $n): int|float
    {
        return \abs(Runtime::num($n));
    }

    public static function sqrt(mixed $n): float
    {
        return \sqrt((float)Runtime::num($n));
    }

    public static function pow(mixed $a, mixed $b): int|float
    {
        return Runtime::num($a) ** Runtime::num($b);
    }

    public static function toFloat(mixed $n): float
    {
        return (float)Runtime::num($n);
    }

    public static function parseInt(mixed $s): ?int
    {
        $t = trim(Runtime::str($s));
        return preg_match('/^[+-]?\d+$/', $t) === 1 ? (int)$t : null;
    }

    public static function parseFloat(mixed $s): ?float
    {
        $t = trim(Runtime::str($s));
        return is_numeric($t) ? (float)$t : null;
    }

    public static function randomInt(mixed $n): int
    {
        $max = (int)Runtime::num($n);
        if ($max < 1) {
            throw new SoyRuntimeException('randomInt() requires a positive argument');
        }
        return random_int(0, $max - 1);
    }

    public static function range(mixed ...$a): array
    {
        $n = count($a);
        if ($n < 1 || $n > 3) {
            throw new SoyRuntimeException('range() takes 1 to 3 arguments');
        }
        $start = $n === 1 ? 0 : (int)Runtime::num($a[0]);
        $end = (int)Runtime::num($n === 1 ? $a[0] : $a[1]);
        $step = $n === 3 ? (int)Runtime::num($a[2]) : 1;
        if ($step === 0) {
            throw new SoyRuntimeException('range() step must not be zero');
        }
        $out = [];
        if ($step > 0) {
            for ($i = $start; $i < $end; $i += $step) {
                $out[] = $i;
            }
        } else {
            for ($i = $start; $i > $end; $i += $step) {
                $out[] = $i;
            }
        }
        return $out;
    }

    // ---- strings --------------------------------------------------------

    public static function strContains(mixed $s, mixed $sub): bool
    {
        return str_contains(Runtime::str($s), Runtime::str($sub));
    }

    public static function strIndexOf(mixed $s, mixed $sub): int
    {
        $p = mb_strpos(Runtime::str($s), Runtime::str($sub));
        return $p === false ? -1 : $p;
    }

    public static function strLen(mixed $s): int
    {
        return mb_strlen(Runtime::str($s));
    }

    public static function strSub(mixed $s, mixed $start, mixed $end = null): string
    {
        $st = (int)Runtime::num($start);
        $len = $end === null ? null : (int)Runtime::num($end) - $st;
        if ($len !== null && $len < 0) {
            return '';
        }
        return mb_substr(Runtime::str($s), $st, $len);
    }

    public static function strToAsciiLowerCase(mixed $s): string
    {
        return strtr(Runtime::str($s), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
    }

    public static function strToAsciiUpperCase(mixed $s): string
    {
        return strtr(Runtime::str($s), 'abcdefghijklmnopqrstuvwxyz', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ');
    }

    public static function strSmsUriToUri(mixed $s): string
    {
        $t = Runtime::str($s);
        return preg_match('/^sms:[0-9a-z;=\-+._!~*\' \/():&$#?@,]+$/i', $t) === 1 ? Sanitize::normalizeUri($t) : '#zSoyz';
    }

    public static function htmlToText(mixed $html): string
    {
        if (!($html instanceof SanitizedContent) || $html->kind !== SanitizedContent::HTML) {
            return Runtime::str($html);
        }
        $s = $html->content;
        $s = preg_replace('#<(script|style|textarea|title)\b[^>]*>.*?</\1\s*>#is', '', $s) ?? $s;
        $pre = [];
        $s = preg_replace_callback('#<pre\b[^>]*>(.*?)</pre\s*>#is', static function ($m) use (&$pre) {
            $pre[] = $m[1];
            return "\x01" . (count($pre) - 1) . "\x01";
        }, $s) ?? $s;
        $s = preg_replace('#<br\s*/?>#i', "\n", $s) ?? $s;
        $s = preg_replace('#</?(?:address|blockquote|dd|div|dl|dt|h[1-6]|hr|li|ol|p|table|tr|ul)\b[^>]*>#i', "\x02", $s) ?? $s;
        $s = preg_replace('#<(?:td|th)\b[^>]*>#i', "\t", $s) ?? $s;
        $s = preg_replace('#<[^>]*>#', '', $s) ?? $s;
        $s = preg_replace('/[ \t\r\f\n]+/', ' ', $s) ?? $s;
        $s = preg_replace('/ ?\x02(?: ?\x02)* ?/', "\n", $s) ?? $s;
        $s = preg_replace_callback('/\x01(\d+)\x01/', static function ($m) use (&$pre) {
            return strip_tags($pre[(int)$m[1]]);
        }, $s) ?? $s;
        $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim($s);
    }

    // ---- bidi / formatting ---------------------------------------------

    public static function bidiGlobalDir(): int
    {
        return Bidi::globalDir();
    }

    public static function bidiDirAttr(mixed $text, mixed $isHtml = false): string
    {
        return Bidi::dirAttr(Runtime::str($text), Runtime::truthy($isHtml));
    }

    public static function bidiStartEdge(): string
    {
        return Bidi::globalDir() < 0 ? 'right' : 'left';
    }

    public static function bidiEndEdge(): string
    {
        return Bidi::globalDir() < 0 ? 'left' : 'right';
    }

    public static function bidiMark(): string
    {
        return Bidi::mark();
    }

    public static function bidiMarkAfter(mixed $text, mixed $isHtml = false): string
    {
        return Bidi::markAfter(Runtime::str($text), Runtime::truthy($isHtml));
    }

    public static function bidiTextDir(mixed $text, mixed $isHtml = false): int
    {
        return Bidi::textDir(Runtime::str($text), Runtime::truthy($isHtml));
    }

    public static function formatNum(mixed $n, mixed $format = 'decimal', mixed ...$rest): string
    {
        return Sanitize::formatNum($n, $format, ...$rest);
    }
}
