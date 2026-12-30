<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Help;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The articles of the Admin Guide: what one says about itself (front matter and title), and one rendered as HTML.
 *
 * The guide's files are read straight from the installed component - no network, no build step. A file of the
 * same path in the customization's help folder shadows the shipped article (GuidePaths).
 *
 * @phpstan-type ArticleInfo array{path: string, title: string, label: string, description: string, position: float|int}
 */
class GuideArticles
{
    public function __construct(
        protected GuidePaths $paths,
        protected FrontMatter $frontMatter,
        protected GuideMarkdown $markdown
    ) {
    }

    /**
     * Front matter and title of one article, without rendering its body.
     *
     * @param string $articlePath Article path relative to docs/admin-guide
     * @return array{path: string, title: string, label: string, description: string, position: float|int}|null
     *               NULL if the path is invalid
     */
    #[LegacyName('ConfigboxHelpHelper::getArticleInfo')]
    public function getInfo(string $articlePath): ?array
    {
        $file = $this->paths->getArticleFile($articlePath);

        if (!$file) {
            return null;
        }

        $md = (string) \file_get_contents($file);
        $frontMatter = $this->frontMatter->parse($md);

        $title = '';

        if (\preg_match('/^#\s+(.+)$/m', $md, $matches)) {
            $title = \trim($matches[1]);
        }

        return [
            'path' => $articlePath,
            'title' => ($title) ? $title : ($frontMatter['sidebar_label'] ?? $articlePath),
            'label' => $frontMatter['sidebar_label'] ?? $title,
            'description' => $frontMatter['description'] ?? '',
            'position' => (isset($frontMatter['sidebar_position'])) ? (float) $frontMatter['sidebar_position'] : 99,
        ];
    }

    /**
     * Renders one guide article to HTML.
     *
     * @param string $articlePath Article path relative to docs/admin-guide
     * @return array{path: string, title: string, label: string, description: string, position: float|int, html: string, isCustomization: bool}|null
     *               As getInfo(), plus html and whether the customization serves it - or NULL if the path is invalid
     */
    #[LegacyName('ConfigboxHelpHelper::renderArticle')]
    public function render(string $articlePath): ?array
    {
        $info = $this->getInfo($articlePath);

        if (!$info) {
            return null;
        }

        $md = $this->frontMatter->strip((string) \file_get_contents((string) $this->paths->getArticleFile($articlePath)));

        $baseRelDir = (\strpos($articlePath, '/') !== false) ? \dirname($articlePath) : '';

        // A shadowing or customizations-section article keeps its images in the customization dir.
        $urlBase = ($this->paths->isCustomizationArticle($articlePath)) ? $this->paths->getCustomizationHelpUrlBase() : null;

        $info['html'] = $this->markdown->render($md, $baseRelDir, $urlBase);
        $info['isCustomization'] = ($urlBase !== null);

        return $info;
    }
}
