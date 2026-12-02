<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Compiler;

/** Tokenizer for Soy expressions. Token: ['t' => type, 'v' => value]; types: int float str var id op eof. */
final class ExprLexer
{
    private const OPS2 = ['?.', '?[', '?:', '==', '!=', '<=', '>='];
    private const OPS1 = '+-*/%<>?:.,()[]|';

    /** @return array<int, array{t:string,v:mixed}> */
    public static function lex(string $s, string $file = '', int $line = 0): array
    {
        $n = strlen($s);
        $i = 0;
        $out = [];
        while ($i < $n) {
            $c = $s[$i];
            if (ctype_space($c)) {
                $i++;
                continue;
            }
            if ($c === '$') {
                if (!preg_match('/\G\$([A-Za-z_][A-Za-z0-9_]*)/', $s, $m, 0, $i)) {
                    throw new SoyException("Invalid variable reference in '$s'", $file, $line);
                }
                $out[] = ['t' => 'var', 'v' => $m[1]];
                $i += strlen($m[0]);
                continue;
            }
            if ($c === "'" || $c === '"') {
                [$str, $i] = self::readString($s, $i, $file, $line);
                $out[] = ['t' => 'str', 'v' => $str];
                continue;
            }
            if (ctype_digit($c)) {
                if (preg_match('/\G0[xX][0-9a-fA-F]+/', $s, $m, 0, $i)) {
                    $out[] = ['t' => 'int', 'v' => (int)hexdec($m[0])];
                } elseif (preg_match('/\G[0-9]+\.[0-9]+(?:[eE][+-]?[0-9]+)?|\G[0-9]+[eE][+-]?[0-9]+/', $s, $m, 0, $i)) {
                    $out[] = ['t' => 'float', 'v' => (float)$m[0]];
                } else {
                    preg_match('/\G[0-9]+/', $s, $m, 0, $i);
                    $v = strlen($m[0]) > 18 ? (float)$m[0] : (int)$m[0];
                    $out[] = ['t' => is_float($v) ? 'float' : 'int', 'v' => $v];
                }
                $i += strlen($m[0]);
                continue;
            }
            if (ctype_alpha($c) || $c === '_') {
                preg_match('/\G[A-Za-z_][A-Za-z0-9_]*/', $s, $m, 0, $i);
                $out[] = ['t' => 'id', 'v' => $m[0]];
                $i += strlen($m[0]);
                continue;
            }
            if (substr($s, $i, 3) === '...') {
                $out[] = ['t' => 'op', 'v' => '...'];
                $i += 3;
                continue;
            }
            $two = substr($s, $i, 2);
            if (in_array($two, self::OPS2, true)) {
                $out[] = ['t' => 'op', 'v' => $two];
                $i += 2;
                continue;
            }
            if (strpos(self::OPS1, $c) !== false) {
                $out[] = ['t' => 'op', 'v' => $c];
                $i++;
                continue;
            }
            throw new SoyException("Unexpected character '$c' in expression '$s'", $file, $line);
        }
        $out[] = ['t' => 'eof', 'v' => ''];
        return $out;
    }

    /** @return array{0:string,1:int} */
    private static function readString(string $s, int $i, string $file, int $line): array
    {
        $q = $s[$i];
        $i++;
        $n = strlen($s);
        $o = '';
        while ($i < $n) {
            $c = $s[$i];
            if ($c === $q) {
                return [$o, $i + 1];
            }
            if ($c !== '\\') {
                $o .= $c;
                $i++;
                continue;
            }
            $i++;
            if ($i >= $n) {
                break;
            }
            $e = $s[$i];
            switch ($e) {
                case 'n': $o .= "\n"; $i++; break;
                case 'r': $o .= "\r"; $i++; break;
                case 't': $o .= "\t"; $i++; break;
                case 'b': $o .= "\x08"; $i++; break;
                case 'f': $o .= "\f"; $i++; break;
                case 'u':
                    if (!preg_match('/\G[0-9a-fA-F]{4}/', $s, $m, 0, $i + 1)) {
                        throw new SoyException('Invalid \\u escape', $file, $line);
                    }
                    $cp = hexdec($m[0]);
                    $i += 5;
                    if ($cp >= 0xD800 && $cp <= 0xDBFF && preg_match('/\G\\\\u([dD][c-fC-F][0-9a-fA-F]{2})/', $s, $m2, 0, $i)) {
                        $cp = 0x10000 + (($cp - 0xD800) << 10) + (hexdec($m2[1]) - 0xDC00);
                        $i += 6;
                    }
                    $o .= self::utf8((int)$cp);
                    break;
                case 'x':
                    if (!preg_match('/\G[0-9a-fA-F]{2}/', $s, $m, 0, $i + 1)) {
                        throw new SoyException('Invalid \\x escape', $file, $line);
                    }
                    $o .= self::utf8((int)hexdec($m[0]));
                    $i += 3;
                    break;
                default:
                    if ($e >= '0' && $e <= '7' && preg_match('/\G[0-7]{1,3}/', $s, $m, 0, $i)) {
                        $o .= self::utf8((int)octdec($m[0]) & 0xFF);
                        $i += strlen($m[0]);
                    } else {
                        $o .= $e; // \\ \' \" and any other escaped char
                        $i++;
                    }
            }
        }
        throw new SoyException("Unterminated string in expression '$s'", $file, $line);
    }

    public static function utf8(int $cp): string
    {
        if ($cp < 0x80) {
            return chr($cp);
        }
        if ($cp < 0x800) {
            return chr(0xC0 | ($cp >> 6)) . chr(0x80 | ($cp & 0x3F));
        }
        if ($cp < 0x10000) {
            return chr(0xE0 | ($cp >> 12)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
        }
        return chr(0xF0 | ($cp >> 18)) . chr(0x80 | (($cp >> 12) & 0x3F)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
    }
}
