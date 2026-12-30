<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Assets;

use Rovexo\CbxCore\Framework\Cache\Cache;

/**
 * The ES modules of the component and of the store, by the names scripts import them by.
 *
 * The page's import map is made from it (ConfigboxViewHelper::getScriptModules()): a module is imported by
 * its name ('configbox/questions', 'cbj'), and the map gives each name one URL - with '.min' and the cache
 * buster where the settings say so. One URL per name is what makes a module exist once on a page.
 *
 * Which scripts of a folder are ES modules is read from the files and kept in the cache until one of them
 * changes: a script in the AMD format (define(...)) is no module, RequireJS loads it.
 */
class ScriptModules
{
    public function __construct(protected Cache $cache)
    {
    }

    /**
     * @return bool Whether the script is an ES module: it has an import or an export statement
     */
    public function isEsModule(string $source): bool
    {
        // import x from '', import x, {a} from '', import {a} from '', import * as x from '', import ''
        $import = '^import\s*(?:[\w$]+\s*(?:,\s*(?:\{[^}]*\}|\*\s*as\s+[\w$]+)\s*)?from\s*[\'"]|\{[^}]*\}\s*from\s*[\'"]|\*\s*as\s+[\w$]+\s+from\s*[\'"]|[\'"])';
        $export = '^export\s+(?:default\b|const\s|let\s|var\s|function\b|class\s|async\s|\{|\*)';

        return preg_match('/' . $import . '|' . $export . '/m', $source) === 1;
    }

    /**
     * The ES modules of a folder and its subfolders.
     *
     * @return list<string> Their paths under the folder, without '.js', sorted
     */
    public function findNames(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }

        $files = $this->getScripts($dir);
        $state = '';

        foreach ($files as $path) {
            $state .= $path . filemtime($path);
        }

        /** @var list<string> $names */
        $names = $this->cache->remember('script-modules.' . md5($dir . $state), function () use ($dir, $files): array {
            $names = [];
            foreach ($files as $path) {
                if ($this->isEsModule((string) file_get_contents($path))) {
                    $names[] = str_replace('\\', '/', substr($path, strlen($dir) + 1, -3));
                }
            }
            sort($names);

            return $names;
        });

        return $names;
    }

    /**
     * The import map: name => URL.
     *
     * @param ScriptModuleSource $core The component's assets
     * @param ScriptModuleSource $custom The store's customization assets; its scripts are served as written, never minified
     * @param array<string, string> $libraries Name => path under the component's assets without '.js' (a path ending in '.min' is a library that comes minified only)
     * @param array<string, string> $aliases Further name => name of a component module it stands for
     * @param bool $minified Whether the component's modules are served as '.min.js'
     * @param string $query What goes behind every URL ('?version=...'), '' for nothing
     * @return array<string, string>
     */
    public function getMap(ScriptModuleSource $core, ScriptModuleSource $custom, array $libraries, array $aliases, bool $minified, string $query): array
    {
        $min = $minified ? '.min' : '';

        $map = ['configbox/main' => $core->url . '/main' . $min . '.js' . $query];

        foreach ($libraries as $name => $path) {
            $map[$name] = $core->url . '/' . $path . (str_ends_with($path, '.min') ? '' : $min) . '.js' . $query;
        }

        if (is_file($core->dir . '/kenedo/kenedo.js') && $this->isEsModule((string) file_get_contents($core->dir . '/kenedo/kenedo.js'))) {
            $map['kenedo'] = $core->url . '/kenedo/kenedo' . $min . '.js' . $query;
        }

        foreach ($this->findNames($core->dir . '/javascript') as $path) {
            $map['configbox/' . $path] = $core->url . '/javascript/' . $path . $min . '.js' . $query;
        }

        foreach ($aliases as $alias => $name) {
            if (isset($map[$name])) {
                $map[$alias] = $map[$name];
            }
        }

        foreach ($this->findNames($custom->dir . '/javascript') as $path) {
            $map['configbox/custom/' . $path] = $custom->url . '/javascript/' . $path . '.js' . $query;
        }

        return $map;
    }

    /**
     * @return list<string> The scripts of the folder and its subfolders, without their minified builds
     */
    protected function getScripts(string $dir): array
    {
        $scripts = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (!$file instanceof \SplFileInfo) {
                continue;
            }
            $path = $file->getPathname();
            if (str_ends_with($path, '.js') && !str_ends_with($path, '.min.js')) {
                $scripts[] = $path;
            }
        }

        sort($scripts);

        return $scripts;
    }
}
