<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Models;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\SystemException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;

#[LegacyName('ConfigboxModelMvcMaker')]
class MvcMakerModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'mvcmaker';

    /**
     * @param string $componentName for example com_configbox
     * @param string $nameSingular lowercase name for the form view
     * @param string $namePlural lowercase name for the controller, model and list view
     * @return void
     */
    public function createControllerFile($componentName, $nameSingular, $namePlural)
    {
        $file = \strtolower($namePlural);
        $this->write('controllers/' . $file . '.php', 'controller', $this->getNames($componentName, $nameSingular, $namePlural));

        KLog::log('Controller ' . $file . ' was created successfully.', 'custom_code_creator');
    }

    /**
     * @param string $componentName for example com_configbox
     * @param string $namePlural lowercase name for the controller, model and list view
     * @param string $tableName database table name
     * @return void
     */
    public function createModelFile($componentName, $namePlural, $tableName)
    {
        $file = \strtolower($namePlural);
        $this->write('models/' . $file . '.php', 'model', ['{tableName}' => \strtolower($tableName)] + $this->getNames($componentName, '', $namePlural));

        KLog::log('Model ' . $file . ' was created successfully.', 'custom_code_creator');
    }

    /**
     * @param string $componentName for example com_configbox
     * @param string $nameSingular lowercase name for the form view
     * @param string $namePlural lowercase name for the controller, model and list view
     * @param string $type form or list
     * @return void
     */
    public function createViewFiles($componentName, $nameSingular, $namePlural, $type)
    {
        $kind = ($type === 'form') ? 'form' : 'list';
        $name = \strtolower($kind === 'form' ? $nameSingular : $namePlural);
        $names = ['{controllerName}' => \strtolower($namePlural)] + $this->getNames($componentName, $nameSingular, $namePlural);

        $this->write('views/' . $name . '/tmpl/default.php', 'view_' . $kind . '_tmpl');
        $this->write('views/' . $name . '/metadata.xml', 'view_metadata');
        $this->write('views/' . $name . '/view.html.php', 'view_' . $kind . '_class', $names);

        KLog::log('View ' . $name . ' was created successfully.', 'custom_code_creator');
    }

    /**
     * @param string $componentName
     * @param string $nameSingular
     * @param string $namePlural
     * @return array<string, string> Placeholder in the files of helpers/mvc_creator => what it stands for
     */
    protected function getNames($componentName, $nameSingular, $namePlural)
    {
        return [
            '{componentName}' => $componentName,
            '{componentTitle}' => \ucfirst(\strtolower(\substr($componentName, 4))),
            '{nameSingular}' => \ucfirst(\strtolower($nameSingular)),
            '{namePlural}' => \ucfirst(\strtolower($namePlural)),
        ];
    }

    /**
     * @param string $path In the store's customization folder
     * @param string $source A file of helpers/mvc_creator, without its ending
     * @param array<string, string> $names
     * @return void
     * @throws SystemException Where the file cannot be written
     */
    protected function write($path, $source, array $names = [])
    {
        $target = KenedoPlatform::p()->getDirCustomization() . '/' . $path;
        $text = (string) \file_get_contents(KenedoPlatform::p()->getComponentDir('com_configbox') . '/helpers/mvc_creator/' . $source . '.txt');

        if (!\is_dir(\dirname($target))) {
            \mkdir(\dirname($target), 0755, true);
        }

        if (\file_put_contents($target, \strtr($text, $names)) === false) {
            throw SystemException::logged('The file ' . $target . ' could not be written.');
        }
    }
}
