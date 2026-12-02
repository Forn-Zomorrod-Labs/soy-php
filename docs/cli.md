# Command-line reference

`bin/soyc` compiles Soy files to PHP files. Use it to precompile templates as part of a build
or deployment step.

## Synopsis

```shell
php vendor/forn-zomorrod-labs/soy-php/bin/soyc [options] [--srcs LIST] [FILE_OR_DIRECTORY...]
```

You can pass sources with `--srcs`, as positional arguments, or both. Directories are
searched recursively for files with the `.soy` extension.

## Options

| Option | Description |
|---|---|
| `--srcs LIST` | A comma-separated list of `.soy` files or directories. |
| `--outputPathFormat FORMAT` | The output path for each input file. The default is `{INPUT_DIRECTORY}/{INPUT_FILE_NAME_NO_EXT}.php`. |
| `--outDir DIR` | A shorthand for `--outputPathFormat DIR/{INPUT_FILE_NAME_NO_EXT}.php`. |
| `--phpNamespace NS` | A prefix for the PHP namespace of the generated classes. |
| `--compileTimeGlobalsFile FILE` | A file that defines [compile-time globals](#compile-time-globals). |
| `--allowRuntimeGlobals` | Don't fail on globals that aren't defined at compile time. Resolve them at render time instead. |
| `--help`, `-h` | Print the usage message and exit with status 2. |

### Output path placeholders

| Placeholder | Value for `src/pages/home.soy` |
|---|---|
| `{INPUT_DIRECTORY}` | `src/pages` |
| `{INPUT_FILE_NAME}` | `home.soy` |
| `{INPUT_FILE_NAME_NO_EXT}` | `home` |

The compiler creates missing output directories.

## Exit status

| Status | Meaning |
|---|---|
| 0 | Every input file compiled. |
| 1 | At least one file failed to compile. The compiler continues with the remaining files and prints each error to standard error. |
| 2 | The command line is invalid. |

## Output

For each input file the compiler prints one line to standard output:

```none
templates/profile.soy -> build/profile.php (2 templates, 1 deltemplates)
```

Compilation errors include the file name and the line number:

```none
error: templates/profile.soy:12: Undefined global 'a'. ...
```

## Generated code

Each `.soy` file produces one PHP file with one `final` class:

*   **Namespace.** The `--phpNamespace` prefix, followed by the Soy namespace with each segment
    capitalized. For example, `{namespace app.profile}` with `--phpNamespace MyApp` produces
    `namespace MyApp\App\Profile;`.
*   **Class name.** The input file name in `StudlyCase`, followed by `Soy`. For example,
    `user-card.soy` produces `UserCardSoy`.
*   **Methods.** Each template becomes a static method with the signature
    `(array $data = [], ?array $ij = null): string|SanitizedContent`. Templates declared with
    `visibility="private"` become `private` methods.
*   **Registration.** The file ends with a call that registers every template in
    `Soy\Runtime\Registry` under its full Soy name.

> **Note:** Because the class name comes from the file name, two files with the same name and
> the same Soy namespace produce the same class name and can't be loaded together. Use
> distinct file names, or compile with the [`className` option](php-api.md#compiler-options).

Generated files require the soy-php runtime to be on the autoload path when you include them.

## Compile-time globals

A global is a reference such as `app.Config.MAX_ITEMS`. The compiler replaces each global with
a literal when you define it in a globals file:

```none
# Lines that start with # or // are comments.
app.Config.MAX_ITEMS = 25
app.Config.SITE_NAME = 'Example'
app.Config.DEBUG = false
```

Values can be quoted strings, `true`, `false`, `null`, or numbers. Any other value is read as
an unquoted string.

An undefined global is a compile-time error, as it is in the Java compiler. Pass
`--allowRuntimeGlobals` to resolve unknown globals at render time from
[`Environment::$globals`](php-api.md#environment) or from PHP constants.

## Examples

Compile a directory into a build folder:

```shell
php bin/soyc --outDir build templates/
```

Compile selected files next to their sources, with globals and a namespace prefix:

```shell
php bin/soyc \
  --phpNamespace 'MyApp\Templates' \
  --compileTimeGlobalsFile globals.txt \
  --srcs templates/header.soy,templates/footer.soy
```
