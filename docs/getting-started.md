# Getting started

This guide walks you through writing templates, rendering them from PHP, and precompiling
them for production. It assumes that you [installed soy-php](../README.md#installation) and
that you know basic PHP.

## Write a template

A Soy file declares a namespace and one or more templates:

```soy
{namespace app.profile}

/** Renders a user's profile card. */
{template .card}
  {@param name: string}
  {@param? bio: string}
  <div class="card">
    <h2>{$name}</h2>
    {if $bio}
      <p>{$bio}</p>
    {/if}
  </div>
{/template}
```

Keep the following points in mind:

*   The template's full name is the namespace plus the template name: `app.profile.card`.
*   `{@param name: string}` declares a required parameter. `{@param? bio: string}` declares an
    optional one. soy-php doesn't check types, and it reads a missing parameter as `null`.
*   Comments start with `//` or `/* ... */`. A `//` comment must start at the beginning of a
    line or after whitespace, so URLs such as `http://example.com` are safe.
*   The compiler escapes every `{$name}` for the context where it appears. For text that
    appears between tags, it applies HTML escaping.

## Render a template

Create a `Soy` instance, tell it where your templates are, and call `render`:

```php
<?php
require __DIR__ . '/vendor/autoload.php';

use Soy\Soy;

$soy = new Soy(['cacheDir' => __DIR__ . '/cache']);
$soy->addPath(__DIR__ . '/templates');

echo $soy->render('app.profile.card', [
    'name' => 'Ada',
    'bio'  => 'First programmer.',
]);
```

`render` returns a string. To get the content kind as well, call `renderContent`, which
returns a [`SanitizedContent`](php-api.md#sanitizedcontent) object for templates whose kind
isn't `text`.

> **Note:** `render` and `renderContent` accept only public templates. Calling a template
> declared with `visibility="private"` throws a `SoyRuntimeException`.

## Use print directives

Add a directive after a vertical bar to change how a value is printed:

```soy
{$title|truncate:20}
{$comment|changeNewlineToBr}
{$markup|cleanHtml}
{$raw|noAutoescape}
```

Directives that escape or filter their input, such as `|escapeUri`, replace the automatic
escaping for that print command. Use `|noAutoescape` only for content that you trust. See
[Language support](language-support.md#print-directives) for the complete list.

## Control flow

```soy
{if $count == 0}
  No items.
{elseif $count == 1}
  One item.
{else}
  {$count} items.
{/if}

{switch $role}
  {case 'admin'}Administrator
  {case 'editor', 'author'}Contributor
  {default}Reader
{/switch}

<ul>
  {for $item in $items}
    <li>{index($item) + 1}. {$item.title}</li>
  {ifempty}
    <li>Nothing here.</li>
  {/for}
</ul>
```

Inside a `{for}` loop, `isFirst($item)`, `isLast($item)`, and `index($item)` give you the loop
position. You can also declare an index variable: `{for $item, $i in $items}`.

Use `{let}` to name an intermediate value:

```soy
{let $total: $price * $quantity /}
{let $label kind="text"}{$first} {$last}{/let}
```

## Understand whitespace

Soy joins lines instead of preserving them, so a template's indentation never reaches the
output. For each run of text between Soy tags, the compiler:

1.  Removes whitespace at the start and at the end of every line.
2.  Removes empty lines.
3.  Joins the remaining lines with a single space. It joins with no space when one side of the
    join is an HTML tag boundary, that is, when a line ends with `>` or the next line starts
    with `<`.

Whitespace that is on the same line as a Soy tag is kept. To produce whitespace explicitly, use
these special commands:

| Command | Output |
|---|---|
| `{sp}` | A space |
| `{nil}` | Nothing (separates text without adding whitespace) |
| `{\n}`, `{\r}`, `{\t}` | A newline, carriage return, or tab |
| `{lb}`, `{rb}` | `{` and `}` |
| `{nbsp}` | A non-breaking space |

To switch off line joining for a template, set `whitespace="preserve"`:

```soy
{template .pre whitespace="preserve"}
  keep   every
  line
{/template}
```

Use `{literal}...{/literal}` to emit text that contains braces without escaping each one.

## Call other templates

```soy
{template .page}
  {@param user: [name: string]}
  {call .header}
    {param title: 'Profile of ' + $user.name /}
    {param subtitle kind="text"}Member since 2024{/param}
  {/call}
  {call app.profile.card data="all" /}
{/template}
```

Keep the following in mind:

*   Write `.name` for a template in the current namespace and the full name for any other
    template. A call such as `{call header}` without a leading dot is a compile-time error.
*   `data="all"` passes all the caller's parameters. `data="$record"` passes the fields of a
    record. Explicit `{param}` tags override these values.
*   A `{param}` with a body needs a `kind` (it defaults to `html`).

## Use injected data

Injected data (`$ij`) is request-wide data that you don't want to pass through every call.
Declare it with `{@inject}`:

```soy
{template .footer}
  {@inject csrfToken: string}
  <input type="hidden" name="token" value="{$csrfToken}">
{/template}
```

Provide it per call, or set a default for the whole process:

```php
$soy->render('app.profile.footer', [], ['csrfToken' => $token]);

\Soy\Runtime\Environment::$ij = ['csrfToken' => $token];
```

## Precompile for production

On-demand compilation is convenient in development. In production, compile ahead of time and
load the generated files:

```shell
php bin/soyc --outDir build --phpNamespace 'MyApp\Templates' templates/
```

Each generated file defines a class and registers its templates when you include it:

```php
require __DIR__ . '/build/profile.php';

echo \Soy\Runtime\Registry::call('app.profile.card', ['name' => 'Ada'], []);
```

`Registry::call` returns a string for `kind="text"` templates and a `SanitizedContent`
object for all others. Cast the result to `string` to print it.

> **Note:** If you keep using the `Soy` class in production, set `cacheDir` to a writable
> directory. Without it, the class compiles every file with `eval` on each request.

## Next steps

*   Read [Autoescaping](autoescaping.md) to learn what the compiler does with each `{print}`.
*   Read [Messages and localization](messages.md) to translate your templates.
*   Read [Troubleshooting](troubleshooting.md) if a template doesn't compile.
