<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Runtime;

/** Registry of compiled templates and delegate templates. */
final class Registry
{
    /** @var array<string, array{fn:\Closure,kind:string,private:bool}> */
    private static array $templates = [];
    /** @var array<string, array<string, array<int, array{fn:\Closure,pkg:?string,kind:string}>>> name => variant => entries */
    private static array $delegates = [];
    /** @var callable|null fn(string $templateName): void  - may load a file defining the template */
    private static $loader = null;

    public static function add(string $name, \Closure $fn, string $kind, bool $private): void
    {
        self::$templates[$name] = ['fn' => $fn, 'kind' => $kind, 'private' => $private];
    }

    public static function addDelegate(string $name, string $variant, ?string $pkg, \Closure $fn, string $kind): void
    {
        self::$delegates[$name][$variant][] = ['fn' => $fn, 'pkg' => $pkg, 'kind' => $kind];
    }

    public static function setLoader(?callable $loader): void
    {
        self::$loader = $loader;
    }

    public static function has(string $name): bool
    {
        return self::find($name) !== null;
    }

    /** @return array{fn:\Closure,kind:string,private:bool}|null */
    public static function find(string $name): ?array
    {
        if (!isset(self::$templates[$name]) && self::$loader !== null) {
            (self::$loader)($name);
        }
        return self::$templates[$name] ?? null;
    }

    public static function call(string $name, array $data, ?array $ij): string|SanitizedContent
    {
        $t = self::find($name);
        if ($t === null) {
            throw new SoyRuntimeException("Template '$name' is not registered");
        }
        return ($t['fn'])($data, $ij);
    }

    /** Highest-priority active delegate: packaged ones beat the default. */
    public static function delegate(string $name, string $variant): ?\Closure
    {
        if (!isset(self::$delegates[$name]) && self::$loader !== null) {
            (self::$loader)($name);
        }
        $best = null;
        $bestPrio = -1;
        foreach (self::$delegates[$name][$variant] ?? [] as $d) {
            if ($d['pkg'] === null) {
                $prio = 0;
            } elseif (!empty(Environment::$activeDelPackages[$d['pkg']])) {
                $prio = 1;
            } else {
                continue;
            }
            if ($prio > $bestPrio) {
                $best = $d['fn'];
                $bestPrio = $prio;
            }
        }
        return $best;
    }

    /** @return string[] */
    public static function names(): array
    {
        return array_keys(self::$templates);
    }

    public static function clear(): void
    {
        self::$templates = [];
        self::$delegates = [];
    }
}
