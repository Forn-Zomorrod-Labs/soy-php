<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Compiler;

/**
 * Recursive-descent parser for Soy expressions.
 *
 * Node kinds ('k'): null bool int float str list map record listcomp var ij global
 * field index method fn unary bin tern proto spread.
 */
final class ExprParser
{
    /** @var array<int, array{t:string,v:mixed}> */
    private array $t;
    private int $p = 0;

    private function __construct(private string $src, private string $file, private int $line)
    {
        $this->t = ExprLexer::lex($src, $file, $line);
    }

    public static function parse(string $src, string $file = '', int $line = 0): array
    {
        $p = new self($src, $file, $line);
        $e = $p->expr();
        $p->expectEof();
        return $e;
    }

    /** @return array<int, array> comma separated expressions */
    public static function parseList(string $src, string $file = '', int $line = 0): array
    {
        $p = new self($src, $file, $line);
        $out = [];
        do {
            $out[] = $p->expr();
        } while ($p->acceptOp(','));
        $p->expectEof();
        return $out;
    }

    /** @return array{0:array,1:array} [expr, directives] where directive = ['name'=>, 'args'=>[...]] */
    public static function parsePrint(string $src, string $file = '', int $line = 0): array
    {
        $p = new self($src, $file, $line);
        $e = $p->expr();
        $dirs = [];
        while ($p->isOp('|')) {
            $p->p++;
            $n = $p->next();
            if ($n['t'] !== 'id') {
                $p->fail('Expected print directive name');
            }
            $args = [];
            if ($p->acceptOp(':')) {
                do {
                    $args[] = $p->expr();
                } while ($p->acceptOp(','));
            }
            $dirs[] = ['name' => $n['v'], 'args' => $args];
        }
        $p->expectEof();
        return [$e, $dirs];
    }

    // ---- helpers -------------------------------------------------------

    private function fail(string $msg): never
    {
        throw new SoyException($msg . " in expression '{$this->src}'", $this->file, $this->line);
    }

    private function peek(int $o = 0): array
    {
        return $this->t[min($this->p + $o, count($this->t) - 1)];
    }

    private function next(): array
    {
        $t = $this->peek();
        if ($this->p < count($this->t) - 1) {
            $this->p++;
        }
        return $t;
    }

    private function isOp(string $v, int $o = 0): bool
    {
        $t = $this->peek($o);
        return $t['t'] === 'op' && $t['v'] === $v;
    }

    private function isId(string $v, int $o = 0): bool
    {
        $t = $this->peek($o);
        return $t['t'] === 'id' && $t['v'] === $v;
    }

    private function acceptOp(string $v): bool
    {
        if ($this->isOp($v)) {
            $this->p++;
            return true;
        }
        return false;
    }

    private function expectOp(string $v): void
    {
        if (!$this->acceptOp($v)) {
            $this->fail("Expected '$v'");
        }
    }

    private function expectEof(): void
    {
        if ($this->peek()['t'] !== 'eof') {
            $this->fail("Unexpected token '" . $this->peek()['v'] . "'");
        }
    }

    // ---- grammar -------------------------------------------------------

    private function expr(): array
    {
        return $this->ternary();
    }

    private function ternary(): array
    {
        $c = $this->coalesce();
        if ($this->isOp('?')) {
            $this->p++;
            $a = $this->ternary();
            $this->expectOp(':');
            $b = $this->ternary();
            return ['k' => 'tern', 'c' => $c, 'a' => $a, 'b' => $b];
        }
        return $c;
    }

    private function coalesce(): array
    {
        $l = $this->orExpr();
        if ($this->isOp('?:')) {
            $this->p++;
            $r = $this->coalesce();
            return ['k' => 'bin', 'op' => '?:', 'l' => $l, 'r' => $r];
        }
        return $l;
    }

    private function orExpr(): array
    {
        $l = $this->andExpr();
        while ($this->isId('or')) {
            $this->p++;
            $l = ['k' => 'bin', 'op' => 'or', 'l' => $l, 'r' => $this->andExpr()];
        }
        return $l;
    }

    private function andExpr(): array
    {
        $l = $this->equality();
        while ($this->isId('and')) {
            $this->p++;
            $l = ['k' => 'bin', 'op' => 'and', 'l' => $l, 'r' => $this->equality()];
        }
        return $l;
    }

    private function equality(): array
    {
        $l = $this->relational();
        while ($this->isOp('==') || $this->isOp('!=')) {
            $op = $this->next()['v'];
            $l = ['k' => 'bin', 'op' => $op, 'l' => $l, 'r' => $this->relational()];
        }
        return $l;
    }

    private function relational(): array
    {
        $l = $this->additive();
        while ($this->isOp('<') || $this->isOp('>') || $this->isOp('<=') || $this->isOp('>=')) {
            $op = $this->next()['v'];
            $l = ['k' => 'bin', 'op' => $op, 'l' => $l, 'r' => $this->additive()];
        }
        return $l;
    }

    private function additive(): array
    {
        $l = $this->multiplicative();
        while ($this->isOp('+') || $this->isOp('-')) {
            $op = $this->next()['v'];
            $l = ['k' => 'bin', 'op' => $op, 'l' => $l, 'r' => $this->multiplicative()];
        }
        return $l;
    }

    private function multiplicative(): array
    {
        $l = $this->unary();
        while ($this->isOp('*') || $this->isOp('/') || $this->isOp('%')) {
            $op = $this->next()['v'];
            $l = ['k' => 'bin', 'op' => $op, 'l' => $l, 'r' => $this->unary()];
        }
        return $l;
    }

    private function unary(): array
    {
        if ($this->isOp('-')) {
            $this->p++;
            $e = $this->unary();
            if ($e['k'] === 'int' || $e['k'] === 'float') {
                $e['v'] = -$e['v'];
                return $e;
            }
            return ['k' => 'unary', 'op' => '-', 'e' => $e];
        }
        if ($this->isId('not')) {
            $this->p++;
            return ['k' => 'unary', 'op' => 'not', 'e' => $this->unary()];
        }
        return $this->postfix();
    }

    private function postfix(): array
    {
        $e = $this->primary();
        while (true) {
            $t = $this->peek();
            if ($t['t'] !== 'op') {
                break;
            }
            if ($t['v'] === '.' || $t['v'] === '?.') {
                $ns = $t['v'] === '?.';
                $this->p++;
                $n = $this->next();
                if ($n['t'] === 'int') {
                    $e = ['k' => 'index', 'obj' => $e, 'key' => ['k' => 'int', 'v' => (int)$n['v']], 'ns' => $ns];
                    continue;
                }
                if ($n['t'] !== 'id') {
                    $this->fail('Expected identifier after ' . $t['v']);
                }
                if ($this->isOp('(')) {
                    $e = ['k' => 'method', 'obj' => $e, 'name' => $n['v'], 'args' => $this->args(), 'ns' => $ns];
                } else {
                    $e = ['k' => 'field', 'obj' => $e, 'name' => $n['v'], 'ns' => $ns];
                }
                continue;
            }
            if ($t['v'] === '[' || $t['v'] === '?[') {
                $ns = $t['v'] === '?[';
                $this->p++;
                $k = $this->expr();
                $this->expectOp(']');
                $e = ['k' => 'index', 'obj' => $e, 'key' => $k, 'ns' => $ns];
                continue;
            }
            break;
        }
        return $e;
    }

    private function args(): array
    {
        $this->expectOp('(');
        $args = [];
        while (!$this->isOp(')')) {
            $args[] = $this->expr();
            if (!$this->acceptOp(',')) {
                break;
            }
        }
        $this->expectOp(')');
        return $args;
    }

    private function primary(): array
    {
        $t = $this->next();
        switch ($t['t']) {
            case 'int':
                return ['k' => 'int', 'v' => $t['v']];
            case 'float':
                return ['k' => 'float', 'v' => $t['v']];
            case 'str':
                return ['k' => 'str', 'v' => $t['v']];
            case 'var':
                if ($t['v'] === 'ij' && ($this->isOp('.') || $this->isOp('?.'))) {
                    $this->p++;
                    $n = $this->next();
                    if ($n['t'] !== 'id') {
                        $this->fail('Expected injected parameter name after $ij.');
                    }
                    return ['k' => 'ij', 'name' => $n['v']];
                }
                return ['k' => 'var', 'name' => $t['v']];
            case 'op':
                if ($t['v'] === '(') {
                    $e = $this->expr();
                    $this->expectOp(')');
                    return $e;
                }
                if ($t['v'] === '[') {
                    return $this->listOrMap();
                }
                break;
            case 'id':
                return $this->identifier($t['v']);
        }
        $this->p--;
        $this->fail("Unexpected token '" . $t['v'] . "'");
    }

    private function identifier(string $name): array
    {
        switch ($name) {
            case 'null': return ['k' => 'null'];
            case 'true': return ['k' => 'bool', 'v' => true];
            case 'false': return ['k' => 'bool', 'v' => false];
        }
        if (($name === 'record' || $name === 'map') && $this->isOp('(')) {
            $this->p++;
            $pairs = [];
            while (!$this->isOp(')')) {
                if ($name === 'record') {
                    $key = $this->next();
                    if ($key['t'] !== 'id') {
                        $this->fail('Record keys must be identifiers');
                    }
                    $this->expectOp(':');
                    $pairs[] = [$key['v'], $this->expr()];
                } else {
                    $k = $this->expr();
                    $this->expectOp(':');
                    $pairs[] = [$k, $this->expr()];
                }
                if (!$this->acceptOp(',')) {
                    break;
                }
            }
            $this->expectOp(')');
            return ['k' => $name, 'pairs' => $pairs];
        }

        $full = $name;
        while ($this->isOp('.') && $this->peek(1)['t'] === 'id') {
            $this->p++;
            $full .= '.' . $this->next()['v'];
        }
        if ($this->isOp('(')) {
            if (str_contains($full, '.')) {
                $isProto = ($this->peek(1)['t'] === 'id' && $this->isOp(':', 2)) || $this->isOp(')', 1);
                if ($isProto) {
                    $this->p++;
                    $pairs = [];
                    while (!$this->isOp(')')) {
                        $key = $this->next();
                        if ($key['t'] !== 'id') {
                            $this->fail('Proto field names must be identifiers');
                        }
                        $this->expectOp(':');
                        $pairs[] = [$key['v'], $this->expr()];
                        if (!$this->acceptOp(',')) {
                            break;
                        }
                    }
                    $this->expectOp(')');
                    return ['k' => 'proto', 'name' => $full, 'pairs' => $pairs];
                }
            }
            return ['k' => 'fn', 'name' => $full, 'args' => $this->args()];
        }
        return ['k' => 'global', 'name' => $full];
    }

    private function listOrMap(): array
    {
        if ($this->acceptOp(']')) {
            return ['k' => 'list', 'items' => []];
        }
        if ($this->isOp(':') && $this->isOp(']', 1)) {
            $this->p += 2;
            return ['k' => 'map', 'pairs' => [], 'legacy' => true];
        }
        $items = [];
        $first = true;
        while (true) {
            if ($this->acceptOp('...')) {
                $items[] = ['k' => 'spread', 'e' => $this->expr()];
            } else {
                $e = $this->expr();
                if ($first && $this->isId('for')) {
                    return $this->comprehension($e);
                }
                if ($first && $this->isOp(':')) {
                    return $this->legacyMap($e);
                }
                $items[] = $e;
            }
            $first = false;
            if (!$this->acceptOp(',')) {
                break;
            }
            if ($this->isOp(']')) {
                break;
            }
        }
        $this->expectOp(']');
        return ['k' => 'list', 'items' => $items];
    }

    private function legacyMap(array $firstKey): array
    {
        $pairs = [];
        $k = $firstKey;
        while (true) {
            $this->expectOp(':');
            $pairs[] = [$k, $this->expr()];
            if (!$this->acceptOp(',') || $this->isOp(']')) {
                break;
            }
            $k = $this->expr();
        }
        $this->expectOp(']');
        return ['k' => 'map', 'pairs' => $pairs, 'legacy' => true];
    }

    private function comprehension(array $expr): array
    {
        $this->p++; // 'for'
        $v = $this->next();
        if ($v['t'] !== 'var') {
            $this->fail('Expected loop variable');
        }
        $idx = null;
        if ($this->acceptOp(',')) {
            $iv = $this->next();
            if ($iv['t'] !== 'var') {
                $this->fail('Expected index variable');
            }
            $idx = $iv['v'];
        }
        if (!$this->isId('in')) {
            $this->fail("Expected 'in'");
        }
        $this->p++;
        $list = $this->expr();
        $filter = null;
        if ($this->isId('if')) {
            $this->p++;
            $filter = $this->expr();
        }
        $this->expectOp(']');
        return ['k' => 'listcomp', 'expr' => $expr, 'var' => $v['v'], 'idx' => $idx, 'list' => $list, 'filter' => $filter];
    }
}
