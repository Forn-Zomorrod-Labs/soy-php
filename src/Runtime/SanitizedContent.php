<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Runtime;

/** A string known to be safe for a particular context (Soy "content kind"). */
final class SanitizedContent implements \Stringable
{
    public const HTML = 'html';
    public const ATTRIBUTES = 'attributes';
    public const CSS = 'css';
    public const JS = 'js';
    public const URI = 'uri';
    public const TRUSTED_RESOURCE_URI = 'trusted_resource_uri';
    public const TEXT = 'text';

    /** @param int|null $dir 1 = LTR, -1 = RTL, 0 = neutral, null = unknown */
    public function __construct(public string $content, public string $kind = self::HTML, public ?int $dir = null)
    {
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function __toString(): string
    {
        return $this->content;
    }

    public static function html(string $s): self
    {
        return new self($s, self::HTML);
    }

    public static function attributes(string $s): self
    {
        return new self($s, self::ATTRIBUTES);
    }

    public static function css(string $s): self
    {
        return new self($s, self::CSS);
    }

    public static function js(string $s): self
    {
        return new self($s, self::JS);
    }

    public static function uri(string $s): self
    {
        return new self($s, self::URI);
    }

    public static function text(string $s): self
    {
        return new self($s, self::TEXT);
    }
}
