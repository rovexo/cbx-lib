<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use KenedoPlatform;

/**
 * The labels and customs papers of the parcels: files in the store's private data folder (`private/labels`).
 */
class LabelFiles
{
    public function __construct(protected string $folder = '')
    {
    }

    /** @return string The file's name */
    public function keepLabel(int $packageId, string $image): string
    {
        return $this->write($packageId, 'png', $this->upright($image));
    }

    /** @return string The file's name, '' for no papers */
    public function keepCustoms(int $packageId, string $pdf): string
    {
        return ($pdf !== '') ? $this->write($packageId, 'pdf', $pdf) : '';
    }

    /** @return string Path of the file, '' where it is gone */
    public function getPath(string $name): string
    {
        $path = $this->getFolder() . '/' . \basename($name);

        return ($name !== '' && \is_file($path)) ? $path : '';
    }

    public function delete(Package $package): void
    {
        $this->deleteFile($package->labelFile);
        $this->deleteFile($package->customsFile);
    }

    public function deleteFile(string $name): void
    {
        $path = $this->getPath($name);
        if ($path !== '') {
            \unlink($path);
        }
    }

    /**
     * @param int $before Time stamp
     * @return list<string> The labels and papers written before
     */
    public function getNames(int $before): array
    {
        $paths = \array_merge(\glob($this->getFolder() . '/*.png') ?: [], \glob($this->getFolder() . '/*.pdf') ?: []);

        return \array_values(\array_map('\basename', \array_filter($paths, static fn (string $path): bool => \filemtime($path) < $before)));
    }

    protected function write(int $packageId, string $extension, string $content): string
    {
        $folder = $this->getFolder();
        if (!\is_dir($folder) && !\mkdir($folder, 0775, true) && !\is_dir($folder)) {
            throw new \RuntimeException('The folder for labels cannot be made: ' . $folder);
        }
        $name = $packageId . '-' . \bin2hex(\random_bytes(8)) . '.' . $extension;
        if (\file_put_contents($folder . '/' . $name, $content) === false) {
            throw new \RuntimeException('The label cannot be written into ' . $folder);
        }

        return $name;
    }

    /** Labels that lie on their side (international ones often do) are turned, so that all fit one kind of paper */
    protected function upright(string $image): string
    {
        $size = \function_exists('imagecreatefromstring') ? \getimagesizefromstring($image) : false;
        if ($size === false || $size[0] <= $size[1]) {
            return $image;
        }
        $picture = \imagecreatefromstring($image);
        $turned = ($picture !== false) ? \imagerotate($picture, 90, 0xFFFFFF) : false;
        if ($turned === false) {
            return $image;
        }
        \ob_start();
        \imagepng($turned);
        $result = (string) \ob_get_clean();

        return ($result !== '') ? $result : $image;
    }

    protected function getFolder(): string
    {
        return ($this->folder !== '') ? $this->folder : KenedoPlatform::p()->getDirDataStore() . '/private/labels';
    }
}
