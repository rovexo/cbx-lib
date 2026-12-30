<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc;

use Rovexo\CbxCore\Framework\Autoloader;
use Rovexo\CbxCore\Framework\Platform\Paths;

/**
 * The class of a property type: `<customization>/properties/<type>.php` of the store, else the shipped one.
 */
class PropertyClasses
{
    /** @var array<string, string> Type => class */
    protected array $classes = [];

    public function __construct(protected Paths $paths)
    {
    }

    /**
     * @param string $type As a definition says it: `string`, `taxBehavior`
     * @return string|null `KenedoProperty<Type>`, its file loaded; null for a type nobody has
     */
    public function find(string $type): ?string
    {
        if (isset($this->classes[$type])) {
            return $this->classes[$type];
        }

        $class = 'KenedoProperty' . \ucfirst($type);
        $folder = $this->getFolder();

        // The store's file first: it may bring a type of a shipped type's name. The file is named in lower case; one
        // in the type's own casing is taken where neither is there
        if (\is_file($folder . '/' . \strtolower($type) . '.php')) {
            require_once $folder . '/' . \strtolower($type) . '.php';
        } elseif (!$this->isShipped($class)) {
            if (!\is_file($folder . '/' . $type . '.php')) {
                return null;
            }

            require_once $folder . '/' . $type . '.php';
        }

        return $this->classes[$type] = $class;
    }

    public function getFolder(): string
    {
        return $this->paths->getDirCustomization() . '/properties';
    }

    protected function isShipped(string $class): bool
    {
        return isset(Autoloader::getMap()['aliases'][\strtolower($class)]);
    }
}
