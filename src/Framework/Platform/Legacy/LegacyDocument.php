<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\Document;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;

/**
 * The host's page as the platform object from before the interfaces gives it.
 */
class LegacyDocument implements Document
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    public function getDocumentType(): string
    {
        return $this->platform->string('getDocumentType');
    }

    public function getDocumentTitle(): string
    {
        return $this->platform->string('getDocumentTitle');
    }

    public function setDocumentTitle(string $title): void
    {
        $this->platform->run('setDocumentTitle', $title);
    }

    public function getDocumentBase(): string
    {
        return $this->platform->string('getDocumentBase');
    }

    public function setDocumentBase(string $url): void
    {
        $this->platform->run('setDocumentBase', $url);
    }

    public function setMetaTag(string $tag, string $content): void
    {
        $this->platform->run('setMetaTag', $tag, $content);
    }

    public function getGeneratorTag(): string
    {
        return $this->platform->string('getGeneratorTag');
    }

    public function setGeneratorTag(string $text): void
    {
        $this->platform->run('setGeneratorTag', $text);
    }

    public function setCanonicalUrl(string $url): void
    {
        $this->platform->run('setCanonicalUrl', $url);
    }

    public function addToHostBreadcrumb(string $title, string $url = ''): bool
    {
        return $this->platform->bool('addToHostBreadcrumb', $title, $url);
    }

    public function addScript(string $url, string $type = 'text/javascript', bool $defer = false, bool $async = false): void
    {
        $this->platform->run('addScript', $url, $type, $defer, $async);
    }

    public function addScriptDeclaration(string $js, bool $newTag = false, bool $toBody = false): void
    {
        $this->platform->run('addScriptDeclaration', $js, $newTag, $toBody);
    }

    public function addScriptModules(array $imports, string $entry): array
    {
        // A platform without the method writes no import map: the caller does both itself
        $placed = new Row($this->platform->array('addScriptModules', $imports, $entry));

        return ['map' => $placed->bool('map'), 'entry' => $placed->bool('entry')];
    }

    public function addStylesheet(string $url, string $type = 'text/css', string $media = 'all'): void
    {
        $this->platform->run('addStylesheet', $url, $type, $media);
    }

    public function addStyleDeclaration(string $css): void
    {
        $this->platform->run('addStyleDeclaration', $css);
    }

    public function getHostStyleSheetUrls(): array
    {
        return LegacyPlatform::toStrings($this->platform->array('getHostStyleSheetUrls'));
    }

    public function getAdminColorScheme(): string
    {
        $scheme = $this->platform->string('getAdminColorScheme');

        return ($scheme === 'light' || $scheme === 'dark') ? $scheme : 'auto';
    }

    public function renderHtmlEditor(string $dataFieldKey, string $content, string $width, string $height, int $cols, int $rows): string
    {
        return $this->platform->string('renderHtmlEditor', $dataFieldKey, $content, $width, $height, $cols, $rows);
    }

    public function processContentModifiers(string $text): string
    {
        // A platform without the method changes nothing: the text must not get lost
        return $this->platform->has('processContentModifiers') ? $this->platform->string('processContentModifiers', $text) : $text;
    }
}
