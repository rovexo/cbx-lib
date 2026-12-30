<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Files;

use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Storing\SideColumn;
use stdClass;

/**
 * For a field type whose value is the name of an uploaded file: how the file comes in with a form or a package, when it
 * is stored, and when an old one goes. What a type does with the file besides (a picture's variants) it says in
 * placeUpload() and getPathsOf().
 */
trait HoldsUpload
{
    /**
     * @var array<string, mixed>|null The file to store, as in $_FILES
     */
    public $file = null;

    /**
     * @return array<string, mixed>|null
     */
    public function getFile()
    {
        return $this->file;
    }

    /**
     * @return string What the file to store is called where it comes from; '' without one
     */
    protected function getUploadedName()
    {
        return !empty($this->getFile()['tmp_name']) && \is_string($this->getFile()['name'] ?? null) ? $this->getFile()['name'] : '';
    }

    /**
     * @param object $record
     * @return string The name of its file, '' for none
     */
    protected function getNameFrom($record)
    {
        $name = $record->{$this->propertyName} ?? null;

        return \is_scalar($name) ? (string) $name : '';
    }

    /**
     * An upload: 'maxFileSizeKb' is this type's setting, and the legacy 'size' setting means that here.
     *
     * @return bool
     * @see KenedoProperty::modernizeOldPropertySettings
     */
    public function isFileUpload()
    {
        return true;
    }

    /**
     * Whether the file's name is written to this field's column. It is, unless the option NO_SAVE_FILENAME says that
     * the field manages its column itself: a file that no record names is of no use to anybody.
     *
     * @return bool
     */
    protected function savesFilename()
    {
        return !$this->hasOptionTag('NO_SAVE_FILENAME');
    }

    /**
     * @param string $tag
     * @return bool
     */
    protected function hasOptionTag($tag)
    {
        return isset(((array) $this->getPropertyDefinition('optionTags', []))[$tag]);
    }

    /**
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        parent::getDataFromRequest($data);

        $this->file = KRequest::getFile($this->propertyName) ?: $this->file;
    }

    /**
     * The file a package brings for this record.
     *
     * @param object $data
     * @param array<string, mixed> $transferRecord
     * @param array<string, string[]> $propertyFilePaths Field => its files, from the package's folder on
     * @param string $filesBaseDir
     * @return void
     */
    public function getDataFromTransferRecord(&$data, $transferRecord, $propertyFilePaths, $filesBaseDir)
    {
        $data->{$this->propertyName} = $transferRecord[$this->propertyName] ?? $this->getNameOfNoFile();

        // Nothing to store unless this record's package has a file: not the one of the record before it
        $this->file = null;

        $path = $propertyFilePaths[$this->propertyName][0] ?? '';
        $source = ($data->{$this->propertyName} && $path !== '') ? $filesBaseDir . '/' . $path : '';

        if (\is_file($source)) {
            $this->file = [
                'tmp_name' => $source,
                'name' => \basename($source),
                'size' => \filesize($source),
                'error' => null,
                // storeFile() keeps the record's file where the package brings the same one again
                'fromTransfer' => true,
            ];
        }
    }

    /**
     * @return string|null What a record holds that a package brings without a file
     */
    protected function getNameOfNoFile()
    {
        return null;
    }

    /**
     * Names the file for a product transfer, which carries it along: without it the record would arrive with the name of
     * a file that is not there. From the data store's folder on, so that a package fits another installation.
     *
     * @param object $record
     * @return string[] Empty where there is no file
     */
    public function getPropertyFilePaths($record)
    {
        $name = $this->getNameFrom($record);

        if (!$name) {
            return [];
        }

        $path = Cbx::get(FileFolder::class)->getPathInPackage(FileRules::of($this), $name, KenedoPlatform::p()->getDirDataStore());

        return ($path === null) ? [] : [$path];
    }

    /**
     * Adds the file's address and path, where the definition names their folders: empty for a record without a file, so
     * that a record's shape depends on the definition alone.
     *
     * @param object $data
     * @return void
     */
    public function appendDataForGetRecord(&$data)
    {
        $this->appendLocation($data, $this->propertyName, $this->getNameFrom($data));
        $this->appendFurtherLocations($data);

        parent::appendDataForGetRecord($data);
    }

    /**
     * For what a type makes of the file.
     *
     * @param object $data
     * @return void
     */
    protected function appendFurtherLocations($data)
    {
    }

    /**
     * @param object $data
     * @param string $field What the names of the two begin with
     * @param string $fileName
     * @return void
     */
    protected function appendLocation($data, $field, $fileName)
    {
        foreach (['_href' => 'urlBase', '_path' => 'dirBase'] as $suffix => $setting) {
            $base = Settings::of($this)->getText($setting);

            if ($base !== '') {
                $data->{$field . $suffix} = $fileName ? $base . '/' . $fileName : '';
            }
        }
    }

    /**
     * The files of a record that is deleted: they go after the commit, not here.
     *
     * @param int $id
     * @return string[]
     * @see KenedoProperty::getDeletionFilePaths
     */
    public function getDeletionFilePaths($id)
    {
        $name = $this->getStoredName($id);

        return $this->isOwnFile($name, $id) ? \array_values(\array_filter($this->getPathsOf($name), '\is_file')) : [];
    }

    /**
     * Two records can share a file, after an old import: it stays when one of them lets go of it.
     *
     * @param string $name
     * @param int|string|null $id
     * @return bool
     */
    protected function isOwnFile($name, $id)
    {
        return $name !== '' && !($this->savesFilename() && $this->isFileNameUsedByAnotherRecord($name, $id));
    }

    /**
     * @see KenedoProperty::keepOwnFileName
     *
     * @param object $data
     * @param int|null $id
     * @return void
     */
    public function keepOwnFileName($data, $id)
    {
        if (!$this->savesFilename()) {
            return;
        }

        if (!empty($data->{$this->propertyName})) {
            $data->{$this->propertyName} = $this->getStoredName($id);
            return;
        }

        // No file in the package: the record has none from now on
        $this->removeAfterCommit($id ? $this->getDeletionFilePaths($id) : []);
    }

    /**
     * A rollback brings the old name back, and its file has to be there then.
     *
     * @param string[] $paths
     * @return void
     */
    protected function removeAfterCommit($paths)
    {
        if ($paths) {
            KenedoPlatform::getDb()->deferUntilCommit(function () use ($paths): void {
                $this->removeFiles($paths);
            });
        }
    }

    /**
     * The column holds the name of the uploaded file: prepareForStorage() replaces whatever arrives.
     *
     * @return string
     */
    public function getUnwritableReason()
    {
        return 'needs a file upload; a file name sent as the value cannot be stored';
    }

    /**
     * A form can be saved without a new file: the record keeps the name it has.
     *
     * @param stdClass $data
     * @return bool
     */
    public function prepareForStorage(&$data)
    {
        $data->{$this->propertyName} = $this->getStoredName($data->{$this->model->getTableKey()} ?? null);

        return true;
    }

    /**
     * @param object $data
     * @return bool
     * @throws ValidationException With everything that is wrong with the file
     */
    public function check($data)
    {
        if ($this->isRequired() && !$this->getFile() && $this->applies($data) && $this->isFileMissing($data)) {
            throw ValidationException::forProperty($this, \KText::sprintf('You need to upload a file for field %s.', $this->getPropertyDefinition('label')));
        }

        $file = $this->getFile();

        if (empty($file['tmp_name'])) {
            return true;
        }

        $issue = null;

        foreach (Cbx::get(UploadCheck::class)->getProblems(FileRules::of($this), $file) as $problem) {
            $next = ValidationException::forProperty($this, $problem);
            ($issue === null) ? $issue = $next : $issue->absorb($next);
        }

        return ($issue === null) ? true : throw $issue;
    }

    /**
     * Stores the file this field was given and lets go of it, also where storing fails: a file belongs to one record,
     * while the same field object serves every record that is stored in a request.
     *
     * @param object $data
     * @return bool
     * @throws Exception Where a file is to be deleted that has to stay
     */
    public function store(&$data)
    {
        try {
            return $this->storeFile($data);
        } finally {
            $this->file = null;
        }
    }

    /**
     * @param object $data
     * @return bool
     * @throws Exception
     */
    protected function storeFile(&$data)
    {
        $rules = FileRules::of($this);
        $recordId = $data->{$this->model->getTableKey()} ?? null;
        $currentName = $this->getStoredName($recordId);

        Cbx::get(FileFolder::class)->prepare($rules);

        if (KRequest::getInt($this->propertyName . '-delete', 0) == 1) {
            $this->deleteFile($data, $rules, $currentName);
            return true;
        }

        $file = $this->getFile();
        $source = \is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';

        // No upload: all stays, and whoever uses $data after storing finds the name
        if (!$source) {
            $data->{$this->propertyName} = $currentName;
            return true;
        }

        $isOwnFile = $this->isOwnFile($currentName, $recordId);

        // A product transfer that brings the same file again changes nothing: with a new name the picture's address
        // would change in every link and cache. Only for a file of the record's own: a record that is new here was
        // written with the source's file name, which may be the original's file
        if (!empty($file['fromTransfer']) && $isOwnFile && Cbx::get(FileFolder::class)->holdsSame($rules, $currentName, $source)) {
            $data->{$this->propertyName} = $currentName;
            return true;
        }

        $newName = $this->nameUpload($data);
        $this->placeUpload($rules, $source, $newName);

        if ($this->savesFilename()) {
            $this->writeName($recordId, $newName);
        }

        $data->{$this->propertyName} = $newName;

        if ($isOwnFile && $currentName !== $newName) {
            $this->removeAfterCommit($this->getPathsOf($currentName));
        }

        return true;
    }

    /**
     * @param object $data
     * @param FileRules $rules
     * @param string $currentName
     * @return void
     * @throws Exception Where the file has to stay
     */
    protected function deleteFile($data, $rules, $currentName)
    {
        $recordId = $data->{$this->model->getTableKey()} ?? null;

        if ($this->hasOptionTag('NODELETEFILE') || $this->isRequired()) {
            throw new Exception('User tried to delete a file that should not be deletable (by settings)');
        }

        if ($this->isOwnFile($currentName, $recordId)) {
            $this->removeNow($rules, $currentName);
        }

        if ($this->savesFilename()) {
            $data->{$this->propertyName} = '';
            $this->writeName($recordId, '');
        }
    }

    /**
     * @param FileRules $rules
     * @param string $name
     * @return void
     */
    protected function removeNow($rules, $name)
    {
        Cbx::get(FileFolder::class)->remove($rules, $name);
    }

    /**
     * @param string $name
     * @return string[] The file, and what was made of it
     */
    protected function getPathsOf($name)
    {
        return [FileRules::of($this)->getPath($name)];
    }

    /**
     * @return SideColumn Where the name is stored
     */
    protected function getNameColumn()
    {
        return SideColumn::ofProperty($this, $this->model);
    }

    /**
     * @param object $data A record without a new file
     * @return bool Whether it has none at all
     */
    abstract protected function isFileMissing($data);

    /**
     * @param int|string|null $id
     * @return string The name the record has, '' for none
     */
    abstract protected function getStoredName($id);

    /**
     * @param int|string|null $id
     * @param string $name
     * @return void
     */
    abstract protected function writeName($id, $name);

    /**
     * @param object $data
     * @return string What the uploaded file is called from now on
     */
    abstract protected function nameUpload($data);

    /**
     * @param FileRules $rules
     * @param string $source
     * @param string $name
     * @return void
     */
    abstract protected function placeUpload($rules, $source, $name);
}
