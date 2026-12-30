<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Files;

use Exception;
use Imagick;
use Intervention\Image\Colors\Rgb\Colorspace;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use KLog;
use Throwable;

/**
 * The sizes and formats that are made of a picture (the setting `mutations`): what their files are called, and making
 * them.
 *
 * `chair-4711.jpg` has `chair-thumb-4711.webp`: the picture's name, the variant's, and the picture's number where the
 * field numbers its files.
 */
class ImageVariants
{
    /** Endings a variant's file may have from before its definition was changed */
    protected const EXTENSIONS = ['jpg', 'jpeg', 'gif', 'png', 'webp'];

    /**
     * @param string $format The variant's `outputFormat`; '' or 'asInput' for the picture's own
     */
    public function getExtension(string $format, string $extensionOfPicture): string
    {
        return ($format === '' || $format === 'asInput') ? $extensionOfPicture : $format;
    }

    /**
     * @param array<string, string> $extensions Variant => the ending of its file
     * @return array<string, string> Variant => file name
     */
    public function getNames(string $picture, array $extensions, bool $numbered): array
    {
        if ($picture === '') {
            return [];
        }

        $base = \pathinfo($picture, PATHINFO_FILENAME);
        $number = '';

        if ($numbered) {
            $at = \strrpos($base, '-');
            $number = '-' . (($at === false) ? $base : \substr($base, $at + 1));
            $base = ($at === false) ? '' : \substr($base, 0, $at);
        }

        $names = [];

        foreach ($extensions as $variant => $extension) {
            $names[$variant] = $base . '-' . $variant . $number . '.' . $extension;
        }

        return $names;
    }

    /**
     * @param array<string, string> $extensions Variant => the ending its file should have
     * @return array<string, string> Variant => name of its file, for those that have one: also in another format
     */
    public function getExisting(string $folder, string $picture, array $extensions, bool $numbered): array
    {
        $existing = [];

        foreach ($this->getNames($picture, $extensions, $numbered) as $variant => $name) {
            foreach (['', ...static::EXTENSIONS] as $extension) {
                $candidate = ($extension === '') ? $name : \pathinfo($name, PATHINFO_FILENAME) . '.' . $extension;

                if (\file_exists($folder . '/' . $candidate)) {
                    $existing[$variant] = $candidate;
                    break;
                }
            }
        }

        return $existing;
    }

    /**
     * @param string $mode 'coverAndCrop': fills the size, the rest is cut off. 'contain': fits into the size. 'fit': the
     *                     same, but a small picture is not enlarged. 'cover': fills the size, nothing is cut off
     * @param array<array-key, mixed> $settings width, height, outputFormat, outputQuality
     * @param string $field What to call the field in a message
     * @param (callable(ImageInterface, ?int, ?int): ImageInterface)|null $cover Does the mode 'cover', in place of cover()
     * @throws Exception
     */
    public function make(string $source, string $target, string $mode, array $settings, string $field, ?callable $cover = null): void
    {
        $width = $this->getNumber($settings['width'] ?? null);
        $height = $this->getNumber($settings['height'] ?? null);

        try {
            // RGB without a colour profile: what a printer's file looks like differs from browser to browser
            $image = $this->getManager()->read($source);
            $image->setColorspace(Colorspace::class);
            $image->removeProfile();

            $image = match ($mode) {
                'coverAndCrop', 'forceRatioAndContain' => $image->cover((int) $width, (int) $height, 'center'),
                'contain' => $image->scale($width, $height),
                'fit' => $image->scaleDown($width, $height),
                'cover' => $cover ? $cover($image, $width, $height) : $this->cover($image, $width, $height),
                default => throw new Exception('Unknown mutation mode "' . $mode . '" used in ' . $field . '.'),
            };
        } catch (Throwable $error) {
            KLog::logException($error);

            throw new Exception('Could not create image variant for image. Error message was "' . $error->getMessage() . '".');
        }

        try {
            $this->save($image, $target, $settings);
        } catch (Throwable $error) {
            KLog::logException($error);

            throw new Exception('Saving image variant for ' . $field . ' failed.');
        }
    }

    /**
     * Makes a picture just large enough to fill the size: one side fits, the other may be longer.
     */
    public function cover(ImageInterface $image, ?int $width, ?int $height): ImageInterface
    {
        if ($width !== null) {
            $image = $image->scale($width);
        }

        if ($height !== null && ($width === null || $image->height() < $height)) {
            $image = $image->scale(null, $height);
        }

        return $image;
    }

    /**
     * The file's ending says the format.
     *
     * @param array<array-key, mixed> $settings
     */
    protected function save(ImageInterface $image, string $path, array $settings): void
    {
        $quality = $this->getNumber($settings['outputQuality'] ?? null);
        $hasQuality = \in_array(\strtolower(\pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'webp', 'avif'], true);

        ($quality !== null && $hasQuality) ? $image->save($path, quality: $quality) : $image->save($path);
    }

    protected function getManager(): ImageManager
    {
        return new ImageManager((\extension_loaded('imagick') && \class_exists(Imagick::class)) ? new ImagickDriver() : new GdDriver());
    }

    protected function getNumber(mixed $value): ?int
    {
        return (\is_numeric($value) && $value > 0) ? (int) $value : null;
    }
}
