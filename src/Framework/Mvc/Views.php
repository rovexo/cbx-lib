<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc;

use Exception;
use KLog;
use Rovexo\CbxCore\Framework\Compat\OldStyleUse;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Throwable;

/**
 * Makes the view of a name, whichever of its names is asked: class under the namespace, old class name, short name. A
 * store's class at the same path under `CbxCustom\` is made in its place. Each call makes a new object.
 */
class Views
{
    public function __construct(
        protected ClassLocator $locator,
        protected OldStyleUse $oldStyleUse,
        protected Paths $paths
    ) {
    }

    /**
     * @param string $name A view's class or short name
     * @param string $path The view's file, for one that is not in a views folder. Empty: found by its name
     * @return View A class that a store wrote without extending KenedoView is given as it is
     * @throws Exception when there is no such view
     */
    public function get(string $name, string $path = ''): object
    {
        // The old file of a moved class is gone. Asked for by that path, the class is found by its name; a file that
        // an update left there is never loaded
        if ($path !== '' && $this->locator->isOldCorePath(ClassLocator::VIEW, $path)) {
            $path = '';
        }

        if ($path !== '' && !\is_file($path)) {
            throw $this->refuse('View class file not found in path "' . $path . '".', $this->sayNoFile($name));
        }

        if ($path !== '') {
            return $this->loadFile($name, $path);
        }

        return $this->findClass($name) ?? $this->loadFile($name, $this->findFile($name));
    }

    /**
     * The view is told its name from before the namespaces and the path `views/<short name>/view.html.php`: its
     * templates are in the folder of that path.
     *
     * @return View|null Null for a name that is no class under the namespace
     */
    protected function findClass(string $name): ?object
    {
        $located = $this->locator->find(ClassLocator::VIEW, $name);

        if ($located === null) {
            return null;
        }

        $class = $this->locator->getClassToMake($located);

        if ($class === '') {
            throw $this->refuse('View class "' . $located->class . '" for "' . $name . '" not found.', $this->sayNoClass($name));
        }

        return $this->make($class, $located->name, $located->home);
    }

    /**
     * @return string The file by the rule from before the namespaces: the component's folder, then the customization
     *                folder
     */
    protected function findFile(string $name): string
    {
        $path = $this->locator->findFile(ClassLocator::VIEW, $name);

        if ($path === '') {
            $file = '/views/' . \strtolower(ClassNames::slugOf($name, ClassNames::VIEW)) . '/view.html.php';
            $regular = $this->paths->getComponentDir(ClassNames::componentOf($name, ClassNames::VIEW)) . $file;
            $custom = $this->paths->getDirCustomization() . $file;

            throw $this->refuse('View file not found in expected path "' . $regular . '" or "' . $custom . '" for class "' . $name . '".', $this->sayNoFile($name));
        }

        return $path;
    }

    /**
     * @return View
     */
    protected function loadFile(string $name, string $path): object
    {
        // It can be there already: a file in a store's system_overrides/ may have defined it
        if (!\class_exists($name, false)) {
            require_once $path;

            try {
                $this->oldStyleUse->noteClassFile(ClassLocator::VIEW, $path, $name);
            } catch (Throwable) {
                // The log of old-style use never stops a view
            }
        }

        if (!\class_exists($name)) {
            throw $this->refuse('View class "' . $name . '" not found in file "' . $path . '".', $this->sayNoClass($name));
        }

        return $this->make($name, $name, $path);
    }

    /**
     * @return View
     */
    protected function make(string $class, string $name, string $path): object
    {
        /** @var View $view */
        $view = new $class($name, $path);

        return $view;
    }

    protected function sayNoFile(string $name): string
    {
        return 'View file for view class "' . $name . '" not found. Log Identifier: ';
    }

    protected function sayNoClass(string $name): string
    {
        return 'View class "' . $name . '" not found in the view file (File was found though). Identifier: ';
    }

    /**
     * @param string $forLog    What happened, with paths
     * @param string $forPeople Without them; the log entry's identifier is put behind it
     */
    protected function refuse(string $forLog, string $forPeople): Exception
    {
        return new Exception($forPeople . KLog::log($forLog, 'error'));
    }
}
