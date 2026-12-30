<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Files;

use KText;
use Rovexo\CbxCore\Framework\Errors\SystemException;

/**
 * Puts files into a field's folder and takes them out again. What goes wrong is said with the field's label and logged.
 */
class FileFolder
{
    /**
     * @throws SystemException
     */
    public function prepare(FileRules $rules): void
    {
        if (!\is_dir($rules->folder) && !@\mkdir($rules->folder, 0777, true) && !\is_dir($rules->folder)) {
            throw SystemException::logged(KText::sprintf('Could not create the file folder for %s in %s. Please check if your data folder and its content are writable and try again.', $rules->label, $rules->folder));
        }
    }

    /**
     * @param bool $move Whether the source goes away with it
     * @throws SystemException
     */
    public function put(FileRules $rules, string $source, string $name, bool $move): void
    {
        // Said on its own: a source that is gone is no matter of the folder's permissions
        if (!\is_readable($source)) {
            throw SystemException::logged(KText::sprintf('The file for field %s could not be stored because it is no longer at %s.', $rules->label, $source));
        }

        $path = $rules->getPath($name);

        if (!($move ? \rename($source, $path) : \copy($source, $path))) {
            throw SystemException::logged(KText::sprintf('Could not store file for field %s in %s. Please check if your data folder and its content are writable and try again.', $rules->label, $path));
        }

        // The group may write, for servers that share the files through one
        \chmod($path, 0775);
    }

    /**
     * Now, not after the commit: somebody ticked "delete". A file that is not there is fine.
     *
     * @throws SystemException
     */
    public function remove(FileRules $rules, string $name): void
    {
        $path = $rules->getPath($name);

        if (\is_file($path) && !\unlink($path)) {
            throw SystemException::logged(KText::sprintf('Could not remove the file for field %s in %s. Please check if your data folder and its content are writable and try again.', $rules->label, $path));
        }
    }

    /**
     * @param string $source A file from elsewhere
     */
    public function holdsSame(FileRules $rules, string $name, string $source): bool
    {
        $path = $rules->getPath($name);

        return $name !== '' && \is_file($path) && \is_readable($source) && \hash_file('sha256', $path) === \hash_file('sha256', $source);
    }

    /**
     * @param string $dataFolder The store's data folder
     * @return string|null The file's place in the data folder, as a package of a product transfer names it, or null for a
     *                     file that is not there
     */
    public function getPathInPackage(FileRules $rules, string $name, string $dataFolder): ?string
    {
        $folder = \str_replace($dataFolder, '', $rules->folder);

        return ($name !== '' && $folder !== '' && \is_file($dataFolder . $folder . '/' . $name)) ? $folder . '/' . $name : null;
    }
}
