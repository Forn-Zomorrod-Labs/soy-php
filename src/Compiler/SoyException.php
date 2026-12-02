<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Compiler;

/** Compile-time error with file/line information. */
class SoyException extends \RuntimeException
{
    public function __construct(string $message, public string $soyFile = '', public int $soyLine = 0, ?\Throwable $previous = null)
    {
        $prefix = ($soyFile !== '' ? $soyFile . ':' : '') . ($soyLine > 0 ? $soyLine . ': ' : '');
        parent::__construct($prefix . $message, 0, $previous);
    }
}
