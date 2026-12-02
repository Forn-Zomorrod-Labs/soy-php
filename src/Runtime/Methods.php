<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Runtime;

/** Built-in methods callable with expr.method(args) on lists, maps and strings. */
final class Methods
{
    public static function call(mixed $o, string $name, array $args): mixed
    {
        if (is_array($o)) {
            return self::arrayMethod($o, $name, $args);
        }
        if (is_string($o) || $o instanceof SanitizedContent) {
            return self::stringMethod(Runtime::str($o), $name, $args);
        }
        if ($o === null) {
            throw new SoyRuntimeException("Cannot call method '$name' on null");
        }
        throw new SoyRuntimeException("Unknown method '$name' on " . get_debug_type($o));
    }

    private static function arrayMethod(array $o, string $name, array $a): mixed
    {
        switch ($name) {
            case 'length':
            case 'size':
                return count($o);
            case 'includes':
            case 'contains':
                return Functions::listContains($o, $a[0] ?? null);
            case 'indexOf':
                return Functions::listIndexOf($o, $a[0] ?? null);
            case 'slice':
                $v = array_values($o);
                $start = (int)Runtime::num($a[0] ?? 0);
                $len = isset($a[1]) ? (int)Runtime::num($a[1]) - $start : null;
                return array_slice($v, $start, $len);
            case 'concat':
                return Functions::concatLists($o, ...$a);
            case 'reverse':
                return array_reverse(array_values($o));
            case 'join':
                return Functions::join($o, $a[0] ?? ',');
            case 'sort':
                $v = array_values($o);
                usort($v, static function ($x, $y) {
                    if (Runtime::lt($x, $y)) {
                        return -1;
                    }
                    return Runtime::gt($x, $y) ? 1 : 0;
                });
                return $v;
            case 'get':
                return Runtime::index($o, $a[0] ?? null);
            case 'has':
                return array_key_exists(Runtime::key($a[0] ?? null), $o);
            case 'keys':
                return array_keys($o);
            case 'values':
                return array_values($o);
            case 'entries':
                $out = [];
                foreach ($o as $k => $v) {
                    $out[] = ['key' => $k, 'value' => $v];
                }
                return $out;
        }
        throw new SoyRuntimeException("Unknown method '$name' on list/map");
    }

    private static function stringMethod(string $s, string $name, array $a): mixed
    {
        switch ($name) {
            case 'length':
                return mb_strlen($s);
            case 'indexOf':
                return Functions::strIndexOf($s, $a[0] ?? '');
            case 'includes':
            case 'contains':
                return str_contains($s, Runtime::str($a[0] ?? ''));
            case 'startsWith':
                return str_starts_with($s, Runtime::str($a[0] ?? ''));
            case 'endsWith':
                return str_ends_with($s, Runtime::str($a[0] ?? ''));
        }
        throw new SoyRuntimeException("Unknown method '$name' on string");
    }
}
