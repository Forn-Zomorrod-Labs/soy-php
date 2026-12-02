<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Runtime;

/**
 * Core runtime support for compiled templates (the counterpart of runtime.py in the Python backend):
 * type coercions, operators with Soy semantics, data access, calls and plugin dispatch.
 */
final class Runtime
{
    // ---- coercions ------------------------------------------------------

    public static function str(mixed $v): string
    {
        if (is_string($v)) {
            return $v;
        }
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
            return self::floatStr($v);
        }
        if ($v instanceof SanitizedContent) {
            return $v->content;
        }
        if (is_array($v)) {
            if (self::isList($v)) {
                return '[' . implode(', ', array_map([self::class, 'str'], $v)) . ']';
            }
            $parts = [];
            foreach ($v as $k => $x) {
                $parts[] = $k . ': ' . self::str($x);
            }
            return '{' . implode(', ', $parts) . '}';
        }
        if ($v instanceof \Stringable) {
            return (string)$v;
        }
        return '';
    }

    public static function floatStr(float $f): string
    {
        if (is_nan($f)) {
            return 'NaN';
        }
        if (is_infinite($f)) {
            return $f > 0 ? 'Infinity' : '-Infinity';
        }
        if ($f == 0.0) {
            return '0';
        }
        if ($f == floor($f) && abs($f) < 1e15) {
            return sprintf('%.0f', $f);
        }
        $s = json_encode($f);
        if ($s === false) {
            $s = (string)$f;
        }
        return str_replace('.0e', 'e', $s);
    }

    public static function truthy(mixed $v): bool
    {
        if ($v === null || $v === false || $v === '' || $v === 0 || $v === 0.0) {
            return false;
        }
        if (is_float($v) && is_nan($v)) {
            return false;
        }
        if ($v instanceof SanitizedContent) {
            return $v->content !== '';
        }
        return true;
    }

    public static function num(mixed $v): int|float
    {
        if (is_int($v) || is_float($v)) {
            return $v;
        }
        if ($v === null) {
            return 0;
        }
        if (is_bool($v)) {
            return $v ? 1 : 0;
        }
        if (is_string($v) || $v instanceof SanitizedContent) {
            $s = trim(self::str($v));
            return is_numeric($s) ? $s + 0 : NAN;
        }
        throw new SoyRuntimeException('Cannot convert ' . get_debug_type($v) . ' to a number');
    }

    public static function isList(array $a): bool
    {
        $i = 0;
        foreach ($a as $k => $_) {
            if ($k !== $i++) {
                return false;
            }
        }
        return true;
    }

    public static function toList(mixed $v): array
    {
        if (is_array($v)) {
            return array_values($v);
        }
        if ($v instanceof \Traversable) {
            return iterator_to_array($v, false);
        }
        if ($v === null && !Environment::$strict) {
            return [];
        }
        throw new SoyRuntimeException('Expected a list but got ' . get_debug_type($v));
    }

    public static function toData(mixed $v): array
    {
        if (is_array($v)) {
            return $v;
        }
        if ($v === null) {
            return [];
        }
        if ($v instanceof \Traversable) {
            return iterator_to_array($v, true);
        }
        if (is_object($v)) {
            return get_object_vars($v);
        }
        throw new SoyRuntimeException('Expected a record/map for call data but got ' . get_debug_type($v));
    }

    // ---- operators ------------------------------------------------------

    public static function eq(mixed $a, mixed $b): bool
    {
        if ($a instanceof SanitizedContent) {
            $a = $a->content;
        }
        if ($b instanceof SanitizedContent) {
            $b = $b->content;
        }
        if ($a === null || $b === null) {
            return $a === $b;
        }
        if (is_string($a) || is_string($b)) {
            if (is_string($a) && is_string($b)) {
                return $a === $b;
            }
            if (is_array($a) || is_array($b)) {
                return false;
            }
            return self::str($a) === self::str($b);
        }
        if (is_bool($a) || is_bool($b)) {
            return $a === $b;
        }
        if (is_array($a) || is_array($b) || is_object($a) || is_object($b)) {
            return $a === $b;
        }
        return $a == $b;
    }

    private static function rel(string $op, mixed $a, mixed $b): bool
    {
        if (($a instanceof SanitizedContent || is_string($a)) && ($b instanceof SanitizedContent || is_string($b))) {
            $c = strcmp(self::str($a), self::str($b));
            return match ($op) {
                '<' => $c < 0, '>' => $c > 0, '<=' => $c <= 0, default => $c >= 0,
            };
        }
        $x = self::num($a);
        $y = self::num($b);
        return match ($op) {
            '<' => $x < $y, '>' => $x > $y, '<=' => $x <= $y, default => $x >= $y,
        };
    }

    public static function lt(mixed $a, mixed $b): bool
    {
        return self::rel('<', $a, $b);
    }

    public static function gt(mixed $a, mixed $b): bool
    {
        return self::rel('>', $a, $b);
    }

    public static function le(mixed $a, mixed $b): bool
    {
        return self::rel('<=', $a, $b);
    }

    public static function ge(mixed $a, mixed $b): bool
    {
        return self::rel('>=', $a, $b);
    }

    public static function plus(mixed $a, mixed $b): mixed
    {
        if (is_string($a) || is_string($b) || $a instanceof SanitizedContent || $b instanceof SanitizedContent
            || is_array($a) || is_array($b)) {
            return self::str($a) . self::str($b);
        }
        return self::num($a) + self::num($b);
    }

    public static function minus(mixed $a, mixed $b): int|float
    {
        return self::num($a) - self::num($b);
    }

    public static function times(mixed $a, mixed $b): int|float
    {
        return self::num($a) * self::num($b);
    }

    public static function div(mixed $a, mixed $b): float
    {
        return fdiv((float)self::num($a), (float)self::num($b));
    }

    public static function mod(mixed $a, mixed $b): int|float
    {
        $x = self::num($a);
        $y = self::num($b);
        if (is_int($x) && is_int($y)) {
            return $y === 0 ? NAN : $x % $y;
        }
        return fmod((float)$x, (float)$y);
    }

    public static function neg(mixed $a): int|float
    {
        return -self::num($a);
    }

    // ---- data access ----------------------------------------------------

    public static function field(mixed $o, string $name): mixed
    {
        if (is_array($o)) {
            return $o[$name] ?? null;
        }
        if ($o instanceof \ArrayAccess) {
            return $o->offsetExists($name) ? $o[$name] : null;
        }
        if (is_object($o)) {
            if (isset($o->$name)) {
                return $o->$name;
            }
            $u = ucfirst($name);
            foreach (['get' . $u, 'is' . $u, 'has' . $u, $name] as $m) {
                if (method_exists($o, $m)) {
                    return $o->$m();
                }
            }
            return null;
        }
        if ($o === null && !Environment::$strict) {
            return null;
        }
        throw new SoyRuntimeException("Cannot access field '$name' of " . get_debug_type($o));
    }

    public static function index(mixed $o, mixed $k): mixed
    {
        if (is_array($o)) {
            return $o[self::key($k)] ?? null;
        }
        if ($o instanceof \ArrayAccess) {
            $k = self::key($k);
            return $o->offsetExists($k) ? $o[$k] : null;
        }
        if (is_object($o)) {
            return self::field($o, (string)self::key($k));
        }
        if ($o === null && !Environment::$strict) {
            return null;
        }
        throw new SoyRuntimeException('Cannot index into ' . get_debug_type($o));
    }

    public static function key(mixed $k): int|string
    {
        if (is_int($k) || is_string($k)) {
            return $k;
        }
        if (is_float($k)) {
            return $k == floor($k) && abs($k) < 9.0e15 ? (int)$k : self::floatStr($k);
        }
        return self::str($k);
    }

    public static function makeMap(array $pairs): array
    {
        $out = [];
        foreach ($pairs as [$k, $v]) {
            $out[self::key($k)] = $v;
        }
        return $out;
    }

    public static function listComp(mixed $list, ?\Closure $filter, \Closure $map): array
    {
        $out = [];
        foreach (self::toList($list) as $i => $v) {
            if ($filter === null || $filter($v, $i)) {
                $out[] = $map($v, $i);
            }
        }
        return $out;
    }

    // ---- calls, plugins -------------------------------------------------

    public static function callMethod(mixed $o, string $name, array $args): mixed
    {
        if (is_object($o) && !($o instanceof SanitizedContent) && !($o instanceof \Closure) && method_exists($o, $name)) {
            return $o->$name(...$args);
        }
        return Methods::call($o, $name, $args);
    }

    public static function callFunction(string $name, array $args): mixed
    {
        if (isset(Environment::$functions[$name])) {
            return (Environment::$functions[$name])(...$args);
        }
        throw new SoyRuntimeException("Unknown function '$name' (register it in Environment::\$functions)");
    }

    public static function directive(string $name, mixed $value, array $args): mixed
    {
        if (!isset(Environment::$directives[$name])) {
            throw new SoyRuntimeException("Unknown print directive '|$name' (register it in Environment::\$directives)");
        }
        $r = (Environment::$directives[$name])($value, ...$args);
        return is_string($r) || $r instanceof SanitizedContent ? $r : self::str($r);
    }

    public static function global(string $name): mixed
    {
        if (array_key_exists($name, Environment::$globals)) {
            return Environment::$globals[$name];
        }
        $const = str_replace('.', '\\', $name);
        if (defined($const)) {
            return constant($const);
        }
        throw new SoyRuntimeException("Undefined global '$name'");
    }

    public static function call(string $name, array $data, ?array $ij): string|SanitizedContent
    {
        return Registry::call($name, $data, $ij);
    }

    public static function delCall(string $name, mixed $variant, array $data, ?array $ij, bool $allowEmpty): string|SanitizedContent
    {
        $v = $variant === null ? '' : self::str($variant);
        $fn = Registry::delegate($name, $v) ?? ($v !== '' ? Registry::delegate($name, '') : null);
        if ($fn === null) {
            if ($allowEmpty) {
                return '';
            }
            throw new SoyRuntimeException("No active delegate template for '$name' (variant '$v')");
        }
        return $fn($data, $ij);
    }

    // ---- css / xid ------------------------------------------------------

    private static function rename(mixed $map, string $name): string
    {
        if (is_array($map)) {
            return (string)($map[$name] ?? $name);
        }
        if (is_callable($map)) {
            return (string)$map($name);
        }
        return $name;
    }

    public static function css(?string $base, string $selector): string
    {
        if ($base !== null) {
            return self::rename(Environment::$cssMap, $base) . '-' . $selector;
        }
        return self::rename(Environment::$cssMap, $selector);
    }

    public static function xid(string $id): string
    {
        return self::rename(Environment::$xidMap, $id);
    }
}
