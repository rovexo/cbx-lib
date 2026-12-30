<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Forms;

use Rovexo\CbxCore\Framework\Platform\Paths;

/**
 * Finds the file that draws a field in a form: the store's `properties/tmpl/<name>.php`, then the shipped one.
 */
class FieldTemplates
{
    public function __construct(protected Paths $paths)
    {
    }

    /**
     * @param string $name A field type, or a definition's `formTemplate`
     * @return string|null null: there is none
     */
    public function find(string $name): ?string
    {
        return $this->findIn($this->getFolders(), $name);
    }

    /**
     * @return string|null null: the store has none of its own
     */
    public function findOfStore(string $name): ?string
    {
        return $this->findIn(\array_slice($this->getFolders(), 0, -1), $name);
    }

    /**
     * @param list<string> $folders
     */
    protected function findIn(array $folders, string $name): ?string
    {
        $fileName = \strtolower((string) \preg_replace('/[^a-zA-Z0-9_]/', '', $name)) . '.php';

        foreach ($folders as $folder) {
            if (\is_file($folder . '/' . $fileName)) {
                return $folder . '/' . $fileName;
            }
        }

        return null;
    }

    /**
     * @return list<string> The first one that has the file is taken; the shipped files are the last one
     */
    protected function getFolders(): array
    {
        return [
            $this->paths->getDirCustomization() . '/properties/tmpl',
            $this->paths->getComponentDir() . '/external/kenedo/properties/tmpl',
        ];
    }
}
