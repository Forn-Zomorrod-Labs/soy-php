# Language support

This page lists what the compiler and runtime support. For the full language definition, see
the [Closure Templates reference](https://github.com/google/closure-templates/tree/master/documentation/reference).
For differences from the Java compiler, see [Compatibility](compatibility.md).

## File structure

| Construct | Notes |
|---|---|
| `{namespace a.b.c}` | Optional attributes: `requirecss` and `cssbase`. |
| `{alias a.b.C}` and `{alias a.b.C as D}` | Applies to template calls, globals, `xid()`, and delegate names. |
| `{delpackage name}` | Marks the file's delegate templates as part of a package. |
| `{import}`, `{const}`, `{export}` | Parsed and ignored. |

## Templates

| Construct | Notes |
|---|---|
| `{template .name ...}` | Attributes: `kind`, `visibility` (`private` makes the method private), `whitespace` (`join` or `preserve`), `cssbase`. Other attributes are ignored. |
| `{deltemplate full.name variant="'v'"}` | The variant must be a string or integer literal. |
| `{@param name: type}` and `{@param? name: type}` | Types are parsed and discarded. |
| `{@inject name: type}` and `{@inject? name: type}` | Reads from injected data (`$ij`). |

The `kind` attribute can be `html` (the default), `text`, `attributes`, `uri`, `js`, `css`, or
`trusted_resource_uri`. It sets the starting context for autoescaping, and it decides whether
the template returns a string (`text`) or a [`SanitizedContent`](php-api.md#sanitizedcontent)
object.

## Commands

| Command | Notes |
|---|---|
| `{expr}` and `{print expr}` | With optional [print directives](#print-directives). |
| `{if}`, `{elseif}`, `{else}`, `{/if}` | |
| `{switch}`, `{case a, b}`, `{default}` | Uses Soy equality. |
| `{for $x in expr}`, `{for $x, $i in expr}`, `{ifempty}` | `{foreach}` is accepted as a legacy alias. `range()` works as the list. |
| `{let $x: expr /}` and `{let $x kind="..."}...{/let}` | A block `let` defaults to `kind="html"`. |
| `{call .name}`, `{param}`, `data="all"`, `data="$expr"` | `{param}` has an expression form and a block form with `kind`. |
| `{delcall name variant="..." allowemptydefault="true"}` | |
| `{msg}`, `{fallbackmsg}`, `{plural}`, `{select}` | See [Messages](messages.md). |
| `{literal}...{/literal}` | |
| `{sp}`, `{nil}`, `{\n}`, `{\r}`, `{\t}`, `{lb}`, `{rb}`, `{nbsp}` | |
| `{css ...}` and `{xid ...}` | Equivalent to the `css()` and `xid()` functions. |
| `{log}...{/log}` | Writes the rendered body to PHP's `error_log`. |
| `{velog}...{/velog}` | Renders the body. The logging wrapper isn't implemented. |
| `{key}` and `{debugger}` | Ignored. |

### Comments

*   `// ...` runs to the end of the line.
*   `/* ... */` can span lines. A `/** ... */` documentation comment is a normal block comment.

A comment starts only at the beginning of the file, after whitespace, or directly after a Soy
tag. This keeps `http://example.com` and `src="//cdn.example.com/a.js"` intact.

## Expressions

### Literals and constructors

| Syntax | Result |
|---|---|
| `null`, `true`, `false` | |
| `42`, `0x2A`, `1.5`, `1e3` | Integers and floats. |
| `'text'`, `"text"` | Strings, with `\n \r \t \b \f \\ \' \" \xNN \uNNNN` and octal escapes. |
| `[1, 2, 3]` | A list. Use `[...$a, 4]` to spread another list. |
| `record(a: 1, b: 2)` | A record. |
| `map('k': 'v')` | A map. |
| `['k': 'v']`, `[:]` | A legacy map literal. |
| `[$x * 2 for $x in $xs if $x > 0]` | A list comprehension. The index form is `for $x, $i in ...`. |
| `a.b.Name(field: value)` | A protocol buffer initializer. The compiler emits a record. |

> **Note:** Keys in `['k': v]` are expressions. An unquoted `[a: 1]` reads `a` as a global,
> which is a compile-time error unless you define it. Use `record(a: 1)` for a record.

### Operators

From lowest to highest precedence:

1.  `?:` and `cond ? a : b`
2.  `or`
3.  `and`
4.  `==`, `!=`
5.  `<`, `>`, `<=`, `>=`
6.  `+`, `-`
7.  `*`, `/`, `%`
8.  Unary `-` and `not`
9.  Postfix: `.field`, `?.field`, `[key]`, `?[key]`, `.method()`, `?.method()`

A null-safe operator (`?.` or `?[`) short-circuits the rest of the access chain when its left
side is `null`.

### Semantics

| Topic | Behavior |
|---|---|
| Truthiness | `null`, `false`, `0`, `0.0`, `NaN`, and `''` are falsy. Everything else is truthy, including `'0'`, empty lists, and empty maps. A `SanitizedContent` object is falsy if its content is empty. |
| `and`, `or` | Return one of their operands, as in JavaScript. |
| `==` | Equal types compare by value. If one side is a string, the other side is converted to a string. `null` equals only `null`. |
| `+` | Concatenates if either side is a string. Otherwise adds numbers. |
| `/` | Always returns a float. Division by zero returns `INF` or `NaN`. |
| `%` | The result has the sign of the dividend. |
| Printing | `null` prints as `null`, booleans as `true` and `false`, whole floats without a fraction (`2.0` prints `2`), lists as `[a, b]`, and maps as `{k: v}`. |
| Missing keys | Reading a missing key of a list or map returns `null`. |
| `null` access | Reading a field or index of `null` throws, unless the access is null-safe or you set `Environment::$strict` to `false`. |

Lists, maps, and records are PHP arrays. Objects work for field access: the runtime reads a
public property, `ArrayAccess`, or a getter named `getX()`, `isX()`, or `hasX()`.

## Functions

| Function | Description |
|---|---|
| `isNonnull($x)`, `isNull($x)` | Null checks. |
| `checkNotNull($x)` | Returns `$x`, or throws if it's `null`. |
| `isFirst($v)`, `isLast($v)`, `index($v)` | Loop position. `$v` must be a `{for}` variable. |
| `length($list)` | The number of elements. |
| `concatLists($a, $b, ...)`, `listContains($list, $x)`, `listIndexOf($list, $x)`, `join($list, $sep)` | List helpers. |
| `keys($map)`, `mapKeys($map)`, `augmentMap($base, $extra)` | Map helpers. `keys` returns strings. |
| `mapToLegacyObjectMap($m)`, `legacyObjectMapToMap($m)` | Conversions between map kinds. |
| `range(end)`, `range(start, end)`, `range(start, end, step)` | An integer list. The end is exclusive. |
| `round($n [, $digits])`, `floor($n)`, `ceiling($n)` | Rounding. `round` rounds half up, like `Math.round`. |
| `min($a, $b)`, `max($a, $b)`, `abs($n)`, `sqrt($n)`, `pow($a, $b)`, `toFloat($n)` | Math. |
| `parseInt($s)`, `parseFloat($s)` | Return `null` if the whole string isn't a number. |
| `randomInt($n)` | An integer in `[0, n)`. |
| `strContains($s, $sub)`, `strIndexOf($s, $sub)`, `strLen($s)`, `strSub($s, $start [, $end])` | String helpers. They count characters, not bytes. |
| `strToAsciiLowerCase($s)`, `strToAsciiUpperCase($s)` | Convert ASCII letters only. |
| `strSmsUriToUri($s)` | Validates an `sms:` URI. |
| `htmlToText($html)` | Converts `SanitizedContent` HTML to plain text. |
| `remainder($n)` | The number minus the offset, inside `{plural}`. |
| `css('name')`, `css($base, 'name')`, `xid('name')` | Name renaming. See [Extending](extending.md#rename-css-classes-and-ids). |
| `msgId($v)`, `msgWithId($v)` | For a `{let}` whose only child is a `{msg}`. |
| `hasData()` | `true` if the template received a non-empty data array. |
| `bidiGlobalDir()`, `bidiDirAttr($text [, $isHtml])`, `bidiStartEdge()`, `bidiEndEdge()`, `bidiMark()`, `bidiMarkAfter($text [, $isHtml])`, `bidiTextDir($text [, $isHtml])` | Bidirectional text helpers. |
| `formatNum($n [, $format])` | A minimal formatter. The formats are `decimal`, `percent`, and `currency`. |

A call to any other function name compiles to a lookup in `Environment::$functions` at render
time. `v1Expression()` is rejected at compile time.

## Methods

Methods are called as `$value.method(args)`.

| Receiver | Methods |
|---|---|
| List | `length()`, `size()`, `includes(x)`, `contains(x)`, `indexOf(x)`, `slice(start [, end])`, `concat(list...)`, `reverse()`, `sort()`, `join(sep)` |
| List or map | `get(key)`, `has(key)`, `keys()`, `values()`, `entries()` |
| String | `length()`, `indexOf(s)`, `includes(s)`, `contains(s)`, `startsWith(s)`, `endsWith(s)` |
| Object | Any public method of the PHP object. |

## Print directives

Append directives to a print command with a vertical bar, and separate arguments with commas:
`{$text|truncate:40,false}`.

### Escaping directives

You don't normally write these, because the compiler chooses them for you. They're useful when
you must override the choice. Each one cancels the automatic escaping of the print command that
uses it.

| Directive | Description |
|---|---|
| `escapeHtml` | Escapes `& < > " '`. Passes HTML `SanitizedContent` through. |
| `normalizeHtml` | Like `escapeHtml`, but keeps `&`. |
| `escapeHtmlRcdata` | For text inside `<title>` and `<textarea>`. |
| `escapeHtmlAttribute`, `escapeHtmlAttributeNospace` | For quoted and unquoted attribute values. |
| `escapeHtmlHtmlAttribute` | For attributes that contain HTML, such as `srcdoc`. |
| `filterHtmlElementName`, `filterHtmlAttributes` | Allow only safe tag names and attribute names. Rejected values become `zSoyz`. |
| `filterHtmlScriptPhrasingData` | Rejects values that could end a `<script>` element. |
| `filterNumber` | Allows only decimal numbers. |
| `escapeJsString` (alias `escapeJs`), `escapeJsValue`, `escapeJsRegex` | For JavaScript strings, values, and regular expressions. |
| `escapeCssString`, `filterCssValue` | For CSS strings and values. |
| `escapeUri` | Percent-encodes everything except `A-Z a-z 0-9 - _ . *`. |
| `normalizeUri` | Percent-encodes characters that can't appear in a URI. |
| `filterNormalizeUri` | Like `normalizeUri`, but rejects `javascript:` URIs. A rejected value becomes `about:invalid#zSoyz`. |
| `filterNormalizeMediaUri` | Like `filterNormalizeUri`, and also allows `data:image/...;base64,`, `blob:`, and `filesystem:` URIs. |
| `filterNormalizeRefreshUri` | For `<meta http-equiv="refresh">`. |
| `filterTrustedResourceUri` | Accepts only `trusted_resource_uri` content. |
| `filterImageDataUri`, `filterSipUri`, `filterSmsUri`, `filterTelUri` | Validate specific URI schemes. |
| `filterCspNonceValue` | Validates a Content Security Policy nonce. |
| `noAutoescape` (aliases `id` and `text`) | Prints the value as is. |
| `cleanHtml` | Keeps `b br em i s sub sup u`, and removes or escapes all other tags. Optional extra tags are `li ol ul span`. |

### Formatting directives

| Directive | Description |
|---|---|
| `truncate:max[,addEllipsis]` | Shortens text to `max` characters. By default, it replaces the last three with `...`. Runs before escaping. |
| `formatNum[:format]` | Formats a number. Runs before escaping. |
| `whitespaceHtmlAttributes` | Adds a leading space to a non-empty attribute list. |
| `changeNewlineToBr` | Replaces newlines with `<br>`. Runs after escaping. |
| `insertWordBreaks:max` | Inserts `<wbr>` into long words. Runs after escaping. |
| `bidiSpanWrap`, `bidiUnicodeWrap` | Mark the direction of text. Run after escaping. |

### How directives combine

The compiler orders the directives of a print command as follows:

1.  Directives that run before escaping, in the order that you wrote them.
2.  The automatic escaping directives, unless one of your directives cancels them.
3.  Directives that run after escaping.

An unknown directive name compiles to a lookup in `Environment::$directives` at render time.

## Not supported

*   Static type checking. Types in declarations are parsed and ignored.
*   Importing symbols from other files with `{import}`.
*   `{element}` and the `@state` and `@attribute` declarations.
*   The `genders` attribute of `{msg}`, and HTML tag placeholders in messages.
*   Protocol buffer and enum features, other than a record-like initializer.

See [Compatibility](compatibility.md) for the complete list of differences.
