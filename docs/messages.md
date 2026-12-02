# Messages and localization

Use `{msg}` to mark text for translation. This page explains the syntax, how soy-php
identifies messages, and how to connect a translation catalog.

## Write messages

```soy
{msg desc="Greeting on the home page"}
  Hello, {$name}!
{/msg}
```

The `desc` attribute describes the message for translators. The optional `meaning` attribute
distinguishes two messages that have the same text but different meanings. The compiler
includes `meaning` in the message ID.

Whitespace in a message follows the usual [line joining](getting-started.md#understand-whitespace)
rules.

### Placeholders

Every print command in a message is a placeholder. The compiler names it from the expression:

| Expression | Placeholder name |
|---|---|
| `$userName` | `USER_NAME` |
| `$user.firstName` | `FIRST_NAME` |
| `$ij.siteName` | `SITE_NAME` |
| Any other expression, such as a function call | `XXX` |

If two different expressions produce the same name, the compiler adds a numeric suffix
(`XXX`, `XXX_1`). The same expression always reuses its name. A `{call}` inside a message is
also a placeholder.

soy-php evaluates and escapes each placeholder value for the surrounding context before it
renders the message, so a translation can't bypass escaping. See
[Messages](autoescaping.md#messages) in the autoescaping guide.

### Plurals

```soy
{msg desc="Number of unread messages"}
  {plural $count}
    {case 0}You have no messages.
    {case 1}You have one message.
    {default}You have {$count} messages.
  {/plural}
{/msg}
```

*   A `{case}` in the source matches an exact integer.
*   `{default}` is the `other` category.
*   Add `offset="1"` to the `{plural}` tag to subtract a number before the category is
    chosen. Inside the plural, `{remainder($count)}` prints the number minus the offset.
    Exact cases still compare with the original number.

### Selects

```soy
{msg desc="Invitation"}
  {select $gender}
    {case 'female'}She invited you.
    {case 'male'}He invited you.
    {default}They invited you.
  {/select}
{/msg}
```

### Fallback messages

Use `{fallbackmsg}` to name an older message to use if the new one has no translation:

```soy
{msg desc="New title"}Welcome back{fallbackmsg desc="Old title"}Welcome{/msg}
```

soy-php looks up the primary message first, then the fallback message. If neither has a
translation, it renders the primary message in the source language.

## Message IDs

The ID of a message is a decimal string. soy-php computes it from the SHA-1 hash of the
message's `meaning`, a separator character, and the message in
[ICU MessageFormat](#icu-format) syntax, and it keeps the first 60 bits of the hash.

> **Important:** These IDs are stable and unique, but they aren't the IDs that the Java
> compiler computes. You can't use XLIFF files or message IDs that the Java tools created.

Read the ID of a message in a template with `msgId()`:

```soy
{let $greeting kind="text"}{msg desc="Greeting"}Hello{/msg}{/let}
{msgId($greeting)}
```

## ICU format

soy-php represents a message in a subset of ICU MessageFormat. A translator receives the
source message in this format and returns a translation in the same format.

| Element | Example |
|---|---|
| Placeholder | `Hello, {NAME}!` |
| Plural | `{COUNT, plural, =0{No items} one{# item} other{# items}}` |
| Plural with offset | `{COUNT, plural, offset:1 =0{Nobody} one{You and # other} other{You and # others}}` |
| Select | `{GENDER, select, female{She} male{He} other{They}}` |
| Number in a plural | `#` |
| A literal brace or apostrophe | `'{'`, `'}'`, `''` |

In a plural, an exact selector (`=0`) takes precedence over a category (`one`, `few`, and so
on). The category depends on the locale, as the next section describes.

The name in `{COUNT, plural, ...}` is the placeholder name that the compiler gave the
expression. In a plural, `#` prints the number minus the offset, formatted with thousands
separators.

## Plural categories

`Environment::$locale` selects the rules. soy-php includes the cardinal rules of the most
common languages:

| Languages | Categories |
|---|---|
| English, German, Spanish, Italian, Dutch, Swedish, and others by default | `one`, `other` |
| French, Portuguese | `one` (0 and 1), `other` |
| Russian, Ukrainian, Belarusian | `one`, `few`, `many`, `other` |
| Polish | `one`, `few`, `many`, `other` |
| Czech, Slovak | `one`, `few`, `many`, `other` |
| Arabic | `zero`, `one`, `two`, `few`, `many`, `other` |
| Hebrew | `one`, `two`, `other` |
| Japanese, Chinese, Korean, Vietnamese, Thai, Indonesian, Malay | `other` |

Languages that aren't listed use the English rules. If a translation doesn't define the
selected category, the renderer uses `other`.

## Connect a translation catalog

Implement `Soy\Runtime\MessageProvider` and assign it to `Environment::$translator`:

```php
use Soy\Runtime\Environment;
use Soy\Runtime\MessageProvider;

final class ArrayCatalog implements MessageProvider
{
    /** @param array<string, array<string, string>> $messages locale => id => ICU text */
    public function __construct(private array $messages)
    {
    }

    public function translate(string $id, string $icuSource, string $locale): string|array|null
    {
        return $this->messages[$locale][$id] ?? null;
    }
}

Environment::$locale = 'ru';
Environment::$translator = new ArrayCatalog($russianMessages);
```

When a template renders a message, soy-php calls the translator with the message ID. If the
translator returns a string, soy-php parses it as ICU text and renders it with the
placeholder values. If it returns `null`, the source message is rendered.

You can also assign a callable with the same signature:

```php
Environment::$translator = static fn(string $id, string $icu, string $locale): ?string
    => $catalog[$locale][$id] ?? null;
```

## Collect messages for translation

soy-php doesn't include a message extractor. To list the messages of your templates, render
them once with a translator that records what it sees:

```php
$collected = [];
Environment::$translator = static function (string $id, string $icu) use (&$collected) {
    $collected[$id] = $icu;
    return null;
};

// Render every template that contains messages, for example in a test.
```

Messages that no render reaches aren't collected, so render each branch that contains one.

## Limitations

*   HTML tags inside a message aren't turned into placeholders. They're part of the text that
    translators see.
*   The `genders` attribute isn't supported.
*   Message IDs differ from the IDs of the Java compiler.
*   A `{msg}` isn't allowed in a position where the compiler can't escape its translations. For
    the full list, see [Autoescaping](autoescaping.md#messages).
