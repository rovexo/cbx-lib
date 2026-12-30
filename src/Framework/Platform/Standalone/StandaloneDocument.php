<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Standalone;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Platform\Document;
use Rovexo\CbxCore\Framework\Platform\HeadLinks;
use Rovexo\CbxCore\Framework\Platform\Urls;

class StandaloneDocument implements Document, HeadLinks
{
    public function __construct(protected StandalonePage $page, protected Request $request, protected Urls $urls)
    {
    }

    public function getDocumentType(): string
    {
        return $this->request->getKeyword('format', 'html');
    }

    public function getDocumentTitle(): string
    {
        return $this->page->title;
    }

    public function setDocumentTitle(string $title): void
    {
        $this->page->title = $title;
    }

    public function getDocumentBase(): string
    {
        return ($this->page->baseUrl !== '') ? $this->page->baseUrl : $this->urls->getUrlBase();
    }

    public function setDocumentBase(string $url): void
    {
        $this->page->baseUrl = $url;
    }

    public function setMetaTag(string $tag, string $content): void
    {
        $this->page->metaTags[$tag] = $content;
    }

    public function getGeneratorTag(): string
    {
        return $this->page->generators[0] ?? '';
    }

    public function setGeneratorTag(string $text): void
    {
        $this->page->generators[] = $text;
    }

    public function setCanonicalUrl(string $url): void
    {
        $this->page->canonicalUrl = $url;
    }

    public function addHeadLink(string $relation, string $url, string $type = ''): void
    {
        $this->page->headLinks[] = ['relation' => $relation, 'url' => $url, 'type' => $type];
    }

    public function addToHostBreadcrumb(string $title, string $url = ''): bool
    {
        return false;
    }

    public function addScript(string $url, string $type = 'text/javascript', bool $defer = false, bool $async = false): void
    {
        $this->page->scripts[$url] = ['type' => $type, 'defer' => $defer, 'async' => $async];
    }

    public function addScriptDeclaration(string $js, bool $newTag = false, bool $toBody = false): void
    {
        if ($toBody) {
            $this->page->bodyCode[] = $js;
        } else {
            $this->page->headCode[] = $js;
        }
    }

    public function addScriptModules(array $imports, string $entry): array
    {
        // CBX writes the import map itself, in its inline script
        return ['map' => false, 'entry' => false];
    }

    public function addStylesheet(string $url, string $type = 'text/css', string $media = 'all'): void
    {
        $this->page->stylesheets[$url] = $media;

        $urls = \array_combine(\array_keys($this->page->stylesheets), \array_keys($this->page->stylesheets));
        $sorted = [];

        foreach (\array_keys(KenedoPlatform::getUrlsWithCustomCssLast($urls)) as $sheet) {
            $sorted[$sheet] = $this->page->stylesheets[$sheet];
        }

        $this->page->stylesheets = $sorted;
    }

    public function addStyleDeclaration(string $css): void
    {
        $this->page->styles[] = $css;
    }

    public function getHostStyleSheetUrls(): array
    {
        return [];
    }

    public function getAdminColorScheme(): string
    {
        return 'auto';
    }

    public function renderHtmlEditor(string $dataFieldKey, string $content, string $width, string $height, int $cols, int $rows): string
    {
        return \sprintf(
            '<textarea name="%s" class="kenedo-html-editor not-initialized" style="width:%s; height:%s" rows="%d" cols="%d">%s</textarea>',
            \htmlspecialchars($dataFieldKey, ENT_QUOTES),
            \htmlspecialchars($width, ENT_QUOTES),
            \htmlspecialchars($height, ENT_QUOTES),
            $rows,
            $cols,
            \htmlspecialchars($content, ENT_QUOTES)
        );
    }

    public function processContentModifiers(string $text): string
    {
        return $text;
    }
}
