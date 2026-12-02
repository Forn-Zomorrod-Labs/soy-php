<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Compiler;

/**
 * Splits a .soy source into text / tag / literal tokens and strips comments.
 * Token: [type, content, line] where type is 'text' | 'tag' | 'literal'.
 */
final class Lexer
{
    /** @return array<int, array{0:string,1:string,2:int}> */
    public static function tokenize(string $src, string $file = ''): array
    {
        $src = str_replace(["\r\n", "\r"], "\n", $src);
        $n = strlen($src);
        $i = 0;
        $line = 1;
        $tokens = [];
        $buf = '';
        $bufLine = 1;
        $afterTag = true;

        while ($i < $n) {
            $c = $src[$i];

            if ($c === '{') {
                $nx = $i + 1 < $n ? $src[$i + 1] : '';
                // A brace followed by whitespace or '}' is plain text (lenient).
                if ($nx === '' || $nx === ' ' || $nx === "\t" || $nx === "\n" || $nx === '}') {
                    $buf .= $c;
                    $i++;
                    $afterTag = false;
                    continue;
                }
                [$content, $end] = self::scanTag($src, $i, $line, $file);
                if ($buf !== '') {
                    $tokens[] = ['text', $buf, $bufLine];
                    $buf = '';
                }
                $tagLine = $line;
                $line += substr_count($content, "\n");
                $i = $end + 1;
                $trim = trim($content);
                if ($trim === 'literal') {
                    $close = strpos($src, '{/literal}', $i);
                    if ($close === false) {
                        throw new SoyException('Unclosed {literal}', $file, $tagLine);
                    }
                    $raw = substr($src, $i, $close - $i);
                    $tokens[] = ['literal', $raw, $line];
                    $line += substr_count($raw, "\n");
                    $i = $close + strlen('{/literal}');
                } else {
                    $tokens[] = ['tag', $trim, $tagLine];
                }
                $bufLine = $line;
                $afterTag = true;
                continue;
            }

            if ($c === '/' && $i + 1 < $n && ($i === 0 || $afterTag || ctype_space($src[$i - 1]))) {
                $d = $src[$i + 1];
                if ($d === '/') {
                    $e = strpos($src, "\n", $i);
                    $buf = rtrim($buf, " \t");
                    $i = $e === false ? $n : $e;
                    continue;
                }
                if ($d === '*') {
                    $e = strpos($src, '*/', $i + 2);
                    if ($e === false) {
                        throw new SoyException('Unterminated comment', $file, $line);
                    }
                    $comment = substr($src, $i, $e + 2 - $i);
                    $line += substr_count($comment, "\n");
                    $i = $e + 2;
                    continue;
                }
            }

            if ($c === "\n") {
                $line++;
            }
            $buf .= $c;
            $i++;
            $afterTag = false;
        }
        if ($buf !== '') {
            $tokens[] = ['text', $buf, $bufLine];
        }
        return $tokens;
    }

    /** @return array{0:string,1:int} tag content and index of the closing brace */
    private static function scanTag(string $src, int $start, int $line, string $file): array
    {
        $n = strlen($src);
        $i = $start + 1;
        while ($i < $n) {
            $c = $src[$i];
            if ($c === "'" || $c === '"') {
                $q = $c;
                $i++;
                while ($i < $n && $src[$i] !== $q) {
                    if ($src[$i] === '\\') {
                        $i++;
                    }
                    $i++;
                }
                $i++;
                continue;
            }
            if ($c === '}') {
                return [substr($src, $start + 1, $i - $start - 1), $i];
            }
            $i++;
        }
        throw new SoyException('Unterminated tag', $file, $line);
    }
}
