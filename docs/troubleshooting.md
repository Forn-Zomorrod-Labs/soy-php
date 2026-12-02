# Troubleshooting

This page lists common problems, with the message that you see and the fix.

## Inspect the generated code

Many problems are easier to understand when you read the PHP that the compiler produced.
Compile the file to a temporary directory and open the result:

```shell
php bin/soyc --outDir /tmp/soy-out templates/page.soy
```

## Compile-time errors

Compile-time errors are `SoyException` exceptions. The message starts with the file name and the
line number of the tag that caused the error.

### Undefined global

```none
Undefined global 'a'. If you meant a record or map key, write record(key: value) ...
```

**Cause.** An identifier that isn't a variable (`$x`) or a function call is a *global*. The
compiler needs the value of every global.

**Fix.** Choose one of these:

*   If you wanted a record, write `record(a: 1)`. If you wanted a map, write `['a': 1]` with a
    quoted key.
*   If the global is a real constant, define it with the `globals` option or
    `--compileTimeGlobalsFile`.
*   To resolve it at render time, enable `allowRuntimeGlobals`.

### Template is not defined in this file

```none
Template 'child' is not defined in this file. Templates of the current namespace are called
as {call .child}; ...
```

**Cause.** The call name has no leading dot and no namespace.

**Fix.** Write `{call .child}` for a template in the same namespace, or the full name
(`{call app.common.child}`) for a template in another namespace.

### Unknown command

```none
Unknown command {empty}; did you mean {ifempty}?
```

**Cause.** The tag isn't a Soy command. Typical typos are `{empty}` for `{ifempty}`, and
`{elif}` or `{elsif}` for `{elseif}`.

**Fix.** Use the suggested command.

### Unexpected tag

```none
Unexpected tag {/if}
```

**Cause.** A closing tag has no matching opening tag, or the tags are nested in the wrong
order.

**Fix.** Check that every `{if}`, `{for}`, `{switch}`, `{let}`, `{call}`, and `{msg}` has its
closing tag, and that the order is correct.

### Context errors

Messages such as `Soy can't prove this URI has a safe scheme` and `... should end in a
matching context` come from the [autoescaper](autoescaping.md#common-errors). The page lists
each message with its cause and fix.

## Render-time errors

### Template not found

```none
SoyRuntimeException: Template 'app.page.main' not found
```

**Cause.** The `Soy` class didn't find a file that declares the namespace.

**Fix.** Check that:

*   You called `addPath` with a directory that contains the file.
*   The file has the `.soy` extension.
*   The template name is the namespace, a dot, and the template name, for example
    `app.page` and `.main` give `app.page.main`.
*   The `{namespace}` declaration is spelled exactly as in the call.

### Template is private

**Cause.** `Soy::render` accepts only templates that don't have `visibility="private"`.

**Fix.** Make the template public, or call it from another template with `{call}`.

### Unknown print directive or function

```none
SoyRuntimeException: Unknown print directive '|initials' (register it in Environment::$directives)
```

**Cause.** The template uses a directive or function that isn't built in.

**Fix.** Register it in `Environment::$directives` or `Environment::$functions` before you
render. See [Extending soy-php](extending.md).

If the name is a built-in directive, such as `|filterHtmlScriptPhrasingData`, the files of
your installation come from different versions. Replace the whole `src` directory with one
version.

### Cannot access field of null

```none
SoyRuntimeException: Cannot access field 'name' of null
```

**Cause.** The template reads `$user.name` while `$user` is `null`.

**Fix.** Pass the value, guard it with `{if $user}`, or use the null-safe operator:
`$user?.name`. To get `null` instead of an exception everywhere, set
`Environment::$strict = false`.

## Output problems

### The output has no line breaks

Soy removes line breaks and indentation from text. Use `{\n}` where you need a line break, or
set `whitespace="preserve"` on the template. See
[Understand whitespace](getting-started.md#understand-whitespace).

### A value is escaped when it shouldn't be

**Cause.** The value is a plain string, so the escaper changes the characters that are
significant in the current context.

**Fix.** If the value is markup that you trust, pass it as `SanitizedContent::html(...)`. If
you need to print a string as is, use `|noAutoescape`, but only for trusted content.

### A message isn't translated

Check that:

*   `Environment::$translator` is set, and `Environment::$locale` is the locale that your
    catalog uses.
*   The translator returns a string for the message ID. Log the `$id` and `$icuSource` that it
    receives, and compare them with your catalog.
*   You didn't recompile the template after the message text changed. IDs depend on the text and
    on the `meaning` attribute.

## Caching and loading

### Old behavior after an upgrade

**Cause.** The `Soy` class reuses a compiled file in `cacheDir` while the file is newer than
its source.

**Fix.** Delete the cache directory after you upgrade soy-php. The cache key includes a version
number, so a release that changes the generated code invalidates old files.

### Cannot create or write the cache directory

**Fix.** Make `cacheDir` writable by the PHP process. The class creates the directory if its
parent is writable.

### Cannot redeclare class

**Cause.** Two precompiled files have the same file name and Soy namespace, so the generated
classes have the same name.

**Fix.** Rename one of the files, or pass a distinct `className` option when you compile.

### Class `Soy\...` not found when you include a generated file

**Cause.** The generated file needs the soy-php runtime classes.

**Fix.** Include `autoload.php` (or Composer's autoloader) before you include generated files.

## Get help

When you report a problem, include:

*   The exact error message.
*   The smallest template that reproduces it.
*   Your PHP version and the output of `php tests/run.php`.
