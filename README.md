# soy-php

soy-php is a compiler for [Closure Templates](https://github.com/google/closure-templates)
(Soy), written in PHP, together with the runtime library that the compiled code needs. It
compiles `.soy` files to plain PHP classes and renders them without any external service or
Java toolchain.

> **Note:** soy-php is an independent implementation. It isn't affiliated with, or endorsed
> by, Google. Closure Templates is a Google project; see
> [License and attribution](#license-and-attribution).

## Overview

Closure Templates is a typed templating language with contextual autoescaping. This project
follows the structure of the Python backend of the original compiler: a lexer and parser
produce an AST, a pass annotates it with escaping information, and a code generator emits
source code that calls a small runtime library.

Key features:

* **Compile once, run anywhere PHP runs.** Templates compile to PHP classes with static
  methods. There is no interpreter at render time.
* **Contextual autoescaping.** The compiler tracks whether each `{print}` is in HTML text, an
  attribute, a URI, JavaScript, CSS, or plain text, and picks the matching escaper.
* **The Soy language.** Templates, calls, delegate templates, `{let}`, `{for}`, `{switch}`,
  messages with `plural` and `select`, expressions with null-safe access, list
  comprehensions, and more. See [Language support](docs/language-support.md).
* **Runtime library.** Operators with Soy semantics, built-in functions, print directives,
  `SanitizedContent`, bidi helpers, message translation, and a template registry.
* **Extensible.** Register your own functions and print directives, rename CSS classes, and
  plug in a translation catalog. See [Extending soy-php](docs/extending.md).

## Requirements

* PHP 8.1 or later.
* The `mbstring` and `json` extensions.

## Installation

soy-php has no third-party dependencies. Use either of the following approaches.

**Bundled autoloader.** Copy the project to your machine and include the autoloader:

```php
require '/path/to/soy-php/autoload.php';
```

**Composer.** Add the project as a
[path repository](https://getcomposer.org/doc/05-repositories.md#path) in your
`composer.json`, and then require `soy-php/closure-templates`.

## Quickstart

1.  Create a template file, `templates/greeting.soy`:

    ```soy
    {namespace app.greeting}

    /** Greets a user. */
    {template .hello}
      {@param name: string}
      <p>Hello, {$name}!</p>
    {/template}
    ```

2.  Render it from PHP:

    ```php
    <?php
    require __DIR__ . '/autoload.php';

    use Soy\Soy;

    $soy = new Soy(['cacheDir' => __DIR__ . '/cache']);
    $soy->addPath(__DIR__ . '/templates');

    echo $soy->render('app.greeting.hello', ['name' => '<World>']);
    ```

    The output is:

    ```html
    <p>Hello, &lt;World&gt;!</p>
    ```

The `Soy` class finds the file that declares the `app.greeting` namespace, compiles it into
the cache directory on first use, and recompiles it when the source file changes.

To compile ahead of time instead, use the command-line compiler:

```shell
php bin/soyc --outDir build templates/
```

See the [command-line reference](docs/cli.md) for all options.

## Documentation

| Document | Description |
|---|---|
| [Getting started](docs/getting-started.md) | A guided tour: parameters, control flow, calls, and caching. |
| [Command-line reference](docs/cli.md) | The `soyc` compiler. |
| [PHP API reference](docs/php-api.md) | `Soy`, `Compiler`, `Environment`, `Registry`, and `SanitizedContent`. |
| [Language support](docs/language-support.md) | Supported syntax, functions, methods, and print directives. |
| [Autoescaping](docs/autoescaping.md) | How contexts and escaping modes work. |
| [Messages and localization](docs/messages.md) | `{msg}`, `plural`, `select`, and translation catalogs. |
| [Extending soy-php](docs/extending.md) | Custom functions, directives, globals, and CSS renaming. |
| [Architecture](docs/architecture.md) | The compilation pipeline and how it maps to the original compiler. |
| [Compatibility](docs/compatibility.md) | Differences from the Java compiler and known limitations. |
| [Troubleshooting](docs/troubleshooting.md) | Common errors and how to fix them. |

## Testing

The test suite has no dependencies. Run it from the project root:

```shell
php tests/run.php
```

The runner prints one line per case, followed by a summary, and exits with status 1 if any
case fails. Each case compiles a snippet, renders the template named `.t`, and compares the
output (or the error message) with the expected value.

## Project status

soy-php implements the server-side subset of the language. Several areas are approximations
of the original compiler, notably the HTML and JavaScript lexing used by the autoescaper.
[Compatibility](docs/compatibility.md) lists every known difference. Treat the test suite as
the authoritative description of the behavior that you can rely on.

## License and attribution

The project metadata declares the Apache License 2.0, the license of Closure Templates.
Escaping tables, regular expressions, and the context model are ported from the Closure
Templates source (`Context`, `RawTextContextUpdater`, `EscapingConventions`, `Sanitizers`,
and `EscapingMode`), which is copyright Google Inc. and licensed under the Apache License
2.0.
