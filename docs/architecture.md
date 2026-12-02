# Architecture

This page describes how soy-php turns a `.soy` file into PHP code, how the pieces map to the
original Java compiler, and what the generated code looks like. Read it if you want to
contribute to the compiler or to understand an error message.

## Pipeline

```none
 .soy source
     │
     ▼
 Lexer ──► tokens (text, tag, literal)         src/Compiler/Lexer.php
     │
     ▼
 Parser ──► AST (templates, statements)        src/Compiler/Parser.php
     │         └─ ExprLexer, ExprParser         src/Compiler/ExprLexer.php, ExprParser.php
     ▼
 Autoescaper ──► AST + escaping annotations    src/Compiler/Autoescaper.php
     │         └─ Context, ContextUpdater       src/Compiler/Context.php, ContextUpdater.php
     ▼
 CodeGen ──► PHP source                        src/Compiler/CodeGen.php
     │
     ▼
 generated class ──► calls the runtime          src/Runtime/*
```

`Compiler::compile` runs the first four stages in sequence. The runtime is a separate set of
classes that the generated code calls. The compiler never loads the PHP that it produces.

### Lexer

The lexer splits the source into three kinds of tokens: text between tags, Soy tags
(`{...}`), and `{literal}` blocks. It also removes comments. A brace followed by whitespace
or `}` is plain text. The lexer finds the end of a tag by skipping over quoted strings, so
a `}` inside a string doesn't end the tag.

The [whitespace rules](getting-started.md#understand-whitespace) apply to each text token in
`Whitespace::join` when the parser builds raw-text nodes.

### Parser

The parser reads the token list and builds the AST. It uses plain PHP arrays with a `k` key
that names the node kind, for example `['k' => 'if', 'branches' => [...]]`. It handles the file
header, templates, and every command. Declarations such as `{@param}` become `decl` nodes and
are then moved into the template. The parser resolves aliases and template names, so later
stages see full names.

The expression parser is a recursive-descent parser that follows the operator
[precedence](language-support.md#operators) of the Soy grammar. It produces expression nodes
such as `bin`, `fn`, `field`, `listcomp`, and `record`.

### Autoescaper

The autoescaper walks every template body with a `Context` value. For each node it:

1.  Advances the context across raw text by calling `ContextUpdater::process`.
2.  For a `{print}` or `{call}`, asks the context for its escaping modes and stores them in
    the node as `auto`.
3.  Merges the contexts at the end of `{if}`, `{switch}`, and `{for}` with `Context::union`,
    and reports an error if they can't be merged.
4.  Checks that each template and block ends in a context that's valid for its `kind`.

`Context` is an immutable value object that mirrors the Java class of the same name. Its
enumerations are strings that have the same names as the Java constants, such as
`HTML_PCDATA` and `DOUBLE_QUOTE`.

`ContextUpdater` has two parts:

*   A *structural scanner* that follows tags, attributes, comments, and the end of `<script>`,
    `<style>`, `<textarea>`, and `<title>`. In the Java compiler, an HTML parser and the
    inference engine do this work.
*   A *transition table* for CSS, URIs, and `<meta http-equiv="refresh">`, ported from the Java
    `RawTextContextUpdater`. It also contains a small JavaScript scanner.

### Code generator

`CodeGen` turns the annotated AST into the source of one PHP class. It applies these
conventions:

| Generated name | Meaning |
|---|---|
| `$data`, `$ij` | The parameters and injected data of the template. |
| `$o` | The output buffer. Blocks such as `{let}` and `{param}` use `$o1`, `$o2`, and so on. |
| `$v_name` | The Soy variable `$name`. |
| `$L1`, `$N1`, `$I1` | The list, length, and index of the first `{for}` loop. |
| `$t1`, `$sw1` | Temporary values for null-safe access, `and`, `or`, `?:`, and `{switch}`. |

Operators and data access compile to calls such as `Runtime::plus`, `Runtime::field`, and
`Runtime::eq`, which implement the Soy semantics. A call to a template in the same file is a
direct `self::name()` call. A call to any other template goes through
`Runtime::call`, which uses the registry.

For example, this template:

```soy
{namespace app.greeting}

{template .hello}
  {@param name: string}
  <p>Hello, {$name}!</p>
{/template}
```

compiles to code similar to this:

```php
namespace App\Greeting;

use Soy\Runtime\{Functions, Messages, Registry, Runtime, SanitizedContent, Sanitize};

final class GreetingSoy
{
    /** template app.greeting.hello */
    public static function hello(array $data = [], ?array $ij = null): string|SanitizedContent
    {
        $ij ??= \Soy\Runtime\Environment::$ij;
        $o = '';
        $v_name = $data['name'] ?? null;
        $o .= '<p>Hello, ';
        $o .= Sanitize::escapeHtml($v_name);
        $o .= '!</p>';
        return new SanitizedContent($o, 'html');
    }

    public static function registerSoyTemplates(): void
    {
        Registry::add('app.greeting.hello', \Closure::fromCallable([self::class, 'hello']), 'html', false);
    }
}

GreetingSoy::registerSoyTemplates();
```

The exact output can differ in spacing and in the order of statements.

### Runtime

| Class | Role |
|---|---|
| `Runtime` | Coercions, operators, data access, calls, plugin dispatch, `css()`, and `xid()`. |
| `Functions`, `Methods` | Built-in functions and methods. |
| `Sanitize` | Print directives and escapers. |
| `SanitizedContent` | A string with a content kind. |
| `Messages`, `IcuParser`, `PluralRules` | Message rendering and translation. |
| `Bidi` | Bidirectional text helpers. |
| `Registry` | Templates and delegate templates. |
| `Environment` | Global configuration. |

## Mapping to the original compiler

| Original (Java and Python) | soy-php |
|---|---|
| `SoyFileParser.jj`, `TemplateParser.jj` | `Lexer`, `Parser`, `Whitespace` |
| `ExpressionParser.jj` | `ExprLexer`, `ExprParser` |
| `Context`, `EscapingMode` | `Context`, `EscapingMode` |
| `RawTextContextUpdater` | `ContextUpdater` (transition tables) |
| `ContextualAutoescaper`, `InferenceEngine` | `Autoescaper` (reduced) |
| `pysrc` code generators | `CodeGen` |
| `EscapingConventions`, `Sanitizers` | `Sanitize` |
| `python/runtime.py` | `Runtime`, `Functions`, `Methods` |
| `SanitizedContent` | `SanitizedContent` |

## Design decisions

*   **PHP arrays for the AST.** The compiler is small enough that typed node classes would
    double its size. Each pass documents the node kinds that it reads and writes.
*   **Strings for enumerations.** `Context` uses the Java constant names so that you can
    compare the code with the original side by side.
*   **One class per file.** A `.soy` file maps to one generated class, and all templates are
    static methods. This keeps calls inside a file fast and avoids object state.
*   **A global registry.** Templates register themselves when their file is included. This
    lets a precompiled file and the `Soy` class share one lookup mechanism.
*   **Compile-time errors.** The compiler reports problems it can detect, for example undefined
    globals, calls without a leading dot, mismatched contexts, and unsafe URIs, with the file
    name and line number. The Java compiler is similarly strict.

## Testing

`tests/run.php` is a self-contained runner. A case is a name, a template snippet, input data,
and an expected output or error. The runner prefixes a `{namespace}`, compiles the snippet,
renders the template `.t`, and compares the result. To add a case, call `$add(...)` in the file.
