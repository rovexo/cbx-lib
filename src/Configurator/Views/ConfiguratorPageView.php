<?php

namespace Rovexo\CbxCore\Configurator\Views;

use CbSettings;
use ConfigboxAgentHandoff;
use ConfigboxAssignmentsHelper;
use ConfigboxBuyingOptions;
use ConfigboxCacheHelper;
use ConfigboxCommerce2Settings;
use ConfigboxConfigurationLinks;
use ConfigboxConfiguratorApiHelper;
use ConfigboxPageData;
use ConfigboxPageLayout;
use ConfigboxPermissionHelper;
use ConfigboxPrices;
use ConfigboxProductData;
use ConfigboxProductImageHelper;
use ConfigboxQuestion;
use ConfigboxQuickeditHelper;
use ConfigboxTracking;
use ConfigboxTrackingIdentifiers;
use ConfigboxViewHelper;
use ConfigboxVisualization;
use KenedoPlatform;
use KSession;
use Rovexo\CbxCore\Agents\WebMcp\WebMcpAccess;
use Rovexo\CbxCore\Catalog\Views\ProductDetailPanesView as ConfigboxViewProductdetailpanes;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Configurator\Models\ConfiguratorPageModel as ConfigboxModelConfiguratorPage;
use Rovexo\CbxCore\Configurator\Views\BlockNavigationView as ConfigboxViewBlocknavigation;
use Rovexo\CbxCore\Configurator\Views\BlockPricingView as ConfigboxViewBlockpricing;
use Rovexo\CbxCore\Configurator\Views\BlockVisualizationView as ConfigboxViewBlockvisualization;
use Rovexo\CbxCore\Configurator\Views\ConfiguratorPageView as ConfigboxViewConfiguratorpage;
use Rovexo\CbxCore\Configurator\Views\QuestionView as ConfigboxViewQuestion;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Storage as KStorage;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Platform\HostCommerce;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Models\CartPositionModel as ConfigboxModelCartPosition;

use function array_column;
use function array_filter;
use function array_merge;
use function array_search;
use function array_values;
use function count;
use function explode;
use function file_exists;
use function implode;
use function intval;
use function json_encode;
use function sprintf;
use function trim;
use function ucfirst;

#[LegacyName('ConfigboxViewConfiguratorpage')]
class ConfiguratorPageView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'configuratorpage';

	/**
	 * The browser tab's title for a configurator page: "Configure <product>" for a one-page product, else
	 * "<product> - <page>" - the part configurator.js exchanges on a page switch. Also used by the
	 * WordPress shell view (wpconfigurator), which renders before the configurator arrives by XHR.
	 *
	 * @param object $product
	 * @param object $page
	 * @param int $pageCount
	 * @return string
	 */
	public static function getDocumentTitleFor($product, $page, $pageCount) {
		if ((int) $pageCount === 1) {
			return KText::sprintf('Configure %s', $product->title);
		}
		return $product->title.' - '.$page->title;
	}

	public $component = 'com_configbox';
	public $controllerName = 'configuratorpage';

	/**
	 * @var KStorage Joomla menu item and merged app parameters
	 */
	public $params;

	/**
	 * @var boolean Setting from platform (in case of Joomla it's the menu item's setting)
	 */
	public $showPageHeading;

	/**
	 * @var string Page heading. By default it is the product title if there is one page, otherwise product and page title
	 */
	public $pageHeading;

	/**
	 * @var int Cart Position ID
	 * @see ConfigboxViewConfiguratorpage::setCartPositionId
	 */
	public $cartPositionId;

	/**
	 * @var array|null An AI agent prepared this configuration and handed it off with a link: name (the
	 *                 agent's), mode (edit | configure). See ConfigboxAgentHandoff.
	 */
	public $agentHandoff = null;

	/**
	 * @var int Current product ID
	 */
	public $productId;

	/**
	 * @var int Current page ID
	 */
	public $pageId;

	/**
	 * @var ConfigboxProductData $product Typical product data (as in product list and product details view)
	 */
	public $product;

	/**
	 * @var ConfigboxPageData Object holding all configurator page data (augmented in display method)
	 * @see ConfigboxModelConfiguratorpage::getPage()
	 */
	public $page;

	/**
	 * @var bool $showProductDetailPanes Tells if product detail panes shall be shown (depends on settings in product form)
	 */
	public $showProductDetailPanes;

	/**
	 * @var string $productDetailPanes Ready-to-use HTML with product detail panes
	 * @see ConfigboxViewProductdetailpanes
	 */
	public $productDetailPanes;

	/**
	 * @var string[] $elementsHtml Array of HTML strings containing each element's output HTML for the configurator page.
	 * 							   Array key values are the question IDs.
	 * @see ConfigboxViewQuestion
	 */
	public $questionsHtml;

	/**
	 * @var array[] Array of data with missing selections in product (title, id, pageId, productId and message)
	 * @see ConfigboxModelCartposition::getMissingSelections
	 */
	public $missingProductSelections;

	/**
	 * @var array[] Array of data with missing selections on current page (title, id, pageId, productId and message)
	 * @see ConfigboxModelCartposition::getMissingSelections
	 */
	public $missingPageSelections;

	/**
	 * @var string JSON data about the configurator (for use by the frontend JS, put in the HTML output in a data attribute)
	 */
	public $configuratorDataJson;

	/**
	 * @var bool $canQuickEdit Indicates if the current user can edit the page
	 * @see ConfigboxPermissionHelper::canQuickEdit
	 */
	public $canQuickEdit;

	/**
	 * @var ConfigboxPageLayout Where the picture, the overview and the questions go, per screen size:
	 *      the product's layout, else the store's default. The template renders its areas and blocks;
	 *      a custom template asks it before rendering a block (showsBlock()).
	 * @see ConfigboxPageLayout
	 */
	public $pageLayout;

	/**
	 * @var bool Whether the price bar links to the overview: the overview shows on a phone (the link
	 *      shows only there)
	 */
	public $showSummaryLink = true;

	/**
	 * @var bool $showVisualization Indicates if the product visualization should be shown
	 */
	public $showVisualization;

	/**
	 * @var string HTML from the Visualization View
	 * @see ConfigboxViewBlockvisualization
	 */
	public $visualizationHtml;

	/**
	 * @var string $pageEditButtonsHtml HTML with the page edit buttons
	 * @see ConfigboxQuickeditHelper::renderConfigurationPageButtons
	 */
	public $pageEditButtonsHtml;

	/**
	 * @var string $selectionsHtml HTML with the selections overview
	 * @see ConfigboxViewBlockpricing
	 */
	public $selectionsHtml;

	/**
	 * @var ConfigboxViewBlockpricing $pricingView The view that rendered $selectionsHtml, its template
	 *      vars prepared. For a page template that shows the same pricing in a second layout (a collapsed
	 *      total next to the full overview, say): call `$this->pricingView->getViewOutput('<layout>')`
	 *      instead of building and displaying a second ConfigboxViewBlockpricing. A second one prices the
	 *      whole product again - every question and answer - which on a large catalogue is a quarter of
	 *      the page's render time, for figures the first one already holds.
	 */
	public $pricingView;

	/**
	 * @var ConfigboxQuestion[] $questions Data of the page's questions, keyed by question id. These
	 *                                     are the plain records — since the question view stopped
	 *                                     decorating them, what it computed lives next door in
	 *                                     $questionsData.
	 */
	public $questions;

	/**
	 * @var array[] $questionsData What the question view computed for each question, flattened onto
	 *          the record's own keys, keyed by question id. This is what goes into
	 *          `configurator-data` — the same shape that blob has always carried, so the storefront
	 *          JS reads exactly what it read before.
	 * @see ConfigboxViewQuestion::getConfiguratorData()
	 */
	public $questionsData;

	/**
	 * @var boolean Indicates if page tab navigation should show
	 */
	public $showTabNavigation;

	/**
	 * @var boolean Indicates if prev/next/finish buttons should show up beneath the questions
	 */
	public $showButtonNavigation;

	/**
	 * @var boolean Indicates if configurator page navigation should be blocked until required questions are answered.
	 */
	public $blockNavigationOnMissing;

	/**
	 * @var string HTML for the tab navigation
	 * @see ConfigboxViewBlocknavigation
	 */
	public $tabNavigationHtml;

	/**
	 * @var bool $showFinishButton Indicates if the finish-button should be shown
	 */
	public $showFinishButton;

	/**
	 * @var bool $showNextButton Indicates if the next-button should be shown
	 */
	public $showNextButton;

	/**
	 * @var bool $showPrevButton Indicates if the prev-button should be shown
	 */
	public $showPrevButton;

	/**
	 * @var string $finishButtonClasses CSS classes for the finish-button
	 */
	public $finishButtonClasses;

	/** @var bool The configuration can go into a quote (ConfigboxBuyingOptions::forConfigurator()) */
	public $showAddToQuote = false;

	/** @var bool A visitor who is not signed in: "Add to a quote" asks them to sign in first (configbox/loginModal) */
	public $quoteNeedsLogin = false;
	/** @var bool The configuration can go into the cart - not for a sales partner that may not place orders */
	public $showAddToCart = true;

	/**
	 * @var bool The price bar shows the finish buttons and both are offered: on a phone the bar then
	 *           keeps the price and Add to cart, and "Add to a quote" stands under the questions
	 *           (navigation.php, rendered for it also where the page has no Back/Next buttons)
	 */
	public $showQuoteUnderQuestions = false;

	/**
	 * @var string $nextButtonClasses CSS classes for the next-button
	 */
	public $nextButtonClasses;

	/**
	 * @var string $prevButtonClasses CSS classes for the prev-button
	 */
	public $prevButtonClasses;

	/**
	 * @var string $urlFinish URL for the finish configuration button
	 */
	public $urlFinishButton;

	/**
	 * @var ConfigboxPageData|NULL
	 */
	public $prevPage = NULL;

	/**
	 * @var ConfigboxPageData|NULL
	 */
	public $nextPage = NULL;

	/**
	 * @var ConfigboxPageData|NULL
	 */
	public $currPage = NULL;

	/**
	 * @var bool
	 */
	public $showNetPrices;

	/**
	 * @var int[] Array of IDs of the pages in ordering
	 */
	public $pageSequence;

	/**
	 * @var ConfigboxPageData Object holding all configurator page data (augmented in display method)
	 * @see ConfigboxModelConfiguratorpage::getPage()
	 * @deprecated Use page instead
	 */
	public $configuratorPage;

	/**
	 * @var ConfigboxQuestion[] $elements Helper property set during looping through the page elements (makes life easier in element
	 * templates).
	 * @deprecated Since 3.1 Check the new configurator page template. Elements are rendered individually with ConfigboxViewElement
	 */
	public $elements;

	/**
	 * @var ConfigboxQuestion $element Helper property set during looping through the page elements (makes life easier in element
	 * templates).
	 * @deprecated Since 3.1 Check the new configurator page template. Elements are rendered individually with ConfigboxViewElement
	 */
	public $element;

	/**
	 * @var string JSON-LD Structured Data
	 */
	public $structuredData;

	/**
	 * @var bool Indicates if GA Enhanced Ecommerce Tracking should be used
	 */
	public $useGaEnhancedTracking;

	/**
	 * @var int The current page's position among the product's pages, from 1
	 */
	public $pageNumber = 1;

	/**
	 * @var string What a page switch announces to assistive technology ("Step 2 of 3: Legs and
	 *      extras"), '' for a product with one page
	 */
	public $pageAnnouncement = '';

	/**
	 * @var bool Whether the price bar shows the price: the customer may see prices and the product
	 *      shows them in its overview
	 */
	public $showBarPrices = false;

	/**
	 * @var string The dispatch time for the price bar ("Ships in 5 days"), '' when the product has none
	 */
	public $dispatchText = '';

	/**
	 * @var bool Whether the price bar stays at the bottom of the screen (Settings > Configurator). Off: it
	 *      stands in the page after the questions (.cb-pricebar-inflow) and is no obstruction at the bottom.
	 */
	public $priceBarSticky = true;

	/**
	 * @var bool Whether the price bar shows the second amount - the gross amount beside a net price
	 *      (Settings > Configurator, pricebar_second_line). The tax statement and the dispatch time stay either
	 *      way; with gross prices there is no second amount.
	 */
	public $showBarSecondLine = true;

	/** @var bool The button for the full link, see getConfigurationLinksHtml() */
	public $showCopyLink = false;

	/** @var bool The button for a short link */
	public $showShortLink = false;

	/**
	 * @var array{title: string, text: string, questions: array} The note about an opened link (configurationlinknotice.php).
	 *      questions: ConfigboxConfigurationLinks::open()'s leftOutQuestions
	 */
	public $linkNotice = array('title' => '', 'text' => '', 'questions' => array());

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		// The customer select in the dialog "Add to a quote"
		if (ConfigboxCommerce2Settings::isEnabled()) {
			$urls[] = KenedoPlatform::p()->getUrlAssets().'/kenedo/external/tom-select-2.6.2/css/tom-select.bootstrap5.css';
		}
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/configurator.css';
		// "I'm buying as" in the dialog "Add to a quote" (a new quote of the buyer's own)
		if (ConfigboxCommerce2Settings::isEnabled()) {
			$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/buyertype.css';
		}
		// A visitor can open the sign-in in the dialog "Add to a quote"
		if (ConfigboxCommerce2Settings::isEnabled() && KenedoPlatform::p()->isLoggedIn() == false) {
			$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/login.css';
		}

		return $urls;
	}

	/**
	 * The finish buttons - "Add to cart", "Add to a quote", or both - as this visitor gets them
	 * (ConfigboxViewFinishbuttons). The one call a page template, the stock ones or a custom one, makes
	 * to place them: which buttons, the sign-in before a quote and everything the buttons do come from
	 * the component.
	 *
	 * @param string $primaryClasses   Classes of the main button
	 * @param string $buttonClasses    Classes of both buttons
	 * @param string $secondaryClasses Classes of the other button
	 * @param string $only             'cart' or 'quote' for that button alone (where it is offered), '' for all
	 * @return string
	 */
	function getFinishButtonsHtml($primaryClasses = 'btn-primary', $buttonClasses = 'btn', $secondaryClasses = 'btn-outline-secondary', $only = '') {
		return KenedoView::getView('ConfigboxViewFinishbuttons')
			->setButtonClasses($buttonClasses, $primaryClasses, $secondaryClasses)
			->setOnly($only)
			->setProductId((int) $this->productId)
			->getHtml();
	}

	/**
	 * "Copy link" and "Short link" (the part configurationlinks.php). The one call a page template, the stock ones or a
	 * custom one, makes to place them; what they do comes from the component.
	 *
	 * @return string '' when the store has switched both off
	 */
	function getConfigurationLinksHtml() {

		$this->showCopyLink = ConfigboxConfigurationLinks::hasLinkButton();
		$this->showShortLink = ConfigboxConfigurationLinks::hasShortLinks();

		return ($this->showCopyLink || $this->showShortLink) ? $this->getViewOutput('configurationlinks') : '';
	}

	/**
	 * What the visitor should know about the link they opened.
	 *
	 * @param array $result ConfigboxConfigurationLinks::open()
	 * @return array{title: string, text: string, questions: array} title is '' when there is nothing to say
	 */
	function getOpenedLinkNotice(array $result) {

		if ($result['status'] === ConfigboxConfigurationLinks::STATUS_EXPIRED) {
			return array(
				'title'     => KText::_('CONFIGURATION_LINK_EXPIRED_TITLE', 'This link has expired'),
				'text'      => KText::_('CONFIGURATION_LINK_EXPIRED', 'Its selections are no longer stored. You can configure the product anew here.'),
				'questions' => array(),
			);
		}

		if ($result['status'] === ConfigboxConfigurationLinks::STATUS_INVALID) {
			return array(
				'title'     => KText::_('CONFIGURATION_LINK_UNKNOWN_TITLE', 'This link does not work'),
				'text'      => KText::_('CONFIGURATION_LINK_UNKNOWN', 'Please check that you have the whole link.'),
				'questions' => array(),
			);
		}

		if ($result['leftOutCount'] === 0) {
			return array('title' => '', 'text' => '', 'questions' => array());
		}

		$questions = $result['leftOutQuestions'];

		if ($result['leftOutCount'] === 1 && $questions && $questions[0]['isFile'] && $questions[0]['applies']) {
			return array(
				'title'     => KText::_('CONFIGURATION_LINK_FILE_GONE_TITLE', 'The uploaded file is no longer available'),
				'text'      => KText::_('CONFIGURATION_LINK_FILE_GONE', 'Please upload it again if you need it:'),
				'questions' => $questions,
			);
		}

		return array(
			'title'     => KText::_('CONFIGURATION_LINK_LEFT_OUT_TITLE', 'Some selections of this link are no longer possible'),
			'text'      => $questions
				? KText::_('CONFIGURATION_LINK_LEFT_OUT_NAMED', 'We left them out. Please check these questions:')
				: KText::_('CONFIGURATION_LINK_LEFT_OUT', 'We left them out. Please check your configuration.'),
			'questions' => $questions,
		);
	}

	/**
	 * @param array $result ConfigboxConfigurationLinks::open()
	 * @return string The note in one line of plain text, '' for nothing to say
	 */
	function getOpenedLinkMessage(array $result) {

		$notice = $this->getOpenedLinkNotice($result);

		if ($notice['title'] === '') {
			return '';
		}

		$titles = implode(', ', array_column($notice['questions'], 'title'));
		return $notice['title'].'. '.$notice['text'].($titles === '' ? '' : ' '.$titles);
	}

	/**
	 * @param array $result ConfigboxConfigurationLinks::open()
	 * @return string The inside of the note above the questions (the part configurationlinknotice.php), '' for none
	 */
	function getOpenedLinkHtml(array $result) {
		$this->linkNotice = $this->getOpenedLinkNotice($result);
		return ($this->linkNotice['title'] === '') ? '' : trim($this->getViewOutput('configurationlinknotice'));
	}

	/**
	 * Whether the overview holds the two link buttons: it shows at every screen size. Else they stand under the questions.
	 *
	 * @return bool
	 */
	function overviewHasConfigurationLinks() {
		foreach (array('phone', 'tablet', 'desktop') as $size) {
			if ($this->pageLayout->showsBlockAt('overview', $size) == false) {
				return false;
			}
		}
		return true;
	}

	/**
	 * configure_start comes once per visit and product. So does view_item, and only if the visitor did not come by the
	 * product page - many stores have none (configbox/tracking, `once`).
	 */
	function getTrackingData() {

		if (empty($this->product)) {
			return array();
		}

		$price = ConfigboxTracking::getShownPrice($this->product->id);
		$item = ConfigboxTrackingIdentifiers::getItem((int) $this->product->id, 1, $price);
		if (!$item) {
			return array();
		}
		$params = array('currency' => ConfigboxTracking::getCurrencyCode(), 'items' => array($item));
		if ($price !== null) {
			$params['value'] = $item['price'];
		}

		return array(
			'events' => array(
				array('name' => 'view_item', 'params' => $params, 'once' => 'view_item-'.$item['item_id']),
				array('name' => 'configure_start', 'params' => $params, 'once' => 'configure_start-'.$item['item_id']),
			),
			'configurator' => $params,
		);
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/configurator::initConfiguratorPage';
		// Before anything else is sent: a page drawn without a session starts its configuration under the visitor's
		$calls[] = 'configbox/configurationsession::init';
		// The host's pinned header, for the sticky columns (--cb-host-header-height)
		$calls[] = 'configbox/stickytop::init';
		// Opens the configuration of a link, keeps the address bar current, "Copy link" and "Short link"
		$calls[] = 'configbox/configurationlinks::init';
		// The overview's page groups open and close (views/blockpricing)
		$calls[] = 'configbox/disclosure::initOnce';

		// Whoever the page was made for: after a sign-in on it other buttons apply, a quote button of the host's
		// product page may stand outside this view, and the page may come from a page cache.
		if (ConfigboxCommerce2Settings::isEnabled()) {
			$calls[] = 'configbox/commerce2quotedialog::initQuoteDialog';
		}

		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/configurator::initConfiguratorPageEach';
		return $calls;
	}

	/**
	 * Adds cart position id, product id and page id to the view's attributes as data attributes, and the
	 * language the configurator speaks: the browser hyphenates long answer names by it (configurator.css),
	 * and the host page's own lang may be another or missing.
	 * @return string
	 */
	function getViewAttributes() {
		$attributeString = parent::getViewAttributes();
		$attributeString .= ' lang="'.hsc(KText::getLanguageTag()).'"';
		$attributeString .= ' data-cart-position-id="'.intval($this->cartPositionId).'" data-product-id="'.intval($this->productId).'" data-page-id="'.intval($this->pageId).'"';
		// What a question says when its answer could not be saved (configurator.js, onSelectionNotSaved)
		$attributeString .= ' data-text-not-saved="'.hsc(KText::_('CONFIGURATOR_ANSWER_NOT_SAVED', 'This answer is not saved yet, and the price does not include it. We try again with your next step.')).'"';
		$attributeString .= ' data-text-reload-needed="'.hsc(KText::_('CONFIGURATOR_ANSWER_RELOAD_NEEDED', 'We could not save one of your answers. Please reload the page and check your selections.')).'"';
		$attributeString .= $this->getWebMcpAttributes();
		return $attributeString;
	}

	/**
	 * Tells the page's script to offer the page to the assistant in the visitor's browser (WebMCP, experimental:
	 * configbox/webmcp). Nothing at all while the store has it off.
	 * @return string
	 */
	protected function getWebMcpAttributes() {
		$access = Cbx::get(WebMcpAccess::class);
		if (!$access->isEnabled()) {
			return '';
		}
		$tokens = $access->getTrialTokens();
		return ' data-webmcp="1"'.($tokens ? ' data-webmcp-trial-tokens="'.hsc(implode(' ', $tokens)).'"' : '');
	}

	/**
	 * Adds the custom CSS classes from the page data
	 * @return string[]
	 */
	function getViewCssClasses() {

		$viewCssClasses = parent::getViewCssClasses();

		if ($this->page && trim($this->page->css_classes)) {
			$viewCssClasses = array_merge($viewCssClasses, explode(' ', trim($this->page->css_classes)));
		}

		return $viewCssClasses;

	}

	/**
	 * A visitor without ConfigBox's cookie gets the page drawn on a provisional session (KSession::beginProvisional()):
	 * the temporary user, cart and configuration it needs are made, but no session row and no cookie. Several pages
	 * opened at the same instant would otherwise start a session each, the browser keeps the last cookie only, and the
	 * other pages' configurations belong to nobody. The page's script (configbox/configurationsession) then starts its
	 * configuration under the one session the visitor gets with its first request (configuratorData: sessionPending,
	 * restoreCode).
	 */
	function display() {

		$isProvisional = KSession::beginProvisional();

		try {
			$this->displayPage();
		}
		finally {
			if ($isProvisional) {
				KSession::endProvisional();
			}
		}

	}

	/**
	 * Renders the page, see display()
	 */
	protected function displayPage() {

		// Have all view data prepared and assigned to the view object
		$this->prepareTemplateVars();

		// In case the page requested isn't there, just do the page's 410 page (and put in the right HTTP response code)
		if (empty($this->page) || empty($this->product)) {
			KenedoPlatform::p()->setResponseStatus(410);
			$this->renderView('pagenotfound');
			return;
		}

		// Add assets here since we do not do renderView
		$this->addAssets();

		// In place before any of the scripts above has loaded
		KenedoPlatform::p()->addScriptDeclaration(self::getEarlyEntriesJs(), true, true);

		// Get the chosen template (in pages the admin can choose from different templates)
		$layoutName = ($this->page->layoutname) ? $this->page->layoutname : 'default';

		// Collect all possible template paths (in the order the should be chosen from)
		$templates = array();
		$templates['templateOverride'] 	= KenedoPlatform::p()->getTemplateOverridePath('com_configbox', 'configuratorpage', $layoutName);
		$templates['customTemplate'] 	= KenedoPlatform::p()->getDirCustomization().'/templates/configuratorpage/'. $layoutName .'.php';
		$templates['defaultTemplate'] 	= KenedoPlatform::p()->getComponentDir('com_configbox').'/views/configuratorpage/tmpl/default.php';

		// Inside the host's product page: without the frame of a page of its own
        if (Cbx::get(HostCommerce::class)->hostOwnsProductPages()) {
			$templates['defaultTemplate'] 	= KenedoPlatform::p()->getComponentDir('com_configbox').'/views/configuratorpage/tmpl/magento.php';
		}

		// Loop through and see which exists, use the first one we find
		foreach ($templates as $template) {
			if (file_exists($template)) {
				require($template);
				break;
			}
		}

		// The configurator's dialogs (configbox/dialog) for every page template, the custom ones too
		echo $this->getViewOutput('dialogs');

		// What the visitor is asked for the assistant in their browser (WebMCP): only while the store has it on
		if (Cbx::get(WebMcpAccess::class)->isEnabled()) {
			echo $this->getViewOutput('dialogs_assistant');
		}

		// The chat advisor panel is NOT rendered here on purpose: this method also produces the
		// FRAGMENT that getPageHtml/switchPage inject into a live page, and a panel inside the
		// fragment stacks a second panel onto the one already floating there (two inputs, two
		// message logs - "the chat is stuck"). The controller's display() task - the full-page
		// path only - renders it after this view. @see ConfigboxControllerConfiguratorpage::display()

	}

	/**
	 * The page is there to be used before its scripts are. This one is part of the page itself and
	 * - notes what a visitor chooses or types until the questions answer (.questions-init-done):
	 *   configurator.replayEarlyEntries() then hands it to the question types;
	 * - keeps every field at what the server sent when the browser fills in what the field held at an
	 *   earlier visit (Back): that is no answer - no event tells of it - and the stored configuration
	 *   may have changed since;
	 * - holds a click on a step, Back, Next or a finish button until then, the control showing busy, and
	 *   clicks again once the noted answers are handed over: the normal handlers send those first, check
	 *   what is missing and go on. The last such click counts. Where the scripts do not come, a link is
	 *   followed after ten seconds, and a button without a URL is given back.
	 *
	 * On WordPress and Magento the shell views (wpconfigurator, m2configurator) print it: this view arrives
	 * there by XHR, which prints no script declarations.
	 *
	 * @return string
	 */
	public static function getEarlyEntriesJs() {
		return <<<'JS'
(function() {

	if (window.cbEarlyEntries) {
		return;
	}

	const entries = window.cbEarlyEntries = [];
	const answered = new Set();

	const putBack = (selector) => {
		document.querySelectorAll('.view-configuratorpage .question :is(' + selector + ')').forEach((field) => {
			if (answered.has(field.closest('.question'))) {
				return;
			}
			if (field.type === 'checkbox' || field.type === 'radio') {
				field.checked = field.defaultChecked;
			}
			else if (field.options) {
				Array.from(field.options).forEach((option) => { option.selected = option.defaultSelected; });
			}
			else {
				const value = (field.type === 'file') ? '' : field.defaultValue;
				if (field.value !== value) {
					field.value = value;
				}
			}
		});
	};

	// WebKit fills the fields in while it parses them. Chromium does so later, but not in an input without
	// autocomplete
	const guardFields = () => {
		putBack('input, select, textarea');
		document.querySelectorAll('.view-configuratorpage .question input').forEach((input) => { input.autocomplete = 'off'; });
	};

	// A host may print this script before the questions
	if (document.querySelector('.view-configuratorpage .question')) {
		guardFields();
	}
	else {
		document.addEventListener('DOMContentLoaded', guardFields);
	}
	if (performance.getEntriesByType('navigation')[0]?.type !== 'navigate') {
		window.addEventListener('pageshow', () => putBack('select, textarea'), {once: true});
	}

	const note = (event) => {
		const question = event.target.closest?.('.view-configuratorpage .question');
		if (!question) {
			return;
		}
		answered.add(question);
		if (!question.closest('.questions-init-done')) {
			entries.push({field: event.target, type: event.type});
		}
	};
	document.addEventListener('input', note, true);
	document.addEventListener('change', note, true);

	const CLICK_LIMIT_MS = 10000;
	let heldClick = null;

	const isReady = (control) => control.closest('.view-configuratorpage').matches('.view-init-done.questions-init-done');

	const setBusy = (control, busy) => {
		control.classList.toggle('is-busy', busy);
		control.setAttribute('aria-busy', String(busy));
	};

	const dropClick = () => {
		if (heldClick) {
			window.clearInterval(heldClick.timer);
			setBusy(heldClick.control, false);
			heldClick = null;
		}
	};

	const holdClick = (event) => {
		const control = event.target.closest?.('.view-configuratorpage :is(.trigger-switch-page, .trigger-add-to-cart, .trigger-add-to-quote)');
		if (!control || isReady(control)) {
			return;
		}
		const url = /^(#|javascript:|$)/.test(control.getAttribute('href') ?? '') ? '' : control.href;
		// A new tab or window is the browser's business
		if (url && (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey)) {
			return;
		}
		event.preventDefault();
		event.stopImmediatePropagation();
		if (heldClick?.control === control || control.getAttribute('aria-current') === 'step') {
			return;
		}

		dropClick();
		setBusy(control, true);
		const end = Date.now() + CLICK_LIMIT_MS;
		const timer = window.setInterval(() => {
			const ready = isReady(control);
			if (control.isConnected && !ready && Date.now() < end) {
				return;
			}
			dropClick();
			if (!control.isConnected) {
				return;
			}
			if (ready) {
				control.click();
			}
			else if (url) {
				window.location.assign(url);
			}
		}, 50);
		heldClick = {control, timer};
	};
	document.addEventListener('click', holdClick, true);
	// Left another way: not to be done when the browser shows this page again
	window.addEventListener('pagehide', dropClick);

})();
JS;
	}

	function prepareTemplateVars() {

		// Stop if we got no page ID
		if (!$this->pageId) {
			return;
		}

		$this->productId = (ConfigboxAssignmentsHelper::getProductIdForPage($this->pageId) ?: 0);

		// Stop if we can't find the product ID
		if (!$this->productId) {
			return;
		}

		// For templates of older versions; the tracking data is on the wrapper now, see getTrackingData()
		$this->useGaEnhancedTracking = false;


		// Get the models
		$productModel = KenedoModel::getModel('ConfigboxModelProduct');
		$pageModel = KenedoModel::getModel('ConfigboxModelConfiguratorpage');

		// Get the product
		$this->product = $productModel->getProduct($this->productId);

		// Stop if the product does not exist (or isn't active)
		if (!$this->product || $this->product->published != '1') {
			return;
		}

		// Where the picture, the overview and the questions go. A block it leaves out everywhere is
		// not prepared below.
		$this->pageLayout = ConfigboxPageLayout::forProduct($this->product);
		// Only where the overview shows on a phone, and the store has the link (Settings > Configurator)
		$this->showSummaryLink = $this->pageLayout->showsBlockAt('overview', 'phone') && (string) CbSettings::getInstance()->get('pricebar_summary_link') !== '0';

		// Get the page
		$this->page = $pageModel->getPage($this->pageId);

		// Stop if the page does not exist (or isn't active)
		if (!$this->page || $this->page->published != '1') {
			return;
		}

		// This makes sure that a cart and position is created if there isn't one already (or if a new one is needed)
		if (empty($this->cartPositionId)) {
			$this->cartPositionId = $pageModel->ensureProperCartEnvironment($this->productId);
		}

		// Prepared by the customer's AI agent and opened from its hand-off link: the page says so.
		$this->agentHandoff = ConfigboxAgentHandoff::getNotice((int) $this->cartPositionId);

		// Put info on missing selections to the template. The product-wide pass evaluates every
		// question's rules; the page's list is that result narrowed to the page, not a second pass
		// (it was - a fifth of a 50-question page's render time went into evaluating rules twice).
		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
		$this->missingProductSelections = $positionModel->getMissingSelections(NULL, $this->cartPositionId);
		$this->missingPageSelections = array_values(array_filter($this->missingProductSelections, function($missing) {
			return (int) $missing['pageId'] === (int) $this->pageId;
		}));

		// Get info on all pages of the product
		$pages = $pageModel->getPages($this->productId);

		foreach ($pages as $page) {
			$this->pageSequence[] = intval($page->id);
		}

		$this->pageNumber = array_search(intval($this->pageId), $this->pageSequence) + 1;
		if (count($pages) > 1) {
			$this->pageAnnouncement = sprintf(KText::_('CONFIGURATOR_STEP_ANNOUNCEMENT', 'Step %s of %s: %s'), $this->pageNumber, count($pages), $this->page->title);
		}

		$this->showTabNavigation = (count($pages) > 1 && ($this->product->page_nav_show_tabs == 1 or ($this->product->page_nav_show_tabs == 2 && CbSettings::getInstance()->get('page_nav_show_tabs') == 1)));
		$this->showButtonNavigation = (count($pages) > 1 && ($this->product->page_nav_show_buttons == 1 or ($this->product->page_nav_show_buttons == 2 && CbSettings::getInstance()->get('page_nav_show_buttons') == 1)));
		$this->blockNavigationOnMissing = (count($pages) > 1 && ($this->product->page_nav_block_on_missing_selections == 1 or ($this->product->page_nav_block_on_missing_selections == 2 && CbSettings::getInstance()->get('page_nav_block_on_missing_selections') == 1)));

		if ($this->showTabNavigation) {

			$tabView = KenedoView::getView('ConfigboxViewBlocknavigation');
			$tabView->setPageId($this->pageId);
			$this->tabNavigationHtml = $tabView->getHtml();

		}

		// Init prev, current and next page
		$this->prevPage = NULL;
		$this->nextPage = NULL;
		$this->currPage = NULL;

		// Figure out what's the prev, current and next page
		foreach ($pages as $index=>$page) {
			if ($page->id == $this->pageId) {
				$this->prevPage = (isset($pages[$index - 1])) ? $pages[$index - 1] : NULL;
				$this->nextPage = (isset($pages[$index + 1])) ? $pages[$index + 1] : NULL;
				$this->currPage = $page;
				break;
			}
		}

		// Hide prev or next button if there is no such page
		$this->showPrevButton = !empty($this->prevPage);
		$this->showNextButton = !empty($this->nextPage);

		// Where the cart is the host's, its own button puts the product in: ours does not show in any case
        if (Cbx::get(HostCommerce::class)->hostOwnsCart()) {
			$this->showFinishButton = false;
		}
        else {
			// In global and page settings you can define if the finish button should show on the last page only or on any page
			$showFinishOnlyOnLastPage = ($this->product->page_nav_cart_button_last_page_only == 1 or ($this->product->page_nav_cart_button_last_page_only == 2 && CbSettings::getInstance()->get('page_nav_cart_button_last_page_only') == 1));

			if ($showFinishOnlyOnLastPage) {
				$this->showFinishButton = empty($this->nextPage);
			}
			else {
				$this->showFinishButton = true;
			}
		}

		// This class let's the system know that all xhr request need to finish before navigating to another page
		$this->nextButtonClasses    = 'cb-page-nav-next trigger-switch-page';
		$this->prevButtonClasses 	= 'cb-page-nav-prev trigger-switch-page';
		$this->finishButtonClasses  = 'cb-page-nav-finish add-to-cart-button trigger-add-to-cart trigger-ga-track-add-to-cart';

		// Only what this customer can do: a quote where they may ask for one, the cart where it leads somewhere
		$finishOptions = ConfigboxBuyingOptions::forConfigurator((int) $this->productId);
		$this->showAddToQuote = $finishOptions['quote'];
		$this->showAddToCart = $finishOptions['cart'];
		$this->quoteNeedsLogin = !empty($finishOptions['quoteNeedsLogin']);
		$this->showQuoteUnderQuestions = ($this->showFinishButton && !($this->showButtonNavigation && $this->showNextButton) && $this->showAddToCart && $this->showAddToQuote);

		if ($this->prevPage) {
			$this->prevButtonClasses .= ' page-id-'.$this->prevPage->id;
		}

		if ($this->nextPage) {
			$this->nextButtonClasses .= ' page-id-'.$this->nextPage->id;
		}

		$this->urlFinishButton  = '';

		// Set the HTML document's title
		KenedoPlatform::p()->setDocumentTitle(self::getDocumentTitleFor($this->product, $this->page, count($pages)));

		// Process content plugins for description
		if (!empty($this->page->description)) {
			$this->page->description = trim(KenedoPlatform::p()->processContentModifiers($this->page->description));
			ConfigboxViewHelper::processRelativeUrls($this->page->description);
		}

		// Set the template name
		$this->template = ($this->page->layoutname) ? $this->page->layoutname : 'default';

		// These are menu item parameters from Joomla
		$this->params = KenedoPlatform::p()->getAppParameters();
		$this->showPageHeading = ($this->params->get('show_page_heading', 1) && $this->params->get('page_title','') != '');
		// With the steps shown, they name the page
		$this->pageHeading = (count($pages) > 1 && !$this->showTabNavigation) ? $this->product->title . ' - '.$this->page->title : $this->product->title;

		$this->showProductDetailPanes = false;

		if ($this->product->product_detail_panes_in_configurator_steps) {

			$detailPanes = ConfigboxCacheHelper::getProductDetailPanes($this->product->id);

			if (count($detailPanes)) {

				$view = KenedoView::getView('ConfigboxViewProductdetailpanes');
				$view->setProductId($this->productId);
				$view->productDetailPanes = $detailPanes;
				$view->parentView = 'configuratorPage';
				// Fall back to 'tabs' - see the same guard in the product view.
				$this->productDetailPanes = $view->getViewOutput($this->product->product_detail_panes_method ?: 'tabs');
				$this->productDetailPanes =  trim(KenedoPlatform::p()->processContentModifiers($this->productDetailPanes));
				// Deal with faulty relative urls (for when base is set wrong)
				ConfigboxViewHelper::processRelativeUrls($this->productDetailPanes);
				$this->showProductDetailPanes = true;

			}

		}

		/** @noinspection PhpDeprecationInspection */
		$this->configuratorPage = $this->page;

		// Finally add the elements' HTML to the page
		// Current key, not the legacy 'page_to_element' alias - core reading its own deprecation shim is
		// what keeps the aliases from ever being retired.
		$questionIds = ConfigboxAssignmentsHelper::getPageQuestionIds($this->pageId);

		// That just makes the 'base' question view load (currently views are not auto-loaded)
		KenedoView::getView('ConfigboxViewQuestion');

		$this->questionsHtml = [];

		// Get the HTML for the page's elements into the view
		foreach ($questionIds as $questionId) {

			$question = ConfigboxQuestion::getQuestion($questionId);

			$questionViewClass = 'ConfigboxViewQuestion_'.ucfirst($question->question_type);
			/** @var ConfigboxViewQuestion $view */
			$view = KenedoView::getView($questionViewClass);
			$view->questionId = $questionId;
			$view->prepareTemplateVars();

			$this->questionsHtml[$questionId] = $view->getViewOutput();

			//LEGACY: Collect element data for page view. Remove with CB 4.0
			/** @noinspection PhpDeprecationInspection */
			$this->elements[$questionId] = $view->question;

			$this->questions[$questionId] = $view->question;
			$this->questionsData[$questionId] = $view->getConfiguratorData();
			unset($view);
		}

		if ($this->pageLayout->showsBlock('visualization') == false) {
			$this->showVisualization = false;
			$this->visualizationHtml = '';
		}
		elseif ($this->product->visualization_type == 'composite' && ConfigboxProductImageHelper::hasProductImage($this->cartPositionId)) {
			$this->showVisualization = true;
			$visualizationView = KenedoView::getView('ConfigboxViewBlockvisualization');
			$visualizationView->setPositionId($this->cartPositionId);
			$this->visualizationHtml = $visualizationView->getHtml();
		}
		elseif (ConfigboxVisualization::isGenerated($this->product)) {
			$this->showVisualization = true;
			$this->visualizationHtml = KenedoView::getView('ConfigboxViewGeneratedvisualization')->setPositionId($this->cartPositionId)->getHtml();
		}
		else {
			$this->showVisualization = false;
			$this->visualizationHtml = '';
		}

		$this->canQuickEdit = ConfigboxPermissionHelper::canQuickEdit();
		if ($this->canQuickEdit) {
			$this->pageEditButtonsHtml = ConfigboxQuickeditHelper::renderConfigurationPageButtons($this->page, $this->product);
		}

		$selectionsView = KenedoView::getView('ConfigboxViewBlockpricing');
		$selectionsView->setPageId($this->pageId);
		if ($this->pageLayout->showsBlock('overview')) {
			$this->selectionsHtml = $selectionsView->getHtml();
		}
		else {
			// No overview on the page: only what the price bar reads - the totals and the note on
			// prices on request - not the overview's templates.
			$selectionsView->pricing = $positionModel->getPricing();
			$selectionsView->showPricesOnRequest = ConfigboxConfiguratorApiHelper::showsPricesOnRequestNote();
			$this->selectionsHtml = '';
		}
		$this->pricingView = $selectionsView;

		$this->showNetPrices = ConfigboxPrices::showNetPrices();
		$this->showBarPrices = (ConfigboxConfiguratorApiHelper::mayShowPrices($this->product->id) && !empty($this->pricingView->pricing));
		$this->dispatchText = ($this->product->dispatch_time > 0) ? sprintf(KText::_('PRICEBAR_DISPATCH_DAYS', 'Ships in %s days'), intval($this->product->dispatch_time)) : '';
		$this->priceBarSticky = ((string) CbSettings::getInstance()->get('pricebar_sticky') !== '0');
		$this->showBarSecondLine = ((string) CbSettings::getInstance()->get('pricebar_second_line') !== '0');

		$changePageUrls = true;

		// The line quantity of the position being configured. On a fresh configuration it is 1; on
		// an edit from the cart it is whatever the line says — and a question type that DRIVES the
		// cart quantity (ConfigboxQuestion::providesCartQuantity) reads it at init to seed its
		// widget (configurator.getCartQuantity() on the JS side).
		$positionRow = KenedoModel::getModel('ConfigboxModelCartposition')->getPosition($this->cartPositionId);

		$configuratorData = array(
			'missingProductSelections'	=> $this->missingProductSelections,
			'cartPositionId'			=> $this->cartPositionId,
			'cartQuantity'				=> ($positionRow && !empty($positionRow->quantity)) ? (int) $positionRow->quantity : 1,
			'hasQuantityQuestion'		=> ConfigboxQuestion::hasCartQuantityQuestion($this->product->id),
			'productId'					=> $this->product->id,
			'pageId'					=> $this->page->id,
			// Without the prices this customer may not see: they are not in the page source either.
			'product'					=> ConfigboxConfiguratorApiHelper::withoutHiddenPrices($this->product, $this->product->id),
			'page'						=> $this->page,
			// The question VIEWS' data, not the records: each entry is the record's own keys with the
			// view's computed values over the top — the same flat shape this blob carried when the
			// view still wrote those values onto the records themselves.
			'questions'					=> ConfigboxConfiguratorApiHelper::withoutHiddenPrices($this->questionsData, $this->product->id, true),
			'dateFormat'				=> KText::_('CALENDAR_DATEFORMAT_JS', 'M d, yy'),
			'blockNavigationOnMissing'  => (bool) $this->blockNavigationOnMissing,
			'pageSequence'				=> $this->pageSequence,
			'changeUrlsOnNav'			=> $changePageUrls,
			// Links to this configuration (configbox/configurationlinks)
			'configurationLinkCode'		=> ConfigboxConfigurationLinks::getCodeForPage((int) $this->cartPositionId),
			'configurationLinkInUrl'	=> ConfigboxConfigurationLinks::isInUrl(),
			// Drawn for a visitor without a session yet (display()): configbox/configurationsession starts the
			// configuration under the visitor's session before anything else is sent
			'sessionPending'			=> KSession::isProvisional(),
			// The selections, for starting the configuration anew under the visitor's session (configbox/configurationsession)
			'restoreCode'				=> ConfigboxConfigurationLinks::getRestoreCode((int) $this->cartPositionId),
		);

		$this->configuratorDataJson = json_encode($configuratorData);

		// json-ld output
		if (CbSettings::getInstance()->get('structureddata') == 1
			&& CbSettings::getInstance()->get('structureddata_in') == 'configurator') {
			$this->structuredData = json_encode($productModel->getStructuredData($this->product->id));
		}

	}

	/**
	 * @param int $pageId
	 * @return $this
	 */
	function setPageId($pageId) {
		$this->pageId = $pageId;
		return $this;
	}

	/**
	 * @param int $cartPositionId
	 * @return $this
	 */
	function setCartPositionId($cartPositionId) {
		$this->cartPositionId = $cartPositionId;
		return $this;
	}

}
