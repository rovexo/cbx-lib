<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Screens;

use Rovexo\CbxCore\Framework\Platform\Paths;

/**
 * Finds the file of a view's template: the host's override, then the store's `templates/<view>/<name>.php`, then the
 * one that comes with the view. Another place for templates goes into getPlaces().
 */
class Templates
{
    public function __construct(protected Paths $paths)
    {
    }

    /**
     * @param string       $viewFile The view's `view.html.php`; its templates are in the folder `tmpl` beside it
     * @param list<string> $names    The first one that is there is taken
     * @return string Empty: none of them is there
     */
    public function find(string $component, string $viewFile, array $names): string
    {
        foreach ($names as $name) {
            $path = $this->getFirst($this->getPlaces($component, $this->getFolderName($viewFile), $name, \dirname($viewFile)));

            if ($path !== '') {
                return $path;
            }
        }

        return '';
    }

    /**
     * A part of any view, for code that has no view object.
     *
     * @param string $view The view's folder name, e.g. `commerce2partner`
     * @return string Empty: there is no such part
     */
    public function findPart(string $component, string $view, string $name): string
    {
        $view = $this->toFolderName($view);

        return $this->getFirst($this->getPlaces($component, $view, $this->toFolderName($name), $this->paths->getComponentDir($component) . '/views/' . $view));
    }

    /**
     * @return string A template's name without anything that leads to another folder
     */
    public function clean(string $name): string
    {
        return \str_replace([DIRECTORY_SEPARATOR, '/', '\\', '.'], '', $name);
    }

    /**
     * @return string `commerce2partner` for `.../views/commerce2partner/view.html.php`; empty where the file is in none
     */
    public function getFolderName(string $viewFile): string
    {
        $folder = \dirname($viewFile);

        return \in_array($folder, ['', '.', DIRECTORY_SEPARATOR], true) ? '' : \strtolower(\basename($folder));
    }

    /**
     * @param string $home The view's own folder
     * @return list<string> In the order they are looked at
     */
    protected function getPlaces(string $component, string $view, string $name, string $home): array
    {
        return [
            $this->paths->getTemplateOverridePath($component, $view, $name),
            $this->paths->getDirCustomization() . '/templates/' . $view . '/' . $name . '.php',
            $home . '/tmpl/' . $name . '.php',
        ];
    }

    /**
     * @param list<string> $places
     */
    protected function getFirst(array $places): string
    {
        foreach ($places as $place) {
            if ($place !== '' && \is_file($place)) {
                return $place;
            }
        }

        return '';
    }

    protected function toFolderName(string $name): string
    {
        return (string) \preg_replace('/[^a-z0-9_]/', '', \strtolower($name));
    }
}
