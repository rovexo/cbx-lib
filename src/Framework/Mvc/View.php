<?php

namespace Rovexo\CbxCore\Framework\Mvc;

use ConfigboxTracking;
use ConfigboxViewHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Agents\Discovery\CatalogLink;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\NotFoundException as KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\Screens\BackOfficeViews;
use Rovexo\CbxCore\Framework\Mvc\Screens\EmbeddedList;
use Rovexo\CbxCore\Framework\Mvc\Screens\ListingData;
use Rovexo\CbxCore\Framework\Mvc\Screens\ListState;
use Rovexo\CbxCore\Framework\Mvc\Screens\OutputBuffer;
use Rovexo\CbxCore\Framework\Mvc\Screens\PageButtons;
use Rovexo\CbxCore\Framework\Mvc\Screens\PropertyAssets;
use Rovexo\CbxCore\Framework\Mvc\Screens\RecordInPage;
use Rovexo\CbxCore\Framework\Mvc\Screens\Stylesheets;
use Rovexo\CbxCore\Framework\Mvc\Screens\Templates;
use Rovexo\CbxCore\Framework\Mvc\Screens\Wrapper;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Mvc\ViewTools as KenedoViewHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Throwable;

use function array_merge;
use function define;
use function defined;
use function dirname;
use function get_class;
use function implode;
use function is_array;
use function json_encode;
use function strtolower;

use Rovexo\CbxCore\Cbx;

// A store's class may set a property it does not declare, as before PHP 8.2 (no notice in its logs). The
// component's own classes declare theirs: the level 0 analysis of the moved classes reports one that does not.
#[\AllowDynamicProperties]
#[LegacyName('KenedoView')]
class View {

	/**
	 * Returns the default model for the view. Is overwritten in each sub class.
	 *
	 * @return KenedoModel|NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	/**
	 * @var string $component Name of the component dealing with tasks in this view (e.g. com_configbox). Set during instantiation
	 */
	public $component = '';

	/**
	 * @var string $controllerName Name of the controller dealing with tasks in this view (e.g. admindashboard). To be
	 * overridden in sub classes
	 */
	public $controllerName = '';

	/**
	 * @var string $viewPath Absolute filesystem path to the view's class file. The value is figured out in getView and
	 * set in the constructor.
	 * @see KenedoView::getView, KenedoView::__construct()
	 */
	public $viewPath = '';

	/**
	 * @var string $className PHP class name of the view (think sub classes). Is automatically set in the constructor.
	 */
	public $className = '';

	/**
	 * @var string $view Name of the view
	 * @see KenedoView::getViewNameFromClass()
	 */
	public $view = '';

	/**
	 * @var bool Whether this is a back-office screen that is shown inside the admin frame (the
	 *           ConfigBox menu beside it, the area in-page links load into) when it is opened by its
	 *           own URL. Views named admin* are; any other back-office view says so here.
	 * @see KenedoController::wrapViewAndDisplay()
	 */
	public $usesAdminFrame = false;

	/**
	 * @var array $viewCssClasses Holds strings with CSS classes to add to the view's HTML wrapper
	 * @see KenedoView::addViewCssClasses(), KenedoView::renderViewCssClasses()
	 */
	public $viewCssClasses = array();

	/**
	 * @var string This will be filled into the Kenedo form's action attribute. It better mentions option, controller and output_mode=view_only
	 */
	public $formAction = '';

	/**
	 * @var array $pageTasks Holds information about the available tasks for this view
	 * @see KenedoView::display(), KenedoModel::getListingTasks(), KenedoModel::getDetailsTasks()
	 */
	public $pageTasks = array();

	/** @var bool The record is the system's own (a log row): values instead of inputs, Close instead of Save. @see KenedoModel::isRecordReadOnly */
	public $readOnlyRecord = false;

	/**
	 * @var string[] Array of HTML strings for filtering a listing
	 * @see KenedoView::getFilterInputs
	 */
	public $filterInputs;

	/**
	 * @var string For a listing narrowed by controls of its own (the quotes' filter panel): the address
	 *             that lifts them, while one of them is set. An empty list then says that nothing
	 *             matches and offers it. '' = only the filters in $filterInputs count.
	 */
	public $listFilterResetUrl = '';

	/**
	 * @var array $instances Holds all instances of KenedoView subclasses (think singleton)
	 * @see KenedoView::getView()
	 */
	static $instances = array();

	/**
	 * @var string Page title, shown on top of the page
	 * @see KenedoView::getPageTitle()
	 */
	public $pageTitle = '';

	/**
	 * @var string Can be set in prepareTemplateVars. Allows HTML, will show beneath the page title
	 */
	public $contentAfterTitle = '';

	/**
	 * @var string A list's own filter panel (HTML), for filters that are not properties' (the quotes list's).
	 * default-table.php puts it under the title, folded behind the toolbar's Filters button with the
	 * properties' filters - one button for both. Set in prepareTemplateVarsList(); '' for none.
	 */
	public $listFiltersHtml = '';

	/**
	 * @var bool Whether a filter of $listFiltersHtml is in use: the panel then shows, and the Filters button
	 * says so, like a property's filter in use.
	 */
	public $listFiltersInUse = false;

	/**
	 * @var string Record form (KPATH_DETAILS_TMPL): when set, the fields are folded under a disclosure with this
	 * text (closed to begin with); title, buttons and messages stay outside. '' shows them as always.
	 */
	public $fieldsFoldLabel = '';

	/**
	 * @var object[] $records Used in listings. Holds an array of objects with data used in a kenedo listing
	 * @see KenedoModel::getRecords()
	 */
	public $records;

	/**
	 * @var object $record Used in forms. Holds the data object of the view's default model
	 * @see KenedoModel::getRecord()
	 */
	public $record;

	/**
	 * @var object|null $recordForClient Used in forms. A clone of $record that the form serializes
	 * into its markup (data-record): credentials redacted, every property present. Declared because
	 * PHP 8.2+ deprecates dynamic properties, and Magento's developer mode turns that deprecation
	 * into an exception — every edit form there died with it.
	 * @see KenedoView::prepareTemplateVarsForm()
	 */
	public $recordForClient;

	/**
	 * @var KenedoProperty[] $properties (Sub-classes of KenedoProperty) Properties of the model used in this view
	 * @see KenedoModel::getProperties()
	 */
	public $properties;

	/**
	 * Can be set from outside in order to display a view programatically with arbitrary filters
	 *
	 * @var string[] Key/value pairs, key is the filter name (table alias . column name), value is the chosen value
	 * @see KenedoView::getFiltersFromUpdatedState()
	 */
	public $filters = array();

	/**
	 * @var array[] An array of arrays with 2 strings, keys are propertyName and direction
	 * @see KenedoView::getOrderingFromUpdatedState()
	 */
	public $orderingInfo;

	/**
	 * @var int[] An array of 2 ints, keys are start and limit
	 * @see KenedoView::getPaginationFromUpdatedState()
	 */
	public $paginationInfo;

	/**
	 * @var string $pagination Ready-made HTML for pagination
	 * @see KenedoViewHelper::getListingPagination
	 */
	public $pagination;

	/**
	 * @var int The records the listing has with its current filters, all pages (prepareTemplateVars() of a listing)
	 */
	public $listTotalCount = 0;

	/**
	 * @var bool While getListEmptyHtml() renders a part 'listempty': whether filters are in use
	 */
	public $listEmptyFiltered = false;

	/**
	 * @var string While getListEmptyHtml() renders a part 'listempty': where "Reset filters" leads ('' for the in-page reset)
	 */
	public $listEmptyResetUrl = '';

	/**
	 * Used in listings. Key/value pairs which will be sent as POST data when the listing gets updated.
	 * Has things like
	 * @var string[]
	 */
	public $listingData;

	/**
	 * @var bool $listing Indicates that the view deals with a listing, not an edit form
	 * @see KenedoController::display(), KenedoController::edit()
	 */
	public $listing = false;

	/**
	 * @var string $foreignKeyField Used for add-buttons of intra-lists. Holds the foreign key field name for child tables
	 */
	public $foreignKeyField;

	/**
	 * @var string $foreignKeyPresetValue Used for add-buttons of intra-lists. Holds the init value for $foreignKeyField in forms.
	 */
	public $foreignKeyPresetValue;

	/**
	 * @var string URL used for redirection after saving in edit forms, cancel etc. GET/POST param 'return' or referrer is used typically
	 * @see KenedoView::__construct
	 */
	public $returnUrl = '';

	/**
	 * Name of the template (normally called default). Some views can an individual custom template defined (products,
	 * configurator pages, elements, possibly more in the future). Most templates will have the name in the ID attribute
	 * of a wrapping div for styling etc.
	 *
	 * @var string $template Name of the template
	 */
	public $template = '';

	/**
	 * @var array
	 * @see KenedoModel::getRecordUsage()
	 */
	public $recordUsage;

	/**
	 * Gets you a singleton object of a view
	 *
	 * @template T of KenedoView
	 * @param class-string<T>|string $className
	 * @param string $path (optional) Filesystem path to the view class (if omitted Kenedo checks regular location, then
	 * customization location
	 *
	 * @return ($className is class-string<T> ? T : KenedoView) subclass of KenedoView
	 *
	 * @throws Exception if file is not found or class in file is not found
	 */
	static function getView($className, $path = NULL) {
		return Cbx::get(Views::class)->get((string) $className, (string) $path);
	}

	function __construct($className, $path) {

		$this->component 	= KenedoView::getComponentNameFromClass($className);
		$this->view 		= KenedoView::getViewNameFromClass($className);
		$this->className 	= $className;
		$this->viewPath		= $path;

		if (!defined('KPATH_TABLE_TMPL')) {
			define('KPATH_TABLE_TMPL', 	 dirname(__DIR__, 3).'/external/kenedo/tmpl/default-table.php');
		}

		if (!defined('KPATH_LISTING_TMPL')) {
			define('KPATH_LISTING_TMPL', 	 dirname(__DIR__, 3).'/external/kenedo/tmpl/default-list.php');
		}

		if (!defined('KPATH_DETAILS_TMPL')) {
			define('KPATH_DETAILS_TMPL', 	 dirname(__DIR__, 3).'/external/kenedo/tmpl/default-form.php');
		}

		if (KRequest::getString('return')) {
			$this->returnUrl = KLink::base64UrlDecode( KRequest::getString('return'));
		}
		elseif (!empty($_SERVER['HTTP_REFERER'])) {
			$this->returnUrl = $_SERVER['HTTP_REFERER'];
		}
		else {
			$this->returnUrl = '';
		}

	}

	static function getComponentNameFromClass($className) {
		return ClassNames::componentOf((string) $className, ClassNames::VIEW);
	}

	static function getViewNameFromClass($className) {
		return ClassNames::slugOf((string) $className, ClassNames::VIEW);
	}

	function getPageTitle() {
		return '';
	}

	function getHtml() {
		return Cbx::get(OutputBuffer::class)->capture(fn() => $this->display());
	}

	/**
	 * @var bool Whether display() puts getDocumentTitleText() into the browser's title (storefront pages: the cart
	 * exit, the order and quote pages, the areas, the account pages, the dealer locator). A view shown inside
	 * another one (getViewOutput()) never sets it.
	 */
	public $setsDocumentTitle = false;

	/**
	 * The browser's title for this page, when $setsDocumentTitle is on. Override it for a title that differs
	 * from the page's heading (getPageTitle()).
	 * @return string '' to leave the host's title
	 */
	function getDocumentTitleText() {
		return (string) $this->getPageTitle();
	}

	/**
	 * Gives the browser's tab this title where the host has none for the page: a host whose pages are routes has no
	 * menu item or page that names them.
	 * @param string $title
	 */
	protected function setDocumentTitleIfNone($title) {
		if (trim((string) $title) !== '' && trim((string) KenedoPlatform::p()->getDocumentTitle()) === '') {
			KenedoPlatform::p()->setDocumentTitle((string) $title);
		}
	}

	function display() {
		$this->prepareTemplateVars();
		if ($this->setsDocumentTitle && !KenedoPlatform::p()->isAdminArea()) {
			$title = $this->getDocumentTitleText();
			if ($title !== '') {
				KenedoPlatform::p()->setDocumentTitle($title);
			}
		}
		$this->renderView();
	}

	function prepareTemplateVars() {

		$this->addViewCssClasses();

		if ($this->listing) {
			$this->prepareTemplateVarsList();
		}
		else {
			$this->prepareTemplateVarsForm();
		}

	}

	/**
	 * Whether whoever is signed in may see the whole list. A screen that also shows people a part of it (the requests
	 * they decide) says no for them: then no records are loaded for the list, and the address does not choose the template.
	 *
	 * @return bool
	 */
	protected function mayShowWholeList() {
		return true;
	}

	protected function prepareTemplateVarsList() {
		$model = $this->getDefaultModel();

		if ($model === NULL) {
			// A view that shows no records, opened by its address: there is no list to show
			throw new KenedoNotFoundException('This view has no list: getDefaultModel() gives no model.', 404);
		}

		$this->pageTitle = $this->getPageTitle();
		$this->properties = $model->getPropertiesForListing();
		$this->formAction = KLink::getRoute('index.php?option='.$this->component.'&controller='.$this->controllerName.'&format=json', false);

		list($sortedBy, $direction) = Cbx::get(ListState::class)->getDefaultOrdering($model, $this->properties);

		$this->filters = array_merge($this->getFiltersFromUpdatedState(), $this->filters);
		$this->paginationInfo = $this->getPaginationFromUpdatedState();
		$this->orderingInfo = $this->getOrderingFromUpdatedState($sortedBy, $direction);

		// Counted first: a remembered page that the list no longer has is put right before the records are read
		$showsRecords = $this->mayShowWholeList();
		$totalCount = $showsRecords ? $model->getRecords($this->filters, array(), array(), NULL, true) : 0;
		$this->listTotalCount = (int) $totalCount;
		$this->paginationInfo = $this->getPaginationWithinTotal($this->paginationInfo, $totalCount);

		$this->records = $showsRecords ? $model->getRecords($this->filters, $this->paginationInfo, $this->orderingInfo) : array();

		$this->filterInputs = $this->getFilterInputs($this->filters);

		// With the page size as it is, also where all records fit on one page: it comes back with the next refresh, and
		// a 0 would be remembered as the choice of "All"
		$this->pagination = KenedoViewHelper::getListingPagination($totalCount, $this->paginationInfo);

		$this->pageTasks = $this->filterPageTasks($model->getListingTasks());

		$this->listingData = Cbx::get(ListingData::class)->get(
			$this, $this->properties, $this->paginationInfo, $this->orderingInfo,
			$this->getOwnerModelName(), Cbx::get(EmbeddedList::class)->getPropertyName((string) $this->ownerProperty)
		);
	}

	protected function prepareTemplateVarsForm() {
		$id = KRequest::getInt('id');
		$model = $this->getDefaultModel();

		$this->record = $id ? $model->getRecord($id) : $model->initData();

		// An old bookmark, or a link in a mail to something that was deleted since
		if ($id && !$this->record) {
			throw new KenedoNotFoundException(KText::sprintf('There is no record with ID %s to edit.', $id), 404);
		}

		$this->formAction = KLink::getRoute('index.php?option='.$this->component.'&controller='.$this->controllerName.'&output_mode=view_only', false);

		$this->recordUsage = $model->getRecordUsage($id);
		$this->properties = $model->getProperties();

		$this->recordForClient = null;
		$this->getRecordForClient();

		$name = !empty($this->record->title) ? $this->record->title : ($this->record->name ?? '');
		$this->pageTitle = $this->getPageTitle().(empty($name) ? '' : ': '.$name);

		$this->pageTasks = $this->filterPageTasks($model->getDetailsTasks());
		$this->readOnlyRecord = $model->isRecordReadOnly();
	}

	/**
	 * The copy of $record a form serializes into its markup (data-record), built on first use: every
	 * property's redactRecordForClient() has run (credentials blanked), and every property is present.
	 *
	 * Every form template reads this, never $record: it is redacted also for a view that overrides
	 * prepareTemplateVarsForm() (Settings, webhooks, payment methods, ...).
	 *
	 * @return object
	 */
	public function getRecordForClient() {
		if ($this->recordForClient === null) {
			$this->recordForClient = Cbx::get(RecordInPage::class)->make($this->record, (array) $this->properties);
		}

		return $this->recordForClient;
	}

	/**
	 * @deprecated Remove calls, method is no longer in use
	 * @return null
	 */
	function isAjaxSubview() {
		return NULL;
	}

	/**
	 * @deprecated Remove calls, method is no longer in use
	 * @return null
	 */
	function isInModal() {
		return NULL;
	}

	function addViewCssClasses() {
	    $this->viewCssClasses[] = 'kenedo-view';
		// By name: a store's styles tell the hosts apart with it
		$this->viewCssClasses[] = 'platform-'.KenedoPlatform::getName();
		$this->viewCssClasses[] = KenedoPlatform::p()->isAdminArea() ? 'in-backend':'in-frontend';
	}

	function renderViewCssClasses() {
		echo hsc(implode(' ',$this->viewCssClasses));
	}

	function getViewOutput($template = NULL) {
		return Cbx::get(OutputBuffer::class)->capture(fn() => $this->renderView($template));
	}

	/**
	 * Closes the output buffers opened above $level and drops what they hold. A template that throws must not leave
	 * its buffer open: PHP would flush it at the end of the request, and the half-rendered HTML would land in the
	 * response - after the JSON of a task, for instance, when the order e-mails render at shutdown.
	 *
	 * @param int $level ob_get_level() before the buffer was opened
	 */
	protected static function discardBuffersAbove($level) {
		Cbx::get(OutputBuffer::class)->discardAbove((int) $level);
	}

	/**
	 * Adds stylesheets, the requireJS AMD loader, the generator tag and the link to the catalogue for assistants (via
	 * platform methods). Tag and link are added here and not in renderView(), because product lists, products, questions and configurator pages render without the base method.
	 */
	function addAssets() {
		$this->includeStylesheets();
		$this->addAmdLoader();
		ConfigboxViewHelper::addGeneratorTag();
		Cbx::get(CatalogLink::class)->add();
	}

	/**
	 * Adds the requireJS AMD loader (via platform methods)
	 * @see ConfigboxViewHelper::addAmdLoader
	 */
	function addAmdLoader() {
		if (defined('KENEDO_LOADER_ADDED') == false) {
			ConfigboxViewHelper::addAmdLoader();
			define('KENEDO_LOADER_ADDED', true);
		}
	}

	/**
	 * @param string|null $template Template name to use
	 */
	function renderView($template = NULL) {
		if (KenedoPlatform::p()->getDocumentType() == 'html') {
			$this->addAssets();
		}

		$templates = Cbx::get(Templates::class);
		$asked = $template;

		// The address may name a template ("layout") - meant for the view the page is about. Other views of the same page
		// (a currency selector in a module) see it too and have no such template: they show their own default
		if ($asked === NULL && KRequest::getKeyword('option') == 'com_configbox' && (!$this->listing || $this->mayShowWholeList())) {
			$asked = KRequest::getKeyword('layout', 'default');
		}

		$name = $templates->clean((string) ($asked ?? 'default'));
		$path = $templates->find((string) $this->component, (string) $this->getViewPath(), ($template === NULL) ? array($name, 'default') : array($name));

		if ($path === '') {
			KLog::log('Template "'.$name.'" not found in "'.dirname($this->getViewPath()).'/tmpl/'.$name.'.php" for view "'.get_class($this).'".', 'debug');
			throw new Exception('View template not found.');
		}

		echo Cbx::get(OutputBuffer::class)->capture(fn() => $this->includeTemplate($path));
	}

	/**
	 * Renders a part that lives with ANOTHER view, with this view's variables - for a part two views share (the
	 * currency card of the customer area and the partner area): it has one home, so a store overrides it once.
	 * The part is looked up like renderView() looks up a view's own (the platform's template override, then
	 * data/customization/templates/<view>/<part>.php, then core's views/<view>/tmpl/<part>.php); `$this` in it is
	 * the calling view, so it reads what the caller put there.
	 *
	 * @param string $viewName The view the part belongs to, its folder name (commerce2customer)
	 * @param string $template The part's name (currency_card)
	 * @throws Exception When there is no such part
	 */
	function renderPartOf($viewName, $template) {
		$path = self::findPartPath($this->component, $viewName, $template);

		if ($path === '') {
			KLog::log('Template "'.$template.'" of view "'.$viewName.'" not found (rendered by "'.get_class($this).'").', 'debug');
			throw new Exception('View template not found.');
		}

		$this->includeTemplate($path);
	}

	/**
	 * Runs a template's file, given as the argument: `$this` in it is the view, and no variable is set yet.
	 * Private, so that a store's view may have a method of this name.
	 */
	private function includeTemplate() {
		include func_get_arg(0);
	}

	/**
	 * Where a view's part is: the platform's template override, then the store's
	 * data/customization/templates/<view>/<part>.php, then core's views/<view>/tmpl/<part>.php - the order renderView()
	 * looks in. For code outside a view that prints a part (a helper's markup), so a store can override it too.
	 *
	 * @param string $component com_configbox
	 * @param string $viewName  The view's folder name (commerce2partner)
	 * @param string $template  The part's name (tabs)
	 * @return string The file's path, or '' where there is none
	 */
	static function findPartPath($component, $viewName, $template) {
		return Cbx::get(Templates::class)->findPart((string) $component, (string) $viewName, (string) $template);
	}

	/**
	 * @see viewPath
	 * @return string
	 */
	function getViewPath() {
		return $this->viewPath;
	}

	function assign($key,$value) {
		$this->$key = $value;
	}

	function assignRef($key,$value) {
		$this->$key =& $value;
	}

	/**
	 * A listing without records: what shows instead of rows. Default: "Nothing here yet." / "Nothing matches these
	 * filters." with the reset (KenedoViewHelper::getEmptyListHtml()). A view changes it here, or with a template part
	 * of its own named 'listempty' (a store's templates/<view>/listempty.php too), which finds $this->listEmptyFiltered
	 * and $this->listEmptyResetUrl.
	 *
	 * @param bool   $isFiltered Filters are in use
	 * @param string $resetUrl   Where "Reset filters" leads, '' for the in-page reset
	 * @return string HTML
	 */
	function getListEmptyHtml($isFiltered, $resetUrl = '') {
		$this->listEmptyFiltered = (bool) $isFiltered;
		$this->listEmptyResetUrl = (string) $resetUrl;
		$html = $this->getListPartHtml('listempty');
		return ($html !== null) ? $html : KenedoViewHelper::getEmptyListHtml($isFiltered, $resetUrl);
	}

	/**
	 * Whether a listing without records leaves out its table (the column heads), so that what getListEmptyHtml()
	 * returns stands in its place. Default: the table stays.
	 *
	 * @param bool $isFiltered Filters are in use
	 * @return bool
	 */
	function hideListTableWhenEmpty($isFiltered) {
		return false;
	}

	/**
	 * A line under a listing's table, above the pagination ("Showing 1–6 of 214"). Default: the view's template part
	 * 'listfooter' when it has one (core or the store's templates/<view>/listfooter.php), else nothing.
	 *
	 * @return string HTML
	 */
	function getListFooterHtml() {
		$html = $this->getListPartHtml('listfooter');
		return ($html !== null) ? $html : '';
	}

	/**
	 * @param string $part A part of this view's own (listempty, listfooter)
	 * @return string|null Its output, null when the view has no such part
	 */
	protected function getListPartHtml($part) {
		$folder = Cbx::get(Templates::class)->getFolderName((string) $this->getViewPath());

		if ($folder === '' || self::findPartPath($this->component, $folder, $part) === '') {
			return null;
		}

		return Cbx::get(OutputBuffer::class)->capture(fn() => $this->renderPartOf($folder, $part));
	}

	/**
	 * The key this listing's remembered state (user filters, pagination, sorting) is stored
	 * under. EVERY listing has one: it defaults to the view name, which keeps the state
	 * semantics standalone list pages always had. What the key exists for is the embedded
	 * case — two intra-lists of the SAME child view on one form (a stock answers panel and a
	 * custom type's own answers list) used to share every bit of remembered state because the
	 * view name was the whole key. An embedder that wants its own state sets this before
	 * prepareTemplateVars() — childentries does, suffixing its property name.
	 *
	 * The key travels with list refreshes as the `list_instance_key` request parameter (it is
	 * part of listingData), so an AJAX reload writes state to the same slot the list was
	 * rendered with.
	 *
	 * @var string
	 * @see getListInstanceKey()
	 */
	public $listInstanceKey = '';

	/**
	 * For an intra-list: the model class and the property name of the childentries field it is
	 * embedded with (set by the childentries template). They travel with every list refresh
	 * (listingData), so the list can read its embedding's settings again - see getToolbarText().
	 *
	 * @var string
	 */
	public $ownerModel = '';

	/**
	 * @var string
	 * @see $ownerModel
	 */
	public $ownerProperty = '';

	/**
	 * The text an intra-list shows in its toolbar, beside its buttons: the embedding field's tooltip,
	 * when that field has the propdef setting tooltipAsText. Read from the model definition every
	 * time, never from the request: only the two names travel, and only a childentries field of a
	 * Kenedo model can supply text.
	 *
	 * @return string HTML, as tooltips are
	 */
	function getToolbarText() {
		return Cbx::get(EmbeddedList::class)->getText($this->getOwnerPropertyDefinition(), 'tooltipAsText', 'tooltip');
	}

	/**
	 * The heading an embedded list shows at the left of its toolbar, beside its buttons: the owning
	 * childentries property's label, when that property sets 'titleInListToolbar'. That lets a form
	 * drop the group (or the label) around the list and still name it.
	 *
	 * @return string Plain text, '' for none
	 */
	function getListToolbarTitle() {
		return Cbx::get(EmbeddedList::class)->getText($this->getOwnerPropertyDefinition(), 'titleInListToolbar', 'label');
	}

	/**
	 * The model whose form embeds this list, as the page carries it: the model's class under the namespace
	 * (the component's class, also where a store's class stands in for it), a store's own class as it is.
	 * From $ownerModel, or on a list refresh from the request that echoes it (listingData).
	 *
	 * Both forms are read: a page that was open during an update sends the name from before the namespaces
	 * (ConfigboxModelProducts), and a store's copy of the childentries template may set get_class() of a
	 * model or its old name. What goes back into the page is today's name. @see NewNames
	 *
	 * @return string '' when the list is not embedded
	 */
	protected function getOwnerModelName() {
		return Cbx::get(EmbeddedList::class)->getModelName((string) $this->ownerModel);
	}

	/**
	 * The definition of the childentries property this list is embedded by - from $ownerModel and
	 * $ownerProperty, or on a list refresh from the request that echoes them (listingData).
	 *
	 * @return array|null
	 */
	protected function getOwnerPropertyDefinition() {
		$list = Cbx::get(EmbeddedList::class);
		return $list->getDefinition($this->getOwnerModelName(), $list->getPropertyName((string) $this->ownerProperty));
	}

	/**
	 * @return string The resolved state key: the explicit override, else the request's
	 *                `list_instance_key` (a refresh echoing the key it was rendered with),
	 *                else the lowercased view name. Sanitized — it becomes a session-state
	 *                path segment.
	 */
	function getListInstanceKey() {
		$state = Cbx::get(ListState::class);

		if (!$this->listInstanceKey) {
			$this->listInstanceKey = $state->cleanKey(KRequest::getString('list_instance_key', '')) ?: strtolower($this->view);
		}

		return $state->cleanKey((string) $this->listInstanceKey);
	}

	/**
	 * @return string[] Array with filter names as keys and chosen values as value
	 */
	function getFiltersFromUpdatedState() {
		return Cbx::get(ListState::class)->getFilters($this->getListInstanceKey(), $this->getDefaultModel()->getFilterNames());
	}

	/**
	 * Items per page of a list nobody has resized yet.
	 */
	const DEFAULT_LIST_LIMIT = 25;

	/**
	 * The page (start + limit) the list shows, after merging what the request asks for into the
	 * state remembered for this list instance.
	 *
	 * Two things send the list back to its first page: a changed page size and a changed set of
	 * filters - the old start means nothing in either. Both are decided by comparing with what the
	 * list showed BEFORE this request, and "before" needs care on first use: nothing is stored for
	 * a list until a request names it, while the list was rendered with the defaults all along.
	 * A missing limit therefore counts as the default limit (comparing the requested 25 against a
	 * stored NULL read every first page click of a session as a page size change and threw the
	 * click away), and a missing filter fingerprint counts as "unknown", never as "different" -
	 * state written before the fingerprint existed must not cost the user a click either.
	 *
	 * Call it AFTER $this->filters is final: the fingerprint is taken from there, so it covers the
	 * filters an embedder presets as well (an intra-list remembered on page 3 for one parent record
	 * starts on page 1 for the next).
	 *
	 * @return int[] Keys start and limit. A limit of 0 means all records.
	 * @see getPaginationWithinTotal() for keeping the start inside the records there are
	 */
	function getPaginationFromUpdatedState() {
		return Cbx::get(ListState::class)->getPagination($this->getListInstanceKey(), (array) $this->filters, self::DEFAULT_LIST_LIMIT);
	}

	/**
	 * Keeps the start on a page the list has.
	 *
	 * A start past the last record is pulled back to the last page that has any. Records get deleted
	 * and lists shrink while the remembered page stays, and the state is per session, not per data -
	 * so a start beyond the end is ordinary, and the user who deleted the only row of page 7 expects
	 * page 6, not an empty list and not page 1.
	 *
	 * A start between two pages is moved to the beginning of its page. That is a page link rendered
	 * for the old page size, clicked while the new size was still loading: start 25 at 10 per page.
	 *
	 * @param int[] $paginationInfo As from getPaginationFromUpdatedState()
	 * @param int   $totalCount     Records the list has with its current filters
	 * @return int[]
	 */
	function getPaginationWithinTotal($paginationInfo, $totalCount) {
		return Cbx::get(ListState::class)->getPageWithin($this->getListInstanceKey(), $paginationInfo, (int) $totalCount);
	}

	function getOrderingFromUpdatedState($defaultPropertyName = null, $direction = 'ASC') {
		return Cbx::get(ListState::class)->getOrdering($this->getListInstanceKey(), $defaultPropertyName, (string) $direction);
	}

	/**
	 * @param string[] $filters array as from self::getFiltersFromUpdatedState
	 * @return string[] Array of HTML for each filter
	 * @see KenedoView::getFiltersFromUpdatedState
	 */
	function getFilterInputs($filters) {

		$model = $this->getDefaultModel();
		$props = $model->getProperties();

		$filterInputs = array();

		foreach ($props as $prop) {
			$input = $prop->getFilterInput($this, $filters);

			if (is_array($input)) {
				$filterInputs = array_merge($input, $filterInputs);
			}
			elseif(!empty($input)) {
				$name = $prop->getFilterName();
				$filterInputs[$name] = $input;
			}
		}

		return $filterInputs;

	}

	/**
	 * Gets the stylesheet URLs for the view and 'asks' the platform to add them to the HTML head. Filtering out
	 * duplicate URLs is done on the platform layer or by the platform itself.
	 * @throws Exception
	 */
	function includeStylesheets() {

		$urls = $this->getOptimizedStylesheetUrls();

		foreach ($urls as $url) {
			KenedoPlatform::p()->addStylesheet($url);
		}

	}

	/**
	 * Gets the stylesheet URLs from getStyleSheetUrls() and (depending on settings) looks for minified versions and
	 * adds a cache busting query string.
	 * @return string[]
	 * @throws Exception
	 */
	public function getOptimizedStylesheetUrls() {
		return Cbx::get(Stylesheets::class)->prepare(array_merge($this->getStyleSheetUrls(), $this->getPropertyStyleSheetUrls()));
	}

	/**
	 * These stylesheets get added server-side or by JS depending on if the view was rendered during document load or injected later.
	 * @return string[] Full URL to stylesheets that should be loaded for that view.
	 */
	function getStyleSheetUrls() {
		return Cbx::get(Stylesheets::class)->getOfEveryView((string) $this->view);
	}

	/**
	 * Add AMD module calls that should run only the first time the view gets injected (or found in the HTML during
	 * first load).
	 * Format is 'moduleId::functionName'. You can also just state 'moduleId' so that the module gets loaded, but no
	 * function gets called.
	 * @return string[] AMD modules to be loaded (e.g. array('configbox/admin::initBackend')).
	 */
	function getJsInitCallsOnce() {
		return Cbx::get(BackOfficeViews::class)->has((string) $this->view) ? array('configbox/admin::initBackendOnce') : array();
	}

	/**
	 * Add AMD module calls that should run each time the view gets injected.
	 * Format is 'moduleId::functionName'. You can also just state 'moduleId' so that the module gets loaded, but no
	 * function gets called.
	 * @return string[] AMD modules to be loaded (e.g. array('configbox/admin::initBackend')).
	 */
	function getJsInitCallsEach() {
		return Cbx::get(BackOfficeViews::class)->has((string) $this->view) ? array('configbox/admin::initBackendEach') : array();
	}

	/**
	 * Collects the 'moduleId::method' init calls declared by the view's properties (via KenedoProperty). Works for both
	 * the edit form ($this->properties holds the model's properties) and the listing ($this->properties holds the
	 * listing properties) - both are KenedoProperty objects and both get populated before getViewAttributes() renders.
	 *
	 * Used by getViewAttributes() to add property init calls alongside the view-level calls.
	 *
	 * @see KenedoProperty::getJsInitCallsOnce(), KenedoProperty::getJsInitCallsEach()
	 * @param string $propertyMethod Either 'getJsInitCallsOnce' or 'getJsInitCallsEach'
	 * @return string[] Init calls declared by the properties (de-duplicated)
	 */
	protected function getPropertyInitCalls($propertyMethod) {
		$assets = Cbx::get(PropertyAssets::class);
		$properties = $this->properties ?: array();
		return ($propertyMethod === 'getJsInitCallsOnce') ? $assets->getInitCallsOnce($properties) : $assets->getInitCallsEach($properties);
	}

	/**
	 * Collects the optional CSS file URLs declared by the view's properties (via KenedoProperty::getStyleSheetUrls()).
	 * Works for both the edit form ($this->properties holds the model's properties) and the listing ($this->properties
	 * holds the listing properties) - both are KenedoProperty objects and both get populated before
	 * getOptimizedStylesheetUrls() runs.
	 *
	 * Used by getOptimizedStylesheetUrls() to add property stylesheets alongside the view-level stylesheets, so they go
	 * through the same minified-variant lookup and cache busting and end up both in the page head (full page load) and
	 * in the view wrapper's data-stylesheets attribute (XHR injection).
	 *
	 * @see KenedoProperty::getStyleSheetUrls()
	 * @return string[] Stylesheet URLs declared by the properties (de-duplicated)
	 */
	protected function getPropertyStyleSheetUrls() {
		return Cbx::get(PropertyAssets::class)->getStylesheets($this->properties ?: array());
	}

	/**
	 * @return string[] CSS classes for the view's wrapping div
	 */
	function getViewCssClasses() {
		return Cbx::get(Wrapper::class)->getClasses($this);
	}

	/**
	 * For a view's content that another view embeds (the AI agents and Account security tabs inside the customer
	 * and the partner area): the attributes that make configbox/main run the view's own init calls on that content,
	 * without the wrapper's classes and its look. Print them on the content's root element together with the class
	 * `kenedo-embedded-view` - main.js looks for it next to .cb-content. The view-ready event (cbx:view-ready) fires
	 * for it too, with the embedded view's name.
	 *
	 * @return string The attributes, HTML-escaped
	 */
	function getEmbeddedViewAttributes() {
		$wrapper = Cbx::get(Wrapper::class);
		return $wrapper->toHtml($wrapper->getAttributesInsideAnotherView(
			$this,
			array_merge($this->getJsInitCallsOnce(), $this->getPropertyInitCalls('getJsInitCallsOnce')),
			array_merge($this->getJsInitCallsEach(), $this->getPropertyInitCalls('getJsInitCallsEach'))
		));
	}

	/**
	 * What showing this view means for conversion tracking (configbox/tracking). It travels on the view's wrapper, so an
	 * overridden template has it too.
	 *
	 * @return array events: [name, params][] pushed when the view is there; products: product id => item, for clicks
	 */
	function getTrackingData() {
		return array();
	}

	/** @return string getTrackingData() as JSON, '' while nothing is tracked */
	protected function getTrackingAttribute() {
		if (!ConfigboxTracking::isEnabled() || Cbx::get(BackOfficeViews::class)->has((string) $this->view)) {
			return '';
		}

		try {
			$data = $this->getTrackingData();
			KenedoObserver::triggerEvent('onConfigboxTrackingViewData', array(&$data, $this->view, $this));
		}
		catch (Throwable $e) {
			KLog::log('Conversion tracking: no data for view '.$this->view.': '.$e->getMessage(), 'error');
			return '';
		}

		return $data ? (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : '';
	}

	/**
	 * @return string Gives you all HTML attributes for the view's wrapping div (incl. class)
	 */
	function getViewAttributes() {
		$wrapper = Cbx::get(Wrapper::class);
		return $wrapper->toHtml($wrapper->getAttributes(
			$this,
			array_merge($this->getJsInitCallsOnce(), $this->getPropertyInitCalls('getJsInitCallsOnce')),
			array_merge($this->getJsInitCallsEach(), $this->getPropertyInitCalls('getJsInitCallsEach')),
			$this->getTrackingAttribute()
		));
	}

	/**
	 * The buttons of a list or a form, without those whoever is signed in may not use: they lack the permission, or
	 * are a regional sales manager whose screens leave it out. Leaving a form is always possible.
	 *
	 * @param array[] $tasks As KenedoModel::getListingTasks() / getDetailsTasks() answer
	 * @return array[]
	 */
	protected function filterPageTasks($tasks) {
		return Cbx::get(PageButtons::class)->filter((string) $this->component, (string) $this->controllerName, $tasks);
	}

}
