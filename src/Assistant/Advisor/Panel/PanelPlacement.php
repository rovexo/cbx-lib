<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Panel;

use ConfigboxViewHelper;
use KenedoObserver;
use KLink;
use Rovexo\CbxCore\Assistant\Advisor\Journal\TraceValues;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorSettings;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Where the advisor's panel stands, and the small script for pages that do not render the panel themselves.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Panel\PanelPlacement`.
 */
class PanelPlacement
{
    /** The event that lets a store choose another corner per page: ($corner, $surface); the last corner returned decides */
    public const EVENT_CORNER = 'onConfigboxGetChatAdvisorCorner';

    /** The corners the panel can stand in */
    protected const CORNERS = ['bottom_right', 'bottom_left', 'top_right', 'top_left'];

    public function __construct(protected AdvisorSettings $settings)
    {
    }

    /**
     * The corner of the window the advisor's button and panel stand in (setting ai_advisor_corner). A visitor who
     * moved the panel to the other side keeps their side (configbox/chatadvisor).
     *
     * @param mixed $surface 'configurator', 'cart' or 'productlist'; handed to the observers as it came
     * @return string 'bottom_right', 'bottom_left', 'top_right' or 'top_left'
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getCorner')]
    public function getCorner(mixed $surface): string
    {
        $corner = $this->settings->get()['corner'] ?? null;

        if (!\is_string($corner) || !\in_array($corner, static::CORNERS, true)) {
            $corner = 'bottom_right';
        }

        foreach (TraceValues::items(KenedoObserver::triggerEvent(static::EVENT_CORNER, [$corner, $surface])) as $answer) {
            if (\is_string($answer) && \in_array($answer, static::CORNERS, true)) {
                $corner = $answer;
            }
        }

        return $corner;
    }

    /**
     * The small script for pages that don't render the panel themselves: the website's own pages (a guide, "About
     * us") and ConfigBox pages without the advisor. It loads the panel - the product finder - only where the
     * visitor arrives through a link in one of the advisor's replies, or goes on to a page of the website with a
     * conversation open. Everybody else gets these few lines and nothing more: no request, no session.
     *
     * The two storage keys and the matching rule are configbox/chatadvisor's (takeLinkRecord()).
     *
     * @param bool $alsoOpenConversation Whether an open conversation is reason enough (the website's pages). Where
     *                                   it is not (the checkout, the account), a page reached through a reply's
     *                                   link keeps the panel when it is loaded again.
     * @return string JavaScript, '' where the product finder is off. Whether THIS visitor gets it is asked when
     *                the panel is loaded: a site's own check may need the session, and these few lines are on
     *                every page.
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getPageScript')]
    public function getPageScript(bool $alsoOpenConversation): string
    {
        if (empty($this->settings->get()['catalogEnabled'])) {
            return '';
        }

        // The names of the scripts, for the moment the panel comes: a map that came with it would be too late
        $this->addScriptNames();

        $url = $this->getPanelUrl();
        $url .= (\strpos($url, '?') === false ? '?' : '&') . 'output_mode=view_only';
        $url = \json_encode($url, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
        $anyPage = $alsoOpenConversation ? 'true' : 'false';

        return <<<JS
document.addEventListener('DOMContentLoaded', async () => {
	if (document.querySelector('.chatadvisor-panel')) {
		return;
	}
	try {
		const here = location.href.split('#')[0];
		const redirected = performance.getEntriesByType('navigation')[0]?.redirectCount > 0;
		const links = JSON.parse(localStorage.getItem('cbChatAdvisorLinks')) || [];
		const talk = JSON.parse(sessionStorage.getItem('cbChatAdvisor'));
		const arrived = links.some((link) => Date.now() - link.at < 60000 && (link.url === here || (redirected && link.from === document.referrer)));
		if (!arrived && !(talk?.wasOpen && talk.messages?.length && ($anyPage || talk.path === location.pathname))) {
			return;
		}
		const answer = await (await fetch($url, {credentials: 'same-origin'})).json();
		if (!answer.html) {
			return;
		}
		await Promise.all(answer.stylesheets.map((url) => new Promise((resolve) => {
			const link = Object.assign(document.createElement('link'), {rel: 'stylesheet', href: url, onload: resolve, onerror: resolve});
			document.head.append(link);
		})));
		document.body.insertAdjacentHTML('beforeend', answer.html);
		const panel = document.querySelector('.chatadvisor-panel');
		panel.dataset.chatadvisorAdded = '';
		panel.dataset.chatadvisorPageContext = `The visitor is on the website's page "\${document.title}" (\${location.origin}\${location.pathname}).`;
		if (document.readyState !== 'complete') {
			await new Promise((resolve) => window.addEventListener('load', resolve, {once: true}));
		}
		if (typeof window.cbrequire === 'function') {
			window.cbrequire(['cbj'], (cbj) => cbj(document).trigger('cbViewInjected'));
		}
		else if (!document.querySelector('#cb-app-config')) {
			const loader = document.createElement('script');
			loader.textContent = answer.loader;
			document.head.append(loader);
		}
	}
	catch (error) {
		console.warn('The product advisor could not be loaded on this page.', error);
	}
});
JS;
    }

    /**
     * Puts the map of the scripts' names into the page.
     */
    protected function addScriptNames(): void
    {
        ConfigboxViewHelper::addScriptModuleMap();
    }

    /**
     * @return string The address that answers with the panel
     */
    protected function getPanelUrl(): string
    {
        return TraceValues::text(KLink::getEndpointUrl('chatadvisor', 'getPagePanel', false));
    }
}
