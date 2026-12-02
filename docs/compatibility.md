# Compatibility

soy-php targets the behavior of the Closure Templates server-side compilers, but it isn't a
byte-for-byte port. This page lists every known difference and limitation, so that you can
decide whether a template is safe to move between the Java compiler and soy-php.

## How the behavior was derived

*   The language semantics come from the official reference documentation and from the
    design of the Python backend of the original compiler.
*   The escaping context model, the CSS, URI, and meta-refresh transition tables, the
    escaping conventions, and the sanitizers were ported from the Java source files
    `Context`, `RawTextContextUpdater`, `EscapingConventions`, `Sanitizers`, and
    `EscapingMode`.
*   The following parts weren't available when the project was written and are
    reconstructed: the mapping from HTML states to escaping modes, the list of URI attribute
    names, the tag allowlist of `cleanHtml`, and the JavaScript lexer.

If you depend on exact output, compare soy-php with the Java compiler on your own templates.
Render the same templates and data with both, and diff the results.

## Differences

### Messages

| Area | Difference |
|---|---|
| Message IDs | soy-php hashes the ICU form of the message with SHA-1. The Java compiler uses a different fingerprint. IDs from Java tools and XLIFF files don't match. |
| HTML in messages | Tags aren't extracted as `START_*` and `END_*` placeholders. They stay in the text. |
| Genders | The `genders` attribute isn't supported. |
| Plural rules | A subset of the CLDR cardinal rules is built in. See [Messages](messages.md#plural-categories). |
| Number formatting | `#` in a plural uses a minimal formatter with comma grouping and no locale-specific symbols. |

### Autoescaping

| Area | Difference |
|---|---|
| HTML parsing | A small scanner replaces the HTML parser. It handles tags, attributes, comments, and element bodies. It doesn't validate HTML or report mismatched tags. |
| Static attributes | The scanner reads attributes such as `type`, `rel`, and `http-equiv` from the same text run as the tag name. An attribute that appears after a dynamic `{print}` is invisible. |
| JavaScript | The lexer is a simplified scanner. `${...}` inside template literals, and keywords before `/`, aren't handled. |
| Branch merging | The merge rules are ported, but the inference engine is reduced. For example, the compiler doesn't check that the kind of a called template matches the calling context. |
| Derived templates | A template isn't compiled separately for different calling contexts. |
| Explicit escapers | If you write an escaping directive, the compiler doesn't check that it suits the context. |
| Stray end tags | A `</script` or `</style` inside a JavaScript or CSS string, regular expression, URL, or comment is a compile-time error. This follows how HTML parsers tokenize raw-text elements. The behavior of the Java compiler for this case wasn't verified. |
| Print in a tag name | A dynamic value after the first characters of a tag name is an error. |

### Language and types

| Area | Difference |
|---|---|
| Types | Type declarations are parsed and ignored. There's no type checking and no type-based optimization. |
| Imports and elements | `{import}`, `{const}`, and `{export}` are skipped. `{element}`, `{@state}`, and `{@attribute}` have no server-side behavior. |
| Required parameters | A missing required parameter is `null`. No error is raised. |
| Undeclared variables | A variable that isn't declared is read from the data array. |
| Braces in text | A `{` followed by whitespace is plain text. Use `{lb}` for a literal brace to keep a template portable. |
| Template kinds | A kind with a type argument, such as `html<div>`, is treated as `html`. |
| Whitespace in tags | Whitespace joining is text-based. A line that starts with `>` or `/>` joins the previous line without a space. The Java compiler applies HTML-aware rules. |

### Runtime semantics

| Area | Difference |
|---|---|
| Collections | Lists, maps, and records are PHP arrays. A map key is converted to an `int` or a `string`, so `1` and `'1'` are the same key. |
| Objects | Field access on an object reads a public property, `ArrayAccess`, or a getter. |
| `and`, `or` | They return one of their operands, as in JavaScript. |
| Truthiness | A `SanitizedContent` object is truthy if its content is non-empty. |
| `null` access | Reading a field of `null` throws. Set `Environment::$strict = false` to get `null`. |
| Numbers | Integers are `int`, and `/` returns a `float`. Floats print like JavaScript: `2.0` prints `2`. |
| `escapeJsValue` | A number prints through the standard number conversion, for example ` 5 `. |
| `escapeUri` | It follows the Java `Sanitizers` (a percent-encoder that leaves `A-Z a-z 0-9 - _ . *` alone). It's different from JavaScript's `encodeURIComponent`: `~` is encoded and `*` isn't. |
| `filterImageDataUri` | It returns a string, not a `SanitizedContent` object. |
| `formatNum` | A minimal implementation of `decimal`, `percent`, and `currency`. |
| `{log}` | Writes to PHP's `error_log`. |

### Compile-time behavior

| Area | Behavior |
|---|---|
| Undefined globals | An error, as in the Java compiler. Use `allowRuntimeGlobals` to resolve them at render time, which the Java compiler doesn't offer. |
| Calls without a dot | `{call name}` without a leading dot and without a namespace is an error. |
| Unknown commands | A tag that holds a bare word, such as `{empty}`, is a print of a global. For common typos, the compiler suggests the right command. |

## Known gaps

These features of the language aren't implemented:

*   Type checking, including protocol buffer and enum types.
*   Symbol imports with `{import}`.
*   Gender-aware messages.
*   Visual element logging with `{velog}` (the body renders, but nothing is logged).
*   `v1Expression()`.

## Report a difference

If a template compiles in both compilers but the outputs differ, add a case to
`tests/run.php` that shows the output of the Java compiler as the expected value, and open an
issue with the template and both outputs.
