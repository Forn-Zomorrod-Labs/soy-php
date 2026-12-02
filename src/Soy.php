<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Wert1209yt
// SPDX-License-Identifier: Apache-2.0

namespace Soy;

use Soy\Compiler\Compiler;
use Soy\Compiler\SoyException;
use Soy\Runtime\Environment;
use Soy\Runtime\Registry;
use Soy\Runtime\Runtime;
use Soy\Runtime\SanitizedContent;
use Soy\Runtime\SoyRuntimeException;

/**
 * Convenience facade: finds .soy files, compiles them on demand (with an optional on-disk cache),
 * and renders templates by name.
 *
 * Options: cacheDir, phpNamespace, globals (array), globalsFile (path), allowRuntimeGlobals (bool).
 */
final class Soy
{
    private const CACHE_VERSION = '2';

    /** @var string[] */
    private array $paths = [];
    /** @var array<string, string[]>|null namespace => files */
    private ?array $nsFiles = null;
    /** @var array<string, string[]> deltemplate name => files */
    private array $delFiles = [];
    /** @var array<string, bool> */
    private array $loaded = [];
    private array $globals;

    public function __construct(private array $options = [])
    {
        $this->globals = $options['globals'] ?? [];
        if (!empty($options['globalsFile'])) {
            $this->globals += Compiler::parseGlobals((string)file_get_contents($options['globalsFile']));
        }
        Registry::setLoader(fn(string $name) => $this->autoload($name));
    }

    public function addPath(string $dir): static
    {
        $this->paths[] = rtrim($dir, '/\\');
        $this->nsFiles = null;
        return $this;
    }

    /** Compile a source string to PHP code (does not execute it). */
    public static function compile(string $source, array $options = []): array
    {
        return Compiler::compile($source, $options);
    }

    /** Compile (using the cache when configured) and load one .soy file. */
    public function load(string $file): void
    {
        $real = realpath($file);
        if ($real === false) {
            throw new SoyException("File not found: $file");
        }
        if (isset($this->loaded[$real])) {
            return;
        }
        $this->loaded[$real] = true;
        $cacheDir = $this->options['cacheDir'] ?? null;
        if ($cacheDir !== null) {
            if (!is_dir($cacheDir) && !@mkdir($cacheDir, 0777, true) && !is_dir($cacheDir)) {
                throw new SoyException("Cannot create cache directory $cacheDir");
            }
            $cache = rtrim($cacheDir, '/\\') . '/' . sha1($real . self::CACHE_VERSION) . '.php';
            if (!is_file($cache) || filemtime($cache) < filemtime($real)) {
                $tmp = $cache . '.' . bin2hex(random_bytes(4)) . '.tmp';
                file_put_contents($tmp, $this->compileOne($real)['code']);
                rename($tmp, $cache);
            }
            require_once $cache;
            return;
        }
        $code = $this->compileOne($real)['code'];
        eval('?>' . $code);
    }

    private function compileOne(string $real): array
    {
        return Compiler::compileFile($real, [
            'className' => 'SoyTpl_' . substr(sha1($real), 0, 12),
            'phpNamespace' => $this->options['phpNamespace'] ?? '',
            'globals' => $this->globals,
            'allowRuntimeGlobals' => $this->options['allowRuntimeGlobals'] ?? false,
        ]);
    }

    public function render(string $template, array $data = [], ?array $ij = null): string
    {
        return Runtime::str($this->renderContent($template, $data, $ij));
    }

    public function renderContent(string $template, array $data = [], ?array $ij = null): string|SanitizedContent
    {
        $t = Registry::find($template);
        if ($t === null) {
            throw new SoyRuntimeException("Template '$template' not found");
        }
        if ($t['private']) {
            throw new SoyRuntimeException("Template '$template' is private");
        }
        return ($t['fn'])($data, $ij ?? Environment::$ij);
    }

    // ---- lookup of templates in registered paths ------------------------

    private function index(): void
    {
        if ($this->nsFiles !== null) {
            return;
        }
        $this->nsFiles = [];
        $this->delFiles = [];
        foreach ($this->paths as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if (!$f->isFile() || strtolower($f->getExtension()) !== 'soy') {
                    continue;
                }
                $src = (string)file_get_contents($f->getPathname());
                if (preg_match('/\{namespace\s+([\w.]+)/', $src, $m)) {
                    $this->nsFiles[$m[1]][] = $f->getPathname();
                }
                if (preg_match_all('/\{deltemplate\s+([\w.]+)/', $src, $ms)) {
                    foreach ($ms[1] as $n) {
                        $this->delFiles[$n][] = $f->getPathname();
                    }
                }
            }
        }
    }

    private function autoload(string $name): void
    {
        $this->index();
        $files = $this->delFiles[$name] ?? [];
        $p = strrpos($name, '.');
        if ($p !== false) {
            $files = array_merge($files, $this->nsFiles[substr($name, 0, $p)] ?? []);
        }
        foreach ($files as $f) {
            $this->load($f);
        }
    }
}
