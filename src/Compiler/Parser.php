<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Compiler;

/**
 * Parses a .soy file into an array-based AST.
 *
 * Statement kinds ('k'): raw print if switch for let call msg plural select log decl nop
 */
final class Parser
{
    private const SPECIAL = [
        'sp' => ' ', 'nil' => '', '\\n' => "\n", '\\r' => "\r", '\\t' => "\t",
        'lb' => '{', 'rb' => '}', 'nbsp' => "\u{00A0}",
    ];

    private const COMMAND_TYPOS = [
        'empty' => '{ifempty}', 'elif' => '{elseif}', 'elsif' => '{elseif}', 'endif' => '{/if}', 'endfor' => '{/for}',
        'endforeach' => '{/foreach}', 'endswitch' => '{/switch}', 'endtemplate' => '{/template}', 'endcall' => '{/call}',
    ];

    /** @var array<int, array{0:string,1:string,2:int}> */
    private array $tok;
    private int $p = 0;
    private string $namespace = '';
    /** @var array<string,string> */
    private array $aliases = [];

    public function __construct(string $src, private string $file = '')
    {
        $this->tok = Lexer::tokenize($src, $file);
    }

    public function parseFile(): array
    {
        $file = [
            'file' => $this->file, 'namespace' => '', 'delpackage' => null, 'aliases' => [],
            'requirecss' => [], 'cssbase' => null, 'templates' => [],
        ];
        $n = count($this->tok);
        while ($this->p < $n) {
            [$type, $val, $line] = $this->tok[$this->p];
            if ($type !== 'tag') {
                $this->p++;
                continue;
            }
            [$cmd, $rest] = $this->splitCmd($val);
            switch ($cmd) {
                case 'namespace':
                    if (!preg_match('/^([A-Za-z_][\w.]*)\s*(.*)$/s', $rest, $m)) {
                        $this->fail('Invalid namespace declaration', $line);
                    }
                    $this->namespace = $m[1];
                    $file['namespace'] = $m[1];
                    $attrs = $this->attrs($m[2]);
                    $file['cssbase'] = $attrs['cssbase'] ?? null;
                    if (isset($attrs['requirecss'])) {
                        $file['requirecss'] = array_map('trim', explode(',', $attrs['requirecss']));
                    }
                    $this->p++;
                    break;
                case 'alias':
                    if (!preg_match('/^([A-Za-z_][\w.]*)(?:\s+as\s+([A-Za-z_]\w*))?\s*$/s', $rest, $m)) {
                        $this->fail('Invalid alias declaration', $line);
                    }
                    $short = $m[2] ?? substr(strrchr('.' . $m[1], '.'), 1);
                    $this->aliases[$short] = $m[1];
                    $file['aliases'][$short] = $m[1];
                    $this->p++;
                    break;
                case 'delpackage':
                    $file['delpackage'] = trim($rest);
                    $this->p++;
                    break;
                case 'template':
                case 'deltemplate':
                case 'element':
                    $file['templates'][] = $this->parseTemplate($cmd, $rest, $line);
                    break;
                case 'import':
                case 'const':
                case 'export':
                    $this->p++; // imports of symbols are not needed by the PHP backend
                    break;
                default:
                    $this->fail("Unexpected tag {" . $val . "} at file level", $line);
            }
        }
        $file['aliases'] = $this->aliases;
        foreach ($file['templates'] as &$t) {
            $t['aliases'] = $this->aliases;
        }
        unset($t);
        return $file;
    }

    // ---- templates ------------------------------------------------------

    private function parseTemplate(string $cmd, string $rest, int $line): array
    {
        if (!preg_match('/^(\S+)\s*(.*)$/s', $rest, $m)) {
            $this->fail('Missing template name', $line);
        }
        $name = $m[1];
        $attrs = $this->attrs($m[2]);
        $delegate = $cmd === 'deltemplate';
        if ($delegate) {
            $full = $this->resolveName($name);
        } else {
            if ($name[0] !== '.') {
                $this->fail("Template name must start with '.': $name", $line);
            }
            $full = ($this->namespace !== '' ? $this->namespace : '') . $name;
        }
        $ws = $attrs['whitespace'] ?? 'join';
        $variant = '';
        if ($delegate && isset($attrs['variant'])) {
            $ve = ExprParser::parse($attrs['variant'], $this->file, $line);
            if ($ve['k'] === 'str' || $ve['k'] === 'int') {
                $variant = (string)$ve['v'];
            } elseif ($ve['k'] === 'global') {
                $variant = $ve['name'];
            } else {
                $this->fail('Deltemplate variant must be a string literal', $line);
            }
        }
        $this->p++;
        $body = $this->block([$cmd === 'deltemplate' ? '/deltemplate' : '/' . $cmd, '/template', '/deltemplate', '/element'], $ws);
        $closeLine = $this->curTag()[2];
        $this->p++;

        $params = [];
        $injects = [];
        $rawBody = [];
        foreach ($body as $node) {
            if ($node['k'] === 'decl') {
                if ($node['decl'] === '@inject') {
                    $injects[] = ['name' => $node['name'], 'optional' => $node['optional']];
                } else {
                    $params[] = ['name' => $node['name'], 'optional' => $node['optional']];
                }
            } else {
                $rawBody[] = $node;
            }
        }
        unset($closeLine);
        return [
            'k' => 'template', 'name' => $full, 'delegate' => $delegate, 'variant' => $variant,
            'kind' => $attrs['kind'] ?? 'html', 'private' => ($attrs['visibility'] ?? 'public') === 'private',
            'whitespace' => $ws, 'cssbase' => $attrs['cssbase'] ?? null,
            'params' => $params, 'injects' => $injects, 'body' => self::mergeRaw($rawBody),
            'line' => $line, 'namespace' => $this->namespace, 'attrs' => $attrs,
        ];
    }

    // ---- blocks ---------------------------------------------------------

    /** Parse nodes until a tag whose command is in $stops (left unconsumed). */
    private function block(array $stops, string $ws): array
    {
        $nodes = [];
        $n = count($this->tok);
        while ($this->p < $n) {
            [$type, $val, $line] = $this->tok[$this->p];
            if ($type === 'text') {
                $t = $ws === 'preserve' ? $val : Whitespace::join($val);
                if ($t !== '') {
                    $nodes[] = ['k' => 'raw', 'text' => $t, 'line' => $line];
                }
                $this->p++;
                continue;
            }
            if ($type === 'literal') {
                $nodes[] = ['k' => 'raw', 'text' => $val, 'line' => $line];
                $this->p++;
                continue;
            }
            [$cmd, $rest] = $this->splitCmd($val);
            if (in_array($cmd, $stops, true)) {
                return self::mergeRaw($nodes);
            }
            $nodes[] = $this->statement($cmd, $rest, $val, $line, $ws);
        }
        if ($stops !== []) {
            $this->fail('Unexpected end of file, expected {' . $stops[0] . '}', $this->tok[$n - 1][2] ?? 0);
        }
        return self::mergeRaw($nodes);
    }

    private static function mergeRaw(array $nodes): array
    {
        $out = [];
        foreach ($nodes as $n) {
            if ($n['k'] === 'nop') {
                continue;
            }
            $last = count($out) - 1;
            if ($n['k'] === 'raw' && $last >= 0 && $out[$last]['k'] === 'raw') {
                $out[$last]['text'] .= $n['text'];
            } else {
                $out[] = $n;
            }
        }
        return $out;
    }

    private function statement(string $cmd, string $rest, string $val, int $line, string $ws): array
    {
        if (($cmd === 'css' || $cmd === 'xid') && str_starts_with($rest, '(')) {
            $cmd = '';
        }
        if (isset(self::SPECIAL[$cmd])) {
            $this->p++;
            return ['k' => 'raw', 'text' => self::SPECIAL[$cmd], 'line' => $line];
        }
        switch ($cmd) {
            case 'print':
                return $this->parsePrint($rest, $line);
            case 'if':
                return $this->parseIf($rest, $line, $ws);
            case 'switch':
                return $this->parseSwitch($rest, $line, $ws);
            case 'for':
            case 'foreach':
                return $this->parseFor($rest, $line, $ws);
            case 'let':
                return $this->parseLet($rest, $line, $ws);
            case 'call':
            case 'delcall':
                return $this->parseCall($cmd, $rest, $line, $ws);
            case 'msg':
                return $this->parseMsg($rest, $line, $ws);
            case 'plural':
            case 'select':
                return $this->parsePluralSelect($cmd, $rest, $line, $ws);
            case 'css':
                return $this->parseCssXid('css', $rest, $line);
            case 'xid':
                return $this->parseCssXid('xid', $rest, $line);
            case 'log':
                $this->p++;
                $body = $this->block(['/log'], $ws);
                $this->p++;
                return ['k' => 'log', 'body' => $body, 'line' => $line];
            case 'velog':
                $this->p++;
                $body = $this->block(['/velog'], $ws);
                $this->p++;
                return ['k' => 'seq', 'body' => $body, 'line' => $line];
            case 'debugger':
            case 'key':
                $this->p++;
                return ['k' => 'nop'];
            case '@param':
            case '@param?':
            case '@inject':
            case '@inject?':
            case '@state':
            case '@state?':
            case '@attribute':
            case '@attribute?':
                if (!preg_match('/^([A-Za-z_]\w*)\s*:/s', $rest, $m)) {
                    $this->fail("Invalid declaration {" . $val . "}", $line);
                }
                $this->p++;
                return [
                    'k' => 'decl', 'decl' => rtrim($cmd, '?'), 'name' => $m[1],
                    'optional' => str_ends_with($cmd, '?'), 'line' => $line,
                ];
            case '':
                return $this->parsePrint($val, $line);
        }
        if (isset(self::COMMAND_TYPOS[$cmd]) && $rest === '') {
            $this->fail("Unknown command {" . $val . "}; did you mean " . self::COMMAND_TYPOS[$cmd] . '?', $line);
        }
        if ($cmd !== '' && ($cmd[0] === '/' || in_array($cmd, ['else', 'elseif', 'case', 'default', 'ifempty', 'param', 'fallbackmsg'], true))) {
            $this->fail("Unexpected tag {" . $val . "}", $line);
        }
        return $this->parsePrint($val, $line); // function call such as {min(1, 2)}
    }

    // ---- individual commands --------------------------------------------

    private function parsePrint(string $expr, int $line): array
    {
        [$e, $dirs] = ExprParser::parsePrint($expr, $this->file, $line);
        $this->p++;
        return ['k' => 'print', 'expr' => $e, 'dirs' => $dirs, 'line' => $line];
    }

    private function parseCssXid(string $fn, string $rest, int $line): array
    {
        $args = [];
        foreach (explode(',', $rest) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (preg_match('/^[\w.%\-]+$/', $part) && !ctype_digit($part)) {
                $args[] = ['k' => 'str', 'v' => $part];
            } else {
                $args[] = ExprParser::parse($part, $this->file, $line);
            }
        }
        $this->p++;
        return ['k' => 'print', 'expr' => ['k' => 'fn', 'name' => $fn, 'args' => $args], 'dirs' => [], 'line' => $line];
    }

    private function parseIf(string $rest, int $line, string $ws): array
    {
        $branches = [];
        $cond = ExprParser::parse($rest, $this->file, $line);
        $this->p++;
        $branches[] = [$cond, $this->block(['elseif', 'else', '/if'], $ws)];
        while (true) {
            [$cmd, $r, $ln] = $this->curTag();
            if ($cmd === 'elseif') {
                $c = ExprParser::parse($r, $this->file, $ln);
                $this->p++;
                $branches[] = [$c, $this->block(['elseif', 'else', '/if'], $ws)];
            } elseif ($cmd === 'else') {
                $this->p++;
                $branches[] = [null, $this->block(['/if'], $ws)];
            } elseif ($cmd === '/if') {
                $this->p++;
                break;
            } else {
                $this->fail('Malformed {if}', $ln);
            }
        }
        return ['k' => 'if', 'branches' => $branches, 'line' => $line];
    }

    private function parseSwitch(string $rest, int $line, string $ws): array
    {
        $expr = ExprParser::parse($rest, $this->file, $line);
        $this->p++;
        $cases = [];
        $stops = ['case', 'default', '/switch'];
        while (true) {
            if ($this->p < count($this->tok) && $this->tok[$this->p][0] !== 'tag') {
                $this->p++;
                continue;
            }
            [$cmd, $r, $ln] = $this->curTag();
            if ($cmd === 'case') {
                $exprs = ExprParser::parseList($r, $this->file, $ln);
                $this->p++;
                $cases[] = [$exprs, $this->block($stops, $ws)];
            } elseif ($cmd === 'default') {
                $this->p++;
                $cases[] = [null, $this->block($stops, $ws)];
            } elseif ($cmd === '/switch') {
                $this->p++;
                break;
            } else {
                $this->fail('Malformed {switch}', $ln);
            }
        }
        return ['k' => 'switch', 'expr' => $expr, 'cases' => $cases, 'line' => $line];
    }

    private function parseFor(string $rest, int $line, string $ws): array
    {
        if (!preg_match('/^\$(\w+)\s*(?:,\s*\$(\w+))?\s+in\s+(.*)$/s', $rest, $m)) {
            $this->fail('Invalid {for} syntax', $line);
        }
        $list = ExprParser::parse($m[3], $this->file, $line);
        $this->p++;
        $body = $this->block(['ifempty', '/for', '/foreach'], $ws);
        $ifempty = null;
        [$cmd] = $this->curTag();
        if ($cmd === 'ifempty') {
            $this->p++;
            $ifempty = $this->block(['/for', '/foreach'], $ws);
        }
        $this->p++;
        return ['k' => 'for', 'var' => $m[1], 'idx' => $m[2] !== '' ? $m[2] : null, 'list' => $list, 'body' => $body, 'ifempty' => $ifempty, 'line' => $line];
    }

    private function parseLet(string $rest, int $line, string $ws): array
    {
        if (!preg_match('/^\$(\w+)\s*(.*)$/s', $rest, $m)) {
            $this->fail('Invalid {let} syntax', $line);
        }
        $name = $m[1];
        $tail = $m[2];
        if (str_starts_with($tail, ':')) {
            $exprSrc = rtrim(substr($tail, 1));
            if (str_ends_with($exprSrc, '/')) {
                $exprSrc = substr($exprSrc, 0, -1);
            }
            $this->p++;
            return ['k' => 'let', 'name' => $name, 'expr' => ExprParser::parse($exprSrc, $this->file, $line), 'body' => null, 'kind' => null, 'line' => $line];
        }
        $attrs = $this->attrs($tail);
        $this->p++;
        $body = $this->block(['/let'], $ws);
        $this->p++;
        return ['k' => 'let', 'name' => $name, 'expr' => null, 'body' => $body, 'kind' => $attrs['kind'] ?? 'html', 'line' => $line];
    }

    private function parseCall(string $cmd, string $rest, int $line, string $ws): array
    {
        $rest = rtrim($rest);
        $selfClose = false;
        if (str_ends_with($rest, '/')) {
            $selfClose = true;
            $rest = rtrim(substr($rest, 0, -1));
        }
        if (!preg_match('/^([.\w]+)\s*(.*)$/s', $rest, $m)) {
            $this->fail("Invalid {{$cmd}} syntax", $line);
        }
        $attrs = $this->attrs($m[2]);
        $node = [
            'k' => 'call', 'delegate' => $cmd === 'delcall', 'name' => $this->resolveName($m[1]),
            'dataMode' => 'none', 'dataExpr' => null, 'params' => [], 'variant' => null,
            'allowEmpty' => ($attrs['allowemptydefault'] ?? 'false') === 'true', 'line' => $line,
        ];
        if (isset($attrs['data'])) {
            if (trim($attrs['data']) === 'all') {
                $node['dataMode'] = 'all';
            } else {
                $node['dataMode'] = 'expr';
                $node['dataExpr'] = ExprParser::parse($attrs['data'], $this->file, $line);
            }
        }
        if (isset($attrs['variant'])) {
            $node['variant'] = ExprParser::parse($attrs['variant'], $this->file, $line);
        }
        $this->p++;
        if ($selfClose) {
            return $node;
        }
        $end = '/' . $cmd;
        while (true) {
            if ($this->p < count($this->tok) && $this->tok[$this->p][0] !== 'tag') {
                $this->p++;
                continue;
            }
            [$c, $r, $ln] = $this->curTag();
            if ($c === $end) {
                $this->p++;
                break;
            }
            if ($c !== 'param') {
                $this->fail("Unexpected {" . $this->tok[$this->p][1] . "} inside {{$cmd}}", $ln);
            }
            $node['params'][] = $this->parseParam($r, $ln, $ws);
        }
        return $node;
    }

    private function parseParam(string $rest, int $line, string $ws): array
    {
        $rest = rtrim($rest);
        if (!preg_match('/^([A-Za-z_][\w-]*)\s*(.*)$/s', $rest, $m)) {
            $this->fail('Invalid {param}', $line);
        }
        $name = $m[1];
        $tail = $m[2];
        if (str_starts_with($tail, ':')) {
            $src = rtrim(substr($tail, 1));
            if (str_ends_with($src, '/')) {
                $src = substr($src, 0, -1);
            }
            $this->p++;
            return ['name' => $name, 'expr' => ExprParser::parse($src, $this->file, $line), 'body' => null, 'kind' => null];
        }
        $attrs = $this->attrs($tail);
        $this->p++;
        $body = $this->block(['/param'], $ws);
        $this->p++;
        return ['name' => $name, 'expr' => null, 'body' => $body, 'kind' => $attrs['kind'] ?? 'html'];
    }

    private function parseMsg(string $rest, int $line, string $ws): array
    {
        $attrs = $this->attrs($rest);
        $this->p++;
        $body = $this->block(['fallbackmsg', '/msg'], $ws);
        $fallback = null;
        [$cmd, $r] = $this->curTag();
        if ($cmd === 'fallbackmsg') {
            $fAttrs = $this->attrs($r);
            $this->p++;
            $fallback = ['body' => $this->block(['/msg'], $ws), 'meaning' => $fAttrs['meaning'] ?? '', 'desc' => $fAttrs['desc'] ?? ''];
        }
        $this->p++;
        return [
            'k' => 'msg', 'body' => $body, 'meaning' => $attrs['meaning'] ?? '', 'desc' => $attrs['desc'] ?? '',
            'fallback' => $fallback, 'line' => $line,
        ];
    }

    private function parsePluralSelect(string $cmd, string $rest, int $line, string $ws): array
    {
        $offset = 0;
        if ($cmd === 'plural' && preg_match('/^(.*?)\s+offset\s*=\s*["\'](\d+)["\']\s*$/s', $rest, $m)) {
            $rest = $m[1];
            $offset = (int)$m[2];
        }
        $expr = ExprParser::parse($rest, $this->file, $line);
        $this->p++;
        $end = '/' . $cmd;
        $stops = ['case', 'default', $end];
        $cases = [];
        while (true) {
            if ($this->p < count($this->tok) && $this->tok[$this->p][0] !== 'tag') {
                $this->p++;
                continue;
            }
            [$c, $r, $ln] = $this->curTag();
            if ($c === 'case') {
                $key = ExprParser::parse($r, $this->file, $ln);
                $this->p++;
                $cases[] = [$key, $this->block($stops, $ws)];
            } elseif ($c === 'default') {
                $this->p++;
                $cases[] = [null, $this->block($stops, $ws)];
            } elseif ($c === $end) {
                $this->p++;
                break;
            } else {
                $this->fail("Malformed {{$cmd}}", $ln);
            }
        }
        return ['k' => $cmd, 'expr' => $expr, 'offset' => $offset, 'cases' => $cases, 'line' => $line];
    }

    // ---- utilities ------------------------------------------------------

    /** @return array{0:string,1:string,2:int} */
    private function curTag(): array
    {
        if ($this->p >= count($this->tok) || $this->tok[$this->p][0] !== 'tag') {
            $this->fail('Unexpected end of block', $this->tok[min($this->p, count($this->tok) - 1)][2] ?? 0);
        }
        [, $val, $line] = $this->tok[$this->p];
        [$cmd, $rest] = $this->splitCmd($val);
        return [$cmd, $rest, $line];
    }

    /** @return array{0:string,1:string} */
    private function splitCmd(string $t): array
    {
        if (preg_match('/^(\/?[A-Za-z][A-Za-z0-9_]*|@[a-z]+\??|\\\\[nrt])(?![A-Za-z0-9_])\s*(.*)$/s', $t, $m)) {
            return [$m[1], $m[2]];
        }
        return ['', $t];
    }

    /** @return array<string,string> */
    private function attrs(string $s): array
    {
        $out = [];
        if (preg_match_all('/([A-Za-z_][\w-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/s', $s, $ms, PREG_SET_ORDER)) {
            foreach ($ms as $x) {
                $out[$x[1]] = $x[3] ?? $x[2];
            }
        }
        return $out;
    }

    private function resolveName(string $name): string
    {
        if ($name !== '' && $name[0] === '.') {
            return $this->namespace . $name;
        }
        $dot = strpos($name, '.');
        $first = $dot === false ? $name : substr($name, 0, $dot);
        if (isset($this->aliases[$first])) {
            return $this->aliases[$first] . ($dot === false ? '' : substr($name, $dot));
        }
        return $name;
    }

    private function fail(string $msg, int $line = 0): never
    {
        throw new SoyException($msg, $this->file, $line);
    }
}
