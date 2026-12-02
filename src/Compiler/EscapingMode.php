<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Compiler;

/**
 * Port of com.google.template.soy.soytree.EscapingMode.
 * Each mode maps to a print directive (|lowerCamelCase) implemented in Soy\Runtime\Sanitize.
 */
final class EscapingMode
{
    /** mode => isHtmlEmbeddable (true if the output never contains quotes) */
    private const MODES = [
        'ESCAPE_HTML' => true,
        'NORMALIZE_HTML' => true,
        'ESCAPE_HTML_RCDATA' => true,
        'FILTER_HTML_SCRIPT_PHRASING_DATA' => false,
        'ESCAPE_HTML_ATTRIBUTE' => true,
        'ESCAPE_HTML_HTML_ATTRIBUTE' => false,
        'ESCAPE_HTML_ATTRIBUTE_NOSPACE' => true,
        'FILTER_NUMBER' => true,
        'FILTER_HTML_ELEMENT_NAME' => true,
        'FILTER_HTML_ATTRIBUTES' => true,
        'ESCAPE_JS_STRING' => false,
        'ESCAPE_JS_VALUE' => false,
        'ESCAPE_JS_REGEX' => false,
        'ESCAPE_CSS_STRING' => true,
        'FILTER_CSS_VALUE' => false,
        'ESCAPE_URI' => true,
        'NORMALIZE_URI' => false,
        'FILTER_NORMALIZE_URI' => false,
        'FILTER_NORMALIZE_MEDIA_URI' => false,
        'FILTER_NORMALIZE_REFRESH_URI' => false,
        'FILTER_TRUSTED_RESOURCE_URI' => false,
        'TEXT' => false,
    ];

    public static function isHtmlEmbeddable(string $mode): bool
    {
        return self::MODES[$mode];
    }

    /** Directive name without the leading '|' (UPPER_UNDERSCORE -> lowerCamel). */
    public static function directive(string $mode): string
    {
        return lcfirst(str_replace('_', '', ucwords(strtolower($mode), '_')));
    }

    /** @return string|null mode for a directive name, or null */
    public static function fromDirective(string $name): ?string
    {
        foreach (self::MODES as $mode => $_) {
            if (self::directive($mode) === $name) {
                return $mode;
            }
        }
        return null;
    }
}
