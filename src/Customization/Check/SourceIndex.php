<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customization\Check;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * What a set of PHP files declares, by class name, with lookups that follow parents and traits.
 *
 * @phpstan-import-type ClassInfo from SourceParser
 * @phpstan-import-type MethodInfo from SourceParser
 * @phpstan-import-type PropertyInfo from SourceParser
 * @phpstan-import-type ReferenceInfo from SourceParser
 */
class SourceIndex
{
    /** @var array<string, ClassInfo> By lower-case class name */
    protected array $classes = [];

    /** @var array<string, string> Old names: lower-case alias => class name */
    protected array $aliases = [];

    /** @var array<string, bool> Lower-case names of classes that exist but cannot be read (the encoded engine) */
    protected array $opaque = [];

    /** @var array<string, list<ReferenceInfo>> By file */
    protected array $references = [];

    /** @var array<string, bool> Lower-case names of global functions */
    protected array $functions = [];

    /** @var array<string, string> A class declared twice: lower-case name => the first file */
    protected array $duplicates = [];

    protected SourceParser $parser;

    public function __construct(?SourceParser $parser = null)
    {
        $this->parser = $parser ?? new SourceParser();
    }

    /**
     * @param list<string> $excludes Parts of a path that leave a file out ('/vendor/')
     * @param string|null  $root     The folder the excludes are read from; $dir without. What lies above it does not
     *                               count: installed with Composer the component itself is in a folder vendor/
     */
    public function addDirectory(string $dir, array $excludes = [], ?string $root = null): void
    {
        $above = strlen(rtrim($root ?? $dir, '/'));

        if (!is_dir($dir)) {
            return;
        }

        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (!$file instanceof \SplFileInfo) {
                continue;
            }
            $path = $file->getPathname();
            // .phtml: the templates of a Magento module or theme
            if (preg_match('/\.(php|phtml)$/', $path) !== 1) {
                continue;
            }
            foreach ($excludes as $exclude) {
                if (strpos($path, $exclude, $above) !== false) {
                    continue 2;
                }
            }
            $files[] = $path;
        }

        sort($files);

        foreach ($files as $path) {
            $this->addFile($path);
        }
    }

    public function addFile(string $file): void
    {
        $parsed = $this->parser->parse($file);

        foreach ($parsed['classes'] as $class) {
            $key = strtolower($class['name']);
            if (isset($this->classes[$key])) {
                $this->duplicates[$key] = $this->classes[$key]['file'];
                continue;
            }
            $this->classes[$key] = $class;
        }

        foreach ($parsed['functions'] as $function) {
            $this->functions[strtolower($function)] = true;
        }

        $this->references[$file] = $parsed['references'];
    }

    /**
     * @param array<string, string> $aliases lower-case old name => class name
     */
    public function addAliases(array $aliases): void
    {
        $this->aliases = $aliases + $this->aliases;
    }

    /**
     * @param list<string> $classes
     */
    public function addOpaqueClasses(array $classes): void
    {
        foreach ($classes as $class) {
            $this->opaque[strtolower($class)] = true;
        }
    }

    /**
     * @return ClassInfo|null
     */
    public function get(string $name): ?array
    {
        $key = strtolower(ltrim($name, '\\'));

        return $this->classes[$key] ?? (isset($this->aliases[$key]) ? ($this->classes[strtolower($this->aliases[$key])] ?? null) : null);
    }

    public function isOpaque(string $name): bool
    {
        return isset($this->opaque[strtolower(ltrim($name, '\\'))]);
    }

    public function has(string $name): bool
    {
        return $this->get($name) !== null || $this->isOpaque($name);
    }

    /**
     * @return array<string, ClassInfo>
     */
    public function getClasses(): array
    {
        return $this->classes;
    }

    /**
     * @return array<string, list<ReferenceInfo>>
     */
    public function getReferences(): array
    {
        return $this->references;
    }

    /**
     * @return array<string, string>
     */
    public function getDuplicates(): array
    {
        return $this->duplicates;
    }

    /**
     * A method of a class: its own, a trait's, or the nearest ancestor's.
     *
     * @param list<SourceIndex> $fallbacks Where to look for ancestors this index does not have
     * @return array{method: MethodInfo, class: ClassInfo}|null
     */
    public function findMethod(string $class, string $method, array $fallbacks = [], bool $skipOwn = false): ?array
    {
        $key = strtolower($method);
        $seen = [];

        for ($info = $this->lookup($class, $fallbacks); $info !== null && !isset($seen[strtolower($info['name'])]); $info = $this->lookup((string) $info['parent'], $fallbacks)) {
            $seen[strtolower($info['name'])] = true;

            if (!$skipOwn) {
                if (isset($info['methods'][$key])) {
                    return ['method' => $info['methods'][$key], 'class' => $info];
                }
                foreach ($info['traits'] as $trait) {
                    $traitInfo = $this->lookup($trait, $fallbacks);
                    if ($traitInfo !== null && isset($traitInfo['methods'][$key])) {
                        return ['method' => $traitInfo['methods'][$key], 'class' => $traitInfo];
                    }
                }
            }

            $skipOwn = false;

            if ($info['parent'] === null) {
                break;
            }
        }

        return null;
    }

    /**
     * A property of a class: its own, a trait's, or the nearest ancestor's.
     *
     * @param list<SourceIndex> $fallbacks Where to look for ancestors this index does not have
     * @return array{property: PropertyInfo, class: ClassInfo}|null
     */
    public function findProperty(string $class, string $property, array $fallbacks = []): ?array
    {
        $seen = [];

        for ($info = $this->lookup($class, $fallbacks); $info !== null && !isset($seen[strtolower($info['name'])]); $info = $this->lookup((string) $info['parent'], $fallbacks)) {
            $seen[strtolower($info['name'])] = true;

            if (isset($info['properties'][$property])) {
                return ['property' => $info['properties'][$property], 'class' => $info];
            }
            foreach ($info['traits'] as $trait) {
                $traitInfo = $this->lookup($trait, $fallbacks);
                if ($traitInfo !== null && isset($traitInfo['properties'][$property])) {
                    return ['property' => $traitInfo['properties'][$property], 'class' => $traitInfo];
                }
            }
        }

        return null;
    }

    /**
     * @param list<SourceIndex> $fallbacks
     * @return array{property: PropertyInfo, class: ClassInfo}|null
     */
    public function findParentProperty(string $class, string $property, array $fallbacks = []): ?array
    {
        $seen = [];
        $info = $this->lookup($class, $fallbacks);

        for ($info = ($info !== null) ? $this->lookup((string) $info['parent'], $fallbacks) : null; $info !== null && !isset($seen[strtolower($info['name'])]); $info = $this->lookup((string) $info['parent'], $fallbacks)) {
            $seen[strtolower($info['name'])] = true;
            if (isset($info['properties'][$property])) {
                return ['property' => $info['properties'][$property], 'class' => $info];
            }
        }

        return null;
    }

    /**
     * Whether everything a class has can be read: its parents are all in the index and none of
     * them answers calls it does not declare. Where not, a member that is not found proves nothing.
     *
     * @param list<SourceIndex> $fallbacks
     */
    public function isFullyKnown(string $class, array $fallbacks = [], bool $static = true): bool
    {
        $seen = [];
        $magic = $static ? '__callstatic' : '__call';

        for ($name = $class; $name !== ''; $name = (string) $info['parent']) {
            if ($this->isOpaque($name) || isset($seen[strtolower($name)])) {
                return false;
            }
            $seen[strtolower($name)] = true;
            $info = $this->lookup($name, $fallbacks);
            if ($info === null || isset($info['methods'][$magic]) || $info['traits'] !== [] && $this->hasUnknownTrait($info, $fallbacks)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<SourceIndex> $fallbacks
     * @return string|null The first ancestor of a class that an index in $where declares
     */
    public function findAncestorIn(string $class, SourceIndex $where, array $fallbacks = []): ?string
    {
        $seen = [];
        $info = $this->lookup($class, $fallbacks);

        for ($name = ($info !== null) ? (string) $info['parent'] : ''; $name !== '' && !isset($seen[strtolower($name)]); $name = (string) $info['parent']) {
            $seen[strtolower($name)] = true;
            if ($where->has($name)) {
                return $name;
            }
            $info = $this->lookup($name, $fallbacks);
            if ($info === null) {
                return null;
            }
        }

        return null;
    }

    /**
     * @param ClassInfo $info
     * @param list<SourceIndex> $fallbacks
     */
    protected function hasUnknownTrait(array $info, array $fallbacks): bool
    {
        foreach ($info['traits'] as $trait) {
            if ($this->lookup($trait, $fallbacks) === null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<SourceIndex> $fallbacks
     * @return ClassInfo|null
     */
    protected function lookup(string $name, array $fallbacks): ?array
    {
        if ($name === '') {
            return null;
        }

        $info = $this->get($name);

        foreach ($fallbacks as $fallback) {
            if ($info !== null) {
                break;
            }
            $info = $fallback->get($name);
        }

        return $info;
    }
}
