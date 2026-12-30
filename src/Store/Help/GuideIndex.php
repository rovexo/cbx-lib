<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Help;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The guide's table of contents, built from the folder structure the way Docusaurus builds its sidebar: each
 * system folder's _category_.json gives label and position, each article's front matter gives label, position
 * and description. Sections and articles of the customization's help folder are in it too.
 *
 * Read once per request and remembered (forget() reads it anew).
 *
 * @phpstan-import-type ArticleInfo from GuideArticles
 * @phpstan-type GuideSystem array{dir: string, label: string, position: int, readme: ArticleInfo|null, articles: list<ArticleInfo>}
 */
class GuideIndex
{
    /** @var array{readme: ArticleInfo|null, systems: list<GuideSystem>}|null What get() found */
    protected ?array $index = null;

    public function __construct(
        protected GuidePaths $paths,
        protected GuideArticles $articles,
        protected FrontMatter $frontMatter,
        protected HelpLinks $links
    ) {
    }

    /**
     * Forgets the table of contents: the next get() reads the folders again.
     */
    public function forget(): void
    {
        $this->index = null;
    }

    /**
     * @return array{readme: ArticleInfo|null, systems: list<GuideSystem>} readme (the landing page's info) and
     *               systems, each: dir, label, position, readme (article info), articles (article info[])
     */
    #[LegacyName('ConfigboxHelpHelper::getGuideIndex')]
    public function get(): array
    {
        if ($this->index !== null) {
            return $this->index;
        }

        $guideDir = $this->paths->getGuideDir();
        $customDir = $this->paths->getCustomizationHelpDir();
        $systems = [];

        // Section folders from core, plus any the customization layer adds - "customizations" is
        // simply the one it is expected to use, not a special case in the code.
        $sectionDirs = [];
        foreach ([$guideDir, $customDir] as $root) {
            foreach ((is_dir($root)) ? (scandir($root) ?: []) : [] as $entry) {
                if ($entry[0] == '.' || $entry[0] == '_' || !is_dir($root.'/'.$entry)) {
                    continue;
                }
                $sectionDirs[$entry] = true;
            }
        }

        foreach (array_keys($sectionDirs) as $entry) {
            // A folder named with digits alone is a number as a key
            $entry = (string) $entry;

            // The customization's _category_.json wins, so it can relabel or reorder a core
            // section as well as describe its own.
            $category = null;
            foreach ([$guideDir.'/'.$entry.'/_category_.json', $customDir.'/'.$entry.'/_category_.json'] as $categoryFile) {
                if (is_file($categoryFile)) {
                    $decoded = json_decode((string) file_get_contents($categoryFile), true);
                    if (is_array($decoded)) {
                        $category = ($category) ? array_merge($category, $decoded) : $decoded;
                    }
                }
            }

            $label = $category['label'] ?? null;
            $position = $category['position'] ?? null;
            $readme = null;
            $articles = [];

            // Core files first, then the customization's - a shadowing file has the same path, so
            // keying by filename means it replaces rather than duplicates the entry.
            $files = [];
            foreach ([$guideDir.'/'.$entry, $customDir.'/'.$entry] as $dir) {
                foreach ((is_dir($dir)) ? (scandir($dir) ?: []) : [] as $file) {
                    if ($file[0] == '.' || $file[0] == '_' || substr($file, -3) != '.md') {
                        continue;
                    }
                    $files[$file] = true;
                }
            }

            foreach (array_keys($files) as $file) {
                $file = (string) $file;

                $info = $this->articles->getInfo($entry.'/'.$file);

                if (!$info) {
                    continue;
                }

                if (strtolower($file) == 'readme.md') {
                    $readme = $info;
                } else {
                    $articles[] = $info;
                }
            }

            usort($articles, static fn (array $a, array $b): int => $a['position'] <=> $b['position']);

            $systems[] = [
                'dir' => $entry,
                'label' => (!empty($label) && is_scalar($label)) ? (string) $label : ucfirst($entry),
                // Unpositioned customization sections sort after the shipped ones rather than
                // interleaving with them by accident.
                'position' => ($position !== null) ? (is_scalar($position) ? (int) $position : 1) : 99,
                'readme' => $readme,
                'articles' => $articles,
            ];
        }

        usort($systems, static fn (array $a, array $b): int => $a['position'] <=> $b['position']);

        $this->index = [
            'readme' => $this->articles->getInfo('README.md'),
            'systems' => $systems,
        ];

        return $this->index;
    }

    /**
     * The guide's search index for the help area's search box: one entry per article with everything the
     * client-side matcher scores on. Small enough (titles, headings, descriptions - no body text) to ship whole
     * and filter instantly in the browser.
     *
     * @return list<array{path: string, url: string, title: string, label: string, system: string, description: string, headings: list<string>}>
     *               One entry per article
     */
    #[LegacyName('ConfigboxHelpHelper::getSearchIndex')]
    public function getSearchIndex(): array
    {
        $index = [];

        foreach ($this->get()['systems'] as $system) {

            $articles = $system['articles'];
            if ($system['readme']) {
                array_unshift($articles, $system['readme']);
            }

            foreach ($articles as $info) {

                // Through getArticleFile(), so a shadowed or customizations-section article is
                // indexed from the file actually served rather than a core file that may not exist.
                $file = $this->paths->getArticleFile($info['path']);

                if (!$file) {
                    continue;
                }

                $headings = [];
                $md = $this->frontMatter->strip((string) file_get_contents($file));

                if (preg_match_all('/^#{2,3}\s+(.+)$/m', $md, $matches)) {
                    foreach ($matches[1] as $heading) {
                        $headings[] = trim(str_replace(['**', '`', '*'], '', $heading));
                    }
                }

                $index[] = [
                    'path' => $info['path'],
                    // Decoded on purpose: this URL is JSON for the search box, which assigns it to
                    // href from JavaScript. KLink::getRoute() escapes ampersands for HTML attributes,
                    // and that escaping ends up literal in the address bar when JS sets the link.
                    'url' => html_entity_decode($this->links->getHelpUrl($info['path']), ENT_QUOTES, 'UTF-8'),
                    'title' => $info['title'],
                    'label' => $info['label'],
                    'system' => $system['label'],
                    'description' => $info['description'],
                    'headings' => $headings,
                ];
            }
        }

        return $index;
    }

    /**
     * The system a guide article belongs to, for the drawer's eyebrow.
     *
     * @return string Label, or '' when the path is outside a system folder
     */
    #[LegacyName('ConfigboxHelpHelper::getSystemLabelForArticle')]
    public function getSystemLabelOf(string $articlePath): string
    {
        if (strpos($articlePath, '/') === false) {
            return '';
        }

        $dir = substr($articlePath, 0, strpos($articlePath, '/'));

        foreach ($this->get()['systems'] as $system) {
            if ($system['dir'] == $dir) {
                return $system['label'];
            }
        }

        return '';
    }
}
