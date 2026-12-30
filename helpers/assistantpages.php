<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The three pages under "AI Assistant" that say what an assistant is for, whether everything it needs is there, and how
 * to connect and use it: the back office's, the product builder's and the shop's.
 *
 * A page is data (getPage()); views/adminassistantpage draws it, one template part per section. A store changes any of it
 * with the event onConfigboxGetAssistantPage(array &$page, string $id): a check of its own, other examples, another
 * order, or a section of its own, which is a name in `sections` with the part
 * templates/adminassistantpage/<name>.php in the customization folder.
 *
 * @see docs/customization/com_configbox_back_office_assistant.md
 */
class ConfigboxAssistantPages {

	const BACKEND = 'backend';
	const BUILDER = 'builder';
	const SHOP = 'shop';

	/** Page id => its controller */
	const PAGES = array(
		self::BACKEND => 'adminbackendassistant',
		self::BUILDER => 'adminbuilderassistant',
		self::SHOP    => 'adminshopassistant',
	);

	/** In order; needed, and not there; good to have, and not there */
	const STATE_OK = 'ok';
	const STATE_MISSING = 'missing';
	const STATE_NOTE = 'note';

	const EVENT = 'onConfigboxGetAssistantPage';

	/** So many products without a description are named */
	const NAMED_PRODUCTS = 5;

	/**
	 * @param string $id One of PAGES
	 * @return array{
	 *   title: string, lead: string,
	 *   sections: string[],            the template parts, in order
	 *   ways: array[],                 icon, title, text, note, isOwnApp, links
	 *   checks: array[],               key, state (STATE_*), title, text, links
	 *   steps: array{title: string, lead: string, items: array[]},  items: title, text, example, links
	 *   examples: string[],
	 *   facts: array[],                icon, title, text
	 *   isReady: bool                  whether nothing that is needed is missing
	 * } A link is array(label, url) and optionally isPrimary, isNewTab, hook (a class for a script)
	 */
	public static function getPage($id) {

		switch ($id) {
			case self::BUILDER: $page = static::getBuilderPage(); break;
			case self::SHOP:    $page = static::getShopPage(); break;
			default:            $page = static::getBackendPage();
		}

		KenedoObserver::triggerEvent(self::EVENT, array(&$page, $id));

		$page['isReady'] = in_array(self::STATE_MISSING, array_column($page['checks'], 'state'), true) == false;

		return $page;
	}

	/**
	 * @param string $id
	 * @return string The page's title, also its entry in the menu
	 */
	public static function getTitle($id) {
		switch ($id) {
			case self::BUILDER: return KText::_('ASSISTANT_PAGE_BUILDER', 'Product builder assistant');
			case self::SHOP:    return KText::_('ASSISTANT_PAGE_SHOP', 'Shop assistant');
			default:            return KText::_('ASSISTANT_PAGE_BACKEND', 'Backend assistant');
		}
	}

	/**
	 * @param string $id
	 * @return string The page's link before routing
	 */
	public static function getLink($id) {
		return 'index.php?option=com_configbox&controller='.self::PAGES[$id];
	}

	/**
	 * The way into the builder on the storefront, for whoever is signed in to the back office.
	 *
	 * @param int $productId 0 for the shop's start page
	 * @return string Before routing
	 */
	public static function getOpenBuilderLink($productId = 0) {
		return self::getLink(self::BUILDER).'&task=openBuilder'.($productId ? '&id='.(int) $productId : '');
	}

	// ---- The pages -----------------------------------------------------------------------------------------------

	/** @return array */
	protected static function getBackendPage() {

		return array(
			'title'    => self::getTitle(self::BACKEND),
			'lead'     => KText::_('ASSISTANT_PAGE_BACKEND_LEAD', 'It builds products, changes prices and texts, sets up your store and looks things up, while you watch. You talk to it in your own Claude app, or in the chat panel at the side of every CBX screen.'),
			'sections' => array('ways', 'checks', 'connect', 'apps', 'steps', 'examples', 'facts'),
			'ways'     => self::getAdministratorWays(KText::_('ASSISTANT_PAGE_OWN_APP_TEXT', 'You type in Claude. It does the work here, and this screen follows: it opens pages, scrolls and refreshes them.')),
			'checks'   => array_merge(self::getOwnAppChecks(), array(self::checkPanel())),
			'steps'    => array(
				'title' => KText::_('ASSISTANT_PAGE_USE_PANEL', 'How to use the chat panel'),
				'lead'  => '',
				'items' => array(
					array('title' => KText::_('ASSISTANT_PAGE_PANEL_OPEN', 'Open it at the bottom right'), 'text' => KText::_('ASSISTANT_PAGE_PANEL_OPEN_TEXT', 'Click “Ask the assistant”, or press Ctrl and / together. It stays open while you move around the back office.')),
					array('title' => KText::_('ASSISTANT_PAGE_PANEL_SAY', 'Say what you want in your own words'), 'text' => KText::_('ASSISTANT_PAGE_PANEL_SAY_TEXT', 'It sees the screen you are on, so “this product” or “this field” is enough. You can add pictures and documents.')),
					array('title' => KText::_('ASSISTANT_PAGE_PANEL_CHECK', 'Look at what it changed'), 'text' => KText::_('ASSISTANT_PAGE_PANEL_CHECK_TEXT', '“What I changed” lists every change with a link. “Undo all” takes them back.')),
				),
			),
			'examples' => array(
				KText::_('ASSISTANT_PAGE_SAY_BENCH', 'Add a garden bench in three kinds of wood to my store'),
				KText::_('ASSISTANT_PAGE_SAY_PRICES', 'Raise all prices of the shelf by 4 percent'),
				KText::_('ASSISTANT_PAGE_SAY_WHY', 'Why can nobody choose oak with a length of 3 metres?'),
				KText::_('ASSISTANT_PAGE_SAY_QUOTES', 'Show me which quotes are still open'),
			),
			'facts'    => array_merge(array(self::getFollowFact()), self::getControlFacts()),
		);
	}

	/** @return array */
	protected static function getBuilderPage() {

		$open = array('label' => KText::_('BUILDER_OPEN', 'Open the builder'), 'url' => KLink::getRoute(self::getOpenBuilderLink(), false), 'isPrimary' => true, 'isNewTab' => true);
		$canBuild = ConfigboxBuilderSession::mayBuild(ConfigboxBackOfficeAccounts::getCurrentUserId());
		$bring = KText::_('ASSISTANT_PAGE_SAY_BRING', 'Take me to the product builder');

		return array(
			'title'    => self::getTitle(self::BUILDER),
			'lead'     => KText::_('ASSISTANT_PAGE_BUILDER_LEAD', 'It builds products on the real pages of your shop: you say what you need, and the questions, answers, prices and pictures appear in front of you. Visitors see new products only when you release them.'),
			'sections' => array('checks', 'steps', 'ways', 'connect', 'apps', 'examples', 'facts'),
			'ways'     => self::getAdministratorWays(KText::_('ASSISTANT_PAGE_OWN_APP_BUILDER_TEXT', 'You type in Claude. It builds, and the shop page follows: it opens the product, moves to the question and shows the new price.')),
			'checks'   => array_merge(self::getOwnAppChecks(), array(self::checkBuilder(), self::checkPanel())),
			'steps'    => array(
				'title' => KText::_('ASSISTANT_PAGE_USE_BUILDER', 'How to get there and build'),
				'lead'  => KText::_('ASSISTANT_PAGE_USE_BUILDER_LEAD', 'Claude can take you there and lead you through the shop, or you go there yourself.'),
				'items' => array(
					array('title' => KText::_('ASSISTANT_PAGE_BUILD_BRING', 'Let Claude take you there'), 'text' => KText::_('ASSISTANT_PAGE_BUILD_BRING_TEXT', 'Keep this back office open next to Claude and write the message below. This tab changes to your shop, with the builder open. Name a product to go straight to it.'), 'example' => $bring),
					array('title' => KText::_('ASSISTANT_PAGE_BUILD_YOURSELF', 'Or open it yourself'), 'text' => KText::_('ASSISTANT_PAGE_BUILD_YOURSELF_TEXT', 'The same button is at the top of the chat panel.'), 'links' => $canBuild ? array($open) : array()),
					array('title' => KText::_('ASSISTANT_PAGE_BUILD_SAY', 'Say what to build'), 'text' => KText::_('ASSISTANT_PAGE_BUILD_SAY_TEXT', 'In Claude, or in the panel next to the page. The page goes where the work is, so you see each question and price as your customers will.')),
					array('title' => KText::_('ASSISTANT_PAGE_BUILD_POINT', 'Point at what you mean'), 'text' => KText::_('ASSISTANT_PAGE_BUILD_POINT_TEXT', 'Press “Point at it” in the bar at the top and click a question, an answer or a picture. Then write, for example, “this is too expensive”. The assistant knows what you clicked.')),
					array('title' => KText::_('ASSISTANT_PAGE_BUILD_RELEASE', 'Try it, then release it'), 'text' => KText::_('ASSISTANT_PAGE_BUILD_RELEASE_TEXT', 'Press “Try it” to use the page like a visitor. “Release” checks the product and shows it to everybody. A public product can be changed as a hidden working copy.')),
					array('title' => KText::_('ASSISTANT_PAGE_BUILD_BACK', 'Go back'), 'text' => KText::_('ASSISTANT_PAGE_BUILD_BACK_TEXT', 'Write “Take me back to the back office” to Claude, or close the builder in its bar.')),
				),
			),
			'examples' => array(
				$bring,
				KText::_('ASSISTANT_PAGE_SAY_BUILD', 'Build a workbench with three widths and two kinds of wood'),
				KText::_('ASSISTANT_PAGE_SAY_LAYOUT', 'Which page layout suits this product? Show it to me.'),
				KText::_('ASSISTANT_PAGE_SAY_CHECK', 'Is this product ready for my customers?'),
			),
			'facts'    => array_merge(array(array('icon' => 'eye', 'title' => KText::_('ASSISTANT_PAGE_FACT_HIDDEN', 'New things stay hidden'), 'text' => KText::_('ASSISTANT_PAGE_FACT_HIDDEN_TEXT', 'What is added in the builder is seen by you alone until you release it. Changes to something that is already public show at once, unless you work on a copy.'))), self::getControlFacts()),
		);
	}

	/** @return array */
	protected static function getShopPage() {

		$mayEdit = ConfigboxBackOfficePermissions::canEditSettings();

		return array(
			'title'    => self::getTitle(self::SHOP),
			'lead'     => KText::_('ASSISTANT_PAGE_SHOP_LEAD', 'It helps your customers: it explains products, chooses answers for them and gets them to the cart or a quote. They use the chat in your shop, or their own AI app.'),
			'sections' => array('ways', 'checks', 'steps', 'customers', 'facts'),
			'ways'     => array(
				array(
					'icon'  => 'sparkle',
					'title' => KText::_('ASSISTANT_PAGE_SHOP_CHAT', 'The chat in your shop'),
					'text'  => KText::_('ASSISTANT_PAGE_SHOP_CHAT_TEXT', 'Every visitor can ask in their own words. The assistant answers from your product data and fills in the configurator.'),
					'note'  => KText::_('ASSISTANT_PAGE_NEEDS_KEY', 'Needs a key from an AI provider, who bills the store by use.'),
					'links' => array_filter(array(
						array('label' => KText::_('ASSISTANT_PAGE_OPEN_SHOP', 'Open the shop and try it'), 'url' => ConfigboxAgentAccessMail::storefrontUrl('index.php?option=com_configbox&view=productlist'), 'isNewTab' => true, 'isPrimary' => true),
						$mayEdit ? self::settingsLink('ai_start', KText::_('Settings')) : null,
					)),
				),
				array(
					'icon'     => 'terminal',
					'isOwnApp' => true,
					'title'    => KText::_('ASSISTANT_PAGE_CUSTOMER_APP', 'The customer’s own AI app'),
					'text'     => KText::_('ASSISTANT_PAGE_CUSTOMER_APP_TEXT', 'Your customer types in Claude or another AI app. It looks up products and prices, configures and prepares quotes in your shop with their account.'),
					'note'     => KText::_('ASSISTANT_PAGE_CUSTOMER_PAYS', 'Runs on the customer’s own subscription. The store pays nothing for the AI.'),
					'links'    => $mayEdit ? array(self::settingsLink('agent_start', KText::_('Settings'))) : array(),
				),
			),
			'checks'   => array_values(array_filter(array(
				self::checkLicence(),
				self::checkShopChat(),
				self::checkShopKey(),
				self::checkCustomerApps(),
				self::checkAddress(false),
				self::checkDescriptions(),
			))),
			'steps'    => array(
				'title' => KText::_('ASSISTANT_PAGE_USE_SHOP', 'How visitors use the chat'),
				'lead'  => '',
				'items' => array(
					array('title' => KText::_('ASSISTANT_PAGE_SHOP_OPEN', 'They press the round button in the corner'), 'text' => KText::_('ASSISTANT_PAGE_SHOP_OPEN_TEXT', 'It is on configurator pages and in the cart, and on product lists when the product finder is on.')),
					array('title' => KText::_('ASSISTANT_PAGE_SHOP_SAY', 'They say what they need'), 'text' => KText::_('ASSISTANT_PAGE_SHOP_SAY_TEXT', 'For example: “I need a workbench for a garage, 2 metres wide, up to 800 euros.”')),
					array('title' => KText::_('ASSISTANT_PAGE_SHOP_SEE', 'The assistant chooses and shows it'), 'text' => KText::_('ASSISTANT_PAGE_SHOP_SEE_TEXT', 'The page moves along. Prices come from your store’s calculation, never from the AI.')),
				),
			),
			'examples' => array(),
			'facts'    => array(
				array('icon' => 'shield', 'title' => KText::_('ASSISTANT_PAGE_FACT_RULES', 'Your rules and prices apply'), 'text' => KText::_('ASSISTANT_PAGE_FACT_RULES_TEXT', 'Every step goes through your configurator. An assistant cannot choose what a customer cannot choose.')),
				array('icon' => 'user', 'title' => KText::_('ASSISTANT_PAGE_FACT_ACCOUNT', 'It works with the customer’s account'), 'text' => KText::_('ASSISTANT_PAGE_FACT_ACCOUNT_TEXT', 'An own AI app sees and does what its customer allowed, and never sees a password.')),
				array('icon' => 'check', 'title' => KText::_('ASSISTANT_PAGE_FACT_ORDERS', 'You decide about orders'), 'text' => KText::_('ASSISTANT_PAGE_FACT_ORDERS_TEXT', 'Let orders of AI apps through, or hold them until you approve them. That is in the settings.')),
				array('icon' => 'history', 'title' => KText::_('ASSISTANT_PAGE_FACT_LOG', 'You see what assistants did'), 'text' => KText::_('ASSISTANT_PAGE_FACT_LOG_TEXT', 'Under Agent activity, and in Conversations for the chat.')),
			),
		);
	}

	// ---- What the back office's and the builder's page share ----------------------------------------------------------

	/**
	 * @param string $appText What the administrator's own app does here
	 * @return array[]
	 */
	protected static function getAdministratorWays($appText) {

		$panel = array();

		if (ConfigboxAdminAssistantHelper::isOffered()) {
			$panel[] = array('label' => KText::_('ASSISTANT_PAGE_OPEN_PANEL', 'Open the panel'), 'url' => '', 'hook' => 'cb-assistant-page-open-panel');
		}

		return array(
			array(
				'icon'     => 'terminal',
				'isOwnApp' => true,
				'title'    => KText::_('ASSISTANT_PAGE_OWN_APP', 'Your own Claude app'),
				'text'     => $appText,
				'note'     => KText::_('ASSISTANT_PAGE_OWN_APP_NOTE', 'All the AI runs on your own Claude subscription. The store pays nothing and needs no key.'),
				'links'    => ConfigboxAssistantApp::mayConnect(ConfigboxBackOfficeAccounts::getCurrentUserId())
					? array(array('label' => KText::_('ASSISTANT_PAGE_SHOW_CONNECT', 'Show me how to connect'), 'url' => '', 'isPrimary' => true, 'hook' => 'cb-assistant-page-show-connect')) : array(),
			),
			array(
				'icon'  => 'sparkle',
				'title' => KText::_('ASSISTANT_PAGE_PANEL', 'The chat panel'),
				'text'  => KText::_('ASSISTANT_PAGE_PANEL_TEXT', 'You type in the panel at the side. It sees the page you are on.'),
				'note'  => KText::_('ASSISTANT_PAGE_NEEDS_KEY', 'Needs a key from an AI provider, who bills the store by use.'),
				'links' => $panel,
			),
		);
	}

	/** @return array */
	protected static function getFollowFact() {
		return array('icon' => 'eye', 'title' => KText::_('ASSISTANT_PAGE_FACT_FOLLOW', 'Your screen follows'), 'text' => KText::_('ASSISTANT_PAGE_FACT_FOLLOW_TEXT', 'It opens what it works on and points at it. Turn off “Follow along” in the panel to stay where you are.'));
	}

	/** @return array[] */
	protected static function getControlFacts() {
		return array(
			array('icon' => 'pause', 'title' => KText::_('ASSISTANT_PAGE_FACT_STOP', 'You can stop it'), 'text' => KText::_('ASSISTANT_PAGE_FACT_STOP_TEXT', 'Pause or disconnect your app here or in the panel. It stops at its next step.')),
			array('icon' => 'undo', 'title' => KText::_('ASSISTANT_PAGE_FACT_UNDO', 'You can undo it'), 'text' => KText::_('ASSISTANT_PAGE_FACT_UNDO_TEXT', 'A copy of a product is kept before its first change. “Undo all” in the panel takes back what was changed.')),
			array('icon' => 'user', 'title' => KText::_('ASSISTANT_PAGE_FACT_RIGHTS', 'It has your rights'), 'text' => KText::_('ASSISTANT_PAGE_FACT_RIGHTS_TEXT', 'What your account may not open or change, it may not either.')),
		);
	}

	// ---- The checks --------------------------------------------------------------------------------------------------

	/**
	 * @param string  $key
	 * @param string  $state STATE_*
	 * @param string  $title
	 * @param string  $text
	 * @param array[] $links
	 * @return array
	 */
	protected static function check($key, $state, $title, $text, array $links = array()) {
		return array('key' => $key, 'state' => $state, 'title' => $title, 'text' => $text, 'links' => array_values(array_filter($links)));
	}

	/**
	 * @param string $group The group of the settings to unfold
	 * @param string $label
	 * @return array|null null for somebody who may not change the settings
	 */
	protected static function settingsLink($group, $label = '') {

		if (ConfigboxBackOfficePermissions::canEditSettings() == false) {
			return null;
		}

		return array('label' => ($label !== '') ? $label : KText::_('SETUP_CHECK_OPEN_SETTING', 'Open the setting'), 'url' => ConfigboxCommerce2SettingsFields::getSettingsLink($group));
	}

	/** @return string For somebody who cannot follow a link to the settings */
	protected static function getAskText() {
		return ConfigboxBackOfficePermissions::canEditSettings() ? '' : ' '.KText::_('ASSISTANT_PAGE_ASK', 'Ask somebody who may change the settings.');
	}

	/** @return array[] What an administrator's own app needs */
	protected static function getOwnAppChecks() {

		$checks = array(self::checkLicence());

		// Without the add-on nothing else can be put right yet
		if ($checks[0]['state'] !== self::STATE_OK) {
			return $checks;
		}

		if (\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Platform\HostUsers::class)->canActAsUser() == false) {
			$checks[] = self::check('platform', self::STATE_MISSING, KText::_('ASSISTANT_PAGE_PLATFORM_MISSING', 'Not available on this platform yet'), KText::_('ASSISTANT_PAGE_PLATFORM_MISSING_TEXT', 'Connecting your own Claude app does not work here yet. The chat panel does.'));
			return $checks;
		}

		$checks[] = ConfigboxAdminAssistantHelper::getSettings()['appsAllowed']
			? self::check('own-app', self::STATE_OK, KText::_('ASSISTANT_PAGE_APPS_ON', 'You may connect your own Claude app'), KText::_('ASSISTANT_PAGE_APPS_ON_TEXT', 'Everybody with access to this back office may connect one.'), array(self::settingsLink('ai_admin_apps_start', KText::_('ASSISTANT_PAGE_CHANGE', 'Change'))))
			: self::check('own-app', self::STATE_MISSING, KText::_('ASSISTANT_PAGE_APPS_OFF', 'Connecting your own Claude app is switched off'), KText::_('ASSISTANT_PAGE_APPS_OFF_TEXT', 'Switch it on in the settings.').self::getAskText(), array(self::settingsLink('ai_admin_apps_start')));

		$checks[] = self::checkAddress(true);

		return $checks;
	}

	/** @return array */
	protected static function checkLicence() {

		$addon = ConfigboxLicense::ADDON_AI;
		$name = ConfigboxLicense::getAddonName($addon);

		if (ConfigboxLicense::has($addon)) {
			$listed = ConfigboxLicense::getAddon($addon);
			$until = $listed ? ConfigboxLicense::formatDate($listed['endsAt']) : '';
			return self::check('licence', self::STATE_OK, KText::sprintf(KText::_('ASSISTANT_PAGE_LICENCE_OK', 'Add-on “%s”'), $name),
				($until !== '') ? KText::sprintf(KText::_('ASSISTANT_PAGE_LICENCE_UNTIL', 'In your licence until %s.'), $until) : KText::_('ASSISTANT_PAGE_LICENCE_IN', 'In your licence.'));
		}

		$links = array();
		$canPreview = ConfigboxLicense::canPreview($addon);

		if (ConfigboxBackOfficePermissions::canEditSettings()) {
			$url = ConfigboxLicense::getOrderUrl($addon, $canPreview ? 'preview' : 'order');
			$links[] = ($url !== '')
				? array('label' => $canPreview ? KText::_('LICENCE_BUTTON_TRY_FREE', 'Try free for 4 weeks') : str_replace('{addon}', $name, KText::_('LICENCE_BUTTON_ORDER', 'Order {addon}')), 'url' => $url, 'isPrimary' => true, 'isNewTab' => true)
				: array('label' => KText::_('ASSISTANT_PAGE_LICENCE_OPEN', 'Open the licence page'), 'url' => ConfigboxLicense::getLicenceScreenLink());
		}

		return self::check('licence', self::STATE_MISSING, KText::sprintf(KText::_('ASSISTANT_PAGE_LICENCE_MISSING', 'Your licence does not have the add-on “%s”'), $name),
			($canPreview ? KText::_('LICENCE_NOTICE_NOT_LICENSED_TEXT_PREVIEW', 'Add it to your licence to use it here. You can also try it free for 4 weeks.') : KText::_('LICENCE_NOTICE_NOT_LICENSED_TEXT', 'Add it to your licence to use it here.')).self::getAskText(), $links);
	}

	/**
	 * Whether the Claude app, whose connectors work from Anthropic's servers, can get here. A look at the address only:
	 * a firewall or a password in front of the site is not seen.
	 *
	 * @param bool $isBackOffice
	 * @return array
	 */
	protected static function checkAddress($isBackOffice) {

		$url = ConfigboxOauthHelper::getIssuer();
		$host = (string) parse_url($url, PHP_URL_HOST);

		if (parse_url($url, PHP_URL_SCHEME) === 'https' && self::isPublicHost($host)) {
			return self::check('address', self::STATE_OK, KText::_('ASSISTANT_PAGE_ADDRESS_OK', 'Your store has a public address'), KText::sprintf(KText::_('ASSISTANT_PAGE_ADDRESS_OK_TEXT', 'AI apps connect to %s from the internet. If the site asks for a password before it opens, they cannot.'), $host));
		}

		return self::check('address', self::STATE_NOTE, KText::sprintf(KText::_('ASSISTANT_PAGE_ADDRESS_LOCAL', '%s cannot be reached from the internet'), $host),
			$isBackOffice
				? KText::_('ASSISTANT_PAGE_ADDRESS_LOCAL_TEXT', 'A connector in the Claude app needs a public address with https. Claude Code on this computer works without one: use “Claude Code” or “Terminal” below.')
				: KText::_('ASSISTANT_PAGE_ADDRESS_LOCAL_SHOP', 'Customers’ AI apps need a public address with https. The chat in your shop works without one.'));
	}

	/**
	 * @param string $host
	 * @return bool
	 */
	protected static function isPublicHost($host) {

		$addresses = filter_var($host, FILTER_VALIDATE_IP) ? array($host) : (array) @gethostbynamel($host);

		foreach ($addresses as $address) {
			if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) == false) {
				return false;
			}
		}

		return count(array_filter($addresses)) > 0;
	}

	/** @return array The chat panel: good to have next to an own app, so never needed */
	protected static function checkPanel() {

		if (ConfigboxLicense::has(ConfigboxLicense::ADDON_AI) == false) {
			return self::check('panel', self::STATE_NOTE, KText::_('ASSISTANT_PAGE_PANEL_OFF', 'The chat panel does not answer yet'), KText::_('ASSISTANT_PAGE_PANEL_ADDON', 'It needs the add-on first.'));
		}

		if (ConfigboxAdminAssistantHelper::isConfigured()) {
			return self::check('panel', self::STATE_OK, KText::_('ASSISTANT_PAGE_PANEL_ON', 'The chat panel is ready'), ConfigboxAdminAssistantHelper::getModelLabel(), array(self::settingsLink('ai_admin_start', KText::_('ASSISTANT_PAGE_CHANGE', 'Change'))));
		}

		$hasKey = ConfigboxAiGateway::isUsable(ConfigboxAdminAssistantHelper::getSettings()['model']);

		return self::check('panel', self::STATE_NOTE, KText::_('ASSISTANT_PAGE_PANEL_OFF', 'The chat panel does not answer yet'),
			($hasKey ? KText::_('ASSISTANT_PAGE_PANEL_SWITCH', 'It is switched off.') : KText::_('ASSISTANT_PAGE_PANEL_KEY', 'It has no key from an AI provider.')).' '.KText::_('ASSISTANT_PAGE_PANEL_OPTIONAL', 'Your own Claude app works without it.'),
			array(self::settingsLink($hasKey ? 'ai_admin_start' : 'ai_providers_start')));
	}

	/** @return array */
	protected static function checkBuilder() {

		$userId = ConfigboxBackOfficeAccounts::getCurrentUserId();

		if (ConfigboxBuilderSession::mayBuild($userId)) {
			return self::check('builder', self::STATE_OK, KText::_('ASSISTANT_PAGE_BUILDER_READY', 'You can open the builder'), KText::_('ASSISTANT_PAGE_BUILDER_READY_TEXT', 'An assistant is there to build with you.'));
		}

		if (ConfigboxBuilderSession::isOffered() == false) {
			return self::check('builder', self::STATE_MISSING, KText::_('ASSISTANT_PAGE_BUILDER_NONE', 'The builder is not available on this platform yet'), '');
		}

		return self::check('builder', self::STATE_NOTE, KText::_('ASSISTANT_PAGE_BUILDER_WAITS', 'Nobody is there to build with you yet'), KText::_('ASSISTANT_PAGE_BUILDER_WAITS_TEXT', 'The builder opens as soon as your own Claude app is connected or the chat panel is ready.'));
	}

	/** @return array|null */
	protected static function checkShopChat() {

		if (ConfigboxLicense::has(ConfigboxLicense::ADDON_AI) == false) {
			return null;
		}

		$settings = ConfigboxChatAdvisorHelper::getSettings();

		if (!$settings['enabled'] && !$settings['catalogEnabled']) {
			return self::check('shop-chat', self::STATE_NOTE, KText::_('ASSISTANT_PAGE_CHAT_OFF', 'The chat in the shop is switched off'), KText::_('ASSISTANT_PAGE_CHAT_OFF_TEXT', 'Visitors see no button for it.').self::getAskText(), array(self::settingsLink('ai_start')));
		}

		if ($settings['enabled'] && $settings['catalogEnabled']) {
			$text = KText::_('ASSISTANT_PAGE_CHAT_BOTH', 'In the configurator and on product lists.');
		}
		else {
			$text = $settings['enabled'] ? KText::_('ASSISTANT_PAGE_CHAT_CONFIGURATOR', 'In the configurator. The product finder on product lists is off.') : KText::_('ASSISTANT_PAGE_CHAT_LISTS', 'On product lists. In the configurator it is off.');
		}

		return self::check('shop-chat', self::STATE_OK, KText::_('ASSISTANT_PAGE_CHAT_ON', 'The chat in the shop is switched on'), $text, array(self::settingsLink('ai_start', KText::_('ASSISTANT_PAGE_CHANGE', 'Change'))));
	}

	/** @return array|null */
	protected static function checkShopKey() {

		$settings = ConfigboxChatAdvisorHelper::getSettings();
		$isOn = $settings['enabled'] || $settings['catalogEnabled'];

		if (ConfigboxLicense::has(ConfigboxLicense::ADDON_AI) == false || $isOn == false) {
			return null;
		}

		$route = ConfigboxAiModels::resolve($settings['model']);
		$name = $route ? $route['model']['label'].' · '.$route['provider']['name'] : (string) $settings['model'];

		return ConfigboxAiGateway::isUsable($settings['model'])
			? self::check('shop-key', self::STATE_OK, KText::_('ASSISTANT_PAGE_KEY_OK', 'The chat has a key from an AI provider'), $name, array(self::settingsLink('ai_providers_start', KText::_('ASSISTANT_PAGE_CHANGE', 'Change'))))
			: self::check('shop-key', self::STATE_MISSING, KText::_('ASSISTANT_PAGE_KEY_MISSING', 'The chat has no key from its AI provider'), KText::sprintf(KText::_('ASSISTANT_PAGE_KEY_MISSING_TEXT', 'It uses %s. Without the key visitors do not see the chat.'), $name).self::getAskText(), array(self::settingsLink('ai_providers_start')));
	}

	/** @return array|null */
	protected static function checkCustomerApps() {

		if (ConfigboxLicense::has(ConfigboxLicense::ADDON_AI) == false) {
			return null;
		}

		if (ConfigboxStorefrontMcpHelper::isEnabled() == false) {
			return self::check('customer-apps', self::STATE_NOTE, KText::_('ASSISTANT_PAGE_CUSTOMERS_OFF', 'Customers cannot connect their own AI app'), KText::_('ASSISTANT_PAGE_CUSTOMERS_OFF_TEXT', 'This is switched off in the settings.').self::getAskText(), array(self::settingsLink('agent_start')));
		}

		$modes = ConfigboxAgentAccess::getModes();
		$parts = array();

		foreach (ConfigboxAgentAccess::getKinds() as $kind => $label) {
			$parts[] = $label.': '.$modes[ConfigboxAgentAccess::getModeFor($kind)];
		}

		return self::check('customer-apps', self::STATE_OK, KText::_('ASSISTANT_PAGE_CUSTOMERS_ON', 'Customers may connect their own AI app'), implode(' · ', $parts), array(self::settingsLink('agent_start', KText::_('ASSISTANT_PAGE_CHANGE', 'Change'))));
	}

	/** @return array|null Assistants answer from the product data: public products that say nothing about themselves */
	protected static function checkDescriptions() {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT p.`id` FROM `#__cbx_products` AS p
			WHERE p.`published` = '1' AND NOT EXISTS (
				SELECT 1 FROM `#__cbx_strings` AS s WHERE s.`type` IN (11, 24) AND s.`key` = p.`id` AND TRIM(s.`text`) != ''
			)
			ORDER BY p.`id`", array());
		$ids = (array) $db->loadResultList();

		if (count($ids) === 0) {
			return self::check('descriptions', self::STATE_OK, KText::_('ASSISTANT_PAGE_DESCRIPTIONS_OK', 'Your products have descriptions'), KText::_('ASSISTANT_PAGE_DESCRIPTIONS_WHY', 'Assistants answer from your product data.'));
		}

		$names = array();
		foreach (array_slice($ids, 0, self::NAMED_PRODUCTS) as $productId) {
			$names[] = ConfigboxCacheHelper::getTranslation('#__cbx_strings', 1, (int) $productId);
		}

		return self::check('descriptions', self::STATE_NOTE, KText::sprintf(KText::_('ASSISTANT_PAGE_DESCRIPTIONS_MISSING', 'Products without a description: %s'), count($ids)),
			KText::_('ASSISTANT_PAGE_DESCRIPTIONS_WHY', 'Assistants answer from your product data.').' '.implode(', ', $names).(count($ids) > self::NAMED_PRODUCTS ? ' …' : ''),
			array(array('label' => KText::_('ASSISTANT_PAGE_DESCRIPTIONS_OPEN', 'Open the products'), 'url' => KLink::getRoute('index.php?option=com_configbox&controller=adminproducts', false))));
	}

}
