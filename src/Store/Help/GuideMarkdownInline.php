<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Help;

/**
 * Renders what is inside a line of guide Markdown: code spans, images, links, bold, italic - and resolves the
 * paths links and pictures name.
 *
 * Core articles resolve images against the component; customization-supplied content resolves against the
 * customization directory, because that is where its images live. GuideMarkdown names the base for the duration
 * of one render (useUrlBase()) and puts the previous one back after, so a nested render cannot leak its base into
 * the content that contains it.
 */
class GuideMarkdownInline
{
    /** @var string|null URL base for images and asset links of the content being rendered; null: the guide's */
    protected ?string $urlBase = null;

    public function __construct(protected GuidePaths $paths, protected HelpLinks $links)
    {
    }

    /**
     * Names the URL base of what is rendered from now on.
     *
     * @return string|null The base before, to be put back when the render is done
     */
    public function useUrlBase(?string $urlBase): ?string
    {
        $previous = $this->urlBase;
        $this->urlBase = $urlBase;

        return $previous;
    }

    /**
     * Inline Markdown: code spans, images, links, bold, italic. Text is HTML-escaped first, code span contents
     * are protected from the other transforms.
     */
    public function render(string $text, string $baseRelDir): string
    {

        $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

        // Protect code spans
        $codeSpans = [];
        $text = (string) preg_replace_callback('/`([^`]+)`/', function (array $matches) use (&$codeSpans): string {
            $token = "\x1A".count($codeSpans)."\x1A";
            $codeSpans[$token] = '<code>'.$matches[1].'</code>';
            return $token;
        }, $text);

        // Images
        $text = (string) preg_replace_callback('/!\[([^\]]*)\]\(([^)\s]+)\)/', function (array $matches) use ($baseRelDir): string {
            return $this->renderImage($matches[1], $matches[2], $baseRelDir);
        }, $text);

        // Links
        $text = (string) preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function (array $matches) use ($baseRelDir): string {
            return $this->renderLink($matches[1], $matches[2], $baseRelDir);
        }, $text);

        // Bold, then italic
        $text = (string) preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $text);
        $text = (string) preg_replace('/(?<![\w*])\*([^*\s][^*]*)\*(?![\w*])/', '<em>$1</em>', $text);

        // Restore code spans
        if ($codeSpans) {
            $text = strtr($text, $codeSpans);
        }

        return $text;
    }

    /**
     * @param string $altEscaped Already HTML-escaped alt text (may still hold markdown emphasis, which is dropped)
     * @param string $src        As written in the article (relative to the article's folder)
     */
    public function renderImage(string $altEscaped, string $src, string $baseRelDir): string
    {

        $alt = trim(str_replace(['**', '*'], '', $altEscaped));

        if (preg_match('#^https?://#', $src)) {
            $url = $src;
        } else {
            $url = $this->getUrlBase().'/'.$this->resolveRelPath($src, $baseRelDir);
        }

        return '<img class="cb-help-img" src="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'" alt="'.$alt.'" loading="lazy">';
    }

    /**
     * @param string $text Heading text (may still hold inline markdown)
     * @return string Anchor id, the way Docusaurus/GitHub slugify headings
     */
    public function slugify(string $text): string
    {
        $text = strtolower(trim(strip_tags(str_replace(['**', '`', '*'], '', $text))));
        $text = (string) preg_replace('/[^a-z0-9\s-]/', '', $text);
        $text = (string) preg_replace('/[\s-]+/', '-', $text);
        return trim($text, '-');
    }

    /**
     * Relative .md links become adminhelp view links, anything external opens in a new tab.
     *
     * @param string $textEscaped Already HTML-escaped link text (may hold further inline markdown)
     * @param string $href        As written in the article
     */
    protected function renderLink(string $textEscaped, string $href, string $baseRelDir): string
    {

        $text = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $textEscaped);

        if (preg_match('#^https?://#', $href)) {
            return '<a href="'.htmlspecialchars($href, ENT_QUOTES, 'UTF-8').'" target="_blank" rel="noopener">'.$text.'</a>';
        }

        if (strpos($href, '#') === 0) {
            return '<a href="'.htmlspecialchars($href, ENT_QUOTES, 'UTF-8').'">'.$text.'</a>';
        }

        // Split off an optional #anchor
        $anchor = '';
        if (strpos($href, '#') !== false) {
            list($href, $anchor) = explode('#', $href, 2);
            $anchor = '#'.$anchor;
        }

        if (substr($href, -3) == '.md') {
            $articlePath = $this->resolveRelPath($href, $baseRelDir);
            // ajax-target-link keeps the navigation inside the admin shell (see kenedo.js)
            return '<a class="ajax-target-link" href="'.$this->links->getHelpUrl($articlePath).htmlspecialchars($anchor, ENT_QUOTES, 'UTF-8').'">'.$text.'</a>';
        }

        // Relative non-md link (does not occur in the guide, kept working just in case)
        $url = $this->getUrlBase().'/'.$this->resolveRelPath($href, $baseRelDir);
        return '<a href="'.htmlspecialchars($url.$anchor, ENT_QUOTES, 'UTF-8').'">'.$text.'</a>';
    }

    /**
     * Resolves ./ and ../ segments of a link target against the article's folder.
     *
     * @param string $relPath    As written in the article
     * @param string $baseRelDir The article's folder relative to docs/admin-guide ('' for root)
     * @return string Normalized path relative to docs/admin-guide
     */
    protected function resolveRelPath(string $relPath, string $baseRelDir): string
    {

        $combined = ($baseRelDir !== '') ? $baseRelDir.'/'.$relPath : $relPath;

        $parts = [];
        foreach (explode('/', $combined) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }

        return implode('/', $parts);
    }

    /**
     * @return string The URL base images and asset links resolve against right now
     */
    protected function getUrlBase(): string
    {
        return $this->urlBase ?? $this->paths->getGuideUrlBase();
    }
}
