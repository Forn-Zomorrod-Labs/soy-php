<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Compiler;

/**
 * Soy -> PHP compiler facade.
 *
 * Options:
 *   file          source path (used for messages and for the generated class name)
 *   phpNamespace  prefix for the generated PHP namespace
 *   className     override the generated class name
 *   globals       array of compile-time globals (name => scalar)
 */
final class Compiler
{
    /** @return array{code:string,class:string,templates:array,delegates:array,namespace:string} */
    public static function compile(string $source, array $options = []): array
    {
        $parser = new Parser($source, (string)($options['file'] ?? ''));
        $ast = $parser->parseFile();
        (new Autoescaper())->run($ast);
        $result = (new CodeGen($options))->generate($ast);
        $result['namespace'] = $ast['namespace'];
        return $result;
    }

    public static function compileFile(string $path, array $options = []): array
    {
        $src = @file_get_contents($path);
        if ($src === false) {
            throw new SoyException("Cannot read $path");
        }
        return self::compile($src, ['file' => $path] + $options);
    }

    /** Parses "name = value" lines (as in --compileTimeGlobalsFile). */
    public static function parseGlobals(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', $text) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || str_starts_with($line, '//')) {
                continue;
            }
            if (!preg_match('/^([\w.]+)\s*=\s*(.*)$/', $line, $m)) {
                continue;
            }
            $v = trim($m[2]);
            if (preg_match('/^([\'"])(.*)\1$/s', $v, $q)) {
                $out[$m[1]] = $q[2];
            } elseif ($v === 'true' || $v === 'false') {
                $out[$m[1]] = $v === 'true';
            } elseif ($v === 'null') {
                $out[$m[1]] = null;
            } elseif (is_numeric($v)) {
                $out[$m[1]] = str_contains($v, '.') || stripos($v, 'e') !== false ? (float)$v : (int)$v;
            } else {
                $out[$m[1]] = $v;
            }
        }
        return $out;
    }
}
