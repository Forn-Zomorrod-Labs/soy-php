<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Runtime;

/**
 * {msg} support.
 *
 * A message is compiled to "parts": a list of strings and
 *   ['p', NAME]                       placeholder (value already escaped for its context)
 *   ['hash']                          number inside plural (n - offset)
 *   ['plural', '#VAR', offset, [selector => parts]]   selectors: '=N', 'one', 'few', ..., 'other'
 *   ['select', '#VAR', [case => parts]]               'other' is the default case
 *
 * NOTE: message ids are derived from the ICU form of the source with SHA-1; they are stable
 * and unique but are NOT the Fingerprint2011 ids used by the Java Soy compiler / XLIFF files.
 */
final class Messages
{
    public static function render(string $id, array $parts, array $values, ?string $fallbackId = null, ?array $fallbackParts = null): string
    {
        $tr = Environment::$translator;
        if ($tr !== null) {
            $t = self::translate($tr, $id, $parts);
            if ($t === null && $fallbackId !== null && $fallbackParts !== null) {
                $t = self::translate($tr, $fallbackId, $fallbackParts);
            }
            if ($t !== null) {
                $parts = $t;
            }
        }
        return self::renderParts($parts, $values, null);
    }

    private static function translate(mixed $tr, string $id, array $sourceParts): ?array
    {
        $icu = self::toIcu($sourceParts);
        $r = $tr instanceof MessageProvider
            ? $tr->translate($id, $icu, Environment::$locale)
            : $tr($id, $icu, Environment::$locale);
        if ($r === null) {
            return null;
        }
        return is_string($r) ? IcuParser::parse($r) : $r;
    }

    private static function renderParts(array $parts, array $values, int|float|null $hash): string
    {
        $out = '';
        foreach ($parts as $p) {
            if (is_string($p)) {
                $out .= $p;
                continue;
            }
            switch ($p[0]) {
                case 'p':
                    $out .= Runtime::str($values[$p[1]] ?? '');
                    break;
                case 'hash':
                    $out .= Sanitize::formatNum($hash ?? 0);
                    break;
                case 'plural':
                    [, $key, $offset, $cases] = $p;
                    $n = Runtime::num($values[$key] ?? 0);
                    $exact = '=' . Runtime::str($n);
                    if (isset($cases[$exact])) {
                        $sub = $cases[$exact];
                    } else {
                        $cat = PluralRules::category(Environment::$locale, $n - $offset);
                        $sub = $cases[$cat] ?? $cases['other'] ?? [];
                    }
                    $out .= self::renderParts($sub, $values, $n - $offset);
                    break;
                case 'select':
                    [, $key, $cases] = $p;
                    $v = Runtime::str($values[$key] ?? '');
                    $out .= self::renderParts($cases[$v] ?? $cases['other'] ?? [], $values, $hash);
                    break;
            }
        }
        return $out;
    }

    // ---- ids and ICU serialization -----------------------------------------

    public static function computeId(string $icuSource, string $meaning = ''): string
    {
        return (string)hexdec(substr(sha1($meaning . "\x1f" . $icuSource), 0, 15));
    }

    public static function toIcu(array $parts, bool $inPlural = false): string
    {
        $s = '';
        foreach ($parts as $p) {
            if (is_string($p)) {
                $e = str_replace(["'", '{', '}'], ["''", "'{'", "'}'"], $p);
                $s .= $inPlural ? str_replace('#', "'#'", $e) : $e;
                continue;
            }
            switch ($p[0]) {
                case 'p':
                    $s .= '{' . $p[1] . '}';
                    break;
                case 'hash':
                    $s .= '#';
                    break;
                case 'plural':
                    $c = [];
                    foreach ($p[3] as $k => $sub) {
                        $c[] = $k . '{' . self::toIcu($sub, true) . '}';
                    }
                    $s .= '{' . substr($p[1], 1) . ', plural, ' . ($p[2] ? 'offset:' . $p[2] . ' ' : '') . implode(' ', $c) . '}';
                    break;
                case 'select':
                    $c = [];
                    foreach ($p[2] as $k => $sub) {
                        $c[] = $k . '{' . self::toIcu($sub, $inPlural) . '}';
                    }
                    $s .= '{' . substr($p[1], 1) . ', select, ' . implode(' ', $c) . '}';
                    break;
            }
        }
        return $s;
    }
}
