# Autoescaping

soy-php escapes every dynamic value automatically. This page explains how the compiler picks
the escaper, how to read its error messages, and where its behavior is an approximation of the
Java compiler.

## Overview

A value that's safe in one place can be dangerous in another. The string `a" onmouseover="x`
is harmless as page text, but it breaks out of a quoted attribute. *Contextual autoescaping*
solves this by tracking the context at every print command, at compile time, and choosing an
escaper to match.

```soy
{template .link}
  {@param url: string}
  {@param label: string}
  <a href="{$url}" title="{$label}">{$label}</a>
{/template}
```

The compiler determines that:

*   `{$url}` is at the start of a URI in an attribute. It applies `filterNormalizeUri`, which
    rejects `javascript:` URIs, and then `escapeHtmlAttribute`.
*   `{$label}` in `title` is in a quoted attribute. It applies `escapeHtmlAttribute`.
*   `{$label}` between the tags is in HTML text. It applies `escapeHtml`.

The generated PHP code calls these functions directly. No analysis happens at render time.

## Contexts

The compiler tracks a context made of several parts:

| Part | Examples |
|---|---|
| State | HTML text, tag, attribute name, attribute value, `<script>` body, `<style>` body, JavaScript string, CSS URL, URI |
| Element type | `script`, `style`, `textarea`, `title`, `img`, `iframe`, `link`, `meta` with `refresh`, `base`, `object` |
| Attribute type | Plain text, URI, JavaScript, CSS, HTML (`srcdoc`), meta refresh content |
| Delimiter | None, double quote, single quote, or unquoted |
| URI part | Start, after the scheme, path, query, fragment |
| JavaScript state | Whether a `/` starts a regular expression or is a division operator |

The compiler advances the context through the literal text of the template. It decodes HTML
entities in attribute values first, because the browser does so before it parses the value as
JavaScript, CSS, or a URI.

The compiler classifies an attribute by its name:

*   Names that start with `on`, and `ng-init`, contain JavaScript.
*   `style` contains CSS.
*   `href`, `src`, `action`, `formaction`, `cite`, `data`, `poster`, `background`, `usemap`,
    `longdesc`, `manifest`, `icon`, `profile`, `archive`, `classid`, `codebase`, `dsync`, and
    names that contain a `uri` or `url` word, such as `data-image-url`, contain URIs.
*   `src` on `img` and `image` is a media URI. For `<script src>`,
    `<iframe src>`, `<link href>` of an executable link, `<object data>`, and `<base href>`, it's
    a trusted resource URI.
*   `srcdoc` on `iframe` contains HTML.

The element type also depends on attributes. For example, `<script type="application/json">`
is data, not code, and a `<link rel="stylesheet">` loads a resource.

## Escaper selection

The following table shows the escapers that the compiler applies, in order.

| Where the value appears | Escapers |
|---|---|
| HTML text | `escapeHtml` |
| `<title>`, `<textarea>`, and HTML comments | `escapeHtmlRcdata` |
| Tag name, immediately after `<` | `filterHtmlElementName` |
| Inside a tag, between attributes, or in an attribute name | `filterHtmlAttributes` |
| Quoted plain attribute value | `escapeHtmlAttribute` |
| Unquoted plain attribute value | `escapeHtmlAttributeNospace` |
| Start of a URI attribute | `filterNormalizeUri`, then `escapeHtmlAttribute` |
| Start of a media URI attribute | `filterNormalizeMediaUri`, then `escapeHtmlAttribute` |
| Start of a trusted resource URI attribute | `filterTrustedResourceUri`, then `escapeHtmlAttribute` |
| Later in a URI attribute, before `?` | `escapeHtmlAttribute` |
| URI query string or fragment | `escapeUri` |
| JavaScript value in an attribute | `escapeJsValue`, then `escapeHtmlAttribute` |
| JavaScript string in an attribute | `escapeJsString`, then `escapeHtmlAttribute` |
| JavaScript value in `<script>` | `escapeJsValue`, then `filterHtmlScriptPhrasingData` |
| JavaScript string in `<script>` | `escapeJsString` |
| JavaScript regular expression | `escapeJsRegex` |
| CSS value in `style` | `filterCssValue`, then `escapeHtmlAttribute` |
| CSS value in `<style>` | `filterCssValue` |
| CSS string | `escapeCssString` |
| CSS `url(...)` | `filterNormalizeUri` at the start, otherwise `normalizeUri` |
| Plain text (`kind="text"`) | None |

For a URI, the compiler uses `normalizeUri` instead of `filterNormalizeUri` after the first
part is known. This is because the start of the URI already shows that the scheme is safe.

### Sanitized content

Every escaper passes a `SanitizedContent` value through when its kind matches the context.
For example, `escapeHtml` leaves HTML `SanitizedContent` unchanged, and `escapeHtmlAttribute`
strips tags from it instead of escaping it. A call to another template, for example, returns
`SanitizedContent`, so its output isn't escaped twice.

## End tags in script and style elements

The HTML parser closes a `<script>` element at the first `</script` that's followed by
whitespace, `/`, or `>`, and a `<style>` element at the first `</style` in the same way. It
ignores the JavaScript or CSS that surrounds the sequence. The compiler follows these rules:

*   At the top level of the element, `</script>` or `</style>` ends the element, and the context
    returns to HTML text.
*   Inside a JavaScript string, template literal, regular expression, or comment, or inside a CSS
    string, `url(...)`, or comment, the same sequence is a compile-time error. The error
    protects you from a template that doesn't mean what it says: the browser ends the element
    in the middle of the literal, and the rest of the text is HTML.
*   Inside an attribute value, such as `onclick="f('</script>')"`, the sequence has no special
    meaning.

To write the sequence safely, split it with an escape: `<\/script>` or `\x3c/script>` in
JavaScript, and `\3c /style>` in CSS.

## Template and block kinds

The `kind` of a template, a `{let}` block, or a `{param}` block sets its starting context. The
compiler also checks the context at the end of the block. For `kind="html"` the block must end
in HTML text, so an unclosed tag is a compile-time error:

```none
error: page.soy:4: Template of kind="html" should end in a matching context but ends in
(Context HTML_NORMAL_ATTR_VALUE DOUBLE_QUOTE), likely due to an unterminated HTML tag or
attribute.
```

## Conditionals and loops

The compiler analyzes each branch of `{if}`, `{switch}`, and `{for}` separately. After the
branches, the contexts must agree, which means that every branch must leave the template in the
same context. A branch that leaves a tag open in only one case is an error:

```soy
{if $featured}<div class="featured">{else}<div>{/if}   // OK: same context after each branch
{if $linked}<a href="{$url}">{/if}                       // Error: only one branch opens a tag
```

```none
error: page.soy:7: {if} branches end in incompatible contexts: (Context HTML_PCDATA) vs
(Context URI DOUBLE_QUOTE ...)
```

The compiler tolerates some differences, for example two different positions inside a URI, by
using the more conservative context.

For a `{for}` loop, the body must end in the same context that it started in, or in one that
the compiler can reconcile with the start.

## Messages

How the compiler escapes `{msg}` depends on the context:

| Context of the `{msg}` | Placeholders | Whole message |
|---|---|---|
| HTML text | Escaped individually | Not escaped |
| Attribute value, `<title>`, `<textarea>`, comment | Escaped individually | `normalizeHtml` |
| JavaScript or CSS string, URI query, plain text | Not escaped | Escaped for the context |
| Anywhere else | Not supported: compile-time error | |

## Common errors

| Message | Cause and fix |
|---|---|
| `Soy can't prove this URI has a safe scheme at compile time` | A dynamic value follows static text at the start of a URI, such as `href="foo{$x}"`. Put the dynamic part first (`href="{'foo' + $x}"`), or put one of `: / ? #` before it (`href="/foo{$x}"`). |
| `Soy can't prove this URI concatenation has a safe scheme` | Two dynamic values are adjacent at the start of a URI. Combine them into one expression, or separate them with `/`, `?`, `&`, or `#`. |
| `Soy can't properly escape for this URI scheme` | A literal `javascript:`, `data:`, `blob:`, or `filesystem:` scheme precedes the value. Hard-code the full URI, or pass a complete `SanitizedContent` value. |
| `Cannot determine which part of the URL this dynamic value is in` | A preceding branch added a query or fragment in only one case. Restructure so that all branches agree. |
| `can't safely print a dynamic value in the middle of a tag name` | A value follows part of a tag name, such as `<h{$level}>`. Use a full static name, or `{$tag}` directly after `<`. |
| `can't print a dynamic value directly after "="` | An attribute value is unquoted and starts with a dynamic value. Add quotes. |
| `... end in incompatible contexts` | See [Conditionals and loops](#conditionals-and-loops). |
| `Invalid end tag </script> inside a JS string, regular expression or comment` | A `</script` sequence appears inside a JavaScript string, template literal, regular expression, or comment in a `<script>` element. The HTML parser ends the element at the first `</script`, whatever the JavaScript around it. Write `<\/script>` or `\x3c/script>`. The same applies to `</style` in CSS (write `\3c /style>`). |
| `Messages are not supported in this context` | A `{msg}` is in a place where the compiler can't escape its translations, such as a URI path. Move it. |

## Override the escaping

To print trusted content without escaping, use `|noAutoescape`:

```soy
{$trustedHtml|noAutoescape}
```

> **Warning:** `|noAutoescape` disables all protection for that print command. A value that
> comes from a user, directly or indirectly, must never reach it.

A better approach is to build `SanitizedContent` of the right kind in PHP, so that the
template's escapers recognize it as safe.

## Limitations

The context model and the escaper tables are ported from the Java compiler. The following
parts are approximations:

*   **HTML parsing.** The Java compiler uses a full HTML parser. soy-php uses a smaller scanner
    that reads tags and attributes from the template text. When a tag spans a dynamic
    `{print}`, the scanner reads only the static attributes that appear before it.
*   **JavaScript lexing.** The scanner recognizes strings, template literals, regular
    expressions, and comments. It doesn't handle `${...}` inside template literals, and it
    doesn't treat keywords such as `return` as a regular-expression boundary.
*   **Derived templates.** The Java compiler can compile a template several times for
    different calling contexts. soy-php escapes the result of a `{call}` for the calling
    context but doesn't derive templates.

See [Compatibility](compatibility.md) for details.
