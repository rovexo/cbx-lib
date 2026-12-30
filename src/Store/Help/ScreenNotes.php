<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Help;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Per-screen notes: one short markdown file per admin list/form, in the guide's `_screens/` folder. The
 * underscore keeps them out of the published guide (they are not task articles), while the help drawer gets a
 * note for every screen - including the many small managers no guide article covers. Front matter: `title` (the
 * screen's name) and optional `article` (the guide article that goes deeper).
 *
 * A store's customization amends or replaces a note with a file of the same name in its help folder
 * (`<customization>/help/_screens/<name>.md`; front matter `mode: replace` drops core's note).
 */
class ScreenNotes
{
    public function __construct(
        protected GuidePaths $paths,
        protected HelpScreens $screens,
        protected FrontMatter $frontMatter,
        protected GuideMarkdown $markdown
    ) {
    }

    /**
     * @param string $screenName Controller or view name
     * @return array{title: string, article: string, html: string}|null title, article (path or ''), html - or
     *                                                                  NULL when no note exists
     */
    #[LegacyName('ConfigboxHelpHelper::getScreenNote')]
    public function getOf(string $screenName): ?array
    {
        $screenName = $this->screens->clean($screenName);

        if (!$screenName) {
            return null;
        }

        $file = $this->paths->getGuideDir() . '/_screens/' . $screenName . '.md';
        $noteName = $screenName;

        // A form view (adminproduct) shares its controller's note (adminproducts)
        if (!\is_file($file)) {
            $controllerName = $this->screens->getControllerOfView($screenName);
            $file = ($controllerName) ? $this->paths->getGuideDir() . '/_screens/' . $controllerName . '.md' : '';
            $noteName = $controllerName;

            if (!$file || !\is_file($file)) {
                $file = '';
            }
        }

        // The customization's note is looked up under BOTH names too, so it can amend a form view
        // specifically or the whole controller, exactly like core notes.
        $custom = $this->getCustomizationNote($screenName);

        if (!$custom && $noteName && $noteName != $screenName) {
            $custom = $this->getCustomizationNote($noteName);
        }

        if (!$custom) {
            $controllerName = $this->screens->getControllerOfView($screenName);

            if ($controllerName) {
                $custom = $this->getCustomizationNote($controllerName);
            }
        }

        // A customization may document a screen core says nothing about - then its note stands alone.
        if (!$file && !$custom) {
            return null;
        }

        $frontMatter = [];
        $html = '';

        if ($file) {
            $md = (string) \file_get_contents($file);
            $frontMatter = $this->frontMatter->parse($md);
            $html = $this->markdown->render($this->frontMatter->strip($md), '_screens');
        }

        if ($custom) {
            // mode: replace drops core's note entirely; the default appends, because the common case is "core's
            // note is right, we added fields" - and a customizer who had to restate the shipped screen would be
            // maintaining a copy that rots against core.
            if ($custom['mode'] == 'replace') {
                $html = $custom['html'];
            } else {
                $html .= $custom['html'];
            }

            // The customization's own front matter wins where it says anything, so it can retitle a screen it
            // has reworked, or point at its own article.
            $frontMatter = \array_merge($frontMatter, \array_filter($custom['frontMatter'], static fn (string $value): bool => $value !== ''));
        }

        return [
            'title' => $frontMatter['title'] ?? $screenName,
            'article' => $frontMatter['article'] ?? '',
            'html' => $html,
        ];
    }

    /**
     * The customization layer's note for a screen, if it ships one.
     *
     * @param string $screenName Already sanitised controller or view name
     * @return array{mode: string, html: string, frontMatter: array<string, string>}|null mode
     *               ('append'|'replace'), html, frontMatter - or NULL when absent
     */
    protected function getCustomizationNote(string $screenName): ?array
    {
        $file = $this->paths->getCustomizationHelpFile('_screens/' . $screenName . '.md');

        if (!$file) {
            return null;
        }

        $md = (string) \file_get_contents($file);
        $frontMatter = $this->frontMatter->parse($md);
        $mode = (isset($frontMatter['mode']) && \strtolower(\trim($frontMatter['mode'])) == 'replace') ? 'replace' : 'append';

        // Wrapped and rendered against the customization's own URL base, so its images resolve and a site can
        // style (or hide) what the customization layer contributed.
        $html = '<div class="cb-help-note-customization">'
            . $this->markdown->render($this->frontMatter->strip($md), '_screens', $this->paths->getCustomizationHelpUrlBase())
            . '</div>';

        return ['mode' => $mode, 'html' => $html, 'frontMatter' => $frontMatter];
    }
}
