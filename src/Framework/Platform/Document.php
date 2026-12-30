<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * The page the host is building: its title and meta tags, its scripts and styles, its breadcrumb.
 *
 * What is added here ends up where the host puts such things (its head, its footer). On a request
 * whose answer is no HTML page the adding methods do nothing.
 */
interface Document
{
    /**
     * @return string html for a page; otherwise the kind of answer the host is making (json, raw, feed ...)
     */
    #[PlatformMethod('getDocumentType')]
    public function getDocumentType(): string;

    #[PlatformMethod('getDocumentTitle')]
    public function getDocumentTitle(): string;

    #[PlatformMethod('setDocumentTitle')]
    public function setDocumentTitle(string $title): void;

    /**
     * @return string The address the page's relative links start from
     */
    #[PlatformMethod('getDocumentBase')]
    public function getDocumentBase(): string;

    #[PlatformMethod('setDocumentBase')]
    public function setDocumentBase(string $url): void;

    /**
     * @param string $tag The meta tag's name: robots, description
     */
    #[PlatformMethod('setMetaTag')]
    public function setMetaTag(string $tag, string $content): void;

    /**
     * @return string The host's generator meta tag; '' where it has none
     */
    #[PlatformMethod('getGeneratorTag')]
    public function getGeneratorTag(): string;

    /**
     * Adds a generator meta tag to the page's head, next to the host's own.
     *
     * @param string $text Plain text
     */
    #[PlatformMethod('setGeneratorTag')]
    public function setGeneratorTag(string $text): void;

    /**
     * Names the one address of the page for search engines. Nothing to do for a host that prints its own.
     *
     * @param string $url Absolute
     */
    #[PlatformMethod('setCanonicalUrl')]
    public function setCanonicalUrl(string $url): void;

    /**
     * Appends the current page to the host's own breadcrumb trail, where the host keeps one.
     *
     * @param string $url '' for the current page (not linked)
     * @return bool true: the host keeps the trail; false: the view has to draw its own
     */
    #[PlatformMethod('addToHostBreadcrumb')]
    public function addToHostBreadcrumb(string $title, string $url = ''): bool;

    #[PlatformMethod('addScript')]
    public function addScript(string $url, string $type = 'text/javascript', bool $defer = false, bool $async = false): void;

    /**
     * @param bool $newTag Whether the code gets a script tag of its own
     * @param bool $toBody Whether it goes to the end of the body and not into the head
     */
    #[PlatformMethod('addScriptDeclaration')]
    public function addScriptDeclaration(string $js, bool $newTag = false, bool $toBody = false): void;

    /**
     * Puts the names of the component's ES modules into the page's import map, where the host writes
     * the import map itself (a page can rely on one import map only).
     *
     * @param array<string, string> $imports Name => address
     * @param string $entry The module that starts the scripts; '' for the map alone
     * @return array{map: bool, entry: bool} map: the names will be in the page's import map; entry: the
     *         entry module will be loaded. What is false the caller does itself, in its inline script.
     */
    #[PlatformMethod('addScriptModules')]
    public function addScriptModules(array $imports, string $entry): array;

    /**
     * Adds a stylesheet. The store's custom.css stays last, whenever it was added.
     */
    #[PlatformMethod('addStylesheet')]
    public function addStylesheet(string $url, string $type = 'text/css', string $media = 'all'): void;

    #[PlatformMethod('addStyleDeclaration')]
    public function addStyleDeclaration(string $css): void;

    /**
     * The stylesheets that fit ConfigBox to this host's own look, for this request (back office or
     * storefront, the host's theme).
     *
     * @return list<string> Complete addresses, in the order to load them
     */
    #[PlatformMethod('getHostStyleSheetUrls')]
    public function getHostStyleSheetUrls(): array;

    /**
     * @return string light | dark | auto (the host gives no signal: follow the person's device)
     */
    #[PlatformMethod('getAdminColorScheme')]
    public function getAdminColorScheme(): string;

    /**
     * The HTML of an editor for formatted text.
     *
     * @param string $width A CSS length: 600px, 100%
     * @param string $height A CSS length
     */
    #[PlatformMethod('renderHtmlEditor')]
    public function renderHtmlEditor(string $dataFieldKey, string $content, string $width, string $height, int $cols, int $rows): string;

    /**
     * Lets the host's own extensions work on a text of the store, as they do on the texts of the website (Joomla's
     * content plugins).
     *
     * @param string $text HTML
     * @return string The text as it was, on a host without such extensions
     */
    #[PlatformMethod('processContentModifiers')]
    public function processContentModifiers(string $text): string;
}
