<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Compiler;

/** The Soy "line joining" algorithm for raw text between tags. */
final class Whitespace
{
    public static function join(string $text): string
    {
        if ($text === '') {
            return '';
        }
        $lines = explode("\n", $text);
        $last = count($lines) - 1;
        $kept = [];
        foreach ($lines as $i => $l) {
            if ($i > 0) {
                $l = ltrim($l, " \t");
            }
            if ($i < $last) {
                $l = rtrim($l, " \t");
            }
            if ($l !== '') {
                $kept[] = $l;
            }
        }
        $res = '';
        foreach ($kept as $k => $l) {
            if ($k > 0) {
                $prev = $kept[$k - 1];
                $border = str_ends_with($prev, '>') || str_starts_with($l, '<')
                    || str_starts_with($l, '>') || str_starts_with($l, '/>');
                if (!$border) {
                    $res .= ' ';
                }
            }
            $res .= $l;
        }
        return $res;
    }
}
