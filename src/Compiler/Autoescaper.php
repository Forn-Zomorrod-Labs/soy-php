<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy\Compiler;

use Soy\Runtime\Sanitize;

/**
 * Contextual autoescaper: walks template bodies, tracks the Context, and annotates print/call
 * nodes with 'auto' (escaping directive names) and msg nodes with 'fullEsc'.
 * A reduced counterpart of InferenceEngine / ContextualAutoescaper in the original.
 */
final class Autoescaper
{
    private string $file = '';

    public function run(array &$file): void
    {
        $this->file = (string)($file['file'] ?? '');
        foreach ($file['templates'] as &$t) {
            $kind = self::kind($t['kind']);
            [$body, $end] = $this->block($t['body'], Context::forKind($kind));
            $this->checkEnd($end, $kind, $t['line'] ?? 0, 'Template');
            $t['body'] = $body;
        }
        unset($t);
    }

    private static function kind(string $k): string
    {
        $k = strtolower(trim($k));
        $p = strpos($k, '<');
        return $p === false ? $k : substr($k, 0, $p);
    }

    private function err(string $msg, int $line): never
    {
        throw new SoyException($msg, $this->file, $line);
    }

    private function checkEnd(Context $end, string $kind, int $line, string $what): void
    {
        if (!$end->isValidEndContext($kind)) {
            $this->err("$what of kind=\"$kind\" should end in a matching context but ends in $end, likely due to " . $end->endMismatchCause($kind) . '.', $line);
        }
    }

    private function unionOrFail(array $ctxs, int $line, string $what): Context
    {
        $u = Context::unionAll($ctxs);
        if ($u === null) {
            $this->err("$what end in incompatible contexts: " . implode(' vs ', array_map('strval', $ctxs)), $line);
        }
        return $u;
    }

    /** @return string[] directive names for the escaping modes (TEXT means "no escaping"). */
    private static function directives(array $modes): array
    {
        $out = [];
        foreach ($modes as $m) {
            if ($m !== 'TEXT') {
                $out[] = EscapingMode::directive($m);
            }
        }
        return $out;
    }

    private static function cancels(array $dirs): bool
    {
        foreach ($dirs as $d) {
            if (!empty(Sanitize::DIRECTIVES[$d['name']]['cancel'])) {
                return true;
            }
        }
        return false;
    }

    /** @return array{0:array,1:Context} */
    private function block(array $nodes, Context $c): array
    {
        $out = [];
        foreach ($nodes as $n) {
            [$n, $c] = $this->node($n, $c);
            $out[] = $n;
        }
        return [$out, $c];
    }

    /** @return array{0:array,1:Context} */
    private function node(array $n, Context $c): array
    {
        $line = (int)($n['line'] ?? 0);
        switch ($n['k']) {
            case 'raw':
                return [$n, ContextUpdater::process($n['text'], $c, $this->file, $line)];

            case 'print':
                $n['auto'] = self::cancels($n['dirs']) ? [] : self::directives($c->escapingModes($this->file, $line));
                return [$n, $c->afterDynamicValue()];

            case 'call':
                foreach ($n['params'] as &$p) {
                    if ($p['body'] !== null) {
                        $k = self::kind($p['kind']);
                        [$p['body'], $e] = $this->block($p['body'], Context::forKind($k));
                        $this->checkEnd($e, $k, $line, "{param {$p['name']}}");
                    }
                }
                unset($p);
                $n['auto'] = self::directives($c->escapingModes($this->file, $line));
                return [$n, $c->afterDynamicValue()];

            case 'let':
                if ($n['body'] !== null) {
                    $k = self::kind($n['kind']);
                    [$n['body'], $e] = $this->block($n['body'], Context::forKind($k));
                    $this->checkEnd($e, $k, $line, "{let \${$n['name']}}");
                }
                return [$n, $c];

            case 'if':
                $ends = [];
                $hasElse = false;
                foreach ($n['branches'] as $i => [$cond, $body]) {
                    [$b, $e] = $this->block($body, $c);
                    $n['branches'][$i][1] = $b;
                    $ends[] = $e;
                    $hasElse = $hasElse || $cond === null;
                }
                if (!$hasElse) {
                    $ends[] = $c;
                }
                return [$n, $this->unionOrFail($ends, $line, '{if} branches')];

            case 'switch':
                $ends = [];
                $hasDefault = false;
                foreach ($n['cases'] as $i => [$exprs, $body]) {
                    [$b, $e] = $this->block($body, $c);
                    $n['cases'][$i][1] = $b;
                    $ends[] = $e;
                    $hasDefault = $hasDefault || $exprs === null;
                }
                if (!$hasDefault) {
                    $ends[] = $c;
                }
                return [$n, $this->unionOrFail($ends, $line, '{switch} cases')];

            case 'for':
                [$b, $e] = $this->block($n['body'], $c);
                $loop = $c;
                if (!$e->equals($c)) {
                    $loop = Context::union($c, $e);
                    if ($loop === null) {
                        $this->err("{for} loop body changes the context from $c to $e", $line);
                    }
                    [$b, $e2] = $this->block($n['body'], $loop);
                    if (!$e2->equals($loop)) {
                        $this->err("{for} loop body does not end in a stable context ($loop vs $e2)", $line);
                    }
                }
                $n['body'] = $b;
                if ($n['ifempty'] !== null) {
                    [$n['ifempty'], $e3] = $this->block($n['ifempty'], $c);
                    $loop = $this->unionOrFail([$loop, $e3], $line, '{for} body and {ifempty}');
                }
                return [$n, $loop];

            case 'plural':
            case 'select':
                $ends = [];
                foreach ($n['cases'] as $i => [$key, $body]) {
                    [$b, $e] = $this->block($body, $c);
                    $n['cases'][$i][1] = $b;
                    $ends[] = $e;
                }
                return [$n, $ends ? $this->unionOrFail($ends, $line, '{' . $n['k'] . '} cases') : $c];

            case 'msg':
                $strategy = $c->msgStrategy();
                if ($strategy === null) {
                    $this->err("Messages are not supported in this context: $c", $line);
                }
                $child = $strategy['child'];
                [$n['body'], $e] = $this->block($n['body'], $child);
                if ($n['fallback'] !== null) {
                    [$n['fallback']['body']] = $this->block($n['fallback']['body'], $child);
                }
                $n['fullEsc'] = self::directives($strategy['full']);
                return [$n, $child === $c ? $e : $c];

            case 'seq':
                [$n['body'], $c] = $this->block($n['body'], $c);
                return [$n, $c];

            case 'log':
                [$n['body']] = $this->block($n['body'], Context::forKind('text'));
                return [$n, $c];
        }
        return [$n, $c];
    }
}
