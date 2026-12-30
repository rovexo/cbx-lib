<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Help;

use KenedoView;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The HTML of the help drawer on the right of every back-office screen: the screen's own note and the guide
 * article that goes deeper, or one article that a link inside a screen opens.
 *
 * The markup is the part `panel_content` of the view adminhelp, which a store's customization may override.
 */
class HelpPanels
{
    public function __construct(
        protected ScreenNotes $notes,
        protected HelpScreens $screens,
        protected GuideArticles $articles,
        protected GuideIndex $index
    ) {
    }

    /**
     * The drawer for a screen: the screen's own note, and the guide article that goes deeper where there is one.
     *
     * @param string $screenName Controller or view name
     */
    #[LegacyName('ConfigboxHelpHelper::renderScreenPanel')]
    public function renderOfScreen(string $screenName): string
    {
        // The help area itself needs no help panel
        if ($screenName == 'adminhelp') {
            return '';
        }

        $note = $this->notes->getOf($screenName);

        // The note names its own article; otherwise fall back to the controller map
        $articlePath = ($note && $note['article']) ? $note['article'] : $this->screens->getArticleOf($screenName);
        $article = ($articlePath) ? $this->articles->render($articlePath) : null;

        return $this->renderContent($note, $article, ($article) ? $this->index->getSystemLabelOf($article['path']) : '', $screenName);
    }

    /**
     * The drawer showing ONE guide article instead of the current screen's help. This is what an in-screen help
     * link opens (HelpLinks::getArticleLinkHtml()): the article in the drawer, beside the form the user is
     * filling in, instead of a navigation away from it.
     *
     * @param string $articlePath Article path relative to docs/admin-guide
     * @return string Empty when the path names no article
     */
    #[LegacyName('ConfigboxHelpHelper::renderArticlePanel')]
    public function renderOfArticle(string $articlePath): string
    {
        $article = $this->articles->render($articlePath);

        if (!$article) {
            return '';
        }

        return $this->renderContent(null, $article, $this->index->getSystemLabelOf($article['path']), '');
    }

    /**
     * The part's output. The part reads the four values under these names and has no object around it.
     *
     * @param array<string, mixed>|null $panelNote        The screen's note (title, article, html)
     * @param array<string, mixed>|null $panelArticle     The rendered article (title, path, html)
     * @param string                    $panelSystemLabel The article's guide system, for the eyebrow
     * @param string                    $panelScreenName  The screen's controller or view name
     */
    protected function renderContent(?array $panelNote, ?array $panelArticle, string $panelSystemLabel, string $panelScreenName): string
    {
        $part = $this->findPart();

        \ob_start();

        (static function () use ($part, $panelNote, $panelArticle, $panelSystemLabel, $panelScreenName): void {
            include $part;
        })();

        return (string) \ob_get_clean();
    }

    /**
     * @return string The file of the part `panel_content` of the view adminhelp: the store's where it has one
     */
    protected function findPart(): string
    {
        $path = KenedoView::findPartPath('com_configbox', 'adminhelp', 'panel_content');

        return \is_string($path) ? $path : '';
    }
}
