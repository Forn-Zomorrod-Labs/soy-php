# PHP API reference

This page documents the public PHP classes. All classes are in the `Soy` namespace tree and
use strict types.

*   [Soy](#soy): find, compile, cache, and render templates.
*   [Compiler](#compiler): compile Soy source to PHP code.
*   [Environment](#environment): global runtime configuration.
*   [Registry](#registry): the table of loaded templates.
*   [SanitizedContent](#sanitizedcontent): content that is safe for a context.
*   [MessageProvider](#messageprovider): the translation interface.
*   [Exceptions](#exceptions)

## Soy

`Soy\Soy` is the convenience facade. It locates `.soy` files, compiles them on demand, and
renders templates by name.

```php
$soy = new \Soy\Soy([
    'cacheDir'     => '/var/cache/myapp/soy',
    'phpNamespace' => 'MyApp\\Templates',
]);
$soy->addPath(__DIR__ . '/templates');
echo $soy->render('app.profile.card', ['name' => 'Ada']);
```

### Constructor options

| Option | Type | Description |
|---|---|---|
| `cacheDir` | `string` | A writable directory for compiled files. If you omit it, the class compiles each file in memory with `eval`. |
| `phpNamespace` | `string` | A prefix for the namespaces of generated classes. |
| `globals` | `array` | Compile-time globals as `name => value`. |
| `globalsFile` | `string` | The path of a [globals file](cli.md#compile-time-globals). Values from `globals` take precedence. |
| `allowRuntimeGlobals` | `bool` | If `true`, globals that aren't defined at compile time resolve at render time. The default is `false`. |

The constructor installs a process-wide loader in [`Registry`](#registry). If you create more
than one `Soy` instance, the most recent one handles template lookups.

### Methods

#### `addPath(string $dir): static`

Adds a directory to search for `.soy` files. Searches are recursive. The class reads each file
once to index its `{namespace}` and `{deltemplate}` declarations, and it rebuilds the index
when you add a path.

#### `render(string $template, array $data = [], ?array $ij = null): string`

Renders a public template and returns the output as a string.

*   `$template`: the full template name, such as `app.profile.card`.
*   `$data`: the template parameters.
*   `$ij`: injected data. If you pass `null`, the method uses
    [`Environment::$ij`](#environment).

Throws `SoyRuntimeException` if the template doesn't exist or is private.

#### `renderContent(string $template, array $data = [], ?array $ij = null): string|SanitizedContent`

Like `render`, but returns the template's raw result: a `string` for `kind="text"` templates
and a [`SanitizedContent`](#sanitizedcontent) object for all other kinds.

#### `load(string $file): void`

Compiles and loads one `.soy` file. With `cacheDir`, the method regenerates the cached PHP
file when the source file is newer than the cache. Loading the same file twice has no effect.
Throws `SoyException` if the file doesn't exist or doesn't compile.

#### `static compile(string $source, array $options = []): array`

Compiles a source string without loading it. This is a shortcut for
[`Compiler::compile`](#compilercompile).

### Template lookup

When a template isn't registered, the loader takes the part of the name before the last dot
and loads every indexed file that declares that namespace. For a delegate template, it also
loads files that declare a `{deltemplate}` with that exact name. Templates that call each other
across files therefore don't need explicit `load` calls, as long as the files are under a path
that you added.

## Compiler

`Soy\Compiler\Compiler` compiles Soy source code to PHP source code. It has no side effects:
it doesn't write files or load classes.

### `Compiler::compile`

```php
public static function compile(string $source, array $options = []): array
```

Returns an array with these keys:

| Key | Type | Description |
|---|---|---|
| `code` | `string` | The PHP source of the generated file. |
| `class` | `string` | The fully qualified name of the generated class. |
| `namespace` | `string` | The Soy namespace of the file. |
| `templates` | `string[]` | The full names of the templates. |
| `delegates` | `string[]` | The names of the delegate templates. |

Throws [`SoyException`](#exceptions) for syntax errors and for errors found by the compiler.

#### Compiler options

| Option | Type | Description |
|---|---|---|
| `file` | `string` | The source path. The compiler uses it in error messages and to derive the class name. |
| `phpNamespace` | `string` | A prefix for the generated PHP namespace. |
| `className` | `string` | The class name. The default is derived from `file`. |
| `globals` | `array` | Compile-time globals as `name => value`. |
| `allowRuntimeGlobals` | `bool` | Resolve undefined globals at render time instead of failing. |

### `Compiler::compileFile(string $path, array $options = []): array`

Reads `$path` and calls `compile` with `file` set to the path.

### `Compiler::parseGlobals(string $text): array`

Parses the text of a [globals file](cli.md#compile-time-globals) into a `name => value` array.

## Environment

`Soy\Runtime\Environment` holds process-wide runtime settings as public static properties.

| Property | Type | Description |
|---|---|---|
| `$locale` | `string` | The locale, such as `en` or `ru-RU`. It selects plural rules and the bidi direction. The default is `en`. |
| `$ij` | `array` | The default injected data. |
| `$translator` | `MessageProvider\|callable\|null` | The source of message translations. See [Messages](messages.md). |
| `$functions` | `array<string, callable>` | Custom functions. See [Extending](extending.md#custom-functions). |
| `$directives` | `array<string, callable>` | Custom print directives. |
| `$globals` | `array<string, mixed>` | Globals that resolve at render time. |
| `$cssMap` | `callable\|array\|null` | The renaming map for `css()`. |
| `$xidMap` | `callable\|array\|null` | The renaming map for `xid()`. |
| `$activeDelPackages` | `array<string, bool>` | The delegate packages that are active. |
| `$strict` | `bool` | If `true` (the default), reading a field or index of `null` throws. If `false`, it returns `null`. |

Two static methods are also available:

*   `isRtl(): bool` returns `true` if `$locale` is a right-to-left language.
*   `reset(): void` restores all properties to their defaults. Use it between tests.

> **Note:** Because `Environment` is global state, set it once at startup. If you serve
> requests in different locales from one long-running process, set `$locale` per request.

## Registry

`Soy\Runtime\Registry` keeps the templates that are loaded. Generated files register their
templates when you include them.

| Method | Description |
|---|---|
| `add(string $name, \Closure $fn, string $kind, bool $private): void` | Registers a template. |
| `addDelegate(string $name, string $variant, ?string $pkg, \Closure $fn, string $kind): void` | Registers a delegate template. `$pkg` is the `{delpackage}` name or `null` for a default implementation. |
| `has(string $name): bool` | Returns `true` if the template is registered. |
| `find(string $name): ?array` | Returns `['fn' => Closure, 'kind' => string, 'private' => bool]` or `null`. Calls the loader if the template isn't registered. |
| `call(string $name, array $data, ?array $ij): string\|SanitizedContent` | Calls a template. Throws if it isn't registered. |
| `delegate(string $name, string $variant): ?\Closure` | Returns the active delegate with the highest priority. |
| `names(): string[]` | Returns the names of the registered templates. |
| `setLoader(?callable $loader): void` | Sets a function that's called with a name when a lookup fails. |
| `clear(): void` | Removes all templates and delegates. |

> **Note:** `Registry::call` doesn't check template visibility. Use `Soy::render` for entry
> points that must reject private templates.

### Delegate templates

A `{delcall}` selects among the registered `{deltemplate}` implementations for a name and an
optional variant. A delegate in an active `{delpackage}` takes precedence over the default
(no package). Activate a package with `Environment::$activeDelPackages['name'] = true`. If no
implementation matches the variant, the call falls back to the one with an empty variant. If
that doesn't exist either, the call throws, unless it sets `allowemptydefault="true"`.

## SanitizedContent

`Soy\Runtime\SanitizedContent` is a string that's known to be safe in a particular context.
Templates whose `kind` isn't `text` return it, and the escapers pass it through unchanged
when its kind matches the context.

```php
use Soy\Runtime\SanitizedContent;

$html = SanitizedContent::html('<b>Trusted</b>');
$soy->render('app.profile.card', ['bio' => $html]);
```

### Members

| Member | Description |
|---|---|
| `__construct(string $content, string $kind = 'html', ?int $dir = null)` | Creates content. `$dir` is `1` for left-to-right, `-1` for right-to-left, `0` for neutral, or `null` for unknown. |
| `$content`, `$kind`, `$dir` | Public properties. |
| `getContent(): string`, `getKind(): string` | Accessors. |
| `__toString(): string` | Returns the content. |
| `html()`, `attributes()`, `css()`, `js()`, `uri()`, `text()` | Static factories that take a string. |

The kinds are `html`, `attributes`, `css`, `js`, `uri`, `trusted_resource_uri`, and `text`. The
class defines a constant for each, such as `SanitizedContent::HTML`.

> **Warning:** Wrapping a string in `SanitizedContent` tells the escapers that it's safe.
> Create these objects only from content that you generated or sanitized yourself, never
> from user input.

## MessageProvider

`Soy\Runtime\MessageProvider` is the interface for translation catalogs.

```php
interface MessageProvider
{
    public function translate(string $id, string $icuSource, string $locale): string|array|null;
}
```

*   `$id`: the message ID. See [Messages](messages.md#message-ids).
*   `$icuSource`: the source-language message in ICU MessageFormat syntax.
*   `$locale`: the value of `Environment::$locale`.

Return the translation as an ICU string, or `null` if the message isn't translated. You can
also assign a callable with the same signature to `Environment::$translator`.

## Exceptions

| Class | Thrown | Properties |
|---|---|---|
| `Soy\Compiler\SoyException` | At compile time, for syntax and semantic errors. | `soyFile`, `soyLine`. The message starts with `file:line:`. |
| `Soy\Runtime\SoyRuntimeException` | At render time, for example when a template is missing, a function is unknown, or a required value is `null`. | |

Both extend `\RuntimeException`.
