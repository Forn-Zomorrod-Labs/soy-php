<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Compiler;

/**
 * Port of com.google.template.soy.parsepasses.contextautoesc.Context.
 *
 * An immutable description of the lexical context at a point in a template. Enumerations are
 * represented as strings named exactly like the Java enum constants.
 *
 * Extra field not present in Java: $body - the element whose body we are currently inside
 * ('script', 'style', 'textarea', 'title', 'xmp'); the Java compiler gets this from its HTML parser.
 */
final class Context
{
    /** HtmlContext in declaration order (union() depends on the order of the tag/attribute states). */
    private const STATE_ORDER = [
        'HTML_PCDATA', 'HTML_RCDATA', 'HTML_BEFORE_OPEN_TAG_NAME', 'HTML_BEFORE_CLOSE_TAG_NAME',
        'HTML_TAG_NAME', 'HTML_TAG', 'HTML_ATTRIBUTE_NAME', 'HTML_BEFORE_ATTRIBUTE_VALUE', 'HTML_COMMENT',
        'HTML_NORMAL_ATTR_VALUE', 'HTML_HTML_ATTR_VALUE', 'HTML_META_REFRESH_CONTENT',
        'HTML_SCRIPT_PHRASING_DATA', 'CSS', 'CSS_COMMENT', 'CSS_DQ_STRING', 'CSS_SQ_STRING', 'CSS_URI',
        'CSS_DQ_URI', 'CSS_SQ_URI', 'JS', 'JS_BLOCK_COMMENT', 'JS_LINE_COMMENT', 'JS_DQ_STRING',
        'JS_SQ_STRING', 'JS_TEMPLATE_LITERAL', 'JS_REGEX', 'URI', 'TEXT',
    ];

    /** Primary escaping mode per state (HtmlContext.getEscapingMode); states missing here cannot be printed into. */
    private const STATE_MODE = [
        'HTML_PCDATA' => 'ESCAPE_HTML', 'HTML_RCDATA' => 'ESCAPE_HTML_RCDATA',
        'HTML_BEFORE_OPEN_TAG_NAME' => 'FILTER_HTML_ELEMENT_NAME', 'HTML_BEFORE_CLOSE_TAG_NAME' => 'FILTER_HTML_ELEMENT_NAME',
        'HTML_TAG' => 'FILTER_HTML_ATTRIBUTES', 'HTML_ATTRIBUTE_NAME' => 'FILTER_HTML_ATTRIBUTES',
        'HTML_COMMENT' => 'ESCAPE_HTML_RCDATA', 'HTML_NORMAL_ATTR_VALUE' => 'ESCAPE_HTML_ATTRIBUTE',
        'HTML_HTML_ATTR_VALUE' => 'ESCAPE_HTML_HTML_ATTRIBUTE', 'HTML_META_REFRESH_CONTENT' => 'FILTER_NUMBER',
        'HTML_SCRIPT_PHRASING_DATA' => 'FILTER_HTML_SCRIPT_PHRASING_DATA',
        'CSS' => 'FILTER_CSS_VALUE', 'CSS_DQ_STRING' => 'ESCAPE_CSS_STRING', 'CSS_SQ_STRING' => 'ESCAPE_CSS_STRING',
        'CSS_URI' => 'NORMALIZE_URI', 'CSS_DQ_URI' => 'NORMALIZE_URI', 'CSS_SQ_URI' => 'NORMALIZE_URI',
        'JS' => 'ESCAPE_JS_VALUE', 'JS_DQ_STRING' => 'ESCAPE_JS_STRING', 'JS_SQ_STRING' => 'ESCAPE_JS_STRING',
        'JS_TEMPLATE_LITERAL' => 'ESCAPE_JS_STRING', 'JS_REGEX' => 'ESCAPE_JS_REGEX',
        'URI' => 'NORMALIZE_URI', 'TEXT' => 'TEXT',
    ];

    private const STATE_ERROR = [
        'HTML_TAG_NAME' => 'Soy can\'t safely print a dynamic value in the middle of a tag name.',
        'HTML_BEFORE_ATTRIBUTE_VALUE' => 'Soy can\'t print a dynamic value directly after "=" in an attribute; wrap the value in quotes.',
        'CSS_COMMENT' => 'Soy can\'t print dynamic values inside a CSS comment.',
        'JS_BLOCK_COMMENT' => 'Soy can\'t print dynamic values inside a JavaScript comment.',
        'JS_LINE_COMMENT' => 'Soy can\'t print dynamic values inside a JavaScript comment.',
    ];

    private const REGULAR_LINK_REL = [
        'alternate', 'amphtml', 'apple-touch-icon', 'apple-touch-icon-precomposed', 'apple-touch-startup-image',
        'author', 'bookmark', 'canonical', 'cite', 'dns-prefetch', 'help', 'icon', 'image_src', 'license', 'me',
        'next', 'preconnect', 'prefetch', 'preload', 'prerender', 'prev', 'search', 'shortcut', 'subresource', 'tag',
    ];

    /** ASSUMPTION: the original list lives in a Constants class that was not provided. */
    private const URI_ATTR_NAMES = [
        'action', 'archive', 'background', 'cite', 'classid', 'codebase', 'data', 'dsync', 'formaction', 'href',
        'icon', 'longdesc', 'manifest', 'poster', 'profile', 'src', 'usemap',
    ];
    private const CUSTOM_URI_ATTR = '/(^|[-_])(uri|url)($|[-_])/i';

    /** States in which an end tag of a <script> element is not a legitimate end of the JavaScript. */
    private const JS_LITERAL_STATES = [
        'JS_SQ_STRING', 'JS_DQ_STRING', 'JS_TEMPLATE_LITERAL', 'JS_REGEX', 'JS_BLOCK_COMMENT', 'JS_LINE_COMMENT',
    ];

    /** The same for a <style> element. */
    private const CSS_LITERAL_STATES = [
        'CSS_SQ_STRING', 'CSS_DQ_STRING', 'CSS_URI', 'CSS_SQ_URI', 'CSS_DQ_URI', 'CSS_COMMENT',
    ];

    private const JS_MIME_SUBTYPES = [
        'javascript', 'ecmascript', 'x-javascript', 'x-ecmascript', 'jscript', 'livescript', 'javascript1.0',
        'javascript1.1', 'javascript1.2', 'javascript1.3', 'javascript1.4', 'javascript1.5',
    ];

    public function __construct(
        public string $state = 'HTML_PCDATA',
        public string $elType = 'NONE',
        public string $attrType = 'NONE',
        public string $delim = 'NONE',
        public string $slash = 'NONE',
        public string $uriPart = 'NONE',
        public string $uriType = 'NONE',
        public string $htmlHtmlPos = 'NONE',
        public int $templateNest = 0,
        public int $jsTplNest = 0,
        public string $body = '',
    ) {
    }

    public function with(array $changes): self
    {
        $n = clone $this;
        foreach ($changes as $k => $v) {
            $n->$k = $v;
        }
        return $n;
    }

    private static function noAttr(): array
    {
        return ['attrType' => 'NONE', 'delim' => 'NONE', 'slash' => 'NONE', 'uriPart' => 'NONE', 'uriType' => 'NONE', 'htmlHtmlPos' => 'NONE'];
    }

    public function equals(self $o): bool
    {
        return $this == $o;
    }

    public static function forKind(string $kind): self
    {
        $c = new self();
        switch ($kind) {
            case 'css':
                return $c->with(['state' => 'CSS']);
            case 'attributes':
                return $c->with(['state' => 'HTML_TAG']);
            case 'js':
                return $c->with(['state' => 'JS', 'slash' => 'REGEX']);
            case 'uri':
                return $c->with(['state' => 'URI', 'uriPart' => 'START', 'uriType' => 'NORMAL']);
            case 'trusted_resource_uri':
                return $c->with(['state' => 'URI', 'uriPart' => 'START', 'uriType' => 'TRUSTED_RESOURCE']);
            case 'text':
                return $c->with(['state' => 'TEXT']);
            default:
                return $c;
        }
    }

    /**
     * Returns an error message if an end tag of the current raw-text element (script or style) is
     * found while this context is inside a string, regular expression, URL, or comment.
     *
     * The HTML parser ends such an element at the first matching end tag no matter what the
     * JavaScript or CSS lexer thinks, so the template author must escape the sequence.
     * Only element bodies are affected: in an attribute value (delimiter other than NONE) the
     * sequence has no special meaning.
     */
    public function endTagError(): ?string
    {
        if ($this->delim !== 'NONE') {
            return null;
        }
        if ($this->body === 'script' && in_array($this->state, self::JS_LITERAL_STATES, true)) {
            return 'Invalid end tag </script> inside a JS string, regular expression or comment; '
                . 'escape it as <\\/script> or \\x3c/script>';
        }
        if ($this->body === 'style' && in_array($this->state, self::CSS_LITERAL_STATES, true)) {
            return 'Invalid end tag </style> inside a CSS string, URL or comment; escape it as \\3c /style>';
        }
        return null;
    }

    // ---- escaping ---------------------------------------------------------

    /** @return string[] EscapingMode names to apply, in order. */
    public function escapingModes(string $file = '', int $line = 0): array
    {
        $mode = self::STATE_MODE[$this->state] ?? null;
        if ($mode === null) {
            throw new SoyException(self::STATE_ERROR[$this->state] ?? "Cannot print dynamic values in context $this", $file, $line);
        }
        $extra = null;
        switch ($this->uriPart) {
            case 'QUERY':
                $mode = 'ESCAPE_URI';
                break;
            case 'START':
                if ($mode !== 'NORMALIZE_URI') {
                    $extra = $mode;
                }
                $mode = match ($this->uriType) {
                    'MEDIA' => 'FILTER_NORMALIZE_MEDIA_URI',
                    'REFRESH' => 'FILTER_NORMALIZE_REFRESH_URI',
                    'TRUSTED_RESOURCE' => 'FILTER_TRUSTED_RESOURCE_URI',
                    default => 'FILTER_NORMALIZE_URI',
                };
                break;
            case 'AUTHORITY_OR_PATH':
            case 'FRAGMENT':
                if ($this->uriType === 'TRUSTED_RESOURCE') {
                    $mode = 'ESCAPE_URI';
                }
                break;
            case 'UNKNOWN':
            case 'UNKNOWN_PRE_FRAGMENT':
                throw new SoyException('Cannot determine which part of the URL this dynamic value is in. Most likely, a preceding conditional block began a ?query or #fragment, but only on one branch.', $file, $line);
            case 'MAYBE_VARIABLE_SCHEME':
                throw new SoyException("Soy can't prove this URI concatenation has a safe scheme at compile time. Either combine adjacent print statements (e.g. {\$x + \$y} instead of {\$x}{\$y}), or introduce disambiguating characters (e.g. {\$x}/{\$y}, {\$x}?y={\$y}, {\$x}&y={\$y}, {\$x}#{\$y})", $file, $line);
            case 'MAYBE_SCHEME':
                throw new SoyException("Soy can't prove this URI has a safe scheme at compile time. Either make sure one of ':', '/', '?', or '#' comes before the dynamic value (e.g. foo/{\$bar}), or move the print statement to the start of the URI to enable runtime validation (e.g. href=\"{'foo' + \$bar}\" instead of href=\"foo{\$bar}\").", $file, $line);
            case 'DANGEROUS_SCHEME':
                throw new SoyException("Soy can't properly escape for this URI scheme. For image sources, you can print full data and blob URIs directly (e.g. src=\"{\$someDataUri}\"). Otherwise, hardcode the full URI in the template or pass a complete SanitizedContent object.", $file, $line);
        }
        switch ($this->delim) {
            case 'SPACE_OR_TAG_END':
                if ($mode === 'ESCAPE_HTML_ATTRIBUTE' || $mode === 'NORMALIZE_URI') {
                    $mode = 'ESCAPE_HTML_ATTRIBUTE_NOSPACE';
                } else {
                    $extra = 'ESCAPE_HTML_ATTRIBUTE_NOSPACE';
                }
                break;
            case 'SINGLE_QUOTE':
            case 'DOUBLE_QUOTE':
                if ($mode === 'NORMALIZE_URI') {
                    $mode = 'ESCAPE_HTML_ATTRIBUTE';
                } elseif (!EscapingMode::isHtmlEmbeddable($mode)) {
                    $extra = 'ESCAPE_HTML_ATTRIBUTE';
                }
                break;
            case 'NONE':
                if ($mode === 'ESCAPE_JS_VALUE') {
                    $extra = 'FILTER_HTML_SCRIPT_PHRASING_DATA';
                }
                break;
        }
        return $extra === null ? [$mode] : [$mode, $extra];
    }

    /**
     * @return array{child:Context,full:string[]}|null null if messages are not supported here
     */
    public function msgStrategy(): ?array
    {
        switch ($this->state) {
            case 'HTML_PCDATA':
                return ['child' => $this, 'full' => []];
            case 'CSS_DQ_STRING':
            case 'CSS_SQ_STRING':
            case 'JS_DQ_STRING':
            case 'JS_SQ_STRING':
            case 'TEXT':
            case 'URI':
                if ($this->state === 'URI' && $this->uriPart !== 'QUERY') {
                    return null;
                }
                return ['child' => new self('TEXT'), 'full' => $this->escapingModes()];
            case 'HTML_RCDATA':
            case 'HTML_NORMAL_ATTR_VALUE':
            case 'HTML_COMMENT':
                return ['child' => $this, 'full' => ['NORMALIZE_HTML']];
        }
        return null;
    }

    public function afterDynamicValue(): self
    {
        if ($this->state === 'JS') {
            return $this->slash === 'REGEX' ? $this->with(['slash' => 'DIV_OP']) : $this;
        }
        if ($this->state === 'HTML_BEFORE_OPEN_TAG_NAME' || $this->state === 'HTML_BEFORE_CLOSE_TAG_NAME') {
            return $this->with(['state' => 'HTML_TAG_NAME', 'elType' => 'NORMAL']);
        }
        if ($this->state === 'HTML_TAG') {
            return $this->with(['state' => 'HTML_ATTRIBUTE_NAME', 'attrType' => 'PLAIN_TEXT']);
        }
        if ($this->uriPart === 'START') {
            return $this->with(['uriPart' => $this->uriType === 'TRUSTED_RESOURCE' ? 'AUTHORITY_OR_PATH' : 'MAYBE_VARIABLE_SCHEME']);
        }
        return $this;
    }

    // ---- structural transitions -------------------------------------------

    public function transitionToState(string $state): self
    {
        $c = $this->with(['state' => $state, 'uriPart' => 'NONE']);
        if ($this->uriPart !== 'NONE') {
            $c->uriType = 'NONE';
        }
        return $c;
    }

    /** @param array<string,?string> $attrs static attributes of an open tag (lower-case name => static value or null) */
    public function transitionToTagName(string $tagName, bool $isEnd, array $attrs = [], string $file = '', int $line = 0): self
    {
        $tag = strtolower($tagName);
        $nest = $this->templateNest;
        if ($tag === 'template') {
            $nest += $isEnd ? -1 : 1;
            if ($nest < 0) {
                throw new SoyException('Saw an html5 </template> without encountering <template>.', $file, $line);
            }
        }
        if ($isEnd) {
            return $this->with(['state' => 'HTML_TAG_NAME', 'elType' => 'NORMAL', 'templateNest' => $nest, 'body' => ''] + self::noAttr());
        }
        $el = match ($tag) {
            'img', 'image' => 'MEDIA',
            'iframe' => 'IFRAME',
            'script' => self::scriptType($attrs['type'] ?? null, array_key_exists('type', $attrs)),
            'style' => 'STYLE',
            'base' => 'BASE',
            'link' => self::linkType($attrs),
            'meta' => (isset($attrs['http-equiv']) && strtolower($attrs['http-equiv']) === 'refresh') ? 'META_REFRESH' : 'NORMAL',
            'object' => 'OBJECT',
            'textarea' => 'TEXTAREA',
            'title' => 'TITLE',
            'xmp' => 'XMP',
            default => 'NORMAL',
        };
        return $this->with(['state' => 'HTML_TAG_NAME', 'elType' => $el, 'templateNest' => $nest] + self::noAttr());
    }

    private static function scriptType(?string $type, bool $present): string
    {
        if (!$present || $type === null) {
            return 'SCRIPT';
        }
        $t = strtolower(trim($type));
        if ($t === 'module' || $t === 'speculationrules' || $t === 'importmap') {
            return 'SCRIPT';
        }
        $base = trim(explode(';', $t)[0]);
        if (!str_contains($base, '/')) {
            return 'SCRIPT_DATA';
        }
        [$main, $sub] = explode('/', $base, 2);
        if (in_array($main, ['text', 'application'], true) && in_array($sub, self::JS_MIME_SUBTYPES, true)) {
            return 'SCRIPT';
        }
        if (($sub === 'json' && in_array($main, ['text', 'application'], true)) || str_ends_with($sub, '+json')) {
            return 'SCRIPT';
        }
        return 'SCRIPT_DATA';
    }

    private static function linkType(array $attrs): string
    {
        if (!array_key_exists('rel', $attrs) && array_key_exists('itemprop', $attrs)) {
            return 'NORMAL';
        }
        $rel = $attrs['rel'] ?? null;
        $re = '/\A((\A|\s+)(' . implode('|', array_map(static fn($s) => preg_quote($s, '/'), self::REGULAR_LINK_REL)) . '))*\s*\z/i';
        return $rel !== null && preg_match($re, $rel) === 1 ? 'NORMAL' : 'LINK_EXECUTABLE';
    }

    public function transitionToTagAttributes(): self
    {
        return $this->with(['state' => 'HTML_TAG'] + self::noAttr());
    }

    /** $tagName: lower-case name of the tag that is being closed (used for RCDATA/script bodies). */
    public function transitionToAfterTag(string $tagName = ''): self
    {
        $c = $this->with(self::noAttr());
        switch ($this->elType) {
            case 'SCRIPT':
                return $c->with(['state' => 'JS', 'slash' => 'REGEX', 'elType' => 'NONE', 'body' => 'script']);
            case 'SCRIPT_DATA':
                return $c->with(['state' => 'HTML_SCRIPT_PHRASING_DATA', 'elType' => 'NONE', 'body' => 'script']);
            case 'STYLE':
                return $c->with(['state' => 'CSS', 'elType' => 'NONE', 'body' => 'style']);
            case 'TEXTAREA':
            case 'TITLE':
            case 'XMP':
                return $c->with(['state' => 'HTML_RCDATA', 'body' => strtolower($this->elType)]);
            case 'NONE':
                return $c->with(['state' => 'HTML_PCDATA', 'body' => '']);
            default:
                return $c->with(['state' => 'HTML_PCDATA', 'elType' => 'NONE', 'body' => '']);
        }
    }

    public function transitionToAttrName(string $attrName): self
    {
        $name = strtolower($attrName);
        $colon = strrpos($name, ':');
        $local = $colon === false ? $name : substr($name, $colon + 1);
        $attr = 'PLAIN_TEXT';
        $uriType = 'NONE';
        $el = $this->elType;
        if (str_starts_with($local, 'on') || $name === 'ng-init') {
            $attr = 'SCRIPT';
        } elseif ($local === 'style') {
            $attr = 'STYLE';
        } elseif ($el === 'MEDIA' && ($name === 'src' || $name === 'xlink:href')) {
            $attr = 'URI';
            $uriType = 'MEDIA';
        } elseif (($el === 'SCRIPT' && $name === 'src') || ($el === 'IFRAME' && $name === 'src')
            || ($el === 'LINK_EXECUTABLE' && $name === 'href') || ($el === 'OBJECT' && $name === 'data')
            || ($el === 'BASE' && $name === 'href')) {
            $attr = 'URI';
            $uriType = 'TRUSTED_RESOURCE';
        } elseif (in_array($local, self::URI_ATTR_NAMES, true) || preg_match(self::CUSTOM_URI_ATTR, $local) === 1
            || $name === 'xmlns' || str_starts_with($name, 'xmlns:')) {
            $attr = 'URI';
            $uriType = 'NORMAL';
        } elseif ($el === 'META_REFRESH' && $name === 'content') {
            $attr = 'META_REFRESH_CONTENT';
        } elseif ($el === 'IFRAME' && $name === 'srcdoc') {
            $attr = 'HTML';
        }
        return $this->with(['state' => 'HTML_ATTRIBUTE_NAME'] + self::noAttr())->with(['attrType' => $attr, 'uriType' => $uriType]);
    }

    public function transitionToAttrValue(string $delim): self
    {
        $c = self::afterAttributeDelimiter($this->elType, $this->attrType, $delim, $this->uriType, $this->templateNest);
        $c->body = $this->body;
        return $c;
    }

    public static function afterAttributeDelimiter(string $el, string $attr, string $delim, string $uriType, int $nest): self
    {
        $c = new self('HTML_NORMAL_ATTR_VALUE');
        switch ($attr) {
            case 'PLAIN_TEXT':
                break;
            case 'SCRIPT':
                $c->state = 'JS';
                $c->slash = 'REGEX';
                break;
            case 'STYLE':
                $c->state = 'CSS';
                break;
            case 'HTML':
                $c->state = 'HTML_HTML_ATTR_VALUE';
                break;
            case 'META_REFRESH_CONTENT':
                $c->state = 'HTML_META_REFRESH_CONTENT';
                break;
            case 'URI':
                $c->state = 'URI';
                $c->uriPart = 'START';
                break;
            default:
                throw new \LogicException("Unexpected attribute type $attr");
        }
        $c->elType = $el;
        $c->attrType = $attr;
        $c->delim = $delim;
        $c->uriType = $uriType;
        $c->templateNest = $nest;
        return $c;
    }

    // ---- validity of end contexts -----------------------------------------

    public function isValidEndContext(string $kind): bool
    {
        if ($this->templateNest !== 0) {
            return false;
        }
        return match ($kind) {
            'css' => $this->state === 'CSS' && $this->elType === 'NONE',
            'html' => $this->state === 'HTML_PCDATA' && $this->elType === 'NONE',
            'attributes' => $this->state === 'HTML_ATTRIBUTE_NAME' || $this->state === 'HTML_TAG',
            'js' => $this->state === 'JS' && $this->elType === 'NONE',
            'uri' => $this->state === 'URI' && $this->uriType === 'NORMAL' && $this->uriPart !== 'START',
            'text' => $this->state === 'TEXT',
            'trusted_resource_uri' => $this->state === 'URI' && $this->uriType === 'TRUSTED_RESOURCE' && $this->uriPart !== 'START',
            default => true,
        };
    }

    public function endMismatchCause(string $kind): string
    {
        if ($kind === 'attributes') {
            return 'an unterminated attribute value, or ending with an unquoted attribute';
        }
        return match ($this->state) {
            'HTML_TAG_NAME', 'HTML_TAG', 'HTML_ATTRIBUTE_NAME', 'HTML_NORMAL_ATTR_VALUE' => 'an unterminated HTML tag or attribute',
            'CSS' => 'an unclosed style block or attribute',
            'JS', 'JS_LINE_COMMENT' => 'an unclosed script block or attribute',
            'CSS_COMMENT', 'HTML_COMMENT', 'JS_BLOCK_COMMENT' => 'an unterminated comment',
            'CSS_DQ_STRING', 'CSS_SQ_STRING', 'JS_DQ_STRING', 'JS_SQ_STRING' => 'an unterminated string literal',
            'URI', 'CSS_URI', 'CSS_DQ_URI', 'CSS_SQ_URI' => 'an unterminated or empty URI',
            'JS_REGEX' => 'an unterminated regular expression',
            default => $this->templateNest !== 0 ? 'an unterminated <template> element' : 'unknown to compiler',
        };
    }

    // ---- union of contexts (branches of if/switch/loops) ---------------------

    private static function unionUriParts(string $a, string $b): string
    {
        if ($a === 'DANGEROUS_SCHEME' || $b === 'DANGEROUS_SCHEME') {
            return 'DANGEROUS_SCHEME';
        }
        if ($a === 'FRAGMENT' || $b === 'FRAGMENT' || $a === 'UNKNOWN' || $b === 'UNKNOWN') {
            return 'UNKNOWN';
        }
        if (($a === 'MAYBE_VARIABLE_SCHEME' || $b === 'MAYBE_VARIABLE_SCHEME')
            && $a !== 'UNKNOWN_PRE_FRAGMENT' && $b !== 'UNKNOWN_PRE_FRAGMENT') {
            return 'MAYBE_VARIABLE_SCHEME';
        }
        return 'UNKNOWN_PRE_FRAGMENT';
    }

    public static function union(self $a, self $b): ?self
    {
        if ($a->slash !== $b->slash) {
            $a = $a->with(['slash' => 'UNKNOWN']);
            $b = $b->with(['slash' => 'UNKNOWN']);
        }
        if ($a->uriPart !== $b->uriPart) {
            $u = self::unionUriParts($a->uriPart, $b->uriPart);
            $a = $a->with(['uriPart' => $u]);
            $b = $b->with(['uriPart' => $u]);
        }
        if ($a->state !== $b->state) {
            if (array_search($a->state, self::STATE_ORDER, true) > array_search($b->state, self::STATE_ORDER, true)) {
                [$a, $b] = [$b, $a];
            }
            if ($a->delim === 'SPACE_OR_TAG_END' && $b->delim === 'SPACE_OR_TAG_END' && $a->state !== $b->state) {
                $a = $a->with(['state' => 'HTML_TAG_NAME'] + self::noAttr());
            }
            if ($a->state === 'HTML_TAG_NAME') {
                if ($b->state === 'HTML_ATTRIBUTE_NAME' || $b->delim === 'SPACE_OR_TAG_END') {
                    $a = $a->with(self::noAttr());
                    $b = $b->with(['state' => 'HTML_TAG_NAME'] + self::noAttr());
                }
            }
            if ($a->state === 'HTML_TAG_NAME' && $b->state === 'HTML_TAG') {
                $a = $a->with(['state' => 'HTML_TAG'] + self::noAttr());
            }
            if ($a->state === 'HTML_TAG') {
                if ($b->state === 'HTML_ATTRIBUTE_NAME' || $b->delim === 'SPACE_OR_TAG_END') {
                    $b = $b->with(['state' => 'HTML_TAG'] + self::noAttr());
                }
            }
        }
        return $a->equals($b) ? $a : null;
    }

    /** @param Context[] $contexts */
    public static function unionAll(array $contexts): ?self
    {
        $r = array_shift($contexts);
        foreach ($contexts as $c) {
            $r = self::union($r, $c);
            if ($r === null) {
                return null;
            }
        }
        return $r;
    }

    public function __toString(): string
    {
        $s = '(Context ' . $this->state;
        foreach (['elType', 'attrType', 'delim', 'slash', 'uriPart', 'uriType'] as $f) {
            if ($this->$f !== 'NONE') {
                $s .= ' ' . $this->$f;
            }
        }
        if ($this->templateNest !== 0) {
            $s .= ' templateNestDepth=' . $this->templateNest;
        }
        return $s . ')';
    }
}
