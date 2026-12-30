<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Files;

use Rovexo\CbxCore\Framework\Properties\Property;

/**
 * What the definition of a file or image field says about its files: where they are, what they are called, which ones
 * are taken.
 */
class FileRules
{
    /**
     * @param string $folder The folder of the files (`dirBase`)
     * @param string $fixedName What every file is called, without an extension (`filename`); '' for the upload's own name
     * @param bool $namedByRecord Whether a file is called like its record's id (the option FILENAME_TO_RECORD_ID)
     * @param bool $numbered Whether a random number is part of the name, so that a new file has a new address
     *                       (`appendSerial`)
     * @param list<string> $mimeTypes The kinds that are taken; none for all
     * @param list<string> $extensions The endings that are taken; none for all
     * @param int $minWidth For pictures, in pixels; 0 for any
     */
    public function __construct(
        public readonly string $label,
        public readonly string $folder,
        public readonly string $fixedName = '',
        public readonly bool $namedByRecord = false,
        public readonly bool $numbered = false,
        public readonly int $maxKb = 0,
        public readonly array $mimeTypes = [],
        public readonly array $extensions = [],
        public readonly int $minWidth = 0,
        public readonly int $minHeight = 0
    ) {
    }

    public static function of(Property $property): self
    {
        $options = $property->getPropertyDefinition('optionTags', []);
        $smallest = $property->getPropertyDefinition('minimumDimensions', []);
        $smallest = \is_array($smallest) ? $smallest : [];

        return new self(
            self::text($property->getPropertyDefinition('label')),
            self::text($property->getPropertyDefinition('dirBase')),
            self::text($property->getPropertyDefinition('filename')),
            \is_array($options) && isset($options['FILENAME_TO_RECORD_ID']),
            (bool) $property->getPropertyDefinition('appendSerial'),
            (int) self::text($property->getPropertyDefinition('maxFileSizeKb')),
            self::texts($property->getPropertyDefinition('allowedMimeTypes')),
            self::texts($property->getPropertyDefinition('allowedExtensions')),
            (int) self::text($smallest['width'] ?? 0),
            (int) self::text($smallest['height'] ?? 0)
        );
    }

    public function getPath(string $name): string
    {
        return $this->folder . '/' . $name;
    }

    protected static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * @return list<string>
     */
    protected static function texts(mixed $values): array
    {
        return \array_values(\array_map(self::text(...), \is_array($values) ? $values : []));
    }
}
