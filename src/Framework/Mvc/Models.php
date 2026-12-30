<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc;

use Exception;
use KLog;
use Rovexo\CbxCore\Framework\Compat\OldStyleUse;
use Throwable;

/**
 * Gives the model of a name: one object per model and process, whichever of its names is asked (class under the
 * namespace, old class name, short name). A store's class at the same path under `CbxCustom\` is made in its place.
 *
 * The objects are kept in `KenedoModel::$instances`, where stores' code and tests look for them.
 */
class Models
{
    /** A word about models that went into another one with CB 4 */
    protected const MERGED = 'Models Adminoptions/Adminoptionassignments/Adminxrefelementoptions were merged into ConfigboxModelAnswers in ConfigBox 4. Update your customization code - see docs/customization/migration-to-cb4/.';

    /**
     * Names of retired models, in lower case => the model that answers now, and what the log says about it.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    protected const RETIRED = [
        'cbcheckoutmodelorder' => ['ConfigboxModelOrderRecord', 'Model CbcheckoutModelOrder is now called ConfigboxModelOrderRecord'],
        'configboxmodelgrandorder' => ['ConfigboxModelCart', 'Model ConfigboxModelGrandorder is now called ConfigboxModelCart'],
        'configboxmodelorder' => ['ConfigboxModelCartPosition', 'Model ConfigboxModelOrder is now called ConfigboxModelCartPosition'],
        'configboxmodeladminoptions' => ['ConfigboxModelAnswers', self::MERGED],
        'configboxmodeladminoptionassignments' => ['ConfigboxModelAnswers', self::MERGED],
        'configboxmodeladminxrefelementoptions' => ['ConfigboxModelAnswers', self::MERGED],
        'configboxmodeladminelements' => ['ConfigboxModelQuestions', 'Model ConfigboxModelAdminelements was renamed to ConfigboxModelQuestions in ConfigBox 4 (element->question). Update your customization code - see docs/customization/migration-to-cb4/.'],
    ];

    /**
     * The short names of the models that were called `ConfigboxModelAdmin...` until the prefix was dropped. A closed
     * list: a store may call a model of its own `ConfigboxModelAdminfoo`. Names that were gone before that day are
     * in RETIRED.
     *
     * @var list<string>
     */
    protected const HAD_ADMIN_PREFIX = [
        'answers', 'calccodes', 'calcformulas', 'calcmatrices', 'calculations', 'cities', 'config',
        'connectors', 'counties', 'countries', 'currencies', 'customergroups', 'customers', 'dashboard',
        'examples', 'languages', 'lists', 'mvcmaker', 'notifications', 'orders', 'orderslip', 'pages',
        'paymentmethods', 'payments', 'platformgroups', 'postinstall', 'productdetailpanes',
        'productlistassignments', 'products', 'producttree', 'questions', 'ralcolors', 'reviews',
        'salutations', 'shippers', 'shippingmethods', 'shopdata', 'states', 'taxclasses', 'templates',
        'userfields', 'zones',
    ];

    public function __construct(protected ClassLocator $locator, protected OldStyleUse $oldStyleUse)
    {
    }

    /**
     * @param string $name A model's class or short name
     * @param string $path The model's file, for one that is not in a models folder. Empty: found by its name
     * @return Model A class that a store wrote without extending KenedoModel is given as it is
     * @throws Exception when there is no such model
     */
    public function get(string $name, string $path = ''): object
    {
        if ($path === 'frontend' || $path === 'backend') {
            KLog::logLegacyCall('Method no longer uses frontend and backend as $path parameter. Use path to model file instead if necessary.');
            $path = '';
        }

        if (\trim($name) === '') {
            throw $this->refuse('KenedoModel::getModel called with empty className parameter', 'KenedoModel::getModel called with empty className parameter.');
        }

        $name = $this->getCurrentName($name);

        // The old file of a moved class is gone. Asked for by that path, the class is found by its name; a file that
        // an update left there is never loaded
        if ($path !== '' && $this->locator->isOldCorePath(ClassLocator::MODEL, $path)) {
            $path = '';
        }

        return Model::$instances[$name]
            ?? ($path === '' ? $this->findClass($name) : null)
            ?? $this->loadFile($name, $path === '' ? $this->locator->findFile(ClassLocator::MODEL, $name) : $path);
    }

    /**
     * @return list<string>
     */
    public function getNamesWithFormerPrefix(): array
    {
        return self::HAD_ADMIN_PREFIX;
    }

    /**
     * @return string `com_configbox` for ConfigboxModelFoo
     */
    public function getComponent(string $class): string
    {
        $component = ClassNames::componentOf($class, ClassNames::MODEL);

        return $component === 'com_cbcheckout' ? 'com_configbox' : $component;
    }

    protected function getCurrentName(string $name): string
    {
        $retired = self::RETIRED[\strtolower($name)] ?? null;

        if ($retired !== null) {
            KLog::logLegacyCall($retired[1]);
            $name = $retired[0];
        }

        if (isset(Model::$instances[$name]) || \preg_match('/^ConfigboxModelAdmin(\w+)$/i', $name, $match) !== 1) {
            return $name;
        }

        // A model that a store called so itself keeps its name. Not one of a shipped model's old name: such a file is
        // a dead copy of the model as it was years ago, and must not come alive
        if (!\in_array(\strtolower($match[1]), self::HAD_ADMIN_PREFIX, true) && $this->locator->findFile(ClassLocator::MODEL, $name) !== '') {
            return $name;
        }

        $current = 'ConfigboxModel' . \ucfirst($match[1]);

        try {
            $this->oldStyleUse->noteModelName($name, $current);
        } catch (Throwable) {
            // The log of old-style use never stops a model
        }

        return $current;
    }

    /**
     * @return Model|null Null for a name that is no class under the namespace
     */
    protected function findClass(string $name): ?object
    {
        $located = $this->locator->find(ClassLocator::MODEL, $name);

        if ($located === null) {
            return null;
        }

        if (!isset(Model::$instances[$located->name])) {
            $class = $this->locator->getClassToMake($located);

            if ($class === '') {
                throw $this->refuse('Model class "' . $located->class . '" for "' . $name . '" not found.', 'Model file for class "' . $name . '" not found.');
            }

            Model::$instances[$located->name] = $this->make($class, $located->component);
        }

        return Model::$instances[$located->name];
    }

    /**
     * @return Model A model without a namespace, from its file
     */
    protected function loadFile(string $name, string $path): object
    {
        if (!\is_file($path)) {
            throw $this->refuse('Model file for class "' . $name . '" not found in path "' . $path . '".', 'Model file for class "' . $name . '" not found.');
        }

        // It can be there already: a file in a store's system_overrides/ may have defined it
        if (!\class_exists($name, false)) {
            require_once $path;

            try {
                $this->oldStyleUse->noteClassFile(ClassLocator::MODEL, $path, $name);
            } catch (Throwable) {
                // The log of old-style use never stops a model
            }
        }

        $component = $this->getComponent($name);
        $older = \str_replace('ConfigboxModel', 'CbcheckoutModel', $name);

        if (!\class_exists($name) && \class_exists($older)) {
            KLog::logLegacyCall('Change custom class names in customization/models from CbcheckoutModel... into ConfigboxModel.. and update any KModel::getModel calls');
            $name = $older;
        }

        return Model::$instances[$name] = $this->make($name, $component);
    }

    /**
     * @return Model
     */
    protected function make(string $class, string $component): object
    {
        /** @var Model $model */
        $model = new $class($component);

        return $model;
    }

    /**
     * @param string $forLog    What happened, with paths
     * @param string $forPeople Without them
     */
    protected function refuse(string $forLog, string $forPeople): Exception
    {
        return new Exception($forPeople . ' See error log file (Identifier: ' . KLog::log($forLog, 'error') . ').');
    }
}
