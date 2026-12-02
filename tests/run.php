<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

/**
 * Dependency-free test runner:  php tests/run.php
 * Every case compiles a snippet (the harness adds the {namespace}), renders template `.t` and compares.
 */
require __DIR__ . '/../autoload.php';

use Soy\Compiler\Compiler;
use Soy\Runtime\Environment;
use Soy\Runtime\Registry;
use Soy\Runtime\Runtime;

$cases = [];
$add = static function (string $name, string $body, array $data, string $expected, ?callable $setup = null) use (&$cases): void {
    $cases[] = [$name, $body, $data, $expected, $setup];
};

$add('hello + html escaping', <<<'SOY'
{template .t}
  {@param name: string}
  Hello, {$name}!
{/template}
SOY, ['name' => '<b>W&</b>'], 'Hello, &lt;b&gt;W&amp;&lt;/b&gt;!');

$add('for / isLast / not', <<<'SOY'
{template .t}
  {@param items: list<string>}
  <ul>
  {for $i in $items}
    <li>{$i}{if not isLast($i)},{/if}</li>
  {/for}
  </ul>
{/template}
SOY, ['items' => ['a', 'b']], '<ul><li>a,</li><li>b</li></ul>');

$add('for ifempty + index', <<<'SOY'
{template .t}
  {@param items: list<string>}
  {for $x in $items}{index($x)}={$x};{ifempty}none{/for}
{/template}
SOY, ['items' => []], 'none');

$add('call with params and block param', <<<'SOY'
{template .t}
  {@param n: string}
  {call .greet}{param who: $n /}{param punct kind="text"}!{/param}{/call}
{/template}
{template .greet}
  {@param who: string}
  {@param punct: string}
  Hi {$who}{$punct}
{/template}
SOY, ['n' => 'Bob'], 'Hi Bob!');

$add('call data="all"', <<<'SOY'
{template .t}
  {@param a: string}
  {call .inner data="all" /}
{/template}
{template .inner}
  {@param a: string}
  [{$a}]
{/template}
SOY, ['a' => 'x'], '[x]');

$add('switch', <<<'SOY'
{template .t}{@param x: int}{switch $x}{case 1}one{case 2, 3}few{default}many{/switch}{/template}
SOY, ['x' => 3], 'few');

$add('operators and functions', <<<'SOY'
{template .t}{@param? a: string|null}{@param b: bool}{1 + 2 * 3}|{7 / 2}|{'a' + 1}|{5 % 3}|{$a ?: 'dflt'}|{$b ? 'y' : 'n'}|{round(2.5)}|{max(1, 5)}{/template}
SOY, ['b' => true], '7|3.5|a1|2|dflt|y|3|5');

$add('contextual escaping in attributes', <<<'SOY'
{template .t}
  {@param u: string}
  {@param s: string}
  <a href="{$u}" title="{$s}" onclick="f('{$s}')">{$s}</a>
{/template}
SOY, ['u' => 'javascript:alert(1)', 's' => 'a"b<c\''],
    '<a href="about:invalid#zSoyz" title="a&quot;b&lt;c&#39;" onclick="f(\'a\\x22b\\x3cc\\x27\')">a&quot;b&lt;c&#39;</a>');

$add('uri query escaping', <<<'SOY'
{template .t}
  {@param q: string}
  <a href="/search?q={$q}">x</a>
{/template}
SOY, ['q' => 'a b&c'], '<a href="/search?q=a%20b%26c">x</a>');

$add('script context', <<<'SOY'
{template .t}
  {@param v: string}
  <script>var x = {$v};</script>
{/template}
SOY, ['v' => 'a</script>'], "<script>var x = 'a\\x3c\\/script\\x3e';</script>");

$add('let kinds', <<<'SOY'
{template .t}{let $x kind="html"}<b>x</b>{/let}{let $y kind="text"}<i>{/let}{$x}{$y}{/template}
SOY, [], '<b>x</b>&lt;i&gt;');

$add('noAutoescape and truncate', <<<'SOY'
{template .t}{@param s: string}{$s|noAutoescape}|{$s|truncate:5}{/template}
SOY, ['s' => '<i>long text</i>'], '<i>long text</i>|&lt;i...');

$add('lists, maps, records, methods', <<<'SOY'
{template .t}{@param xs: list<int>}{length($xs)}|{$xs[1]}|{$xs.length()}|{join($xs, '-')}|{record(a: 5).a}|{map('k': 'v')['k']}|{[1, 2, 3].includes(2)}{/template}
SOY, ['xs' => [1, 2, 3]], '3|2|3|1-2-3|5|v|true');

$add('null-safe access', <<<'SOY'
{template .t}{@param? u: [name: string]|null}{$u?.name ?: 'anon'}{/template}
SOY, [], 'anon');

$add('list comprehension', <<<'SOY'
{template .t}{join([$x * 2 for $x in [1, 2, 3] if $x > 1], ',')}{/template}
SOY, [], '4,6');

$add('literal / special chars', <<<'SOY'
{template .t}{literal}{a}{/literal}{lb}x{rb}{/template}
SOY, [], '{a}{x}');

$add('line joining', <<<'SOY'
{template .t}
  <div>
    foo
    bar{sp}
    {nil}baz
  </div>{\n}
{/template}
SOY, [], "<div>foo bar baz</div>\n");

$add('delegates', <<<'SOY'
{deltemplate test.greeting}Hello{/deltemplate}
{deltemplate test.greeting variant="'fr'"}Bonjour{/deltemplate}
{template .t}{delcall test.greeting variant="'fr'" /} {delcall test.greeting /}{/template}
SOY, [], 'Bonjour Hello');

$add('css and xid', <<<'SOY'
{template .t}{css('foo')} {xid('bar')}{/template}
SOY, [], 'a1 BAR', static function (): void {
    Environment::$cssMap = ['foo' => 'a1'];
    Environment::$xidMap = static fn(string $s): string => strtoupper($s);
});

$add('msg with plural', <<<'SOY'
{template .t}
  {@param n: int}
  {msg desc="count"}{plural $n}{case 0}No items{case 1}One item{default}{$n} items{/plural}{/msg}
{/template}
SOY, ['n' => 5], '5 items');

$add('msg plural translated (ru)', <<<'SOY'
{template .t}
  {@param n: int}
  {msg desc="count"}{plural $n}{case 0}No items{case 1}One item{default}{$n} items{/plural}{/msg}
{/template}
SOY, ['n' => 21], '21 предмет', static function (): void {
    Environment::$locale = 'ru';
    Environment::$translator = static fn(string $id, string $icu, string $locale): string =>
        '{N, plural, one{# предмет} few{# предмета} many{# предметов} other{# предмета}}';
});

$add('msg placeholders are escaped', <<<'SOY'
{template .t}
  {@param name: string}
  {msg desc="greeting"}Hello {$name}!{/msg}
{/template}
SOY, ['name' => '<x>'], 'Hello &lt;x&gt;!');

$add('style attribute value', <<<'SOY'
{template .t}
  {@param w: string}
  <div style="width:{$w}px">x</div>
{/template}
SOY, ['w' => '10'], '<div style="width:10px">x</div>');

$add('media src accepts image data uri', <<<'SOY'
{template .t}
  {@param u: string}
  <img src="{$u}">
{/template}
SOY, ['u' => 'data:image/png;base64,AAAA'], '<img src="data:image/png;base64,AAAA">');

$add('escapeUri keeps only [A-Za-z0-9-_.*]', <<<'SOY'
{template .t}{@param u: string}{$u|escapeUri}{/template}
SOY, ['u' => "a~!*'()"], 'a%7E%21*%27%28%29');

$add('textarea is RCDATA', <<<'SOY'
{template .t}
  {@param s: string}
  <textarea>{$s}</textarea>
{/template}
SOY, ['s' => '<b>'], '<textarea>&lt;b&gt;</textarea>');

$add('error: URI with unproven scheme', <<<'SOY'
{template .t}
  {@param x: string}
  <a href="foo{$x}">y</a>
{/template}
SOY, [], "ERROR~can't prove this URI has a safe scheme");

$add('error: if branch changes context', <<<'SOY'
{template .t}{@param x: bool}{if $x}<a href="{/if}{/template}
SOY, [], 'ERROR~end in incompatible contexts');

$add('error: template ends inside a tag', <<<'SOY'
{template .t}<div class="a{/template}
SOY, [], 'ERROR~should end in a matching context');


$add('error: undefined global (record written as [a: 1])', <<<'SOY'
{template .t}{let $r: [a: 'v'] /}{$r.a}{/template}
SOY, [], "ERROR~Undefined global 'a'");

$add('error: {call child} without a leading dot', <<<'SOY'
{template .t}{call child /}{/template}
{template .child}x{/template}
SOY, [], "ERROR~{call .child}");

$add('error: {empty} instead of {ifempty}', <<<'SOY'
{template .t}{@param xs: list<int>}{foreach $x in $xs}{$x}{empty}none{/foreach}{/template}
SOY, [], 'ERROR~did you mean {ifempty}');

$add('error: </script> inside a JS string', <<<'SOY'
{template .t}<script>var s = '</script>';</script>{/template}
SOY, [], 'ERROR~Invalid end tag </script> inside a JS string');

$add('error: </script> inside a JS block comment', <<<'SOY'
{template .t}<script>/* </script> */</script>{/template}
SOY, [], 'ERROR~Invalid end tag </script>');

$add('error: </script> inside a JS line comment', <<<'SOY'
{template .t}<script>{literal}// {/literal}</script></script>{/template}
SOY, [], 'ERROR~Invalid end tag </script>');

$add('error: </script> inside a JS regular expression', <<<'SOY'
{template .t}<script>var r = /</script>/;</script>{/template}
SOY, [], 'ERROR~Invalid end tag </script>');

$add('error: </SCRIPT with whitespace is case-insensitive', <<<'SOY'
{template .t}<script>var s = "</SCRIPT >";</script>{/template}
SOY, [], 'ERROR~Invalid end tag </script>');

$add('error: </script/ inside a template literal', <<<'SOY'
{template .t}<script>var s = `</script/`;</script>{/template}
SOY, [], 'ERROR~Invalid end tag </script>');

$add('error: </style> inside a CSS string', <<<'SOY'
{template .t}<style>.a::before { content: '</style>'; }</style>{/template}
SOY, [], 'ERROR~Invalid end tag </style> inside a CSS string');

$add('error: </style> inside a CSS comment', <<<'SOY'
{template .t}<style>/* </style> */</style>{/template}
SOY, [], 'ERROR~Invalid end tag </style>');

$add('error: </style> inside a CSS url()', <<<'SOY'
{template .t}<style>.a { background: url(</style>); }</style>{/template}
SOY, [], 'ERROR~Invalid end tag </style>');

$add('escaped <\/script> keeps the JS context to the end of the tag', <<<'SOY'
{template .t}
  {@param v: string}
  <script>var s = '<\/script>'; var v = {$v};</script>
{/template}
SOY, ['v' => 'x'], "<script>var s = '<\\/script>'; var v = 'x';</script>");

$add('plain script compiles and closes normally', <<<'SOY'
{template .t}<script>var x = 1;</script>{/template}
SOY, [], '<script>var x = 1;</script>');

$add('</scriptx is not an end tag', <<<'SOY'
{template .t}<script>var s = '</scriptx';</script>{/template}
SOY, [], "<script>var s = '</scriptx';</script>");

$add('plain style closes normally and returns to HTML text', <<<'SOY'
{template .t}
  {@param v: string}
  <style>.a { color: red; }</style><b>{$v}</b>
{/template}
SOY, ['v' => '<i>'], '<style>.a { color: red; }</style><b>&lt;i&gt;</b>');

$add('</script> inside an attribute value is not special', <<<'SOY'
{template .t}<a onclick="f('</script>')">x</a>{/template}
SOY, [], '<a onclick="f(\'</script>\')">x</a>');

$failed = 0;
foreach ($cases as $n => [$name, $body, $data, $expected, $setup]) {
    Environment::reset();
    if ($setup !== null) {
        $setup();
    }
    try {
        $src = "{namespace test.c$n}\n" . $body;
        $res = Compiler::compile($src, ['className' => "TestCase$n", 'file' => "case$n.soy"]);
        eval('?>' . $res['code']);
        $actual = Runtime::str(Registry::call("test.c$n.t", $data, []));
    } catch (Throwable $e) {
        $actual = 'EXCEPTION ' . get_class($e) . ': ' . $e->getMessage();
    }
    $isErr = str_starts_with($expected, 'ERROR~');
    if ($isErr ? (str_contains($actual, substr($expected, 6)) && str_starts_with($actual, 'EXCEPTION')) : $actual === $expected) {
        echo "ok   $name\n";
    } else {
        $failed++;
        echo "FAIL $name\n  expected: " . json_encode($expected, JSON_UNESCAPED_UNICODE) . "\n  actual:   " . json_encode($actual, JSON_UNESCAPED_UNICODE) . "\n";
    }
}
echo "\n" . (count($cases) - $failed) . '/' . count($cases) . " passed\n";
exit($failed === 0 ? 0 : 1);
