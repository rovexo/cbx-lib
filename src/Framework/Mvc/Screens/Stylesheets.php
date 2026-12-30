<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Screens;

use CbSettings;
use ConfigboxViewHelper;
use Rovexo\CbxCore\Framework\Platform\Document;
use Rovexo\CbxCore\Framework\Platform\Paths;

/**
 * The stylesheets of a view: the ones every view has, and how their addresses go into the page.
 */
class Stylesheets
{
    public function __construct(
        protected Paths $paths,
        protected Document $document,
        protected BackOfficeViews $backOffice
    ) {
    }

    /**
     * What every view starts with, in the order the browser has to read them.
     *
     * @return list<string> Addresses
     */
    public function getOfEveryView(string $viewName): array
    {
        $assets = $this->paths->getUrlAssets();
        $urls = [
            $assets . '/kenedo/external/bootstrap-5.3.8/css/bootstrap-namespaced.css',
            $assets . '/kenedo/external/fontawesome-free-5.15.4-web/css/all.css',
        ];

        if ($this->backOffice->has($viewName)) {
            // The theme's --cb-* values before the stylesheets that use them
            $urls[] = $assets . '/css/admin-theme.css';
            $urls[] = $assets . '/kenedo/external/tom-select-2.6.2/css/tom-select.bootstrap5.css';
            $urls[] = $assets . '/css/admin.css';
        }

        $urls[] = $assets . '/css/general.css';

        // What adapts CBX to the host stands behind all of CBX's own, and a store's custom.css has the last word
        \array_push($urls, ...\array_values($this->document->getHostStyleSheetUrls()));

        if (\is_file($this->paths->getDirCustomizationAssets() . '/css/custom.css')) {
            $urls[] = $this->getCustomCss();
        }

        return $urls;
    }

    /**
     * As they go into the page: each once, the store's custom.css last, the minified copy where the setting asks for
     * it and there is one, with the version that makes browsers read them again.
     *
     * @param array<string> $urls
     * @return list<string>
     */
    public function prepare(array $urls): array
    {
        $settings = CbSettings::getInstance();
        $minified = (bool) $settings->get('use_minified_css');
        $versioned = (bool) $settings->get('use_assets_cache_buster');
        $prepared = [];

        foreach ($this->putCustomCssLast(\array_values(\array_unique($urls))) as $url) {
            $url = $minified ? $this->getMinified($url) : $url;
            $prepared[] = $versioned && $this->isOurs($url) ? $this->addVersion($url) : $url;
        }

        return $prepared;
    }

    protected function getCustomCss(): string
    {
        return $this->paths->getUrlCustomizationAssets() . '/css/custom.css';
    }

    /**
     * @param list<string> $urls
     * @return list<string>
     */
    protected function putCustomCssLast(array $urls): array
    {
        foreach ($urls as $key => $url) {
            if (\str_contains($url, $this->getCustomCss())) {
                unset($urls[$key]);
                $urls[] = $url;
                break;
            }
        }

        return \array_values($urls);
    }

    /**
     * The minified copy where there is one: not every stylesheet has it, a store's own never do.
     */
    protected function getMinified(string $url): string
    {
        foreach ($this->getFolders() as $address => $folder) {
            if (\str_starts_with($url, $address)) {
                $file = \str_replace('.css', '.min.css', \str_replace($address, $folder, $url));
                $url = \is_file($file) ? \str_replace($folder, $address, $file) : $url;
            }
        }

        return $url;
    }

    protected function isOurs(string $url): bool
    {
        foreach ($this->getFolders() as $address => $folder) {
            if (\str_contains($url, $address)) {
                return true;
            }
        }

        return false;
    }

    protected function addVersion(string $url): string
    {
        return $url . (\str_contains($url, '?') ? '&' : '?') . 'version=' . ConfigboxViewHelper::getCacheBusterValue();
    }

    /**
     * @return array<string, string> Address => folder of the component's assets and of the store's
     */
    protected function getFolders(): array
    {
        return [
            $this->paths->getUrlAssets() => $this->paths->getDirAssets(),
            $this->paths->getUrlCustomizationAssets() => $this->paths->getDirCustomizationAssets(),
        ];
    }
}
