<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;
use Rovexo\CbxCore\Framework\Platform\Paths;

/**
 * Paths as the platform object from before the interfaces gives them.
 */
class LegacyPaths implements Paths
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    public function getComponentDir(string $componentName = 'com_configbox'): string
    {
        return $this->platform->string('getComponentDir', $componentName);
    }

    public function getRootDirectory(): string
    {
        // realpath() of a folder that is not there is FALSE (standalone)
        return $this->platform->string('getRootDirectory');
    }

    public function getDirAssets(): string
    {
        return $this->platform->string('getDirAssets');
    }

    public function getUrlAssets(): string
    {
        return $this->platform->string('getUrlAssets');
    }

    public function getUrlBaseAssets(): string
    {
        return $this->platform->string('getUrlBaseAssets');
    }

    public function getDirCache(): string
    {
        return $this->platform->string('getDirCache');
    }

    public function getDirCustomization(): string
    {
        return $this->platform->string('getDirCustomization');
    }

    public function getUrlCustomization(): string
    {
        return $this->platform->string('getUrlCustomization');
    }

    public function getDirCustomizationSettings(): string
    {
        return $this->platform->string('getDirCustomizationSettings');
    }

    public function getDirCustomizationAssets(): string
    {
        return $this->platform->string('getDirCustomizationAssets');
    }

    public function getUrlCustomizationAssets(): string
    {
        return $this->platform->string('getUrlCustomizationAssets');
    }

    public function getOldDirCustomization(): string
    {
        return $this->platform->has('getOldDirCustomization')
            ? $this->platform->string('getOldDirCustomization')
            : $this->getDirCustomization();
    }

    public function getOldDirCustomizationAssets(): string
    {
        return $this->platform->has('getOldDirCustomizationAssets')
            ? $this->platform->string('getOldDirCustomizationAssets')
            : $this->getDirCustomizationAssets();
    }

    public function getDirDataCustomer(): string
    {
        return $this->platform->string('getDirDataCustomer');
    }

    public function getUrlDataCustomer(): string
    {
        return $this->platform->string('getUrlDataCustomer');
    }

    public function getDirDataStore(): string
    {
        return $this->platform->string('getDirDataStore');
    }

    public function getUrlDataStore(): string
    {
        return $this->platform->string('getUrlDataStore');
    }

    public function getTmpPath(): string
    {
        // Joomla gives its setting as it is: NULL when the site has none
        return $this->platform->string('getTmpPath');
    }

    public function getLogPath(): string
    {
        return $this->platform->string('getLogPath');
    }

    public function getTemplateOverridePath(string $component, string $viewName, string $templateName): string
    {
        return $this->platform->string('getTemplateOverridePath', $component, $viewName, $templateName);
    }
}
