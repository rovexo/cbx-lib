<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customization\Check;

/**
 * Finds the models of a store that are in the API (getEntityName()) and do not say which area of permissions their
 * records belong to. No key reads or changes such records: the API answers 403 INSUFFICIENT_SCOPE.
 *
 * A model says it with getApiArea(). One that keeps the name of a record of the component has the area of that one.
 *
 * @phpstan-import-type ClassInfo from SourceParser
 */
class UndeclaredEntities
{
    /**
     * @return list<array{class: string, entity: string, file: string, line: int}> An entity that is not written as a text is ''
     */
    public function find(SourceIndex $custom, SourceIndex $component): array
    {
        $known = $this->getNamesOfComponent($component);
        $found = [];

        foreach ($custom->getClasses() as $class) {
            $method = $class['methods']['getentityname'] ?? null;

            if ($method === null || $custom->findMethod($class['name'], 'getApiArea') !== null
                || $custom->findAncestorIn($class['name'], $component, [$component]) === null
            ) {
                continue;
            }

            $entity = $this->readName($class['file']);

            // '' takes the model out of the API
            if ($entity === '' || isset($known[$entity ?? ''])) {
                continue;
            }

            $found[] = ['class' => $class['name'], 'entity' => $entity ?? '', 'file' => $class['file'], 'line' => $method['line']];
        }

        return $found;
    }

    /**
     * @return array<string, true>
     */
    protected function getNamesOfComponent(SourceIndex $component): array
    {
        $names = [];

        foreach ($component->getClasses() as $class) {
            $name = isset($class['methods']['getentityname']) ? $this->readName($class['file']) : null;

            if ($name !== null && $name !== '') {
                $names[$name] = true;
            }
        }

        return $names;
    }

    /**
     * @return string|null What getEntityName() of the file gives; null when it is no plain text
     */
    protected function readName(string $file): ?string
    {
        $source = (string) @\file_get_contents($file);

        return (\preg_match('/function\s+getEntityName\s*\([^{]*\{\s*return\s*([\'"])([^\'"]*)\1\s*;/i', $source, $name) === 1) ? $name[2] : null;
    }
}
