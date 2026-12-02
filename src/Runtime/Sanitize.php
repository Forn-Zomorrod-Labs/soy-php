<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Runtime;

/**
 * Print directives and escapers. Tables and regular expressions are taken from
 * EscapingConventions.java and Sanitizers.java of the original compiler.
 * Every directive accepts a value of any type and returns a string.
 *
 * DIRECTIVES metadata: 'cancel' => cancels contextual autoescaping, 'post' => runs after the
 * autoescaper (it works on already escaped HTML), 'm' => implementing method name.
 */
final class Sanitize
{
    public const INNOCUOUS = 'zSoyz';

    public const DIRECTIVES = [
        'escapeHtml' => ['cancel' => true],
        'normalizeHtml' => ['cancel' => true],
        'escapeHtmlRcdata' => ['cancel' => true],
        'filterHtmlScriptPhrasingData' => ['cancel' => true],
        'escapeHtmlAttribute' => ['cancel' => true],
        'escapeHtmlHtmlAttribute' => ['cancel' => true],
        'escapeHtmlAttributeNospace' => ['cancel' => true],
        'filterNumber' => ['cancel' => true],
        'filterHtmlElementName' => ['cancel' => true],
        'filterHtmlAttributes' => ['cancel' => true],
        'escapeJsString' => ['cancel' => true],
        'escapeJs' => ['cancel' => true, 'm' => 'escapeJsString'],
        'escapeJsValue' => ['cancel' => true],
        'escapeJsRegex' => ['cancel' => true],
        'escapeCssString' => ['cancel' => true],
        'filterCssValue' => ['cancel' => true],
        'escapeUri' => ['cancel' => true],
        'normalizeUri' => ['cancel' => true],
        'filterNormalizeUri' => ['cancel' => true],
        'filterNormalizeMediaUri' => ['cancel' => true],
        'filterNormalizeRefreshUri' => ['cancel' => true],
        'filterTrustedResourceUri' => ['cancel' => true],
        'filterImageDataUri' => ['cancel' => true],
        'filterSipUri' => ['cancel' => true],
        'filterSmsUri' => ['cancel' => true],
        'filterTelUri' => ['cancel' => true],
        'filterCspNonceValue' => ['cancel' => true],
        'noAutoescape' => ['cancel' => true],
        'id' => ['cancel' => true, 'm' => 'noAutoescape'],
        'text' => ['cancel' => true, 'm' => 'noAutoescape'],
        'cleanHtml' => ['cancel' => true],
        'whitespaceHtmlAttributes' => [],
        'changeNewlineToBr' => ['post' => true],
        'insertWordBreaks' => ['post' => true],
        'bidiSpanWrap' => ['post' => true],
        'bidiUnicodeWrap' => ['post' => true],
        'truncate' => [],
        'formatNum' => [],
    ];

    /** Optional tags for cleanHtml (TagWhitelist.java was not available: FORMATTING set reconstructed). */
    private const SAFE_FORMATTING = ['b', 'br', 'em', 'i', 's', 'sub', 'sup', 'u'];
    private const SAFE_OPTIONAL = ['li', 'ol', 'ul', 'span'];
    private const VOID_ELEMENTS = [
        'area', 'base', 'br', 'col', 'command', 'embed', 'hr', 'img', 'input', 'keygen', 'link', 'meta',
        'param', 'source', 'track', 'wbr',
    ];

    /** @var array<string, array<string,string>> */
    private static array $maps = [];

    private static function s(mixed $v): string
    {
        return $v instanceof SanitizedContent ? $v->content : Runtime::str($v);
    }

    private static function isKind(mixed $v, string $kind): bool
    {
        return $v instanceof SanitizedContent && $v->kind === $kind;
    }

    private static function pct(string $utf8): string
    {
        return '%' . implode('%', str_split(strtoupper(bin2hex($utf8)), 2));
    }

    private static function map(string $name): array
    {
        if (isset(self::$maps[$name])) {
            return self::$maps[$name];
        }
        $m = [];
        switch ($name) {
            case 'html':
                $m = ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '"' => '&quot;', "'" => '&#39;', "\0" => '&#0;'];
                break;
            case 'normalizeHtml':
                $m = ['<' => '&lt;', '>' => '&gt;', '"' => '&quot;', "'" => '&#39;', "\0" => '&#0;'];
                break;
            case 'htmlNospace':
            case 'normalizeHtmlNospace':
                $m = ['<' => '&lt;', '>' => '&gt;', '"' => '&quot;'];
                if ($name === 'htmlNospace') {
                    $m['&'] = '&amp;';
                }
                foreach (["\0", "\t", "\n", "\x0b", "\x0c", "\r", ' ', "'", '-', '/', '=', '`',
                    "\u{0085}", "\u{00a0}", "\u{2028}", "\u{2029}"] as $ch) {
                    $m[$ch] = '&#' . self::cp($ch) . ';';
                }
                break;
            case 'jsString':
                $m = [
                    "\0" => '\\x00', "\x08" => '\\x08', "\t" => '\\t', "\n" => '\\n', "\x0b" => '\\x0b',
                    "\x0c" => '\\f', "\r" => '\\r', '\\' => '\\\\', '"' => '\\x22', "'" => '\\x27', '/' => '\\/',
                    '&' => '\\x26', '<' => '\\x3c', '=' => '\\x3d', '>' => '\\x3e', '[' => '\\x5b', ']' => '\\x5d',
                    '{' => '\\x7b', '}' => '\\x7d', "\u{0085}" => '\\x85', "\u{2028}" => '\\u2028', "\u{2029}" => '\\u2029',
                ];
                break;
            case 'jsRegex':
                $m = [
                    "\0" => '\\x00', "\x08" => '\\x08', "\t" => '\\t', "\n" => '\\n', "\x0b" => '\\x0b',
                    "\x0c" => '\\f', "\r" => '\\r', '\\' => '\\\\', '"' => '\\x22', "'" => '\\x27', '/' => '\\/',
                    "\u{0085}" => '\\x85', "\u{2028}" => '\\u2028', "\u{2029}" => '\\u2029',
                ];
                foreach (str_split('<>&=$()*+-.:?[]^{|},') as $ch) {
                    $m[$ch] = sprintf('\\x%02x', ord($ch));
                }
                break;
            case 'cssString':
                foreach (["\0", "\x08", "\t", "\n", "\x0b", "\x0c", "\r", "\u{0085}", "\u{00a0}", "\u{2028}", "\u{2029}",
                    '"', "'", '\\', '<', '>', '&', '{', '}', ';', ':', '(', ')', '@', '/', '=', '*'] as $ch) {
                    $m[$ch] = '\\' . dechex(self::cp($ch)) . ' ';
                }
                break;
            case 'normalizeUriWide':
                foreach (["\u{0085}", "\u{00a0}", "\u{2028}", "\u{2029}"] as $ch) {
                    $m[$ch] = self::pct($ch);
                }
                foreach (str_split(":/?#[]@!$&'()*+,;=") as $ch) {
                    $wide = self::utf8(0xff00 + ord($ch) - 0x20);
                    $m[$wide] = self::pct($wide);
                }
                break;
        }
        return self::$maps[$name] = $m;
    }

    private static function cp(string $ch): int
    {
        $o = ord($ch[0]);
        if ($o < 0x80) {
            return $o;
        }
        if ($o < 0xE0) {
            return (($o & 0x1F) << 6) | (ord($ch[1]) & 0x3F);
        }
        return (($o & 0x0F) << 12) | ((ord($ch[1]) & 0x3F) << 6) | (ord($ch[2]) & 0x3F);
    }

    private static function utf8(int $cp): string
    {
        if ($cp < 0x80) {
            return chr($cp);
        }
        if ($cp < 0x800) {
            return chr(0xC0 | ($cp >> 6)) . chr(0x80 | ($cp & 0x3F));
        }
        return chr(0xE0 | ($cp >> 12)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
    }

    // ---- HTML -----------------------------------------------------------

    public static function escapeHtml(mixed $v): string
    {
        if (self::isKind($v, SanitizedContent::HTML)) {
            return $v->content;
        }
        return strtr(self::s($v), self::map('html'));
    }

    public static function normalizeHtml(mixed $v): string
    {
        return strtr(self::s($v), self::map('normalizeHtml'));
    }

    public static function normalizeHtmlNospace(mixed $v): string
    {
        return strtr(self::s($v), self::map('normalizeHtmlNospace'));
    }

    public static function escapeHtmlRcdata(mixed $v): string
    {
        if (self::isKind($v, SanitizedContent::HTML)) {
            return self::normalizeHtml($v->content);
        }
        return strtr(self::s($v), self::map('html'));
    }

    public static function escapeHtmlAttribute(mixed $v): string
    {
        if (self::isKind($v, SanitizedContent::HTML)) {
            return self::stripHtmlTags($v->content, null, true);
        }
        return strtr(self::s($v), self::map('html'));
    }

    public static function escapeHtmlHtmlAttribute(mixed $v): string
    {
        return self::escapeHtml($v);
    }

    public static function escapeHtmlAttributeNospace(mixed $v): string
    {
        if (self::isKind($v, SanitizedContent::HTML)) {
            return self::stripHtmlTags($v->content, null, false);
        }
        return strtr(self::s($v), self::map('htmlNospace'));
    }

    public static function filterNumber(mixed $v): string
    {
        $s = self::s($v);
        return preg_match('/^\d*\.?\d+\z/', $s) === 1 ? $s : self::INNOCUOUS;
    }

    public static function filterHtmlAttributes(mixed $v): string
    {
        if (self::isKind($v, SanitizedContent::ATTRIBUTES)) {
            return $v->content;
        }
        $s = self::s($v);
        $re = '/^(?!on|src|(?:action|archive|background|cite|classid|codebase|content|data|dsync|href|http-equiv|longdesc|style|usemap)\s*$)(?:[a-z0-9_$:-]*)\z/i';
        return preg_match($re, $s) === 1 ? $s : self::INNOCUOUS;
    }

    public static function filterHtmlElementName(mixed $v): string
    {
        $s = self::s($v);
        $re = '/^(?!base|iframe|link|noframes|noscript|object|script|style|textarea|title|xmp)[a-z0-9_$:-]*\z/i';
        return preg_match($re, $s) === 1 ? $s : self::INNOCUOUS;
    }

    public static function filterCspNonceValue(mixed $v): string
    {
        $s = self::s($v);
        return preg_match('/^[a-zA-Z0-9+\/_-]+={0,2}$/', $s) === 1 ? $s : self::INNOCUOUS;
    }

    public static function whitespaceHtmlAttributes(mixed $v): string
    {
        $s = self::s($v);
        return ($s !== '' && $s[0] !== ' ' ? ' ' : '') . $s;
    }

    public static function filterHtmlScriptPhrasingData(mixed $v): string
    {
        $s = self::s($v);
        $start = 0;
        while (($lt = strpos($s, '<', $start)) !== false) {
            if (self::matchPrefixPastEnd('</script', $s, $lt) || self::matchPrefixPastEnd('<!--', $s, $lt)) {
                return self::INNOCUOUS;
            }
            $start = $lt + 1;
        }
        return $s;
    }

    private static function matchPrefixPastEnd(string $needle, string $hay, int $offset): bool
    {
        $n = min(strlen($needle), strlen($hay) - $offset);
        return strncasecmp($needle, substr($hay, $offset), $n) === 0;
    }

    public static function noAutoescape(mixed $v): string
    {
        return self::s($v);
    }

    public static function changeNewlineToBr(mixed $v): string
    {
        return preg_replace('/\r\n|\n|\r/', '<br>', self::s($v)) ?? '';
    }

    public static function insertWordBreaks(mixed $v, mixed $maxChars = 0): string
    {
        $s = self::s($v);
        $max = (int)Runtime::num($maxChars);
        if ($max <= 0) {
            return $s;
        }
        $out = '';
        $count = 0;
        $inTag = false;
        $inEntity = false;
        foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
            if ($inTag) {
                $out .= $ch;
                $inTag = $ch !== '>';
                continue;
            }
            if ($inEntity) {
                $out .= $ch;
                if ($ch === ';') {
                    $inEntity = false;
                    $count++;
                }
                continue;
            }
            if ($ch === '<') {
                $inTag = true;
                $out .= $ch;
                continue;
            }
            if ($ch === '&') {
                $inEntity = true;
                $out .= $ch;
                continue;
            }
            if (ctype_space($ch)) {
                $count = 0;
                $out .= $ch;
                continue;
            }
            if ($count >= $max) {
                $out .= '<wbr>';
                $count = 0;
            }
            $out .= $ch;
            $count++;
        }
        return $out;
    }

    public static function truncate(mixed $v, mixed $maxLength, mixed $addEllipsis = true): string
    {
        $s = self::s($v);
        $max = (int)Runtime::num($maxLength);
        if (mb_strlen($s) <= $max) {
            return $s;
        }
        $ellipsis = Runtime::truthy($addEllipsis);
        if ($ellipsis && $max > 3) {
            $max -= 3;
        } else {
            $ellipsis = false;
        }
        return mb_substr($s, 0, max($max, 0)) . ($ellipsis ? '...' : '');
    }

    // ---- cleanHtml / stripHtmlTags (port of Sanitizers.stripHtmlTags) ---------------

    public static function cleanHtml(mixed $v, mixed ...$optionalTags): string
    {
        if (self::isKind($v, SanitizedContent::HTML)) {
            return $v->content;
        }
        $safe = self::SAFE_FORMATTING;
        foreach ($optionalTags as $t) {
            $t = strtolower(Runtime::str($t));
            if (in_array($t, self::SAFE_OPTIONAL, true)) {
                $safe[] = $t;
            }
        }
        return self::stripHtmlTags(self::s($v), $safe, true);
    }

    /** @param string[]|null $safeTags null strips every tag */
    public static function stripHtmlTags(string $value, ?array $safeTags, bool $rawSpacesAllowed): string
    {
        $normalizer = $rawSpacesAllowed ? 'normalizeHtml' : 'normalizeHtmlNospace';
        $openTags = [];
        $openLists = 0;
        $replaced = self::replaceHtmlTags(
            $value,
            static function (string $tag, ?string $tagName) use ($safeTags, &$openTags, &$openLists): string {
                if ($safeTags === null || $tagName === null) {
                    return '';
                }
                $tagName = strtolower($tagName);
                if (!in_array($tagName, $safeTags, true)) {
                    return '';
                }
                $out = '';
                if ($tag[1] === '/') {
                    $idx = array_search($tagName, array_reverse($openTags, true), true);
                    if ($idx !== false) {
                        $toClose = array_splice($openTags, $idx);
                        foreach ($toClose as $t) {
                            if ($t === 'ol' || $t === 'ul') {
                                $openLists--;
                            }
                        }
                        for ($i = count($toClose) - 1; $i >= 0; $i--) {
                            $out .= '</' . $toClose[$i] . '>';
                        }
                    }
                } elseif ($openLists > 0 || $tagName !== 'li') {
                    if ($tagName === 'ol' || $tagName === 'ul') {
                        $openLists++;
                    }
                    $out .= '<' . $tagName;
                    if (preg_match_all('/([a-zA-Z][a-zA-Z0-9:\-]*)[\t\n\r ]*=[\t\n\r ]*("[^"]*"|\'[^\']*\')/', $tag, $ms, PREG_SET_ORDER)) {
                        foreach ($ms as $m) {
                            if (strcasecmp($m[1], 'dir') === 0) {
                                $dir = strtolower(substr($m[2], 1, -1));
                                if ($dir === 'ltr' || $dir === 'rtl' || $dir === 'auto') {
                                    $out .= ' dir="' . $dir . '"';
                                }
                                break;
                            }
                        }
                    }
                    $out .= '>';
                    if (!in_array($tagName, self::VOID_ELEMENTS, true)) {
                        $openTags[] = $tagName;
                    }
                }
                return $out;
            },
            static function (string $token, bool $isLast) use ($normalizer): string {
                $token = self::$normalizer($token);
                if (!$isLast && str_ends_with($token, '&')) {
                    $token = substr($token, 0, -1) . '&amp;';
                }
                return $token;
            }
        );
        for ($i = count($openTags) - 1; $i >= 0; $i--) {
            $replaced .= '</' . $openTags[$i] . '>';
        }
        return $replaced;
    }

    /**
     * Port of Sanitizers.replaceHtmlTags, including its quirk: when nothing but stripped tags has
     * been emitted so far, the remaining input is returned whole through the text escaper.
     */
    private static function replaceHtmlTags(string $s, \Closure $callback, \Closure $escaper): string
    {
        $buffer = '';
        $l = strlen($s);
        $state = 'DEFAULT';
        $tagBuffer = '';
        $tagName = null;
        $tagStart = -1;
        $i = 0;
        while ($i < $l) {
            if ($state === 'DEFAULT') {
                $lt = strpos($s, '<', $i);
                if ($lt === false) {
                    if ($buffer === '') {
                        return $escaper($s, true);
                    }
                    $buffer .= $escaper(substr($s, $i), true);
                    $i = $l;
                } else {
                    $buffer .= $escaper(substr($s, $i, $lt - $i), false);
                    $tagStart = $lt;
                    $i = $lt + 1;
                    if (preg_match('/^(?:!|\/?([a-zA-Z][a-zA-Z0-9:\-]*))/', substr($s, $i), $m)) {
                        $tagBuffer = '<' . $m[0];
                        $tagName = $m[1] ?? null;
                        if ($tagName === '') {
                            $tagName = null;
                        }
                        $state = 'TAG';
                        $i += strlen($m[0]);
                    } else {
                        $buffer .= $escaper('<', false);
                    }
                }
            } else {
                $c = $s[$i++];
                if ($c === "'" || $c === '"') {
                    $q = strpos($s, $c, $i);
                    if ($q === false) {
                        $i = $l;
                    } else {
                        $tagBuffer .= $c . substr($s, $i, $q + 1 - $i);
                        $i = $q + 1;
                    }
                } elseif ($c === '>') {
                    $tagBuffer .= $c;
                    $buffer .= $callback($tagBuffer, $tagName);
                    $state = 'DEFAULT';
                    $tagBuffer = '';
                    $tagName = null;
                    $tagStart = -1;
                } else {
                    $tagBuffer .= $c;
                }
            }
            if ($state === 'TAG' && $i >= $l) {
                $i = $tagStart + 1;
                $buffer .= $escaper('<', false);
                $state = 'DEFAULT';
                $tagBuffer = '';
                $tagName = null;
                $tagStart = -1;
            }
        }
        return $buffer;
    }

    // ---- JS -------------------------------------------------------------

    public static function escapeJsString(mixed $v): string
    {
        return strtr(self::s($v), self::map('jsString'));
    }

    public static function escapeJsValue(mixed $v): string
    {
        if ($v === null) {
            return ' null ';
        }
        if (is_int($v) || is_float($v)) {
            return ' ' . Runtime::str($v) . ' ';
        }
        if (is_bool($v)) {
            return $v ? ' true ' : ' false ';
        }
        if (self::isKind($v, SanitizedContent::JS)) {
            return $v->content;
        }
        return "'" . self::escapeJsString($v) . "'";
    }

    public static function escapeJsRegex(mixed $v): string
    {
        return strtr(self::s($v), self::map('jsRegex'));
    }

    // ---- CSS ------------------------------------------------------------

    public static function escapeCssString(mixed $v): string
    {
        return strtr(self::s($v), self::map('cssString'));
    }

    public static function filterCssValue(mixed $v): string
    {
        if (self::isKind($v, SanitizedContent::CSS)) {
            return self::embedCss($v->content, false);
        }
        if ($v === null) {
            return '';
        }
        return self::embedCss(self::s($v), true);
    }

    /** Port of Sanitizers.embedCssIntoHtml. */
    private static function embedCss(string $css, bool $stringMode): string
    {
        $re = $stringMode ? '~\]\]>|</|\{|\}|/\*~' : '~\]\]>|</~';
        $out = preg_replace_callback($re, static fn($m) => match ($m[0]) {
            ']]>' => ']]\\>',
            '</' => '<\\/',
            '{' => ' \\{',
            '}' => ' \\}',
            default => '/ *',
        }, $css) ?? $css;
        if ($stringMode && str_ends_with($css, '\\')) {
            $out .= ' ';
        }
        return $out;
    }

    // ---- URIs -----------------------------------------------------------

    /** Guava PercentEscaper("-_.*", plusForSpace=false): everything except [A-Za-z0-9-_.*] is %XX-encoded. */
    public static function escapeUri(mixed $v): string
    {
        return preg_replace_callback('/[^A-Za-z0-9._*-]/', static fn($m) => sprintf('%%%02X', ord($m[0])), self::s($v)) ?? '';
    }

    public static function normalizeUri(mixed $v): string
    {
        $s = preg_replace_callback('/[\x00-\x20\x7f(){}"\'\\\\<>]/', static fn($m) => sprintf('%%%02X', ord($m[0])), self::s($v)) ?? '';
        return strtr($s, self::map('normalizeUriWide'));
    }

    public static function filterNormalizeUri(mixed $v): string
    {
        if (self::isKind($v, SanitizedContent::URI) || self::isKind($v, SanitizedContent::TRUSTED_RESOURCE_URI)) {
            return self::normalizeUri($v->content);
        }
        $s = self::s($v);
        if (preg_match('/^(?!javascript:)(?:[a-z0-9+.-]+:|[^&:\/?#]*(?:[\/?#]|\z))/i', $s) === 1) {
            return self::normalizeUri($s);
        }
        return 'about:invalid#' . self::INNOCUOUS;
    }

    public static function filterNormalizeMediaUri(mixed $v): string
    {
        if (self::isKind($v, SanitizedContent::URI) || self::isKind($v, SanitizedContent::TRUSTED_RESOURCE_URI)) {
            return self::normalizeUri($v->content);
        }
        $s = self::s($v);
        $re = '~^[^&:/?#]*(?:[/?#]|\z)|^https?:|^filesystem:https?:|^ftp:|^data:image/[a-z0-9+-]+;base64,[a-z0-9+/]+=*\z|^blob:~i';
        return preg_match($re, $s) === 1 ? self::normalizeUri($s) : 'about:invalid#' . self::INNOCUOUS;
    }

    public static function filterNormalizeRefreshUri(mixed $v): string
    {
        return str_replace(';', '%3B', self::filterNormalizeUri($v));
    }

    public static function filterTrustedResourceUri(mixed $v): string
    {
        if (self::isKind($v, SanitizedContent::TRUSTED_RESOURCE_URI)) {
            return $v->content;
        }
        return 'about:invalid#' . self::INNOCUOUS;
    }

    public static function filterImageDataUri(mixed $v): string
    {
        $s = self::s($v);
        $re = '~^data:image/(?:bmp|gif|jpe?g|png|tiff|webp|x-icon|avif);base64,[a-z0-9+/]+=*\z~i';
        return preg_match($re, $s) === 1 ? $s : 'data:image/gif;base64,' . self::INNOCUOUS;
    }

    public static function filterSipUri(mixed $v): string
    {
        $s = self::s($v);
        return preg_match('/^sip:[0-9a-z;=\-+._!~*\' \/():&$#?@,]+\z/i', $s) === 1 ? $s : 'about:invalid#' . self::INNOCUOUS;
    }

    public static function filterSmsUri(mixed $v): string
    {
        $s = self::s($v);
        return preg_match('/^sms:[0-9a-z;=\-+._!~*\' \/():&$#?@,]+\z/i', $s) === 1 ? $s : 'about:invalid#' . self::INNOCUOUS;
    }

    public static function filterTelUri(mixed $v): string
    {
        $s = self::s($v);
        return preg_match('/^tel:(?:[0-9a-z;=\-+._!~*\' \/():&$#?@,]|%23|%2C|%3B)+\z/i', $s) === 1 ? $s : 'about:invalid#' . self::INNOCUOUS;
    }

    // ---- bidi, numbers --------------------------------------------------

    public static function bidiSpanWrap(mixed $v): string
    {
        $s = self::s($v);
        $dir = Bidi::textDir($s, true);
        $g = Bidi::globalDir();
        $out = $s;
        if ($dir !== 0 && $dir !== $g) {
            $out = '<span dir="' . ($dir < 0 ? 'rtl' : 'ltr') . '">' . $s . '</span>';
        }
        return $out . Bidi::markAfter($s, true);
    }

    public static function bidiUnicodeWrap(mixed $v): string
    {
        $s = self::s($v);
        $dir = Bidi::textDir($s, false);
        $g = Bidi::globalDir();
        $out = $s;
        if ($dir !== 0 && $dir !== $g) {
            $out = ($dir < 0 ? "\u{202B}" : "\u{202A}") . $s . "\u{202C}";
        }
        return $out . Bidi::markAfter($s, false);
    }

    /** Minimal number formatter: 'decimal' (default), 'percent', 'currency'. */
    public static function formatNum(mixed $v, mixed $format = 'decimal', mixed ...$rest): string
    {
        $n = Runtime::num($v);
        if (is_float($n) && (is_nan($n) || is_infinite($n))) {
            return Runtime::str($n);
        }
        switch (Runtime::str($format)) {
            case 'percent':
                return number_format($n * 100, 0, '.', ',') . '%';
            case 'currency':
                return number_format($n, 2, '.', ',');
            default:
                if (is_int($n)) {
                    return number_format($n, 0, '.', ',');
                }
                $t = rtrim(rtrim(number_format($n, 3, '.', ','), '0'), '.');
                return $t === '' || $t === '-' ? '0' : $t;
        }
    }
}
