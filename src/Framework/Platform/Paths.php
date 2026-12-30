<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * Where the component's folders are on this host, and under which address the browser reaches them.
 *
 * Folders are full paths, addresses are complete URLs; neither ends with a slash. A host decides all of
 * them: a Composer package under `vendor/` has its public files somewhere else than Joomla has.
 */
interface Paths
{
    /**
     * @param string $componentName The component's name as the hosts know it
     * @return string The folder the component's code is in
     */
    #[PlatformMethod('getComponentDir')]
    public function getComponentDir(string $componentName = 'com_configbox'): string;

    /**
     * @return string The host's own root folder
     */
    #[PlatformMethod('getRootDirectory')]
    public function getRootDirectory(): string;

    /**
     * @return string The folder of the component's scripts, styles and pictures
     */
    #[PlatformMethod('getDirAssets')]
    public function getDirAssets(): string;

    #[PlatformMethod('getUrlAssets')]
    public function getUrlAssets(): string;

    /**
     * @return string The address in front of every asset address: the site's, or a CDN's
     */
    #[PlatformMethod('getUrlBaseAssets')]
    public function getUrlBaseAssets(): string;

    /**
     * @return string The folder for cache files (the storefront's, also when asked from the back office)
     */
    #[PlatformMethod('getDirCache')]
    public function getDirCache(): string;

    /**
     * @return string The store's customization folder
     */
    #[PlatformMethod('getDirCustomization')]
    public function getDirCustomization(): string;

    /**
     * @return string '' on a host that does not serve the customization folder as such (Magento)
     */
    #[PlatformMethod('getUrlCustomization')]
    public function getUrlCustomization(): string;

    /**
     * @return string Where the store's settings files are kept (not reachable from outside)
     */
    #[PlatformMethod('getDirCustomizationSettings')]
    public function getDirCustomizationSettings(): string;

    #[PlatformMethod('getDirCustomizationAssets')]
    public function getDirCustomizationAssets(): string;

    #[PlatformMethod('getUrlCustomizationAssets')]
    public function getUrlCustomizationAssets(): string;

    /**
     * @return string Where the customization folder was before it got a place of its own on this host (WordPress);
     *                the same as getDirCustomization() elsewhere
     */
    #[PlatformMethod('getOldDirCustomization')]
    public function getOldDirCustomization(): string;

    #[PlatformMethod('getOldDirCustomizationAssets')]
    public function getOldDirCustomizationAssets(): string;

    /**
     * @return string The folder for what customers hand in or get made (uploads, their documents)
     */
    #[PlatformMethod('getDirDataCustomer')]
    public function getDirDataCustomer(): string;

    #[PlatformMethod('getUrlDataCustomer')]
    public function getUrlDataCustomer(): string;

    /**
     * @return string The folder for the store's own files (pictures of products, settings, templates' data)
     */
    #[PlatformMethod('getDirDataStore')]
    public function getDirDataStore(): string;

    #[PlatformMethod('getUrlDataStore')]
    public function getUrlDataStore(): string;

    /**
     * @return string The folder for files that are needed for a moment only
     */
    #[PlatformMethod('getTmpPath')]
    public function getTmpPath(): string;

    /**
     * @return string The folder for log files
     */
    #[PlatformMethod('getLogPath')]
    public function getLogPath(): string;

    /**
     * The file with which the host's own theme replaces a view's template (Joomla's template overrides).
     *
     * @param string $templateName The view's template, not the host's main template
     * @return string '' on a host without such overrides. The file need not exist.
     */
    #[PlatformMethod('getTemplateOverridePath')]
    public function getTemplateOverridePath(string $component, string $viewName, string $templateName): string;
}
