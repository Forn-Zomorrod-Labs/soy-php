# Extending soy-php

This page shows how to add functions and print directives, define globals, rename CSS
classes, and use delegate templates.

## Custom functions

Register a PHP callable under the function name that templates use:

```php
use Soy\Runtime\Environment;

Environment::$functions['formatDate'] = static function (mixed $timestamp, string $format = 'Y-m-d'): string {
    return gmdate($format, (int)$timestamp);
};
```

```soy
{formatDate($post.createdAt, 'M j, Y')}
```

The compiler turns a call to an unknown function into a runtime lookup, so you can register the
function at any time before you render. A function receives the evaluated arguments as PHP
values, and it can return any value. If the name isn't registered when the template runs, the
call throws `SoyRuntimeException`.

> **Note:** A name that matches a built-in function always calls the built-in. Choose a
> different name to avoid the conflict.

## Custom print directives

A directive receives the value and the directive arguments:

```php
Environment::$directives['initials'] = static function (mixed $value): string {
    return implode('', array_map(
        static fn(string $word): string => mb_substr($word, 0, 1),
        preg_split('/\s+/', trim((string)$value))
    ));
};
```

```soy
{$user.fullName|initials}
```

Keep the following in mind:

*   A custom directive runs before the automatic escaping, so the result is escaped for its
    context. This is the safe default for text.
*   To return markup, return a `SanitizedContent` object of the matching kind. For example,
    `SanitizedContent::html('<b>x</b>')` passes through the HTML escaper unchanged.
*   Arguments follow the colon and are separated by commas: `{$x|myDirective:1,'two'}`.

## Globals

A global is a dotted name such as `app.Config.MAX_ITEMS`. You can resolve a global in one of two
ways:

*   **At compile time.** Pass `globals` to the `Soy` class or the compiler, or use
    `--compileTimeGlobalsFile` with `soyc`. The compiler inlines the value as a literal. An
    undefined global is a compile-time error.
*   **At render time.** Enable `allowRuntimeGlobals`. The runtime then reads the value from
    `Environment::$globals`, and falls back to a PHP constant of the same name with dots
    replaced by backslashes (`\app\Config\MAX_ITEMS`).

```php
$soy = new \Soy\Soy([
    'cacheDir' => '/var/cache/soy',
    'globals'  => ['app.Config.MAX_ITEMS' => 25],
]);
```

## Rename CSS classes and IDs

`css()` and `xid()` map names through a renaming table that you control, for example to
produce minified class names:

```php
Environment::$cssMap = ['card' => 'c1', 'card-title' => 'c2'];
Environment::$xidMap = static fn(string $id): string => 'x-' . substr(md5($id), 0, 6);
```

```soy
<div class="{css('card')}" id="{xid('main')}">
```

Each map can be an array (names that aren't in it stay unchanged) or a callable.

*   `css('base', 'sel')` renames `base` and appends `-sel`.
*   A selector that starts with `%`, such as `css('%Title')`, is prefixed with the camel-cased
    `cssbase` of the template or namespace. If neither is set, the first `requirecss`
    namespace is used. For `cssbase="app.card"`, `css('%Title')` looks up `appCardTitle`.

## Delegate templates

A delegate template is an overridable implementation selected at render time:

```soy
{namespace app.greeting}

{deltemplate app.greeting}
  Hello
{/deltemplate}

{deltemplate app.greeting variant="'fr'"}
  Bonjour
{/deltemplate}

{template .page}
  {delcall app.greeting variant="'fr'" /}
{/template}
```

To override a default implementation, put another `{deltemplate}` with the same name in a file
that declares a `{delpackage}`, and activate the package:

```soy
{delpackage experiment-a}
{namespace app.experiments}

{deltemplate app.greeting}
  Hi there
{/deltemplate}
```

```php
Environment::$activeDelPackages['experiment-a'] = true;
```

An implementation from an active package takes precedence over the default. The `Soy` class
loads the file that declares a delegate template when a `{delcall}` first needs it.

## Strict null handling

By default, reading a field of `null` throws `SoyRuntimeException`, as it does in the original
language. To return `null` instead, set `Environment::$strict = false`. The null-safe
operators `?.` and `?[` work in both modes.
