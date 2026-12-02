<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Runtime;

/** Global runtime configuration (locale, plugins, renaming maps, injected data, ...). */
final class Environment
{
    public static string $locale = 'en';
    /** Default injected data ($ij) used when a template is rendered without one. */
    public static array $ij = [];
    /** @var callable|object|null object must implement MessageProvider */
    public static $translator = null;
    /** @var array<string, callable> custom functions (plugins) */
    public static array $functions = [];
    /** @var array<string, callable> custom print directives (plugins): fn($value, ...$args) */
    public static array $directives = [];
    /** @var array<string, mixed> runtime globals referenced as foo.bar.Baz */
    public static array $globals = [];
    /** @var callable|array<string,string>|null CSS class renaming map */
    public static $cssMap = null;
    /** @var callable|array<string,string>|null xid renaming map */
    public static $xidMap = null;
    /** @var array<string,bool> active delpackages */
    public static array $activeDelPackages = [];
    /** Throw when dereferencing null (Soy semantics). Set false for lenient access. */
    public static bool $strict = true;

    public static function isRtl(): bool
    {
        $lang = strtolower(explode('-', str_replace('_', '-', self::$locale))[0]);
        return in_array($lang, ['ar', 'he', 'iw', 'fa', 'ur', 'ps', 'yi', 'dv', 'ku', 'sd', 'ug'], true);
    }

    public static function reset(): void
    {
        self::$locale = 'en';
        self::$ij = [];
        self::$translator = null;
        self::$functions = [];
        self::$directives = [];
        self::$globals = [];
        self::$cssMap = null;
        self::$xidMap = null;
        self::$activeDelPackages = [];
        self::$strict = true;
    }
}
