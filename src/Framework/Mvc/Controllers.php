<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc;

use Exception;
use KLog;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\OldStyleUse;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Throwable;

/**
 * Gives the controller of a name: one object per controller and process, whichever of its names is asked (class under
 * the namespace, old class name, short name). A store's class at the same path under `CbxCustom\` is made in its place.
 *
 * The objects are kept in `KenedoController::$instances`, where stores' code and tests look for them.
 */
class Controllers
{
    /**
     * Short names of links from before a page was renamed (bookmarks, menu items) => the name now
     *
     * @var array<string, string>
     */
    protected const FORMER_NAMES = [
        'productlisting' => 'productlist',
        'adminlistings' => 'adminlists',
        'adminlisting' => 'adminlist',
        'adminproductlistingassignments' => 'adminproductlistassignments',
    ];

    public function __construct(
        protected ClassLocator $locator,
        protected OldStyleUse $oldStyleUse,
        protected Paths $paths
    ) {
    }

    /**
     * @param string $name A controller's class or short name
     * @param string $path The controller's file, for one that is not in a controllers folder. Empty: found by its name
     * @return Controller A class that a store wrote without extending KenedoController is given as it is
     * @throws Exception when there is no such controller
     */
    public function get(string $name, string $path = ''): object
    {
        if ($path === 'frontend' || $path === 'backend') {
            KLog::logLegacyCall('Method no longer uses frontend and backend as $path parameter. Use path to controller file instead if necessary.');
            $path = '';
        }

        if (\trim($name) === '') {
            throw new Exception('A system error occured, see error log file. Identifier ' . KLog::log('Empty parameter $className. Path was "' . $path . '".', 'error'));
        }

        $path = $this->withoutOldCorePath($path);

        return Controller::$instances[$name]
            ?? ($path === '' ? $this->findClass($name) : null)
            ?? $this->makeFromFile($name, $path === '' ? $this->locator->findFile(ClassLocator::CONTROLLER, $name) : $path);
    }

    public function exists(string $name, string $path = ''): bool
    {
        if (isset(Controller::$instances[$name])) {
            return true;
        }

        $path = $this->withoutOldCorePath($path);
        $located = $path === '' ? $this->locator->find(ClassLocator::CONTROLLER, $name) : null;

        if ($located !== null) {
            return isset(Controller::$instances[$located->name]) || $this->hasClass($located, $name);
        }

        if ($path === '') {
            $path = $this->findStoresFileFirst($name);
        }

        if (!\is_file($path)) {
            return false;
        }

        $this->load($name, $path);

        return \class_exists($name) || \class_exists($this->getOlderName($name));
    }

    /**
     * @param string $component `com_configbox`
     * @return string The class name for get(): `ConfigboxControllerCart`
     * @throws Exception when neither a controller nor a view is named
     */
    public function getClassName(string $component, string $controllerName, string $viewName = ''): string
    {
        // As PHP's empty(): "0" names nothing
        $name = $controllerName ?: $viewName;

        if (!$name) {
            $identifier = KLog::log(
                'Invalid parameters, both $controllerName and $viewName parameters are empty. Request URI was "' . $this->getServerValue('REQUEST_URI')
                . '", query string was "' . $this->getServerValue('QUERY_STRING') . '", component was "' . $component . '".',
                'error'
            );

            throw new Exception('Invalid parameters, both $controllerName and $viewName parameters are empty. Log identifier is ' . $identifier, 400);
        }

        $name = \strtolower($name);

        return \ucfirst(\strtolower(\substr($component, 4))) . 'Controller' . \ucfirst(self::FORMER_NAMES[$name] ?? $name);
    }

    /**
     * The old file of a moved class is gone. Asked for by that path, the class is found by its name; a file that an
     * update left there is never loaded.
     */
    protected function withoutOldCorePath(string $path): string
    {
        return $path !== '' && $this->locator->isOldCorePath(ClassLocator::CONTROLLER, $path) ? '' : $path;
    }

    /**
     * @return Controller|null Null for a name that is no class under the namespace
     */
    protected function findClass(string $name): ?object
    {
        $located = $this->locator->find(ClassLocator::CONTROLLER, $name);

        if ($located === null) {
            return null;
        }

        if (!isset(Controller::$instances[$located->name])) {
            $class = $this->locator->getClassToMake($located);

            if ($class === '') {
                throw $this->refuse('Controller class "' . $located->class . '" for "' . $name . '" not found.', $name);
            }

            Controller::$instances[$located->name] = $this->make($class, $located->component);
        }

        return Controller::$instances[$located->name];
    }

    /**
     * A store's file of the same short name (`controllers/<name>.php` in the customization folder) is loaded before the
     * component's class is asked for, and is the class if it declares it.
     */
    protected function hasClass(LocatedClass $located, string $name): bool
    {
        if ($located->moved && !\class_exists($located->name, false)) {
            $file = $this->locator->getStoreFile($located);

            if ($file !== '') {
                require_once $file;
                $this->note($name, $file);
            }
        }

        return $this->locator->getClassToMake($located) !== '';
    }

    protected function findStoresFileFirst(string $name): string
    {
        $file = $this->paths->getDirCustomization() . '/controllers/' . ClassNames::slugOf($name, ClassNames::CONTROLLER) . '.php';

        return \is_file($file) ? $file : $this->locator->findFile(ClassLocator::CONTROLLER, $name);
    }

    /**
     * @return Controller A controller without a namespace, from its file
     */
    protected function makeFromFile(string $name, string $path): object
    {
        if (!\is_file($path)) {
            throw $this->refuse('Controller file for class "' . $name . '" not found in path "' . $path . '".', $name);
        }

        $this->load($name, $path);

        $component = ClassNames::componentOf($name, ClassNames::CONTROLLER);
        $class = $name;

        if (!\class_exists($name) && \class_exists($this->getOlderName($name))) {
            $class = $this->getOlderName($name);
            KLog::logLegacyCall('Change class name from "' . $class . '" to "' . $name . '" in "' . $path . '" and change call in the file and line mentioned.');
        }

        return Controller::$instances[$name] = $this->make($class, $component === 'com_cbcheckout' ? 'com_configbox' : $component);
    }

    /** The class can be there already: a file in a store's system_overrides/ may have defined it. */
    protected function load(string $name, string $path): void
    {
        if (!\class_exists($name, false)) {
            require_once $path;
            $this->note($name, $path);
        }
    }

    protected function note(string $name, string $path): void
    {
        try {
            $this->oldStyleUse->noteClassFile(ClassLocator::CONTROLLER, $path, $name);
        } catch (Throwable) {
            // The log of old-style use never stops a controller
        }
    }

    protected function getOlderName(string $name): string
    {
        return \str_replace('ConfigboxController', 'CbcheckoutController', $name);
    }

    /**
     * @return Controller
     */
    protected function make(string $class, string $component): object
    {
        /** @var Controller $controller */
        $controller = new $class($component);

        return $controller;
    }

    /**
     * @param string $forLog What happened, with paths
     */
    protected function refuse(string $forLog, string $name): Exception
    {
        return new Exception('Controller file for class "' . $name . '" not found. See error log file (Identifier: ' . KLog::log($forLog, 'error') . ').');
    }

    protected function getServerValue(string $key): string
    {
        $value = KRequest::getServer($key);

        return \is_scalar($value) ? (string) $value : '';
    }
}
