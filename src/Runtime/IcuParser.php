<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Runtime;

/** Parser for the ICU MessageFormat subset used by Soy: {NAME}, {N, plural, ...}, {N, select, ...}, #. */
final class IcuParser
{
    public static function parse(string $s): array
    {
        $i = 0;
        return self::seq($s, $i, false, false);
    }

    private static function seq(string $s, int &$i, bool $nested, bool $inPlural): array
    {
        $parts = [];
        $buf = '';
        $n = strlen($s);
        $flush = static function () use (&$parts, &$buf): void {
            if ($buf !== '') {
                $parts[] = $buf;
                $buf = '';
            }
        };
        while ($i < $n) {
            $c = $s[$i];
            if ($c === "'") {
                if ($i + 1 < $n && $s[$i + 1] === "'") {
                    $buf .= "'";
                    $i += 2;
                } elseif ($i + 1 < $n && ($s[$i + 1] === '{' || $s[$i + 1] === '}' || $s[$i + 1] === '#')) {
                    $j = strpos($s, "'", $i + 1);
                    if ($j === false) {
                        $buf .= substr($s, $i + 1);
                        $i = $n;
                    } else {
                        $buf .= substr($s, $i + 1, $j - $i - 1);
                        $i = $j + 1;
                    }
                } else {
                    $buf .= $c;
                    $i++;
                }
                continue;
            }
            if ($c === '}') {
                if ($nested) {
                    break;
                }
                $buf .= $c;
                $i++;
                continue;
            }
            if ($c === '#' && $inPlural) {
                $flush();
                $parts[] = ['hash'];
                $i++;
                continue;
            }
            if ($c === '{') {
                $flush();
                $i++;
                $parts[] = self::arg($s, $i, $inPlural);
                continue;
            }
            $buf .= $c;
            $i++;
        }
        $flush();
        return $parts;
    }

    private static function arg(string $s, int &$i, bool $inPlural): array
    {
        $n = strlen($s);
        $j = $i;
        while ($j < $n && $s[$j] !== ',' && $s[$j] !== '}') {
            $j++;
        }
        $name = trim(substr($s, $i, $j - $i));
        if ($j >= $n) {
            throw new SoyRuntimeException('Malformed ICU message: ' . $s);
        }
        if ($s[$j] === '}') {
            $i = $j + 1;
            return ['p', $name];
        }
        $i = $j + 1;
        if (!preg_match('/\G\s*(plural|select)\s*,/', $s, $m, 0, $i)) {
            throw new SoyRuntimeException('Unsupported ICU argument type in: ' . $s);
        }
        $type = $m[1];
        $i += strlen($m[0]);
        $offset = 0;
        $cases = [];
        while (true) {
            if (!preg_match('/\G\s*([^\s{}]+)/', $s, $m, 0, $i)) {
                if (preg_match('/\G\s*\}/', $s, $m, 0, $i)) {
                    $i += strlen($m[0]);
                    break;
                }
                throw new SoyRuntimeException('Malformed ICU message: ' . $s);
            }
            $i += strlen($m[0]);
            $sel = $m[1];
            if ($type === 'plural' && str_starts_with($sel, 'offset:')) {
                $offset = (int)substr($sel, 7);
                continue;
            }
            if (!preg_match('/\G\s*\{/', $s, $m, 0, $i)) {
                throw new SoyRuntimeException('Malformed ICU message: ' . $s);
            }
            $i += strlen($m[0]);
            $cases[$sel] = self::seq($s, $i, true, $type === 'plural' || $inPlural);
            $i++; // closing brace of the case
        }
        return $type === 'plural' ? ['plural', '#' . $name, $offset, $cases] : ['select', '#' . $name, $cases];
    }
}
