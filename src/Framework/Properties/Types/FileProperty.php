<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Properties\Files\FileFolder;
use Rovexo\CbxCore\Framework\Properties\Files\FileNameColumn;
use Rovexo\CbxCore\Framework\Properties\Files\FileNames;
use Rovexo\CbxCore\Framework\Properties\Files\FileRules;
use Rovexo\CbxCore\Framework\Properties\Files\HoldsUpload;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;

use function defined;
use function get_class;
use function is_file;

defined('CB_VALID_ENTRY') or die();

/**
 * An uploaded file: the field holds its name.
 */
#[LegacyName('KenedoPropertyFile')]
class FileProperty extends KenedoProperty
{
    use HoldsUpload;

    /**
     * @return string[]
     */
    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets() . '/css/properties/file.css'];
    }

    /**
     * @return string[]
     */
    public function getJsInitCallsOnce()
    {
        return ['configbox/properties/file::initOnce'];
    }

    protected function isFileMissing($data)
    {
        return empty($data->id);
    }

    protected function getStoredName($id)
    {
        return $this->getCurrentFilename($id);
    }

    protected function writeName($id, $name)
    {
        $this->updateFilenameBaseTable($id, $name);
    }

    protected function nameUpload($data)
    {
        return $this->getNewFileName($data);
    }

    protected function placeUpload($rules, $source, $name)
    {
        Cbx::get(FileFolder::class)->put($rules, $source, $name, true);
    }

    /**
     * @param object $data
     * @param int $newId
     * @param int $oldId
     * @return bool
     */
    public function copy($data, $newId, $oldId)
    {
        $data = clone $data;
        $name = $this->getNameFrom($data);

        if (!$name) {
            return true;
        }

        $rules = FileRules::of($this);

        // A file that is gone does not stop the copy. The copy's row is written all the same: with storeExternally
        // this may be the only column of its table
        if (is_file($rules->getPath($name))) {
            $newName = $this->_getNewFileNameForCopy($data, $newId);
            Cbx::get(FileFolder::class)->put($rules, $rules->getPath($name), $newName, false);
        } else {
            KLog::log('Copying: the file ' . $rules->getPath($name) . ' of ' . get_class($this->model) . ', record ' . $oldId . ', is not there. The copy has none.', 'warning');
            $newName = '';
        }

        $data->{$this->propertyName} = $newName;
        $data->{$this->model->getTableKey()} = $newId;

        return $this->copyFilenameInTable($data, $newId, $oldId);
    }

    /**
     * @param object $data
     * @param int $newId
     * @param int $oldId
     * @return bool
     */
    protected function copyFilenameInTable($data, $newId, $oldId)
    {
        if ($this->getPropertyDefinition('storeExternally')) {
            return parent::copy($data, $newId, $oldId);
        }

        Cbx::get(FileNameColumn::class)->write($this->getNameColumn(), $newId, $this->getNameFrom($data), false);

        return true;
    }

    /**
     * @param object $data
     * @param int $newId
     * @return string
     */
    protected function _getNewFileNameForCopy($data, $newId)
    {
        return Cbx::get(FileNames::class)->forCopy(FileRules::of($this), $this->getNameFrom($data), $newId);
    }

    /**
     * @param object $data
     * @return string What the uploaded file is called from now on, as the settings say; '' without an upload
     */
    protected function getNewFileName($data)
    {
        $name = $this->getUploadedName();

        return ($name === '') ? '' : Cbx::get(FileNames::class)->forUpload(FileRules::of($this), $name, (string) ($data->id ?? ''));
    }

    /**
     * @param int|string|null $id
     * @return string The file name in the database
     */
    protected function getCurrentFilename($id)
    {
        return Cbx::get(FileNameColumn::class)->read($this->getNameColumn(), $id);
    }

    /**
     * Fields are stored after the model wrote the record: the name is written to its column on its own.
     *
     * @param int|string|null $id
     * @param string $filename
     * @return void
     * @throws Exception Without an id
     */
    protected function updateFilenameBaseTable($id, $filename)
    {
        if (!$id) {
            throw new Exception('updateFilenameBaseTable called without a valid $id');
        }

        Cbx::get(FileNameColumn::class)->write($this->getNameColumn(), $id, (string) $filename, (bool) $this->getPropertyDefinition('storeExternally'));
    }
}
