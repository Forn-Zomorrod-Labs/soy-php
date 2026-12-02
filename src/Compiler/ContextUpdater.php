<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Compiler;

/**
 * Advances a Context over a run of raw template text.
 *
 * The CSS / URI / meta-refresh transition tables are a port of RawTextContextUpdater.java.
 * In the Java compiler the HTML structure (tags, attributes, comments, end of <script>/<style>)
 * is handled by a separate HTML parser and the InferenceEngine; here a small structural scanner
 * (methods pcdata .. beforeValue below) plays that role. The JavaScript lexer (a generated
 * JavaCC class in the original) is approximated by jsScan().
 */
final class ContextUpdater
{
    private const BASE_URL = '~^((https:)?//[0-9a-z.:\[\]-]+/|/[^/\\\\]|[^:/\\\\]+/|[^:/\\\\]*[?#]|about:blank#)~i';

    /** @var array<string, list<array>>|null */
    private static ?array $table = null;

    private function __construct(private string $file, private int $line)
    {
    }

    public static function process(string $text, Context $c, string $file = '', int $line = 0): Context
    {
        return (new self($file, $line))->run($text, $c);
    }

    private function fail(string $msg): never
    {
        throw new SoyException($msg, $this->file, $this->line);
    }

    private function run(string $raw, Context $c): Context
    {
        $n = strlen($raw);
        $i = 0;
        $guard = 0;
        while ($i < $n) {
            $before = [$i, (string)$c];
            [$c, $i] = $this->step($raw, $i, $n, $c);
            if ($before === [$i, (string)$c] && ++$guard > 3) {
                $this->fail("Infinite loop in context $c");
            }
        }
        return $c;
    }

    /** @return array{0:Context,1:int} */
    private function step(string $raw, int $i, int $n, Context $c): array
    {
        switch ($c->state) {
            case 'HTML_PCDATA':
                return $this->pcdata($raw, $i, $n, $c);
            case 'HTML_COMMENT':
                $e = strpos($raw, '-->', $i);
                return $e === false ? [$c, $n] : [$c->with(['state' => 'HTML_PCDATA']), $e + 3];
            case 'HTML_BEFORE_OPEN_TAG_NAME':
            case 'HTML_BEFORE_CLOSE_TAG_NAME':
                return $this->beforeTagName($raw, $i, $n, $c);
            case 'HTML_TAG_NAME':
                return $this->tagName($raw, $i, $n, $c);
            case 'HTML_TAG':
                return $this->tag($raw, $i, $n, $c);
            case 'HTML_ATTRIBUTE_NAME':
                return $this->attrName($raw, $i, $n, $c);
            case 'HTML_BEFORE_ATTRIBUTE_VALUE':
                return $this->beforeValue($raw, $i, $c);
            case 'TEXT':
                return [$c, $n];
        }
        return $this->valueOrBody($raw, $i, $n, $c);
    }

    // ---- HTML structure -----------------------------------------------------

    private function pcdata(string $raw, int $i, int $n, Context $c): array
    {
        $p = strpos($raw, '<', $i);
        if ($p === false) {
            return [$c, $n];
        }
        if (substr($raw, $p, 4) === '<!--') {
            return [$c->with(['state' => 'HTML_COMMENT']), $p + 4];
        }
        if ($p + 1 >= $n) {
            return [$c->with(['state' => 'HTML_BEFORE_OPEN_TAG_NAME']), $n];
        }
        $next = $raw[$p + 1];
        if ($next === '/') {
            if ($p + 2 >= $n) {
                return [$c->with(['state' => 'HTML_BEFORE_CLOSE_TAG_NAME']), $n];
            }
            if (preg_match('/\G[A-Za-z][A-Za-z0-9:_-]*/', $raw, $m, 0, $p + 2)) {
                return [$c->transitionToTagName($m[0], true, [], $this->file, $this->line), $p + 2 + strlen($m[0])];
            }
            return [$c, $p + 2];
        }
        if (preg_match('/\G[A-Za-z][A-Za-z0-9:_-]*/', $raw, $m, 0, $p + 1)) {
            $end = $p + 1 + strlen($m[0]);
            return [$c->transitionToTagName($m[0], false, $this->peekAttrs(substr($raw, $end)), $this->file, $this->line), $end];
        }
        return [$c, $p + 1];
    }

    private function beforeTagName(string $raw, int $i, int $n, Context $c): array
    {
        if (preg_match('/\G[A-Za-z][A-Za-z0-9:_-]*/', $raw, $m, 0, $i)) {
            $end = $i + strlen($m[0]);
            $isEnd = $c->state === 'HTML_BEFORE_CLOSE_TAG_NAME';
            $attrs = $isEnd ? [] : $this->peekAttrs(substr($raw, $end));
            return [$c->transitionToTagName($m[0], $isEnd, $attrs, $this->file, $this->line), $end];
        }
        return [$c->with(['state' => 'HTML_PCDATA']), $i];
    }

    private function tagName(string $raw, int $i, int $n, Context $c): array
    {
        preg_match('/\G[A-Za-z0-9:_-]*/', $raw, $m, 0, $i);
        if ($m[0] !== '') {
            return [$c, $i + strlen($m[0])];
        }
        $ch = $raw[$i];
        if ($ch === '>') {
            return [$c->transitionToAfterTag(), $i + 1];
        }
        if ($ch === '/' && $i + 1 < $n && $raw[$i + 1] === '>') {
            return [$c->transitionToAfterTag(), $i + 2];
        }
        if (ctype_space($ch) || $ch === '/') {
            return [$c->transitionToTagAttributes(), $i + 1];
        }
        return [$c->transitionToTagAttributes(), $i];
    }

    private function tag(string $raw, int $i, int $n, Context $c): array
    {
        $ch = $raw[$i];
        if (ctype_space($ch) || $ch === '"' || $ch === "'" || $ch === '=') {
            return [$c, $i + 1];
        }
        if ($ch === '>') {
            return [$c->transitionToAfterTag(), $i + 1];
        }
        if ($ch === '/') {
            if ($i + 1 < $n && $raw[$i + 1] === '>') {
                return [$c->transitionToAfterTag(), $i + 2];
            }
            return [$c, $i + 1];
        }
        preg_match('/\G[^\s=>\/"\']+/', $raw, $m, 0, $i);
        return [$c->transitionToAttrName($m[0]), $i + strlen($m[0])];
    }

    private function attrName(string $raw, int $i, int $n, Context $c): array
    {
        preg_match('/\G[^\s=>\/"\']*/', $raw, $m, 0, $i);
        if ($m[0] !== '') {
            return [$c, $i + strlen($m[0])];
        }
        $ch = $raw[$i];
        if ($ch === '=') {
            return [$c->with(['state' => 'HTML_BEFORE_ATTRIBUTE_VALUE']), $i + 1];
        }
        if (ctype_space($ch)) {
            preg_match('/\G\s*/', $raw, $ws, 0, $i);
            $j = $i + strlen($ws[0]);
            if ($j >= $n) {
                return [$c, $n];
            }
            if ($raw[$j] === '=') {
                return [$c->with(['state' => 'HTML_BEFORE_ATTRIBUTE_VALUE']), $j + 1];
            }
            return [$c->transitionToTagAttributes(), $j];
        }
        if ($ch === '>') {
            return [$c->transitionToAfterTag(), $i + 1];
        }
        return [$c->transitionToTagAttributes(), $i];
    }

    private function beforeValue(string $raw, int $i, Context $c): array
    {
        $ch = $raw[$i];
        if (ctype_space($ch)) {
            return [$c, $i + 1];
        }
        if ($ch === '"' || $ch === "'") {
            return [$c->transitionToAttrValue($ch === '"' ? 'DOUBLE_QUOTE' : 'SINGLE_QUOTE'), $i + 1];
        }
        if ($ch === '>') {
            return [$c->transitionToAfterTag(), $i + 1];
        }
        return [$c->transitionToAttrValue('SPACE_OR_TAG_END'), $i];
    }

    /** Static attributes of an open tag, looked up in the rest of the current raw text (up to the first '>'). */
    private function peekAttrs(string $rest): array
    {
        $attrs = [];
        $pos = 0;
        $n = strlen($rest);
        while ($pos < $n) {
            if ($rest[$pos] === '>') {
                break;
            }
            if (!preg_match('/\G\s*([^\s=>\/"\']+)/', $rest, $m, 0, $pos)) {
                $pos++;
                continue;
            }
            $name = strtolower($m[1]);
            $pos += strlen($m[0]);
            if (preg_match('/\G\s*=\s*/', $rest, $eq, 0, $pos)) {
                $pos += strlen($eq[0]);
                if (preg_match('/\G(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+))/', $rest, $v, PREG_UNMATCHED_AS_NULL, $pos)) {
                    $attrs[$name] = $v[1] ?? $v[2] ?? $v[3] ?? '';
                    $pos += strlen($v[0]);
                } else {
                    $attrs[$name] = null; // dynamic or unterminated value
                    break;
                }
            } else {
                $attrs[$name] = '';
            }
        }
        return $attrs;
    }

    // ---- attribute values, element bodies ----------------------------------------

    private function valueOrBody(string $raw, int $i, int $n, Context $c): array
    {
        if ($c->delim !== 'NONE') {
            if ($c->delim === 'SPACE_OR_TAG_END') {
                $end = preg_match('/[\s>]/', $raw, $m, PREG_OFFSET_CAPTURE, $i) ? $m[0][1] : false;
            } else {
                $end = strpos($raw, $c->delim === 'DOUBLE_QUOTE' ? '"' : "'", $i);
            }
            $chunk = substr($raw, $i, ($end === false ? $n : $end) - $i);
            $c = $this->sub($c, html_entity_decode($chunk, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($end === false) {
                return [$c, $n];
            }
            return [$c->transitionToTagAttributes(), $c->delim === 'SPACE_OR_TAG_END' ? $end : $end + 1];
        }
        if ($c->body !== '') {
            // HTML5: an end tag is "</name" followed by whitespace, "/" or ">". At the end of the text
            // the next character is unknown, so that position counts as a match too.
            $re = '~</' . preg_quote($c->body, '~') . '(?=[\s/>]|\z)~i';
            if (preg_match($re, $raw, $m, PREG_OFFSET_CAPTURE, $i)) {
                $end = $m[0][1];
                $c = $this->sub($c, substr($raw, $i, $end - $i));
                $error = $c->endTagError();
                if ($error !== null) {
                    $this->fail($error);
                }
                $name = $c->body;
                return [$c->transitionToTagName($name, true, [], $this->file, $this->line), $end + 2 + strlen($name)];
            }
        }
        return [$this->sub($c, substr($raw, $i)), $n];
    }

    // ---- RawTextContextUpdater transitions ----------------------------------------

    private function sub(Context $c, string $chunk): Context
    {
        $len = strlen($chunk);
        $off = 0;
        $guard = 0;
        while ($off < $len) {
            switch ($c->state) {
                case 'JS':
                case 'JS_DQ_STRING':
                case 'JS_SQ_STRING':
                case 'JS_TEMPLATE_LITERAL':
                case 'JS_REGEX':
                case 'JS_BLOCK_COMMENT':
                case 'JS_LINE_COMMENT':
                    return $this->jsScan($c, $chunk, $off);
                case 'HTML_HTML_ATTR_VALUE':
                    return $c->with(['htmlHtmlPos' => 'NOT_START']);
                case 'CSS':
                case 'CSS_COMMENT':
                case 'CSS_DQ_STRING':
                case 'CSS_SQ_STRING':
                case 'CSS_URI':
                case 'CSS_DQ_URI':
                case 'CSS_SQ_URI':
                case 'URI':
                case 'HTML_META_REFRESH_CONTENT':
                    [$next, $used] = $this->applyTransitions($c, $chunk, $off);
                    if ($used === 0 && $next->state === $c->state && ++$guard > 3) {
                        $this->fail("Infinite loop at '" . substr($chunk, $off) . "' / $c");
                    }
                    $c = $next;
                    $off += $used;
                    break;
                default:
                    return $c;
            }
        }
        return $c;
    }

    /** @return array{0:Context,1:int} */
    private function applyTransitions(Context $c, string $chunk, int $off): array
    {
        $text = substr($chunk, $off);
        $tlen = strlen($text);
        $eStart = PHP_INT_MAX;
        $eEnd = -1;
        $eT = null;
        $eG = null;
        foreach (self::transitions($c->state) as $t) {
            if ($t['p'] !== null) {
                $pos = 0;
                while ($pos <= $tlen && preg_match($t['p'], $text, $m, PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL, $pos)) {
                    $start = $m[0][1];
                    if ($start >= $eStart) {
                        break;
                    }
                    $end = $start + strlen($m[0][0]);
                    $groups = array_map(static fn($g) => $g[0] ?? null, $m);
                    if ($t['ok'] === null || ($t['ok'])($c, $groups)) {
                        $eStart = $start;
                        $eEnd = $end;
                        $eT = $t;
                        $eG = $groups;
                        break;
                    }
                    $pos = $end > $start ? $end : $end + 1;
                }
            } elseif ($t['l'] !== null) {
                $needle = $t['l'];
                $range = $eStart !== PHP_INT_MAX ? substr($text, 0, min($eStart + strlen($needle) - 1, $tlen)) : $text;
                $idx = $needle === '' ? 0 : strpos($range, $needle);
                if ($idx !== false && ($t['ok'] === null || ($t['ok'])($c, null)) && $idx < $eStart) {
                    $eStart = $idx;
                    $eEnd = $idx + strlen($needle);
                    $eT = $t;
                    $eG = null;
                }
            } elseif ($tlen < $eStart && ($t['ok'] === null || ($t['ok'])($c, null))) {
                $eStart = $tlen;
                $eEnd = $tlen;
                $eT = $t;
                $eG = null;
            }
        }
        if ($eT === null) {
            $this->fail("Error determining next state when encountering \"$text\" in $c");
        }
        $tOff = $off + ($eStart < $tlen ? $eStart : 0);
        return [($eT['next'])($c, $eG, $chunk, $tOff, $this), $eEnd];
    }

    public function error(string $msg): never
    {
        $this->fail($msg);
    }

    /** @return list<array> */
    private static function transitions(string $state): array
    {
        if (self::$table === null) {
            self::$table = self::buildTable();
        }
        return self::$table[$state];
    }

    private static function lit(string $l, string $to): array
    {
        return ['p' => null, 'l' => $l, 'ok' => null, 'next' => static fn(Context $p) => $p->transitionToState($to)];
    }

    private static function toState(string $re, string $to): array
    {
        return ['p' => $re, 'l' => null, 'ok' => null, 'next' => static fn(Context $p) => $p->transitionToState($to)];
    }

    private static function selfRe(string $re): array
    {
        return ['p' => $re, 'l' => null, 'ok' => null, 'next' => static fn(Context $p) => $p];
    }

    private static function errRe(string $re, string $msg): array
    {
        return ['p' => $re, 'l' => null, 'ok' => null, 'next' => static function (Context $p, $g, $c, $o, ContextUpdater $u) use ($msg): Context {
            $u->error($msg);
        }];
    }

    private static function selfEnd(): array
    {
        return ['p' => null, 'l' => null, 'ok' => null, 'next' => static fn(Context $p) => $p];
    }

    private static function cssUri(string $re, string $uriType): array
    {
        return ['p' => $re, 'l' => null, 'ok' => null, 'next' => static function (Context $p, ?array $g) use ($uriType): Context {
            $d = $g[1] ?? '';
            $state = $d === '"' ? 'CSS_DQ_URI' : ($d === "'" ? 'CSS_SQ_URI' : 'CSS_URI');
            return $p->with(['state' => $state, 'uriType' => $uriType, 'uriPart' => 'START']);
        }];
    }

    private static function uriPart(): array
    {
        return [
            'p' => '/([:.\/&?=#])|\z/',
            'l' => null,
            'ok' => static fn(Context $p) => $p->uriType !== 'TRUSTED_RESOURCE',
            'next' => static function (Context $p, ?array $g, string $chunk, int $off, ContextUpdater $u): Context {
                $part = $p->uriPart;
                if ($part === 'START') {
                    $part = 'MAYBE_SCHEME';
                }
                $m = $g[1] ?? null;
                if ($m !== null && $m !== '') {
                    $part = $u->nextUriPart($part, $m);
                }
                return $p->with(['uriPart' => $part]);
            },
        ];
    }

    private static function uriStart(): array
    {
        return [
            'p' => '/^(javascript|data|blob|filesystem):/i',
            'l' => null,
            'ok' => static fn(Context $p) => $p->uriPart === 'START' && $p->uriType !== 'TRUSTED_RESOURCE',
            'next' => static fn(Context $p) => $p->with(['uriPart' => 'DANGEROUS_SCHEME']),
        ];
    }

    private static function trusted(?string $re): array
    {
        return [
            'p' => $re,
            'l' => null,
            'ok' => static fn(Context $p) => $p->uriType === 'TRUSTED_RESOURCE',
            'next' => static function (Context $ctx, ?array $g, string $chunk, int $off, ContextUpdater $u): Context {
                $match = $g === null ? substr($chunk, $off) : $g[0];
                $part = $ctx->uriPart;
                if ($part === 'START') {
                    if (!preg_match(self::BASE_URL, $match)) {
                        return $ctx->with(['uriPart' => 'TRUSTED_RESOURCE_URI_END']);
                    }
                    $ctx = $ctx->with(['uriPart' => 'AUTHORITY_OR_PATH']);
                    $part = 'AUTHORITY_OR_PATH';
                }
                if ($part === 'AUTHORITY_OR_PATH') {
                    $q = strpos($match, '?');
                    if ($q === false) {
                        $q = strpos($match, '&');
                    }
                    if ($q !== false) {
                        $ctx = $ctx->with(['uriPart' => 'QUERY']);
                        $part = 'QUERY';
                    }
                }
                if ($part === 'AUTHORITY_OR_PATH' || $part === 'QUERY') {
                    return strpos($match, '#') === false ? $ctx : $ctx->with(['uriPart' => 'FRAGMENT']);
                }
                if ($part === 'FRAGMENT' || $part === 'TRUSTED_RESOURCE_URI_END') {
                    return $ctx;
                }
                $u->error('Cannot safely process this TrustedResourceUri at compile time. TrustedResourceUris must have a statically identifiable scheme and host. Either use a hard-coded scheme, or move the calculation of this URL outside of the template and use an ordaining API.');
            },
        ];
    }

    /** Port of getNextUriPart (the Java switch relies on fall-through). */
    public function nextUriPart(string $part, string $ch): string
    {
        if ($part === 'MAYBE_SCHEME' || $part === 'MAYBE_VARIABLE_SCHEME') {
            if ($ch === ':') {
                if ($part === 'MAYBE_VARIABLE_SCHEME') {
                    $this->fail("Soy can't safely process a URI that might start with a variable scheme. For example, {\$x}:{\$y} could have an XSS if \$x is 'javascript' and \$y is attacker-controlled. Either use a hard-coded scheme, or introduce disambiguating characters (e.g. http://{\$x}:{\$y}, ./{\$x}:{\$y}, or {\$x}?foo=:{\$y})");
                }
                return 'AUTHORITY_OR_PATH';
            }
            if ($ch === '/') {
                return 'AUTHORITY_OR_PATH';
            }
            if (($ch === '=' || $ch === '&') && $part === 'MAYBE_VARIABLE_SCHEME') {
                return 'QUERY';
            }
        }
        if (in_array($part, ['MAYBE_SCHEME', 'MAYBE_VARIABLE_SCHEME', 'AUTHORITY_OR_PATH', 'UNKNOWN_PRE_FRAGMENT'], true) && $ch === '?') {
            return 'QUERY';
        }
        if (in_array($part, ['MAYBE_SCHEME', 'MAYBE_VARIABLE_SCHEME', 'AUTHORITY_OR_PATH', 'UNKNOWN_PRE_FRAGMENT', 'QUERY', 'UNKNOWN'], true) && $ch === '#') {
            return 'FRAGMENT';
        }
        if (in_array($part, ['MAYBE_SCHEME', 'MAYBE_VARIABLE_SCHEME', 'AUTHORITY_OR_PATH', 'UNKNOWN_PRE_FRAGMENT', 'QUERY', 'UNKNOWN', 'FRAGMENT', 'DANGEROUS_SCHEME'], true)) {
            return $part;
        }
        $this->fail("Unanticipated URI part: $part");
    }

    private static function buildTable(): array
    {
        $nl = 'Newlines not permitted in string literals.';
        $nl1 = 'Newlines not permitted in string literal.';
        return [
            'CSS' => [
                self::lit('/*', 'CSS_COMMENT'),
                self::lit('"', 'CSS_DQ_STRING'),
                self::lit("'", 'CSS_SQ_STRING'),
                self::cssUri('/(?:[^a-z0-9-]|^)\s*(?:background|background-image|border-image|content|cursor|list-style|list-style-image)\s*:\s*url\s*\(\s*([\'"]?)/i', 'MEDIA'),
                self::cssUri('/@import\b(?:\s+url\s*\()?\s*([\'"]?)/', 'TRUSTED_RESOURCE'),
                self::cssUri('/\burl\s*\(\s*([\'"]?)/i', 'NORMAL'),
                self::selfEnd(),
            ],
            'CSS_COMMENT' => [self::lit('*/', 'CSS'), self::selfEnd()],
            'CSS_DQ_STRING' => [
                self::lit('"', 'CSS'),
                self::selfRe('/\\\\(?:\r\n?|[\n\f"])/'),
                self::errRe('/[\n\r\f]/', $nl),
                self::selfEnd(),
            ],
            'CSS_SQ_STRING' => [
                self::lit("'", 'CSS'),
                self::selfRe('/\\\\(?:\r\n?|[\n\f\'])/'),
                self::errRe('/[\n\r\f]/', $nl),
                self::selfEnd(),
            ],
            'CSS_URI' => [
                self::toState('/[)\s]/', 'CSS'),
                self::uriPart(),
                self::uriStart(),
                self::trusted('/[^);\n\r\f]+/'),
                self::errRe('/["\']/', 'Quotes not permitted in CSS URIs.'),
            ],
            'CSS_SQ_URI' => [
                self::lit("'", 'CSS'),
                self::uriPart(),
                self::uriStart(),
                self::trusted('/[^\'\n\r\f]+/'),
                self::selfRe('/\\\\(?:\r\n?|[\n\f\'])/'),
                self::errRe('/[\n\r\f]/', $nl1),
            ],
            'CSS_DQ_URI' => [
                self::lit('"', 'CSS'),
                self::uriPart(),
                self::uriStart(),
                self::trusted('/[^\n\r\f"]+/'),
                self::selfRe('/\\\\(?:\r\n?|[\n\f"])/'),
                self::errRe('/[\n\r\f]/', $nl1),
            ],
            'URI' => [self::uriPart(), self::uriStart(), self::trusted(null)],
            'HTML_META_REFRESH_CONTENT' => [
                ['p' => '/[,;] *(URL *=? *)?[\'"]?/i', 'l' => null, 'ok' => null,
                    'next' => static fn(Context $p) => $p->with(['state' => 'URI', 'uriType' => 'REFRESH', 'uriPart' => 'START'])],
                self::selfEnd(),
            ],
        ];
    }

    // ---- JavaScript ------------------------------------------------------------

    /**
     * Approximation of the JavaCC JsLexer used by the original. Tracks strings, template literals,
     * regular expressions, comments and whether a following '/' is a regex or a division.
     */
    private function jsScan(Context $c, string $s, int $off): Context
    {
        $n = strlen($s);
        $st = $c->state;
        $slash = $c->slash === 'NONE' ? 'REGEX' : $c->slash;
        $inClass = false;
        for ($i = $off; $i < $n; $i++) {
            $ch = $s[$i];
            switch ($st) {
                case 'JS_DQ_STRING':
                    if ($ch === '\\') {
                        $i++;
                    } elseif ($ch === '"') {
                        $st = 'JS';
                        $slash = 'DIV_OP';
                    }
                    break;
                case 'JS_SQ_STRING':
                    if ($ch === '\\') {
                        $i++;
                    } elseif ($ch === "'") {
                        $st = 'JS';
                        $slash = 'DIV_OP';
                    }
                    break;
                case 'JS_TEMPLATE_LITERAL':
                    if ($ch === '\\') {
                        $i++;
                    } elseif ($ch === '`') {
                        $st = 'JS';
                        $slash = 'DIV_OP';
                    }
                    break;
                case 'JS_REGEX':
                    if ($ch === '\\') {
                        $i++;
                    } elseif ($ch === '[') {
                        $inClass = true;
                    } elseif ($ch === ']') {
                        $inClass = false;
                    } elseif ($ch === '/' && !$inClass) {
                        $st = 'JS';
                        $slash = 'DIV_OP';
                    }
                    break;
                case 'JS_LINE_COMMENT':
                    if ($ch === "\n" || $ch === "\r") {
                        $st = 'JS';
                    }
                    break;
                case 'JS_BLOCK_COMMENT':
                    if ($ch === '*' && $i + 1 < $n && $s[$i + 1] === '/') {
                        $i++;
                        $st = 'JS';
                    }
                    break;
                default:
                    if ($ch === '"') {
                        $st = 'JS_DQ_STRING';
                    } elseif ($ch === "'") {
                        $st = 'JS_SQ_STRING';
                    } elseif ($ch === '`') {
                        $st = 'JS_TEMPLATE_LITERAL';
                    } elseif ($ch === '/') {
                        $d = $i + 1 < $n ? $s[$i + 1] : '';
                        if ($d === '/') {
                            $st = 'JS_LINE_COMMENT';
                            $i++;
                        } elseif ($d === '*') {
                            $st = 'JS_BLOCK_COMMENT';
                            $i++;
                        } elseif ($slash === 'REGEX') {
                            $st = 'JS_REGEX';
                            $inClass = false;
                        } else {
                            $slash = 'REGEX';
                        }
                    } elseif (ctype_alnum($ch) || $ch === '_' || $ch === '$' || $ch === ')' || $ch === ']') {
                        $slash = 'DIV_OP';
                    } elseif (!ctype_space($ch)) {
                        $slash = 'REGEX';
                    }
            }
        }
        return $c->with(['state' => $st, 'slash' => $slash]);
    }
}
