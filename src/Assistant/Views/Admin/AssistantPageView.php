<?php

namespace Rovexo\CbxCore\Assistant\Views\Admin;

use ConfigboxAgentAccess;
use ConfigboxAssistantApp;
use ConfigboxAssistantPages;
use ConfigboxBackOfficeAccounts;
use ConfigboxCommerce2ManagerScope;
use KenedoPlatform;
use Rovexo\CbxCore\Assistant\Views\Admin\AssistantPageView as ConfigboxViewAdminassistantpage;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function count;

/**
 * A page under "AI Assistant" (ConfigboxAssistantPages): what an assistant is for, whether everything is ready, how to
 * connect and use it.
 *
 * TEMPLATE PARTS (each overridable in the customization folder, templates/adminassistantpage/<part>.php):
 *   default       title, lead, and the sections of the page in their order
 *   ways          the ways to use it, as cards
 *   checks        "Is everything ready?"
 *   connect       connecting one's own Claude app; contains guide
 *   apps          the administrator's connected apps
 *   steps         how it is used
 *   examples      sentences to copy
 *   customers     how a customer connects their own AI app
 *   facts         good to know
 *   guide         the ways to connect as tabs; the window of the assistant's panel (adminassistant, connectapp) shows it too
 *   connector     what to enter in Claude's window "Add custom connector"
 *   links         the links and buttons of a way, a check or a step
 */
#[LegacyName('ConfigboxViewAdminassistantpage')]
class AssistantPageView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminassistantpage';

	public $component = 'com_configbox';
	public $controllerName = 'adminbackendassistant';

	/** @var string One of ConfigboxAssistantPages::PAGES */
	public $pageId = ConfigboxAssistantPages::BACKEND;

	/** @var array ConfigboxAssistantPages::getPage() */
	public $page = array();

	/** @var array[] Part links: what to show */
	public $links = array();

	/** @var bool Whether this administrator may connect their own app */
	public $mayConnect = false;

	/** @var int How many apps they have connected */
	public $appCount = 0;

	/** @var string Part guide: before its ids, as the page and the window can be there at the same time */
	public $guideId = 'page';

	/** @var string Part guide: the way shown first */
	public $firstWay = 'claude';

	/** @var string The buttons' looks: the panel's or the page's */
	public $buttonClass = 'btn btn-outline-secondary btn-sm';

	/** @var array{url: string, name: string, signIn: string} Part connector */
	public $connector = array('url' => '', 'name' => '', 'signIn' => '');

	/** @var string Part customers: the page in the shop where a customer finds the steps */
	public $customerPageUrl = '';

	/** @var string Part customers: the steps as a message */
	public $customerMessage = '';

	/**
	 * @param string $pageId
	 * @return $this
	 */
	function setPage($pageId) {
		$this->pageId = $pageId;
		$this->controllerName = ConfigboxAssistantPages::PAGES[$pageId];
		return $this;
	}

	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return ConfigboxAssistantPages::getTitle($this->pageId);
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/assistantapp.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/assistantpage.css';
		return $urls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/assistantpage::initEach';
		return $calls;
	}

	function prepareTemplateVars() {

		$userId = ConfigboxBackOfficeAccounts::getCurrentUserId();

		$this->page = ConfigboxAssistantPages::getPage($this->pageId);
		$this->mayConnect = ConfigboxCommerce2ManagerScope::isRestricted() == false && ConfigboxAssistantApp::mayConnect($userId);
		$this->appCount = $this->mayConnect ? count(ConfigboxAssistantApp::getConnections($userId)) : 0;

		// A connector needs a public address; Claude Code on this computer does not
		foreach ($this->page['checks'] as $check) {
			if ($check['key'] === 'address' && $check['state'] !== ConfigboxAssistantPages::STATE_OK) {
				$this->firstWay = 'ask';
			}
		}

		if ($this->pageId === ConfigboxAssistantPages::SHOP) {
			$this->customerPageUrl = ConfigboxAgentAccess::getPageUrl();
			$this->customerMessage = KText::sprintf(KText::_('ASSISTANT_PAGE_CUSTOMER_MESSAGE', 'You can use our shop from your own AI app. In Claude: Plugins › Add › custom connector. Server URL: %1$s – Sign-in method: OAuth. Press Add, then Connect, and sign in with your account of our shop. All the steps: %2$s'), ConfigboxAgentAccess::getMcpUrl(), $this->customerPageUrl);
		}
	}

	/**
	 * @param array[] $links
	 * @return string
	 */
	protected function getLinksHtml($links) {
		$this->links = (array) $links;
		return $this->links ? $this->getViewOutput('links') : '';
	}

	/** The part guide for the window in the assistant's panel, in the panel's looks. */
	function renderGuideForPanel() {
		$this->guideId = 'window';
		$this->buttonClass = 'cb-assistant-btn cb-assistant-btn-outline cb-assistant-btn-sm';
		$this->renderView('guide');
	}

	/**
	 * What an administrator enters in Claude to connect to the back office.
	 *
	 * @return array
	 */
	protected function getBackOfficeConnector() {
		return array(
			'url'    => ConfigboxAssistantApp::getResourceUri(),
			'name'   => ConfigboxAssistantApp::getServerName(),
			'signIn' => KText::_('ASSISTANT_APP_FIELD_SIGN_IN_TEXT', 'You sign in with your own account; there is no key to paste.'),
		);
	}

}
