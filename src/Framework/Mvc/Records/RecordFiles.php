<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Records;

use KenedoPlatform;
use KLog;
use ReflectionMethod;
use Rovexo\CbxCore\Framework\Compat\NewNames;
use Rovexo\CbxCore\Framework\Properties\Property;

/**
 * The files that belong to records: which they are, and their removal once the records are gone for good.
 */
class RecordFiles
{
    /** @var array<class-string, bool> Property class => whether its records can have files */
    protected array $owners = [];

    /**
     * @param array<string, Property> $properties
     * @param array<int|string, int|string> $ids
     * @return list<string> Full paths. Ask before the records are deleted: afterwards nobody can tell
     */
    public function getPaths(array $properties, array $ids): array
    {
        $paths = [];

        // Most models have no property with files: this runs on every delete, and a big one has hundreds of ids
        foreach (\array_filter($properties, $this->canOwnFiles(...)) as $property) {
            foreach ($ids as $id) {
                \array_push($paths, ...\array_values($property->getDeletionFilePaths((int) $id)));
            }
        }

        return \array_values(\array_unique($paths));
    }

    /**
     * @return bool Whether the property's class says itself which files it has, instead of the base's "none"
     */
    public function canOwnFiles(Property $property): bool
    {
        return $this->owners[$property::class] ??= NewNames::of((new ReflectionMethod($property, 'getDeletionFilePaths'))->getDeclaringClass()->getName()) !== Property::class;
    }

    /**
     * Removes files when the outermost transaction is committed. A delete can be one level of a cascade, and the level
     * above can still take everything back.
     *
     * @param array<int, string> $paths
     */
    public function deleteAfterCommit(array $paths, string $modelName): void
    {
        if ($paths === []) {
            return;
        }

        KenedoPlatform::getDb()->deferUntilCommit(static function () use ($paths, $modelName): void {
            foreach ($paths as $path) {
                // Logged, not thrown: the records are gone, there is nothing left to reconsider
                if (\is_file($path) && !\unlink($path)) {
                    KLog::log('Could not delete the file ' . $path . ' belonging to a deleted record of model "' . $modelName . '". The record is gone; the file is still there.', 'error');
                }
            }
        });
    }
}
