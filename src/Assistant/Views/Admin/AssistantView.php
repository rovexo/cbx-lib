<?php

namespace Rovexo\CbxCore\Assistant\Views\Admin;

use ConfigboxAdminAssistantHelper;
use ConfigboxAiModels;
use ConfigboxAssistantApp;
use ConfigboxBackOfficeAccounts;
use ConfigboxBackOfficeMap;
use ConfigboxBackOfficePermissions;
use ConfigboxBuilderSession;
use ConfigboxCommerce2ManagerScope;
use ConfigboxComplianceRules;
use ConfigboxSetupStepAihelper;
use ConfigboxSetupStepRegistry;
use ConfigboxStoreHelper;
use KRequest;
use Rovexo\CbxCore\Assistant\Views\Admin\AssistantAppView as ConfigboxViewAdminassistantapp;
use Rovexo\CbxCore\Assistant\Views\Admin\AssistantView as ConfigboxViewAdminassistant;
use Rovexo\CbxCore\Assistant\Views\Admin\SetupAssistantView as ConfigboxViewAdminsetupassistant;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Views\AdminView as ConfigboxViewAdmin;

use function array_keys;
use function array_slice;
use function sprintf;
use function trim;

/**
 * The back-office assistant's panel, in the admin shell and in the builder on the storefront.
 *
 * A subview of ConfigboxViewAdmin, rendered on every back-office screen so a conversation survives
 * moving around the admin - which it has to, because the assistant's own navigation moves the admin
 * around while it works. Its stylesheet and init call are declared on the chrome view, the same way
 * the help drawer's are: the panel lives OUTSIDE `.configbox-ajax-target`, so it is never re-rendered
 * by a screen change and never gets a second chance to load its assets. In the builder,
 * ConfigboxControllerAdminbuilder::getPanel() renders it and configbox/builder starts it.
 *
 * Rendered when ConfigboxAdminAssistantHelper::isOffered(): working, or without a key yet - then the part `connect`
 * offers to connect a provider right in the panel.
 *
 * TEMPLATE PARTS (each overridable in the customization folder, templates/adminassistant/<part>.php):
 *   default      the shell: launcher, window, and the parts below
 *   launcher     the closed state - "Ask the assistant", Ctrl /, the badge
 *   header       avatar, "Assistant", what it sees, the buttons
 *   intro        the empty state: title, lead and the suggestions for the screen ($this->suggestionSets)
 *   choose       no key yet: with their own Claude app, or in this panel (then connect)
 *   connect      no key yet: the provider and the key, or who may connect it
 *   ownapp       the administrator's own Claude app: what it does, Pause, Disconnect, Follow along
 *   connectapp   the window that connects it
 *   history      the conversations, with search
 *   composer     the context chip, the box, the footer
 *   cards        <template>s the script fills: live activity, changes, draft, errors, paused, proposal frame
 *   icons        the icon set, as <template> the script takes icons from
 *
 * @see ConfigboxAdminAssistantHelper
 * @see ConfigboxViewAdmin  the chrome that renders this and carries its assets
 * @see assets/javascript/adminassistant.js
 */
#[LegacyName('ConfigboxViewAdminassistant')]
class AssistantView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminassistant';

	/** @var string The admin screen the panel is sitting on - the request's controller. */
	public $screen = '';

	/** @var bool Whether navigation the assistant asks for is applied without the admin clicking. */
	public $followAlong = true;

	/**
	 * @var array|null How this back office writes its addresses (ConfigboxBackOfficeMap::getAddressForm()), for the
	 * template's data-cb-backoffice-address: the panel reads links with it (assets/javascript/backofficeaddress.js).
	 */
	public $backOfficeAddress = null;

	/** @var bool Whether the panel stands in the builder on the storefront */
	public $isInBuilder = false;

	/** @var string In the builder: the administrator's colour scheme for the panel, light, dark or auto */
	public $builderScheme = 'auto';

	/** @var int The product the builder is on, 0 elsewhere */
	public $builderProductId = 0;


	/** @var bool Whether the assistant has a working key (false: the part connect shows) */
	public $isConnected = true;

	/** @var bool Whether this administrator may connect a provider (change the settings) */
	public $mayConnect = false;

	/** @var bool Whether this administrator may connect their own Claude app */
	public $mayConnectApp = false;

	/** @var array[] Their connected apps: id, name, isPaused, isWorking */
	public $ownApps = array();

	/** @var array[] For the part connect: id => name, modelLabel, consoleUrl, dataNote */
	public $providers = array();

	/** @var string[] The providers shown as tiles; the others are behind "more providers" */
	public $prominentProviders = array();

	/** @var string "Claude Sonnet 5 · Anthropic" */
	public $modelLabel = '';

	/** @var string The store's name, for the suggestions */
	public $storeName = '';

	/** @var string The store's country, for the suggestions */
	public $countryName = '';

	/** @var array[] The store's languages, {tag, label} - a draft offers the other ones */
	public $languages = array();

	/** @var string Where the legal text editor is (the setup assistant's step legal) - a draft is inserted there */
	public $legalStepUrl = '';

	/**
	 * @var array[] The empty state's families: key => array(
	 *   'screens' => string[]   controller, controller:step or adminhelp:<folder of the guide page>; [] for the fallback
	 *   'icon'    => string     of the icon set
	 *   'title'   => string
	 *   'suggestions' => array[] icon, title, sub, prompt, send (bool: sent at once, else put in the box)
	 * )
	 * A store changes them with the event onConfigboxAssistantSuggestions (array &$sets, ConfigboxViewAdminassistant
	 * $view) or by overriding the part intro.
	 */
	public $suggestionSets = array();

	function prepareTemplateVars() {

		$this->screen = KRequest::getKeyword('controller', 'admindashboard');

		$settings = ConfigboxAdminAssistantHelper::getSettings();

		$this->followAlong = !empty($settings['followAlong']);
		$this->isInBuilder = ConfigboxBuilderSession::isActive();
		$this->builderScheme = $this->isInBuilder ? ConfigboxBuilderSession::getScheme() : 'auto';
		$this->builderProductId = $this->isInBuilder ? KRequest::getInt('productId', 0) : 0;
		$this->backOfficeAddress = $this->isInBuilder ? null : ConfigboxBackOfficeMap::getAddressForm();

		$this->isConnected = ConfigboxAdminAssistantHelper::isConfigured();
		$this->mayConnect = ConfigboxBackOfficePermissions::can(ConfigboxBackOfficePermissions::SETTINGS);
		$this->modelLabel = ConfigboxAdminAssistantHelper::getModelLabel();

		if (!$this->isConnected) {
			// Loads the step class (classes/setup_steps), whose recommended models the tiles show
			ConfigboxSetupStepRegistry::getStep('aihelper');
			foreach (ConfigboxAiModels::getProvidersFor(ConfigboxAiModels::USE_ADMIN) as $id => $provider) {
				$model = ConfigboxSetupStepAihelper::getRecommendedModel($id);
				$models = ConfigboxAiModels::getModels();
				$this->providers[$id] = array(
					'name' => $provider['name'],
					'modelLabel' => isset($models[$model]['label']) ? $models[$model]['label'] : '',
					'consoleUrl' => isset($provider['consoleUrl']) ? (string) $provider['consoleUrl'] : '',
					'dataNote' => ConfigboxAiModels::getDataNote($id),
				);
			}
			$this->prominentProviders = array_slice(array_keys($this->providers), 0, ConfigboxSetupStepAihelper::PROMINENT);
		}

		$userId = ConfigboxBackOfficeAccounts::getCurrentUserId();
		// On the page that asks about an app, no invitation to connect one
		$this->mayConnectApp = $this->screen !== 'adminassistantapp' && ConfigboxCommerce2ManagerScope::isRestricted() == false && ConfigboxAssistantApp::mayConnect($userId);

		if ($this->mayConnectApp) {
			$this->ownApps = ConfigboxAssistantApp::describeConnections(ConfigboxAssistantApp::getConnections($userId));
		}

		$store = ConfigboxStoreHelper::getStoreRecord();
		$this->storeName = $store ? trim((string) $store->shopname) : '';
		$country = ConfigboxComplianceRules::getStoreCountryIso();
		$this->countryName = ($country !== '') ? ConfigboxComplianceRules::getCountryName($country) : '';

		foreach (KenedoLanguageHelper::getActiveLanguages() as $language) {
			$this->languages[] = array('tag' => $language->tag, 'label' => KenedoLanguageHelper::getLabel($language));
		}

		$this->legalStepUrl = ($this->isInBuilder || !ConfigboxBackOfficePermissions::canEditSettings()) ? '' : ConfigboxViewAdminsetupassistant::getStepUrl('legal');

		$this->suggestionSets = $this->getSuggestionSets();
		KenedoObserver::triggerEvent('onConfigboxAssistantSuggestions', array(&$this->suggestionSets, $this));
	}

	/**
	 * @param string $which state or buttons
	 * @return ConfigboxViewAdminassistantapp For its part controls, in the panel's looks
	 */
	protected function getAppControls($which) {
		$view = KenedoView::getView('ConfigboxViewAdminassistantapp');
		$view->controls = $which;
		$view->buttonClass = 'cb-assistant-btn cb-assistant-btn-outline';
		$view->dangerClass = 'cb-assistant-btn cb-assistant-btn-outline cb-assistant-btn-danger';
		return $view;
	}

	/**
	 * The empty state's suggestions, three per family of screens, the generic set last. Hand-written rather than asked
	 * from the model: instant, free, translated, and a store can change them.
	 *
	 * @return array[]
	 */
	protected function getSuggestionSets() {

		$store = ($this->storeName !== '') ? $this->storeName : KText::_('ASSISTANT_MY_STORE', 'my store');
		$explain = array('icon' => 'help', 'title' => KText::_('ASSISTANT_SUGGEST_EXPLAIN', 'Explain this screen'), 'sub' => KText::_('ASSISTANT_SUGGEST_EXPLAIN_SUB', 'What each part does, and what your store needs'), 'prompt' => KText::_('ASSISTANT_SUGGEST_EXPLAIN', 'Explain this screen'), 'send' => true);
		$privacy = array('icon' => 'file', 'title' => KText::_('ASSISTANT_SUGGEST_PRIVACY', 'Draft our privacy notice'), 'sub' => KText::_('ASSISTANT_SUGGEST_PRIVACY_SUB', 'From your settings, payment and AI providers'), 'prompt' => KText::_('ASSISTANT_SUGGEST_PRIVACY', 'Draft our privacy notice'), 'send' => true);
		$website = array('icon' => 'globe', 'title' => KText::_('ASSISTANT_SUGGEST_WEBSITE', 'Fill it in from my website'), 'sub' => KText::_('ASSISTANT_SUGGEST_WEBSITE_SUB', 'Address, phone, register number'), 'prompt' => KText::_('ASSISTANT_SUGGEST_WEBSITE', 'Fill it in from my website'), 'send' => true);
		$later = array('icon' => 'forward', 'title' => KText::_('ASSISTANT_SUGGEST_LATER', 'Can I do this later?'), 'sub' => '', 'prompt' => KText::_('ASSISTANT_SUGGEST_LATER', 'Can I do this later?'), 'send' => true);

		if ($this->isInBuilder) {
			$suggestions = array();
			// Short labels as on the board; the full sentence is what is sent or put in the box
			if ($this->builderProductId) {
				$suggestions[] = array('icon' => 'eye', 'title' => KText::_('BUILDER_SUGGEST_LAYOUT_TITLE', 'Suggest a page layout'), 'sub' => KText::_('BUILDER_SUGGEST_LAYOUT_SUB', 'The one that suits this product, shown on the page'), 'prompt' => KText::_('BUILDER_SUGGEST_LAYOUT', 'Which page layout suits this product? Show it to me.'), 'send' => true);
			}
			$suggestions[] = array('icon' => 'box', 'title' => KText::_('BUILDER_SUGGEST_BUILD_TITLE', 'Build a product'), 'sub' => KText::_('BUILDER_SUGGEST_BUILD_SUB', 'For example a made-to-measure desk'), 'prompt' => KText::_('Build a product for a made-to-measure oak desk: size, wood finish and a cable outlet option.'), 'send' => false);
			$suggestions[] = array('icon' => 'check', 'title' => KText::_('BUILDER_SUGGEST_CHECK_TITLE', 'Check my newest product'), 'sub' => KText::_('BUILDER_SUGGEST_CHECK_SUB', 'What is wrong with it, and how to fix it'), 'prompt' => KText::_('Check my newest product actually works and tell me what is wrong with it.'), 'send' => true);
			return array('builder' => array('screens' => array(), 'icon' => 'sparkle', 'title' => KText::_('ASSISTANT_TITLE_PRODUCT', 'Build, check, improve.'), 'suggestions' => $suggestions));
		}

		$sets = array();

		$sets['legaltexts'] = array(
			'screens' => array('adminsetupassistant:legal', 'adminsetupassistant:privacy', 'adminsetupassistant:accessibility'),
			'icon' => 'file',
			'title' => KText::_('ASSISTANT_TITLE_LEGALTEXTS', 'Your legal texts, drafted.'),
			'suggestions' => array(
				$privacy,
				array('icon' => 'file', 'title' => KText::_('ASSISTANT_SUGGEST_TERMS', 'Draft our terms and conditions'), 'sub' => KText::_('ASSISTANT_SUGGEST_TERMS_SUB', 'From your store, delivery and payment'), 'prompt' => KText::_('ASSISTANT_SUGGEST_TERMS', 'Draft our terms and conditions'), 'send' => true),
				array('icon' => 'scale', 'title' => KText::_('ASSISTANT_SUGGEST_LEGAL_CONTAIN', 'What must our legal texts contain?'), 'sub' => '', 'prompt' => KText::_('ASSISTANT_SUGGEST_LEGAL_CONTAIN', 'What must our legal texts contain?'), 'send' => true),
			),
		);

		$sets['legal'] = array(
			'screens' => array('adminconfig', 'adminsetupassistant:country', 'adminsetupassistant:eutax', 'adminsetupassistant:invoices', 'adminhelp:legal-and-tax'),
			'icon' => 'scale',
			'title' => KText::_('ASSISTANT_TITLE_LEGAL', 'Legal and tax, made clear.'),
			'suggestions' => array(
				$explain,
				array('icon' => 'scale', 'title' => sprintf(KText::_('ASSISTANT_SUGGEST_NEEDED', 'Which of these does %s need?'), $store), 'sub' => KText::_('ASSISTANT_SUGGEST_NEEDED_SUB', 'From your country, buyers and delivery areas'), 'prompt' => sprintf(KText::_('ASSISTANT_SUGGEST_NEEDED', 'Which of these does %s need?'), $store), 'send' => true),
				$privacy,
			),
		);

		$sets['business'] = array(
			'screens' => array('adminshopdata', 'adminsetupassistant:business'),
			'icon' => 'globe',
			'title' => KText::_('ASSISTANT_TITLE_SETUP', 'Let’s fill this step.'),
			'suggestions' => array(
				$website,
				array('icon' => 'help', 'title' => KText::_('ASSISTANT_SUGGEST_VATID', 'Why do you need my VAT ID?'), 'sub' => '', 'prompt' => KText::_('ASSISTANT_SUGGEST_VATID', 'Why do you need my VAT ID?'), 'send' => true),
				$later,
			),
		);

		$sets['setup'] = array(
			'screens' => array('adminsetupassistant'),
			'icon' => 'sparkle',
			'title' => KText::_('ASSISTANT_TITLE_SETUP', 'Let’s fill this step.'),
			'suggestions' => array(
				array('icon' => 'pencil', 'title' => KText::_('ASSISTANT_SUGGEST_FILL_STEP', 'Fill this step in for me'), 'sub' => KText::_('ASSISTANT_SUGGEST_FILL_STEP_SUB', 'From what your store already knows'), 'prompt' => KText::_('ASSISTANT_SUGGEST_FILL_STEP', 'Fill this step in for me'), 'send' => true),
				array('icon' => 'help', 'title' => KText::_('ASSISTANT_SUGGEST_EXPLAIN_STEP', 'Why does this step ask for this?'), 'sub' => '', 'prompt' => KText::_('ASSISTANT_SUGGEST_EXPLAIN_STEP', 'Why does this step ask for this?'), 'send' => true),
				$later,
			),
		);

		// The product list: no product is open, so nothing says "this product"
		$build = array('icon' => 'box', 'title' => KText::_('ASSISTANT_SUGGEST_BUILD', 'Build a product with me'), 'sub' => KText::_('ASSISTANT_SUGGEST_BUILD_SUB', 'Pages, questions, answers, rules and prices'), 'prompt' => KText::_('ASSISTANT_SUGGEST_BUILD_PROMPT', 'Build a product for').' ', 'send' => false);
		$sets['products'] = array(
			'screens' => array('adminproducts'),
			'icon' => 'box',
			'title' => KText::_('ASSISTANT_TITLE_PRODUCT', 'Build, check, improve.'),
			'suggestions' => array(
				$build,
				array('icon' => 'check', 'title' => KText::_('ASSISTANT_SUGGEST_CHECK_ALL', 'Check my products for problems'), 'sub' => KText::_('ASSISTANT_SUGGEST_CHECK_PRODUCT_SUB', 'Rules, prices, missing pictures'), 'prompt' => KText::_('ASSISTANT_SUGGEST_CHECK_ALL', 'Check my products for problems'), 'send' => true),
				$explain,
			),
		);

		// One product open (its record, its pages, questions, answers or calculations)
		$sets['product'] = array(
			'screens' => array('adminproduct', 'adminpages', 'adminpage', 'adminquestions', 'adminquestion', 'adminanswers', 'adminanswer', 'adminproducttree', 'admincalculations', 'admincalculation'),
			'icon' => 'box',
			'title' => KText::_('ASSISTANT_TITLE_PRODUCT', 'Build, check, improve.'),
			'suggestions' => array(
				array('icon' => 'box', 'title' => KText::_('ASSISTANT_SUGGEST_ADD_OPTION', 'Add an option to this product'), 'sub' => '', 'prompt' => KText::_('ASSISTANT_SUGGEST_ADD_OPTION_PROMPT', 'Add an option to this product:').' ', 'send' => false),
				array('icon' => 'check', 'title' => KText::_('ASSISTANT_SUGGEST_CHECK_PRODUCT', 'Check this product works'), 'sub' => KText::_('ASSISTANT_SUGGEST_CHECK_PRODUCT_SUB', 'Rules, prices, missing pictures'), 'prompt' => KText::_('ASSISTANT_SUGGEST_CHECK_PRODUCT', 'Check this product works'), 'send' => true),
				array('icon' => 'globe', 'title' => KText::_('ASSISTANT_SUGGEST_TRANSLATE', 'Translate it into our other languages'), 'sub' => '', 'prompt' => KText::_('ASSISTANT_SUGGEST_TRANSLATE', 'Translate it into our other languages'), 'send' => true),
			),
		);

		$sets['orders'] = array(
			'screens' => array('adminorders', 'adminquotes', 'adminpayments'),
			'icon' => 'search',
			'title' => KText::_('ASSISTANT_TITLE_ORDERS', 'Find and act on orders.'),
			'suggestions' => array(
				array('icon' => 'search', 'title' => KText::_('ASSISTANT_SUGGEST_UNPAID', 'Which orders wait for payment?'), 'sub' => '', 'prompt' => KText::_('ASSISTANT_SUGGEST_UNPAID', 'Which orders wait for payment?'), 'send' => true),
				array('icon' => 'truck', 'title' => KText::_('ASSISTANT_SUGGEST_SHIPS', 'What ships this week?'), 'sub' => '', 'prompt' => KText::_('ASSISTANT_SUGGEST_SHIPS', 'What ships this week?'), 'send' => true),
				array('icon' => 'help', 'title' => KText::_('ASSISTANT_SUGGEST_ORDER_STATES', 'Explain the order states'), 'sub' => '', 'prompt' => KText::_('ASSISTANT_SUGGEST_ORDER_STATES', 'Explain the order states'), 'send' => true),
			),
		);

		$sets['guide'] = array(
			'screens' => array('adminhelp'),
			'icon' => 'help',
			'title' => KText::_('ASSISTANT_TITLE_GUIDE', 'Ask about this page.'),
			'suggestions' => array(
				array('icon' => 'help', 'title' => KText::_('ASSISTANT_SUGGEST_SHORT', 'Explain this in two sentences'), 'sub' => '', 'prompt' => KText::_('ASSISTANT_SUGGEST_SHORT', 'Explain this in two sentences'), 'send' => true),
				array('icon' => 'pencil', 'title' => KText::_('ASSISTANT_SUGGEST_SET_UP', 'Set it up for me'), 'sub' => KText::_('ASSISTANT_SUGGEST_SET_UP_SUB', 'Goes to the screen and fills it'), 'prompt' => KText::_('ASSISTANT_SUGGEST_SET_UP', 'Set it up for me'), 'send' => true),
				array('icon' => 'scale', 'title' => ($this->countryName !== '') ? sprintf(KText::_('ASSISTANT_SUGGEST_APPLIES', 'Does this apply to %s?'), $this->countryName) : KText::_('ASSISTANT_SUGGEST_APPLIES_US', 'Does this apply to my store?'), 'sub' => '', 'prompt' => ($this->countryName !== '') ? sprintf(KText::_('ASSISTANT_SUGGEST_APPLIES', 'Does this apply to %s?'), $this->countryName) : KText::_('ASSISTANT_SUGGEST_APPLIES_US', 'Does this apply to my store?'), 'send' => true),
			),
		);

		$sets['default'] = array(
			'screens' => array(),
			'icon' => 'sparkle',
			'title' => KText::_('ASSISTANT_TITLE_DEFAULT', 'What can I do for you?'),
			'suggestions' => array(
				$explain,
				array('icon' => 'check', 'title' => KText::_('ASSISTANT_SUGGEST_NEXT', 'What should I do next?'), 'sub' => KText::_('ASSISTANT_SUGGEST_NEXT_SUB', 'From what your store still needs'), 'prompt' => KText::_('ASSISTANT_SUGGEST_NEXT', 'What should I do next?'), 'send' => true),
				$build,
			),
		);

		return $sets;
	}

	/**
	 * One icon of the panel's set, as inline SVG (stroke icons, 24 × 24, currentColor).
	 *
	 * @param string $name
	 * @return string
	 */
	public static function getIcon($name) {

		$paths = self::getIconPaths();
		$path = isset($paths[$name]) ? $paths[$name] : $paths['sparkle'];

		return '<svg class="cb-assistant-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.$path.'</svg>';
	}

	/**
	 * @return string[] name => the SVG's inner markup
	 */
	public static function getIconPaths() {
		return array(
			'sparkle' => '<path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9z"/><path d="M19 15l.7 1.6 1.6.7-1.6.7L19 19.6l-.7-1.6-1.6-.7 1.6-.7z"/>',
			'history' => '<path d="M3 12a9 9 0 1 0 2.6-6.4L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/>',
			'new' => '<path d="M12 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-6"/><path d="M18.4 2.6a2 2 0 0 1 3 3L12 15l-4 1 1-4z"/>',
			'close' => '<path d="M18 6 6 18"/><path d="M6 6l12 12"/>',
			'back' => '<path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/>',
			'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.2 9a3 3 0 0 1 5.7 1c0 2-3 3-3 3"/><path d="M12 17h.01"/>',
			'scale' => '<path d="M12 3v18"/><path d="M7 21h10"/><path d="M4 7h16"/><path d="M7 7l-3 7a3 3 0 0 0 6 0z"/><path d="M17 7l-3 7a3 3 0 0 0 6 0z"/>',
			'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/>',
			'search' => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
			'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
			'check' => '<path d="M20 6 9 17l-5-5"/>',
			'pencil' => '<path d="M17 3a2.8 2.8 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5z"/>',
			'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 0 1 0 18"/><path d="M12 3a14 14 0 0 0 0 18"/>',
			'box' => '<path d="M21 8l-9-5-9 5 9 5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/>',
			'truck' => '<path d="M2 4h13v12H2z"/><path d="M15 9h4l3 3v4h-7"/><circle cx="6" cy="18" r="2"/><circle cx="18" cy="18" r="2"/>',
			'forward' => '<path d="M13 19l8-7-8-7z"/><path d="M3 19l8-7-8-7z"/>',
			'target' => '<circle cx="12" cy="12" r="7"/><circle cx="12" cy="12" r="2"/><path d="M12 2v3"/><path d="M12 19v3"/><path d="M2 12h3"/><path d="M19 12h3"/>',
			'send' => '<path d="M12 19V5"/><path d="M5 12l7-7 7 7"/>',
			'stop' => '<rect x="7" y="7" width="10" height="10" rx="1.5"/>',
			'clip' => '<path d="M21.4 11.1l-9.2 9.2a6 6 0 0 1-8.5-8.5l9.2-9.2a4 4 0 0 1 5.7 5.7l-9.2 9.2a2 2 0 0 1-2.8-2.8l8.5-8.5"/>',
			'chevron' => '<path d="M9 18l6-6-6-6"/>',
			'undo' => '<path d="M3 7v6h6"/><path d="M21 17a9 9 0 0 0-15-6.7L3 13"/>',
			'copy' => '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
			'alert' => '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
			'terminal' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 9l3 3-3 3"/><path d="M13 15h4"/>',
			'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.5 3.5-7 8-7s8 2.5 8 7"/>',
			'shield' => '<path d="M12 3l8 3v6c0 5-4 8-8 9-4-1-8-4-8-9V6z"/>',
			'key' => '<circle cx="7.5" cy="15.5" r="4.5"/><path d="M21 2l-9.6 9.6"/><path d="M15.5 7.5l3 3L22 7l-3-3"/>',
			'lock' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
			'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			'retry' => '<path d="M21 12a9 9 0 0 1-15 6.7L3 16"/><path d="M3 12a9 9 0 0 1 15-6.7L21 8"/><path d="M21 3v5h-5"/><path d="M3 21v-5h5"/>',
			'arrow' => '<path d="M5 12h14"/><path d="M12 5l7 7-7 7"/>',
			'down' => '<path d="M12 5v14"/><path d="M19 12l-7 7-7-7"/>',
			'external' => '<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
			'trash' => '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/>',
			'pause' => '<path d="M15 4v16"/><path d="M9 4v16"/>',
			'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
		);
	}

}
