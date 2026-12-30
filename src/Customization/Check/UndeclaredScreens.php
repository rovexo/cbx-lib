<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customization\Check;

use Rovexo\CbxCore\Access\ScreenPermissions;

/**
 * Finds the back-office screens of a store that do not say which permission they need. Full administrators open them;
 * everybody else is refused, because nobody can tell what such a screen shows or changes.
 *
 * A screen says it with getPermissionArea() in its controller, or the store lists it in the event
 * ScreenPermissions::EVENT. A controller that takes the name of one of the component's has the permission of that one.
 *
 * @phpstan-import-type ClassInfo from SourceParser
 */
class UndeclaredScreens
{
    /**
     * @return list<array{class: string, screen: string, file: string, line: int}>
     */
    public function find(SourceIndex $custom, SourceIndex $component): array
    {
        $known = \array_merge(...\array_values(ScreenPermissions::AREAS));
        $listed = $this->readListed($custom);
        $found = [];

        foreach ($custom->getClasses() as $class) {
            $screen = $this->getScreen($class['name']);

            if ($screen === '' || \in_array($screen, $known, true) || \str_contains($listed, "'" . $screen . "'") || \str_contains($listed, '"' . $screen . '"')
                || $custom->findMethod($class['name'], 'getPermissionArea') !== null
                || $custom->findAncestorIn($class['name'], $component, [$component]) === null
            ) {
                continue;
            }

            $found[] = ['class' => $class['name'], 'screen' => $screen, 'file' => $class['file'], 'line' => 1];
        }

        return $found;
    }

    /**
     * @return string The screen's name as in the address; '' for a class that is no controller of the back office
     */
    protected function getScreen(string $class): string
    {
        if (\preg_match('/Controller(Admin\w+)$/i', $class, $name) === 1) {
            return \strtolower($name[1]);
        }

        return (\preg_match('/\\\\Admin\\\\(\w+)Controller$/', $class, $name) === 1) ? 'admin' . \strtolower($name[1]) : '';
    }

    /**
     * @return string The source of the folder's files that answer the event with the list of screens
     */
    protected function readListed(SourceIndex $custom): string
    {
        $listed = '';

        foreach (\array_unique(\array_column($custom->getClasses(), 'file')) as $file) {
            $source = (string) @\file_get_contents($file);
            $listed .= \str_contains($source, ScreenPermissions::EVENT) ? $source : '';
        }

        return $listed;
    }
}
