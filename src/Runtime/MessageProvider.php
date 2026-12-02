<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Runtime;

/**
 * Source of translated messages. Assign an implementation (or a callable with the same
 * signature) to Environment::$translator.
 */
interface MessageProvider
{
    /**
     * @param string $id        message id (see Messages::computeId)
     * @param string $icuSource the source-language message in ICU MessageFormat syntax
     * @param string $locale    Environment::$locale
     * @return string|array|null translation as ICU string or as compiled parts; null = not translated
     */
    public function translate(string $id, string $icuSource, string $locale): string|array|null;
}
