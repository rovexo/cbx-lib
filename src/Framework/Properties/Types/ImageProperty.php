<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use Exception;
use Intervention\Image\Interfaces\ImageInterface;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Files\Files as KenedoFileHelper;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Properties\Files\FileFolder;
use Rovexo\CbxCore\Framework\Properties\Files\FileNameColumn;
use Rovexo\CbxCore\Framework\Properties\Files\FileNames;
use Rovexo\CbxCore\Framework\Properties\Files\FileRules;
use Rovexo\CbxCore\Framework\Properties\Files\HoldsUpload;
use Rovexo\CbxCore\Framework\Properties\Files\ImageVariants;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;

use function array_filter;
use function array_keys;
use function array_map;
use function array_merge;
use function array_values;
use function defined;
use function get_class;
use function is_file;
use function is_string;
use function unlink;

defined('CB_VALID_ENTRY') or die();

/**
 * An uploaded picture with its variants (the setting `mutations`): other sizes and formats that are made of it.
 */
#[LegacyName('KenedoPropertyImage')]
class ImageProperty extends KenedoProperty
{
    use HoldsUpload {
        removeNow as protected removePicture;
    }

    /**
     * @deprecated ImageVariants::EXTENSIONS
     */
    protected const outputFormats = ['jpg', 'jpeg', 'gif', 'png', 'webp'];

    /**
     * @return string[]
     */
    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets() . '/css/properties/image.css'];
    }

    /**
     * Shares the file property's upload-toggle module (identical markup + behaviour).
     *
     * @return string[]
     */
    public function getJsInitCallsOnce()
    {
        return ['configbox/properties/file::initOnce'];
    }

    /**
     * @return string
     */
    protected function getNameOfNoFile()
    {
        return '';
    }

    protected function isFileMissing($data)
    {
        return !$this->getStoredName($data->id ?? null);
    }

    protected function getStoredName($id)
    {
        return $this->getCurrentOriginalFileName($id);
    }

    protected function writeName($id, $name)
    {
        $this->updateOriginalFileName($id, $name);
    }

    protected function nameUpload($data)
    {
        return $this->getNewOriginalFilename($data);
    }

    protected function placeUpload($rules, $source, $name)
    {
        Cbx::get(FileFolder::class)->put($rules, $source, $name, false);
        $this->makeMutations($name);
    }

    /**
     * @param string $name
     * @return string[]
     */
    protected function getPathsOf($name)
    {
        return array_merge([FileRules::of($this)->getPath($name)], $this->getMutationPaths($name));
    }

    /**
     * @param FileRules $rules
     * @param string $name
     * @return void
     */
    protected function removeNow($rules, $name)
    {
        $this->removePicture($rules, $name);
        $this->deleteMutations($name);
    }

    /**
     * Every variant of the definition gets its two fields, empty where its file is not there: a record's shape depends
     * on the definition alone, as the generated types and schemas describe it.
     *
     * @param object $data
     * @return void
     */
    protected function appendFurtherLocations($data)
    {
        $existing = $this->getMutationDefinitions() ? $this->getExistingMutationFileNames($this->getNameFrom($data)) : [];

        foreach (array_keys($this->getMutationDefinitions()) as $variant) {
            $this->appendLocation($data, $this->propertyName . '_' . $variant, $existing[$variant] ?? '');
        }
    }

    /**
     * @param object $data
     * @param int $newId
     * @param int $oldId
     * @return bool
     * @throws Exception Where the picture is not there
     */
    public function copy($data, $newId, $oldId)
    {
        $name = $this->getNameFrom($data);

        if (!$name) {
            return true;
        }

        $rules = FileRules::of($this);
        $folder = Cbx::get(FileFolder::class);

        if (!is_file($rules->getPath($name))) {
            KLog::log('Original file to copy not found in location "' . $rules->getPath($name) . '"', 'error');
            throw new Exception('Original image not found for property ' . $rules->label . ' in model "' . get_class($this->model) . '", record ID ' . $oldId . '.');
        }

        $newName = $this->getNewFileNameForCopy($data, $newId);
        $folder->put($rules, $rules->getPath($name), $newName, false);

        // The variants as they are: in the format each has, whatever the definition says by now
        foreach ($this->getExistingMutationFileNames($name) as $variant => $variantName) {
            $newNames = $this->getMutationFileNames($newName, KenedoFileHelper::getExtension($variantName));
            $folder->put($rules, $rules->getPath($variantName), $newNames[$variant], false);
        }

        $data->{$this->propertyName} = $newName;

        if ($this->getPropertyDefinition('storeExternally')) {
            return parent::copy($data, $newId, $oldId);
        }

        Cbx::get(FileNameColumn::class)->write($this->getNameColumn(), $newId, $newName, false);

        return true;
    }

    /**
     * @param object $data
     * @return string What the uploaded picture is called from now on, as the settings say; '' without an upload
     */
    protected function getNewOriginalFilename($data)
    {
        $name = $this->getUploadedName();

        return ($name === '') ? '' : Cbx::get(FileNames::class)->forUpload(FileRules::of($this), $name, (string) ($data->id ?? ''));
    }

    /**
     * @param object $data
     * @param int $newId
     * @return string
     */
    protected function getNewFileNameForCopy($data, $newId)
    {
        return Cbx::get(FileNames::class)->forCopy(FileRules::of($this), $this->getNameFrom($data), $newId);
    }

    /**
     * @param int|string|null $id
     * @return string The file name in the database
     */
    protected function getCurrentOriginalFileName($id)
    {
        return Cbx::get(FileNameColumn::class)->read($this->getNameColumn(), $id);
    }

    /**
     * Fields are stored after the model wrote the record: the name is written to its column on its own.
     *
     * @param int|string|null $id
     * @param string $filename
     * @return void
     */
    protected function updateOriginalFileName($id, $filename)
    {
        Cbx::get(FileNameColumn::class)->write($this->getNameColumn(), $id ?? 0, (string) $filename, (bool) $this->getPropertyDefinition('storeExternally'));
    }

    /**
     * @return array<string, array{mode: string, params: array<array-key, mixed>}> Variant => as declared in `mutations`
     */
    protected function getMutationDefinitions()
    {
        $definitions = [];

        foreach ((array) $this->getPropertyDefinition('mutations', []) as $variant => $settings) {
            $settings = (array) $settings;
            $mode = $settings['mode'] ?? '';
            $definitions[(string) $variant] = ['mode' => is_string($mode) ? $mode : '', 'params' => (array) ($settings['params'] ?? [])];
        }

        return $definitions;
    }

    /**
     * @param string $filenameOriginal
     * @return array<string, string> Variant => the name of its file, for those that have one
     */
    protected function getExistingMutationFileNames($filenameOriginal)
    {
        if (!$filenameOriginal) {
            return [];
        }

        return Cbx::get(ImageVariants::class)->getExisting(FileRules::of($this)->folder, $filenameOriginal, $this->getMutationExtensions($filenameOriginal), (bool) $this->getPropertyDefinition('appendSerial'));
    }

    /**
     * @param string $filenameOriginal
     * @return array<string, string> Variant => the ending its file should have
     */
    protected function getMutationExtensions($filenameOriginal)
    {
        $extension = KenedoFileHelper::getExtension($filenameOriginal);

        return array_map(fn (array $settings): string => $this->getMutationExtension($settings, $extension), $this->getMutationDefinitions());
    }

    /**
     * The extension a mutation's file goes by: its 'outputFormat', or the original's extension when the
     * mutation keeps the input format (no such setting, or 'asInput').
     *
     * @param array<array-key, mixed> $mutationData One entry of the 'mutations' definition
     * @param string $extensionOriginal
     * @return string
     */
    protected function getMutationExtension($mutationData, $extensionOriginal)
    {
        $format = ((array) ($mutationData['params'] ?? []))['outputFormat'] ?? '';

        return Cbx::get(ImageVariants::class)->getExtension(is_string($format) ? $format : '', (string) $extensionOriginal);
    }

    /**
     * @param string $filenameOriginal File name of the original file
     * @param string|null $extOverride Optional extension to use (if omitted, it uses the outputFormat extension)
     * @return array<string, string> Variant => file name, without the folder
     */
    protected function getMutationFileNames($filenameOriginal, $extOverride = null)
    {
        if (!$filenameOriginal) {
            return [];
        }

        $extensions = array_map(static fn (string $extension): string => $extOverride ?: $extension, $this->getMutationExtensions($filenameOriginal));

        return Cbx::get(ImageVariants::class)->getNames($filenameOriginal, $extensions, (bool) $this->getPropertyDefinition('appendSerial'));
    }

    /**
     * @param string $fileName Of the original
     * @return void
     * @throws Exception
     */
    protected function makeMutations($fileName)
    {
        $names = $this->getMutationFileNames($fileName);

        foreach ($this->getMutationDefinitions() as $variant => $settings) {
            $this->makeMutation($fileName, $names[$variant], $settings['mode'], $settings['params']);
        }
    }

    /**
     * @param string $filenameSource (excl. folder info)
     * @param string $filenameTarget (excl. folder info)
     * @param string $mode Mutation mode
     * @param array<array-key, mixed> $mutationParameters Parameters for the mutation mode
     * @return void
     * @throws Exception
     */
    protected function makeMutation($filenameSource, $filenameTarget, $mode, $mutationParameters)
    {
        if (empty($filenameSource)) {
            throw new Exception('Could not create image variant for image. Source file does not exist.');
        }

        $rules = FileRules::of($this);
        $cover = fn (ImageInterface $image, ?int $width, ?int $height): ImageInterface => $this->getImageCoveredWithoutCrop($image, $width, $height);

        Cbx::get(ImageVariants::class)->make($rules->getPath($filenameSource), $rules->getPath($filenameTarget), (string) $mode, (array) $mutationParameters, get_class($this->model) . ':' . $this->propertyName, $cover);
    }

    /**
     * @param ImageInterface $image
     * @param ?int $targetWidth
     * @param ?int $targetHeight
     * @return ImageInterface
     */
    protected function getImageCoveredWithoutCrop($image, $targetWidth = null, $targetHeight = null)
    {
        return Cbx::get(ImageVariants::class)->cover($image, $targetWidth, $targetHeight);
    }

    /**
     * Removes the variants of a picture, now: for a picture that is gone itself. A deleted record's files go after the
     * commit (getDeletionFilePaths()).
     *
     * @param string $originalFilename Current filename
     * @return void
     */
    protected function deleteMutations($originalFilename)
    {
        foreach ($this->getMutationPaths($originalFilename) as $path) {
            if (!unlink($path)) {
                KLog::log('Could not delete the image mutation ' . $path . ' for property ' . $this->propertyName . ' in model ' . $this->model->getModelName() . '.', 'error');
            }
        }
    }

    /**
     * @param string $originalFilename Current filename
     * @return string[] The paths of the variants that are there
     */
    protected function getMutationPaths($originalFilename)
    {
        $rules = FileRules::of($this);
        $paths = array_map(static fn (string $name): string => $rules->getPath($name), $this->getExistingMutationFileNames($originalFilename));

        return array_values(array_filter($paths, '\is_file'));
    }

    /**
     * Makes the variants of every record's picture again. Experimental: not to be used yet.
     *
     * @return void
     * @throws Exception
     */
    public function recreateMutations()
    {
        foreach ($this->model->getRecords() as $record) {
            $fileName = (string) ($record->{$this->propertyName} ?? '');

            if ($fileName && is_file(FileRules::of($this)->getPath($fileName))) {
                $this->makeMutations($fileName);
            }
        }
    }
}
