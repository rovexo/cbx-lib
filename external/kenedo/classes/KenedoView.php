<?php
class KenedoView {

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
	 * @param string $className
	 * @param string $path (optional) Filesystem path to the view class (if omitted Kenedo checks regular location, then
	 * customization location
	 *
	 * @return KenedoView subclass of KenedoView
	 *
	 * @throws Exception if file is not found or class in file is not found
	 */
	static function getView($className, $path = NULL) {

		// Abort if the view file cannot be found
		if ($path && is_file($path) == false) {
			$identifier = KLog::log('View class file not found in path "'.$path.'".', 'error');
			throw new Exception('View file for view class "'.$className.'" not found. Log Identifier: '.$identifier);
		}

		if (!$path) {

			// Figure out the component name by class name
			$component = self::getComponentNameFromClass($className);

			// Figure out the view name by class name
			$viewName = strtolower( substr($className, strpos($className, 'View') + 4 ) );

			// Prepare paths for both system and customization file location
			$regularPath 	= KenedoPlatform::p()->getComponentDir($component) .'/views/'. strtolower($viewName) .'/view.html.php';
			$customPath 	= KenedoPlatform::p()->getDirCustomization() .'/views/'. strtolower($viewName) .'/view.html.php';

			// Overwrite $path with the right one based on existence
			if (is_file($regularPath)) {
				$path = $regularPath;
			}
			elseif (is_file($customPath)) {
				$path = $customPath;
			}
			else {
				$identifier = KLog::log('View file not found in expected path "'.$regularPath.'" or "'.$customPath.'" for class "'.$className.'".', 'error');
				throw new Exception('View file for view class "'.$className.'" not found. Log Identifier: '.$identifier);
			}

		}

		// Load the file, unless the class is there (a store's system_overrides/ may have defined the class at boot: loading core's as well would be fatal)
		if (class_exists($className, false) == false) {
			require_once($path);
		}

		// Abort if the view class is not found in the file
		if (class_exists($className) == false) {
			$identifier = KLog::log('View class "'.$className.'" not found in file "'.$path.'".', 'error');
			throw new Exception('View class "'.$className.'" not found in the view file (File was found though). Identifier: '.$identifier);
		}

		return new $className($className, $path);

	}

	function __construct($className, $path) {

		$this->component 	= KenedoView::getComponentNameFromClass($className);
		$this->view 		= KenedoView::getViewNameFromClass($className);
		$this->className 	= $className;
		$this->viewPath		= $path;

		if (!defined('KPATH_TABLE_TMPL')) {
			define('KPATH_TABLE_TMPL', 	 __DIR__.'/../tmpl/default-table.php');
		}

		if (!defined('KPATH_LISTING_TMPL')) {
			define('KPATH_LISTING_TMPL', 	 __DIR__.'/../tmpl/default-list.php');
		}

		if (!defined('KPATH_DETAILS_TMPL')) {
			define('KPATH_DETAILS_TMPL', 	 __DIR__.'/../tmpl/default-form.php');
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
		return 'com_' . strtolower( substr($className, 0, strpos($className, 'View') ) );
	}

	static function getViewNameFromClass($className) {
		return strtolower( substr($className, strpos($className, 'View') + 4 ) );
	}

	function getPageTitle() {
		return '';
	}

	function getHtml() {
		$level = ob_get_level();
		ob_start();
		try {
			$this->display();
		}
		catch (Throwable $e) {
			self::discardBuffersAbove($level);
			throw $e;
		}
		return ob_get_clean();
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

	protected function prepareTemplateVarsList() {

		$model = $this->getDefaultModel();

		$this->pageTitle = $this->getPageTitle();

		$this->properties = $model->getPropertiesForListing();

		$this->formAction = KLink::getRoute('index.php?option='.$this->component.'&controller='.$this->controllerName.'&format=json', false);

		// Figure out what to use as default sorting prop - the model's say, else the ordering prop
		$defaultSortingProp = NULL;
		$defaultDirection = 'ASC';
		foreach ($this->properties as $property) {
			if ($property->getType() == 'ordering') {
				$defaultSortingProp = $property->propertyName;
			}
		}

		$modelDefault = $model->getDefaultListSort();
		if (is_array($modelDefault) && !empty($modelDefault[0])) {
			$defaultSortingProp = $modelDefault[0];
			$defaultDirection = (isset($modelDefault[1]) && strtoupper($modelDefault[1]) === 'DESC') ? 'DESC' : 'ASC';
		}

		$this->filters = array_merge($this->getFiltersFromUpdatedState(), $this->filters);
		$this->paginationInfo = $this->getPaginationFromUpdatedState();
		$this->orderingInfo = $this->getOrderingFromUpdatedState($defaultSortingProp, $defaultDirection);

		// Counted before the records are fetched, so a remembered page the list no longer reaches
		// is corrected first and the records are fetched once, for the page that gets shown.
		$totalCount = $model->getRecords($this->filters, array(), array(), NULL, true);
		$this->listTotalCount = (int) $totalCount;
		$this->paginationInfo = $this->getPaginationWithinTotal($this->paginationInfo, $totalCount);

		$this->records = $model->getRecords($this->filters, $this->paginationInfo, $this->orderingInfo);

		$this->filterInputs = $this->getFilterInputs($this->filters);

		// Add pagination HTML. The limit stays the real page size even when every record fits on one
		// page: it goes into listingData and comes back with the next refresh, so a limit zeroed here
		// ("it is all on one page anyway") was remembered as the user having picked 'All' - and the
		// list showed every record from then on, however many there were once a filter was lifted.
		$this->pagination = KenedoViewHelper::getListingPagination($totalCount, $this->paginationInfo);


		// A regional sales manager is offered the buttons they may use (the controller refuses the rest anyway).
		$this->pageTasks = ConfigboxCommerce2ManagerScope::filterPageTasks($this->controllerName, $model->getListingTasks());

		$listingData = array(
			'base-url'				=> KLink::getRoute('index.php?option='.hsc($this->component).'&controller='.hsc($this->controllerName).'&lang='.hsc(KText::getLanguageCode())),
			'option'				=> hsc($this->component),
			'controller'            => hsc($this->controllerName),
			'task'					=> 'display',
			'output_mode'			=> 'view_only',
			'list_instance_key'		=> hsc($this->getListInstanceKey()),
			'groupKey'				=> hsc(KenedoViewHelper::getGroupingKey($this->properties)),
			'limitstart'			=> hsc($this->paginationInfo['start']),
			'limit'					=> hsc($this->paginationInfo['limit']),
			'listing_order_property_name'	=> hsc(count($this->orderingInfo) ? $this->orderingInfo[0]['propertyName'] : ''),
			'listing_order_dir'				=> hsc(count($this->orderingInfo) ? $this->orderingInfo[0]['direction'] : ''),
			'return'				=> KLink::base64UrlEncode( KLink::getRoute('index.php?option='.hsc($this->component).'&controller='.hsc($this->controllerName).'&lang='.hsc(KText::getLanguageCode()), false) ),
			'ids'					=> '',
			'ordering-items'		=> '',
			'foreignKeyField'		=> KRequest::getKeyword('foreignKeyField', (!empty($this->foreignKeyField)) ? $this->foreignKeyField : ''),
			'foreignKeyPresetValue'	=> KRequest::getKeyword('foreignKeyPresetValue', (!empty($this->foreignKeyPresetValue)) ? $this->foreignKeyPresetValue : ''),
			'ownerModel'			=> hsc($this->ownerModel ?: preg_replace('/[^A-Za-z0-9_]/', '', KRequest::getString('ownerModel', ''))),
			'ownerProperty'			=> hsc($this->ownerProperty ?: preg_replace('/[^A-Za-z0-9_]/', '', KRequest::getString('ownerProperty', ''))),
		);

        // START - Prepare the href for for the add button
		$addLink = 'index.php?option='.hsc($this->component).'&controller='.hsc($this->controllerName).'&task=edit&id=0';

        if (!empty($this->foreignKeyField)) {
            $addLink .= '&prefill_'.$this->foreignKeyField.'='.$this->foreignKeyPresetValue;
        }
        if (KRequest::getKeyword('foreignKeyField')) {
            $addLink .= '&prefill_'.KRequest::getKeyword('foreignKeyField').'='.KRequest::getInt('foreignKeyPresetValue', '0');
        }
        $addLink .= '&return='.$listingData['return'];

        $listingData['add-link'] = KLink::base64UrlEncode( KLink::getRoute($addLink, false) );
        // END - Prepare the href for for the add button

        $this->listingData = $listingData;

	}

	protected function prepareTemplateVarsForm() {

		$id = KRequest::getInt('id');
		$model = $this->getDefaultModel();

		if ($id) {

			$this->record = $model->getRecord($id);

			// An id with no record behind it is an ordinary thing to be sent - a bookmarked edit link
			// to something since deleted, a stale link in a mail, a mistyped id - and it has to be
			// caught HERE: getRecord() answers NULL, and the clone below died on `clone NULL`, so the
			// operator was shown "__clone method called on non-object" for a record that simply is
			// not there. Same hole the copy task had, same cure. @see KenedoController::copy()
			if (!$this->record) {
				throw new KenedoNotFoundException(KText::sprintf('There is no record with ID %s to edit.', $id), 404);
			}

		}
		else {
			$this->record = $model->initData();
		}

		$this->formAction = KLink::getRoute('index.php?option='.$this->component.'&controller='.$this->controllerName.'&output_mode=view_only', false);

		$this->recordUsage = $model->getRecordUsage($id);
		$this->properties = $model->getProperties();

		// The copy the form serializes into its markup (data-record) — credential-bearing
		// properties blank themselves here; the real record stays untouched for rendering. Every
		// property missing from the record (layout properties own no column) gets an empty entry:
		// the client visibility pass iterates the RECORD's keys, so a conditional property absent
		// from it would never have its appliesWhen evaluated (group-starts get the same injection
		// on the client side).
		$this->recordForClient = null;
		$this->getRecordForClient();

		if (!empty($this->record->title)) {
			$this->pageTitle = $this->getPageTitle() . ': ' . $this->record->title;
		} elseif (!empty($this->record->name)) {
			$this->pageTitle = $this->getPageTitle() . ': ' . $this->record->name;
		} else {
			$this->pageTitle = $this->getPageTitle();
		}

		$this->pageTasks = ConfigboxCommerce2ManagerScope::filterPageTasks($this->controllerName, $model->getDetailsTasks());
		$this->readOnlyRecord = $model->isRecordReadOnly();

	}

    /**
     * @deprecated Remove calls, method is no longer in use
     * @return null
     */
	/**
	 * The copy of $record a form serializes into its markup (data-record), built on first use: every
	 * property's redactRecordForClient() has run (credentials blanked), and every property is present.
	 *
	 * Every form template reads this, never $record: a view that overrides prepareTemplateVarsForm()
	 * (Settings, webhooks, payment methods, ...) used to skip the redaction, and the Settings form put
	 * the whole settings record - licence key, API keys - into the page source until 2026-12-13.
	 *
	 * @return object
	 */
	public function getRecordForClient() {

		if ($this->recordForClient === null) {

			$this->recordForClient = is_object($this->record) ? clone $this->record : new stdClass();

			foreach ((array) $this->properties as $formProperty) {
				$formProperty->redactRecordForClient($this->recordForClient);
				if (isset($this->recordForClient->{$formProperty->propertyName}) == false) {
					$this->recordForClient->{$formProperty->propertyName} = '';
				}
			}

		}

		return $this->recordForClient;
	}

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
		$this->viewCssClasses[] = 'platform-'.KenedoPlatform::getName();
		$this->viewCssClasses[] = KenedoPlatform::p()->isAdminArea() ? 'in-backend':'in-frontend';
	}

	function renderViewCssClasses() {
		echo hsc(implode(' ',$this->viewCssClasses));
	}

	function getViewOutput($template = NULL) {
		$level = ob_get_level();
		ob_start();
		try {
			$this->renderView($template);
		}
		catch (Throwable $e) {
			self::discardBuffersAbove($level);
			throw $e;
		}
		$content = ob_get_clean();
		return $content;
	}

	/**
	 * Closes the output buffers opened above $level and drops what they hold. A template that throws must not leave
	 * its buffer open: PHP would flush it at the end of the request, and the half-rendered HTML would land in the
	 * response - after the JSON of a task, for instance, when the order e-mails render at shutdown.
	 *
	 * @param int $level ob_get_level() before the buffer was opened
	 */
	protected static function discardBuffersAbove($level) {
		while (ob_get_level() > $level) {
			ob_end_clean();
		}
	}

	/**
	 * Adds stylesheets, the requireJS AMD loader and the generator tag (via platform methods). The tag is added here and
	 * not in renderView(), because product lists, products, questions and configurator pages render without the base method.
	 */
	function addAssets() {
		$this->includeStylesheets();
		$this->addAmdLoader();
		ConfigboxViewHelper::addGeneratorTag();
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

		// Whether the template name came from the request rather than from the caller. It matters
		// further down: a layout asked for in the URL is meant for the page's main view, but every
		// view rendered during the request sees it.
		$templateFromRequest = false;

		if ($template === NULL) {
			if (KRequest::getKeyword('option') == 'com_configbox') {
				$template = KRequest::getKeyword('layout','default');
				$templateFromRequest = true;
			}
		}
		if ($template === NULL) {
			$template = 'default';
		}

		$template = str_replace(array(DIRECTORY_SEPARATOR, '/', "\\") , '', $template);
		$template = str_replace('.', '', $template);

		$viewFolder = dirname($this->getViewPath());
		$viewName = strtolower(substr($viewFolder,\strrpos($viewFolder, DIRECTORY_SEPARATOR) + 1));

		// A layout named in the URL applies to the view that page is about. Any other view rendered
		// in the same request — a module block such as the currency selector, a block inside the
		// page — sees the same request variable and would look for a template named after someone
		// else's layout. That template does not exist for it, and the whole page died with "View
		// template not found": /account.html?layout=login took the site down with it wherever the
		// currency module was published. So a layout that came from the request falls back to the
		// view's own default. A template name passed by a caller is still required to exist.
		$templateCandidates = array($template);

		if ($templateFromRequest == true && $template != 'default') {
			$templateCandidates[] = 'default';
		}

		$output = NULL;

		foreach ($templateCandidates as $templateCandidate) {

			$templatePaths = array();
			// Joomla-typical template override location
			$templatePaths['templateOverride'] 	= KenedoPlatform::p()->getTemplateOverridePath($this->component, $viewName, $templateCandidate);
			// Custom template for the view's template
			$templatePaths['customTemplate'] 	= KenedoPlatform::p()->getDirCustomization() .'/templates/'. $viewName .'/'. $templateCandidate.'.php';
			// Original template for that view
			$templatePaths['defaultTemplate'] 	= dirname($this->getViewPath()).'/tmpl/'.$templateCandidate.'.php';

			foreach ($templatePaths as $templatePath) {
				if (is_file($templatePath)) {
					$level = ob_get_level();
					ob_start();
					try {
						include($templatePath);
					}
					catch (Throwable $e) {
						self::discardBuffersAbove($level);
						throw $e;
					}
					$output = ob_get_clean();
					break 2;
				}
			}

		}

		if ($output === null) {
			KLog::log('Template "'.$template.'" not found in "'.$templatePaths['defaultTemplate'].'" for view "'.get_class($this).'".', 'debug');
			throw new Exception('View template not found.');
		}

		echo $output;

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

		$templatePath = self::findPartPath($this->component, $viewName, $template);

		if ($templatePath === '') {
			KLog::log('Template "'.$template.'" of view "'.$viewName.'" not found (rendered by "'.get_class($this).'").', 'debug');
			throw new Exception('View template not found.');
		}

		include($templatePath);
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

		$viewName = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $viewName));
		$template = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $template));

		$templatePaths = array(
			KenedoPlatform::p()->getTemplateOverridePath($component, $viewName, $template),
			KenedoPlatform::p()->getDirCustomization().'/templates/'.$viewName.'/'.$template.'.php',
			KenedoPlatform::p()->getComponentDir($component).'/views/'.$viewName.'/tmpl/'.$template.'.php',
		);

		foreach ($templatePaths as $templatePath) {
			if ($templatePath && is_file($templatePath)) {
				return $templatePath;
			}
		}

		return '';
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
		$viewFolder = dirname($this->getViewPath());
		$folder = strtolower(substr($viewFolder, strrpos($viewFolder, DIRECTORY_SEPARATOR) + 1));
		if ($folder === '' || self::findPartPath($this->component, $folder, $part) === '') {
			return null;
		}
		ob_start();
		$this->renderPartOf($folder, $part);
		return ob_get_clean();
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

		$definition = $this->getOwnerPropertyDefinition();

		if (!$definition || empty($definition['tooltipAsText']) || empty($definition['tooltip'])) {
			return '';
		}

		return $definition['tooltip'];

	}

	/**
	 * The heading an embedded list shows at the left of its toolbar, beside its buttons: the owning
	 * childentries property's label, when that property sets 'titleInListToolbar'. That lets a form
	 * drop the group (or the label) around the list and still name it.
	 *
	 * @return string Plain text, '' for none
	 */
	function getListToolbarTitle() {

		$definition = $this->getOwnerPropertyDefinition();

		if (!$definition || empty($definition['titleInListToolbar']) || empty($definition['label'])) {
			return '';
		}

		return (string) $definition['label'];

	}

	/**
	 * The definition of the childentries property this list is embedded by - from $ownerModel and
	 * $ownerProperty, or on a list refresh from the request that echoes them (listingData).
	 *
	 * @return array|null
	 */
	protected function getOwnerPropertyDefinition() {

		$modelClass = $this->ownerModel ?: preg_replace('/[^A-Za-z0-9_]/', '', KRequest::getString('ownerModel', ''));
		$propertyName = $this->ownerProperty ?: preg_replace('/[^A-Za-z0-9_]/', '', KRequest::getString('ownerProperty', ''));

		// Only ConfigBox model classes: the name may come from a request.
		if ($modelClass === '' || $propertyName === '' || stripos($modelClass, 'ConfigboxModel') !== 0) {
			return NULL;
		}

		try {
			$model = KenedoModel::getModel($modelClass);
		}
		catch (Throwable $e) {
			return NULL;
		}

		if (!($model instanceof KenedoModel)) {
			return NULL;
		}

		$definitions = $model->getEffectivePropertyDefinitions();
		$definition = isset($definitions[$propertyName]) ? $definitions[$propertyName] : NULL;

		if (!$definition || $definition['type'] !== 'childentries') {
			return NULL;
		}

		return $definition;

	}

	/**
	 * @return string The resolved state key: the explicit override, else the request's
	 *                `list_instance_key` (a refresh echoing the key it was rendered with),
	 *                else the lowercased view name. Sanitized — it becomes a session-state
	 *                path segment.
	 */
	function getListInstanceKey() {

		if (!$this->listInstanceKey) {
			$fromRequest = preg_replace('/[^a-z0-9_\-]/', '', strtolower(KRequest::getString('list_instance_key', '')));
			$this->listInstanceKey = ($fromRequest) ?: strtolower($this->view);
		}

		return preg_replace('/[^a-z0-9_\-]/', '', strtolower($this->listInstanceKey));

	}

	/**
	 * @return string[] Array with filter names as keys and chosen values as value
	 */
	function getFiltersFromUpdatedState() {

		$model = $this->getDefaultModel();

		$filterNames = $model->getFilterNames();

		$filters = array();

		foreach ($filterNames as $filterName) {
			$path = $this->getListInstanceKey().'.'.$filterName;
			$requestName = 'filter_'. str_replace('.', '$', $filterName);
			$value = KenedoViewHelper::getUpdatedState($path, $requestName, '', 'string');
			// 'all' is the "No ... filter" choice of every filter dropdown, '' an emptied search box.
			// Those two mean "no filter" and nothing else does - '0' least of all: it is the "No"
			// choice of the boolean and published filters, and a legitimate thing to search for.
			if ($value === 'all' || $value === '' || $value === NULL) {
				KenedoViewHelper::unsetState($path);
			}
			else {
				$filters[$filterName] = $value;
			}

		}

		return $filters;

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

		$key = $this->getListInstanceKey();

		$prevLimit = (int) KenedoViewHelper::getState($key.'.listing_limit', self::DEFAULT_LIST_LIMIT);
		$prevFilterFingerprint = KenedoViewHelper::getState($key.'.listing_filter_fingerprint');

		// Get the info from updated state
		$paginationInfo = array(
			'start'=> max(0, (int) KenedoViewHelper::getUpdatedState( $key.'.listing_start',	'limitstart', 	0,	'int')),
			'limit'=> max(0, (int) KenedoViewHelper::getUpdatedState( $key.'.listing_limit', 	'limit', 		self::DEFAULT_LIST_LIMIT,	'int')),
		);

		// Values as strings and keys in order: the same filter arrives as an int from an embedder's
		// record and as a string from the refresh that follows.
		$filters = array_map('strval', array_filter((array) $this->filters, 'is_scalar'));
		ksort($filters);
		$filterFingerprint = md5(json_encode($filters));
		KenedoViewHelper::setState($key.'.listing_filter_fingerprint', $filterFingerprint);

		$startIsStale = (
			// Limit of 0 means show all, so there is only one page
			$paginationInfo['limit'] == 0
			|| $paginationInfo['limit'] != $prevLimit
			|| ($prevFilterFingerprint !== NULL && $prevFilterFingerprint !== $filterFingerprint)
		);

		// Written back, not just returned: a refresh echoes the start the list was rendered with,
		// but a full page load reads the state and would bring the stale start back.
		if ($startIsStale && $paginationInfo['start'] != 0) {
			$paginationInfo['start'] = 0;
			KenedoViewHelper::setState($key.'.listing_start', 0);
		}

		return $paginationInfo;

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

		$limit = $paginationInfo['limit'];

		// A limit of 0 means all records, on one page that starts at 0 already
		if ($limit <= 0) {
			return $paginationInfo;
		}

		$start = $paginationInfo['start'] - ($paginationInfo['start'] % $limit);

		if ($start > 0 && $start >= $totalCount) {
			$lastPage = ($totalCount > 0) ? (int) floor(($totalCount - 1) / $limit) : 0;
			$start = $lastPage * $limit;
		}

		if ($start != $paginationInfo['start']) {
			$paginationInfo['start'] = $start;
			KenedoViewHelper::setState($this->getListInstanceKey().'.listing_start', $start);
		}

		return $paginationInfo;

	}

	function getOrderingFromUpdatedState($defaultPropertyName = null, $direction = 'ASC') {

		$instructions = array(
			array(
				'propertyName'	=> KenedoViewHelper::getUpdatedState( $this->getListInstanceKey().'.listing_order_property_name',	'listing_order_property_name', 	$defaultPropertyName, 'string'),
				'direction'		=> KenedoViewHelper::getUpdatedState( $this->getListInstanceKey().'.listing_order_dir',				'listing_order_dir', 			$direction, 		'string'),
			)
		);

		if (empty($instructions[0]['propertyName'])) {
			return array();
		}
		else {
			return $instructions;
		}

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

		// Stylesheets are the view's own ones plus any declared by the view's properties (see KenedoProperty)
		$viewStylesheetUrls = $this->getStyleSheetUrls();
		$propertyStylesheetUrls = $this->getPropertyStyleSheetUrls();
		$urls = array_merge($viewStylesheetUrls, $propertyStylesheetUrls);

		$useMinifiedCss = CbSettings::getInstance()->get('use_minified_css');
		$baseUrlAssets = KenedoPlatform::p()->getUrlAssets();
		$baseDirAssets = KenedoPlatform::p()->getDirAssets();
		$baseUrlAssetsCustom = KenedoPlatform::p()->getUrlCustomizationAssets();
		$baseDirAssetsCustom = KenedoPlatform::p()->getDirCustomizationAssets();

		$useCacheBusting = CbSettings::getInstance()->get('use_assets_cache_buster');
		$cacheBusterQs = 'version='.ConfigboxViewHelper::getCacheBusterValue();

		$customCss = KenedoPlatform::p()->getUrlCustomizationAssets().'/css/custom.css';
		// Put the custom CSS last
		$urls = array_unique($urls);
		foreach ($urls as $key=>$url) {
			if (strstr($url, $customCss) !== false) {
				$urls[] = $url;
				unset($urls[$key]);
				break;
			}
		}
		unset($url);

		foreach ($urls as &$url) {

			if ($useMinifiedCss) {

				// The .min.css where there is one: stylesheets are swapped one by one, and not every one has a
				// minified copy (a store's own never do). No date comparison - the setting decides.
				if (strpos($url, $baseUrlAssets) === 0) {
					$pathDir = str_replace($baseUrlAssets, $baseDirAssets, $url);
					$pathDirMin = str_replace('.css', '.min.css', $pathDir);
					if (is_file($pathDirMin)) {
						$url = str_replace($baseDirAssets, $baseUrlAssets, $pathDirMin);
					}
				}

				// Same for customization assets
				if (strpos($url, $baseUrlAssetsCustom) === 0) {
					$pathDir = str_replace($baseUrlAssetsCustom, $baseDirAssetsCustom, $url);
					$pathDirMin = str_replace('.css', '.min.css', $pathDir);
					if (is_file($pathDirMin)) {
						$url = str_replace($baseDirAssetsCustom, $baseUrlAssetsCustom, $pathDirMin);
					}
				}

			}

			if ($useCacheBusting) {
				// Add cache busting GET param (but only if the stylesheet is from our system)
				if (strstr($url, $baseUrlAssetsCustom) || strstr($url, $baseUrlAssets)) {
					$url .= ((strpos($url, '?') === false) ? '?':'&') . $cacheBusterQs;
				}
			}

		}

		return $urls;

	}

	/**
	 * These stylesheets get added server-side or by JS depending on if the view was rendered during document load or injected later.
	 * @return string[] Full URL to stylesheets that should be loaded for that view.
	 */
	function getStyleSheetUrls() {

		$urls = array(
			KenedoPlatform::p()->getUrlAssets().'/kenedo/external/bootstrap-5.3.8/css/bootstrap-namespaced.css',
			KenedoPlatform::p()->getUrlAssets().'/kenedo/external/fontawesome-free-5.15.4-web/css/all.css',
		);

		if (KenedoPlatform::p()->isAdminArea() == true || strpos($this->view, 'admin') === 0) {
			// The admin theme tokens (--cb-* custom properties, light/dark/auto) must load before the
			// admin stylesheets that consume them. See assets/css/admin-theme.css.
			$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/admin-theme.css';
			$urls[] = KenedoPlatform::p()->getUrlAssets().'/kenedo/external/jquery.ui-1.12.1/jquery-ui-prefixed.css';
			// Admin selects use Tom Select (Bootstrap 5 theme) since Slice 5. The storefront's customer form
			// loads the same theme from its own view; neither uses Chosen any more.
			$urls[] = KenedoPlatform::p()->getUrlAssets().'/kenedo/external/tom-select-2.6.2/css/tom-select.bootstrap5.css';
			$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/admin.css';
		}

		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/general.css';

		// Host-adaptation stylesheets (assets/css/hosts/) - the platform picks the ones matching the
		// current platform, area and host theme. They load after all regular ConfigBox stylesheets so
		// their anti-bleed counters win, but before custom.css so customizations keep the last word.
		foreach (KenedoPlatform::p()->getHostStyleSheetUrls() as $hostCssUrl) {
			$urls[] = $hostCssUrl;
		}

		if (file_exists(KenedoPlatform::p()->getDirCustomizationAssets().'/css/custom.css')) {
			$urls[] = KenedoPlatform::p()->getUrlCustomizationAssets().'/css/custom.css';
		}

		return $urls;

	}

	/**
	 * Add AMD module calls that should run only the first time the view gets injected (or found in the HTML during
	 * first load).
	 * Format is 'moduleId::functionName'. You can also just state 'moduleId' so that the module gets loaded, but no
	 * function gets called.
	 * @return string[] AMD modules to be loaded (e.g. array('configbox/admin::initBackend')).
	 */
	function getJsInitCallsOnce() {

		$calls = array();

		if (KenedoPlatform::p()->isAdminArea() == true || strpos($this->view, 'admin') === 0) {
			$calls[] = 'configbox/admin::initBackendOnce';
		}

		return $calls;
	}

	/**
	 * Add AMD module calls that should run each time the view gets injected.
	 * Format is 'moduleId::functionName'. You can also just state 'moduleId' so that the module gets loaded, but no
	 * function gets called.
	 * @return string[] AMD modules to be loaded (e.g. array('configbox/admin::initBackend')).
	 */
	function getJsInitCallsEach() {

        $calls = array();

        if (KenedoPlatform::p()->isAdminArea() == true || strpos($this->view, 'admin') === 0) {
            $calls[] = 'configbox/admin::initBackendEach';
        }

        return $calls;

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

		$calls = array();

		if (empty($this->properties)) {
			return $calls;
		}

		foreach ($this->properties as $property) {
			foreach ($property->$propertyMethod() as $call) {
				if (in_array($call, $calls, true) == false) {
					$calls[] = $call;
				}
			}
		}

		return $calls;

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

		$urls = array();

		if (empty($this->properties)) {
			return $urls;
		}

		foreach ($this->properties as $property) {
			foreach ($property->getStyleSheetUrls() as $url) {
				if (in_array($url, $urls, true) == false) {
					$urls[] = $url;
				}
			}
		}

		return $urls;

	}

	/**
	 * @return string[] CSS classes for the view's wrapping div
	 */
	function getViewCssClasses() {

		$classes = array(
			'cb-content',
			'kenedo-view',
			'view-'.$this->view,
		);

		// Add Joomla page classes (which can be set in the menu item parameters)
		if (KenedoPlatform::p()->isSiteArea()) {
			$pageClass = KenedoPlatform::p()->getAppParameters()->get('pageclass_sfx');
			if ($pageClass) {
				// There may be multiple classes set
				$pageClasses = explode(' ', $pageClass);
				foreach ($pageClasses as $pageClass) {
					// For preventing class conflicts, we prepend page-class- to each
					$classes[] = 'page-class-'.$pageClass;
				}
			}
		}

		// The store's colour scheme, for every view drawn in the storefront design
		if (KenedoPlatform::p()->isAdminArea() == false && strpos($this->view, 'admin') !== 0) {
			$schemeClass = ConfigboxStorefrontSchemeHelper::getCssClass();
			if ($schemeClass !== '' && ConfigboxStorefrontSchemeHelper::isStorefrontDesign($this->getStyleSheetUrls())) {
				$classes[] = $schemeClass;
			}
		}

		return $classes;

	}

	/**
	 * @return string Gives you all HTML attributes for the view's wrapping div (incl. class)
	 */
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

		$attributes = array(
			'data-view-id' => $this->view,
			'data-stylesheets' => '[]',
			'data-init-calls-once' => json_encode(array_merge($this->getJsInitCallsOnce(), $this->getPropertyInitCalls('getJsInitCallsOnce')), JSON_UNESCAPED_SLASHES),
			'data-init-calls-each' => json_encode(array_merge($this->getJsInitCallsEach(), $this->getPropertyInitCalls('getJsInitCallsEach')), JSON_UNESCAPED_SLASHES),
		);

		$attributePairs = array();
		foreach ($attributes as $key => $value) {
			$attributePairs[] = $key.'="'.hsc($value).'"';
		}

		return implode(' ', $attributePairs);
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

		if (KenedoPlatform::p()->isAdminArea() || strpos($this->view, 'admin') === 0 || !ConfigboxTracking::isEnabled()) {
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

	function getViewAttributes() {

		$attributes = array();

		$attributes['class'] = implode(' ', $this->getViewCssClasses());
		$attributes['data-view-id'] = $this->view;

		// Published for the scripts that enhance <select>s with Tom Select (configbox/customerform on the
		// storefront, configbox/admin in the backend): the placeholder of the search field they put at the top
		// of a long dropdown. It lives here because it is the one wrapper every view emits, so both scripts can
		// read it the same way, and because a string shown to visitors has to come from KText rather than JS.
		$attributes['data-text-search'] = KText::_('Type to search');
		// ... and what its list says when nothing matches (Tom Select's own text is English)
		$attributes['data-text-no-results'] = KText::_('TOMSELECT_NO_RESULTS', 'No matches');

		// Admin light/dark: ConfigBox's admin CSS is driven by the standard data-bs-theme attribute. The
		// platform resolves the host's scheme; an explicit light/dark is stamped on the view wrapper,
		// 'auto' is left unstamped so the prefers-color-scheme fallback in admin-theme.css follows the OS.
		//
		// Joomla too, since 2026-09-07. It used to be skipped there ("Atum stamps <html>, we inherit") -
		// but Atum stamps NOTHING when its colour-scheme parameter is empty, which a site configured
		// before the parameter existed carries, and then it renders light while ConfigBox's OS fallback
		// went dark on the same page. The platform mirrors Atum's resolution and answers 'light' for
		// that case; stamping it here is what keeps the fallback off. When Atum does stamp <html>, the
		// wrapper carries the same value - harmless.
		if (KenedoPlatform::p()->isAdminArea() || strpos($this->view, 'admin') === 0) {
			$colorScheme = KenedoPlatform::p()->getAdminColorScheme();
			if ($colorScheme == 'light' || $colorScheme == 'dark') {
				$attributes['data-bs-theme'] = $colorScheme;
			}
		}

		// The page's own view - the one the request names - is where the storefront's skip link leads
		// (configbox/a11y). Not for a view fetched into a page later.
		if (!KenedoPlatform::p()->isAdminArea() && strpos($this->view, 'admin') !== 0 && KRequest::getKeyword('output_mode') != 'view_only' && $this->view === KRequest::getKeyword('view', '')) {
			$attributes['data-cb-main'] = '1';
		}

		// Add required stylesheets (but only if the view gets rendered for HTML injection, because CSS combiners mess up things)
		if (KRequest::getKeyword('output_mode') == 'view_only') {
			$attributes['data-stylesheets'] = json_encode($this->getOptimizedStylesheetUrls(), JSON_UNESCAPED_SLASHES);
		}
		else {
			$attributes['data-stylesheets'] = '[]';
		}

		// Init calls are the view's own calls plus any calls declared by the view's properties (see KenedoProperty)
		$initCallsOnce = array_merge($this->getJsInitCallsOnce(), $this->getPropertyInitCalls('getJsInitCallsOnce'));
		$initCallsEach = array_merge($this->getJsInitCallsEach(), $this->getPropertyInitCalls('getJsInitCallsEach'));

		$attributes['data-init-calls-once'] = json_encode($initCallsOnce, JSON_UNESCAPED_SLASHES);
		$attributes['data-init-calls-each'] = json_encode($initCallsEach, JSON_UNESCAPED_SLASHES);

		$tracking = $this->getTrackingAttribute();
		if ($tracking !== '') {
			$attributes['data-cb-tracking'] = $tracking;
		}

		$attributePairs = array();
		foreach ($attributes as $key=>$value) {
			$attributePairs[] = $key.'="'.hsc($value).'"';
		}

		return implode(' ', $attributePairs);

	}

}
