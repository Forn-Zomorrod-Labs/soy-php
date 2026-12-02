<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Compiler;

/** Helpers for emitting PHP literals. */
final class Php
{
    public static function str(string $s): string
    {
        return "'" . strtr($s, ['\\' => '\\\\', "'" => "\\'"]) . "'";
    }

    public static function float(float $f): string
    {
        if (is_nan($f)) {
            return 'NAN';
        }
        if (is_infinite($f)) {
            return $f > 0 ? 'INF' : '-INF';
        }
        $s = var_export($f, true);
        return str_contains($s, '.') || str_contains($s, 'E') || str_contains($s, 'e') ? $s : $s . '.0';
    }

    public static function lit(mixed $v): string
    {
        if ($v === null) {
            return 'null';
        }
        if (is_bool($v)) {
            return $v ? 'true' : 'false';
        }
        if (is_int($v)) {
            return (string)$v;
        }
        if (is_float($v)) {
            return self::float($v);
        }
        if (is_string($v)) {
            return self::str($v);
        }
        if (is_array($v)) {
            $isList = true;
            $i = 0;
            foreach ($v as $k => $_) {
                if ($k !== $i++) {
                    $isList = false;
                    break;
                }
            }
            $parts = [];
            foreach ($v as $k => $x) {
                $parts[] = ($isList ? '' : self::lit($k) . ' => ') . self::lit($x);
            }
            return '[' . implode(', ', $parts) . ']';
        }
        throw new \InvalidArgumentException('Cannot export value of type ' . gettype($v));
    }
}
