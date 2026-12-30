<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Help;

use KLink;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Throwable;

/**
 * Addresses of the help area, and the link that opens one guide article in the help drawer.
 */
class HelpLinks
{
    /**
     * URL of the full-page help view for a given article.
     *
     * @param string|null $articlePath Article path relative to docs/admin-guide, NULL for the landing page
     * @param bool        $encode      Whether & is written as &amp; (for an HTML attribute)
     */
    #[LegacyName('ConfigboxHelpHelper::getHelpUrl')]
    public function getHelpUrl(?string $articlePath = null, bool $encode = true): string
    {
        $url = 'index.php?option=com_configbox&controller=adminhelp';

        if ($articlePath) {
            $url .= '&article=' . \urlencode($articlePath);
        }

        return $this->route($url, $encode);
    }

    /**
     * A link for use INSIDE an admin screen (a group's notes, the text under a list's title) that opens one guide
     * article in the help drawer - see help.js, which answers clicks on .cb-help-article-link. The href is the
     * article in the guide browser: what a modified click opens in a new tab, and the fallback where the drawer
     * is not on the page.
     *
     * Property definitions carry such links in their notes, and they are also read where no address can be routed
     * (a console command storing a record): there the text stands alone.
     *
     * @param string $articlePath Article path relative to docs/admin-guide
     * @param string $text        Link text, plain (escaped here)
     * @param string $anchor      The id of a heading in the article to open it at (its slug), or ''
     */
    #[LegacyName('ConfigboxHelpHelper::getArticleLinkHtml')]
    public function getArticleLinkHtml(string $articlePath, string $text, string $anchor = ''): string
    {
        try {
            $url = $this->getHelpUrl($articlePath, false);
        } catch (Throwable $e) {
            return \hsc($text);
        }

        // The router may also answer with nothing there instead of failing
        if ($url === '') {
            return \hsc($text);
        }

        $anchor = (string) \preg_replace('/[^a-z0-9-]/', '', $anchor);

        // The router may answer with &amp; already
        return '<a class="cb-help-article-link" href="' . \hsc(\htmlspecialchars_decode($url)) . ($anchor !== '' ? '#' . $anchor : '') . '" data-help-article="' . \hsc($articlePath) . '"'
            . ($anchor !== '' ? ' data-help-anchor="' . $anchor . '"' : '') . '>'
            . '<i class="fa fa-question-circle" aria-hidden="true"></i> ' . \hsc($text) . '</a>';
    }

    /**
     * @return string The address the host's router makes of a link; '' where it answers nothing
     * @throws Throwable Where no address can be routed (a console command)
     */
    protected function route(string $url, bool $encode): string
    {
        $route = KLink::getRoute($url, $encode);

        return \is_scalar($route) ? (string) $route : '';
    }
}
