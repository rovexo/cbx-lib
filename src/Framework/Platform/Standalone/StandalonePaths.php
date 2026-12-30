<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Standalone;

use Rovexo\CbxCore\Framework\Platform\Paths;
use Rovexo\CbxCore\Framework\Platform\Urls;

/**
 * Everything is below the component's folder, except what is only kept for a while.
 */
class StandalonePaths implements Paths
{
    public function __construct(protected StandaloneSettings $settings, protected Urls $urls)
    {
    }

    public function getComponentDir(string $componentName = 'com_configbox'): string
    {
        return $this->settings->componentDir;
    }

    public function getRootDirectory(): string
    {
        return $this->settings->rootDir;
    }

    public function getDirAssets(): string
    {
        return $this->settings->componentDir . '/assets';
    }

    public function getUrlAssets(): string
    {
        return $this->getUrlOf('assets');
    }

    public function getUrlBaseAssets(): string
    {
        return $this->urls->getUrlBase();
    }

    public function getDirCache(): string
    {
        return $this->settings->rootDir . '/cache';
    }

    public function getDirCustomization(): string
    {
        return $this->settings->getCustomizationDir();
    }

    public function getUrlCustomization(): string
    {
        return $this->getUrlOf('data/customization');
    }

    public function getDirCustomizationSettings(): string
    {
        return $this->settings->componentDir . '/data/store/private/settings';
    }

    public function getDirCustomizationAssets(): string
    {
        return $this->getDirCustomization() . '/assets';
    }

    public function getUrlCustomizationAssets(): string
    {
        return $this->getUrlCustomization() . '/assets';
    }

    public function getOldDirCustomization(): string
    {
        return $this->getDirCustomization();
    }

    public function getOldDirCustomizationAssets(): string
    {
        return $this->getDirCustomizationAssets();
    }

    public function getDirDataCustomer(): string
    {
        return $this->settings->componentDir . '/data/customer';
    }

    public function getUrlDataCustomer(): string
    {
        return $this->getUrlOf('data/customer');
    }

    public function getDirDataStore(): string
    {
        return $this->settings->componentDir . '/data/store';
    }

    public function getUrlDataStore(): string
    {
        return $this->getUrlOf('data/store');
    }

    public function getTmpPath(): string
    {
        return $this->settings->rootDir . '/tmp';
    }

    public function getLogPath(): string
    {
        return $this->settings->rootDir . '/logs';
    }

    public function getTemplateOverridePath(string $component, string $viewName, string $templateName): string
    {
        return '';
    }

    protected function getUrlOf(string $folder): string
    {
        return $this->getUrlBaseAssets() . '/components/com_configbox/' . $folder;
    }
}
