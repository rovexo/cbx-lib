<?php
defined('CB_VALID_ENTRY') or die();

abstract class KenedoController {

	public $component = '';

	public $redirectUrl;
	protected $message;
	protected $messageType;

	static $instances;

	/**
	 * @var string $executedTask Name of the task that is executed (set by KenedoController::execute()
	 *
	 * @see KenedoController::execute()
	 */
	public $executedTask = '';

	/** Rows getRecords() returns when the caller does not say. */
	const RECORDS_DEFAULT_LIMIT = 50;

	/** Hard ceiling on rows getRecords() will return, whatever the caller asks for. */
	const RECORDS_MAX_LIMIT = 200;

	/**
	 * The record-management tasks this class provides, each mapped to the task it merely calls
	 * (empty for the ones that do the work themselves). They are back office wherever a controller
	 * inherits them - see isGenericRecordTask().
	 */
	const GENERIC_RECORD_TASKS = array(
		'edit'          => '',
		'store'         => '',
		'apply'         => 'store',
		'storeAndNew'   => 'store',
		'save'          => 'store',
		'getRecord'     => '',
		'getRecords'    => '',
		'delete'        => '',
		'ajaxDelete'    => 'delete',
		'remove'        => 'delete',
		'ajaxRemove'    => 'ajaxDelete',
		'copy'          => '',
		'publish'       => '',
		'unpublish'     => 'publish',
		'ajaxPublish'   => 'publish',
		'ajaxUnpublish' => 'ajaxPublish',
		'storeOrdering' => '',
	);

	/**
	 * Request guards - how a task has to be asked for. See getRequestGuard().
	 *
	 * GUARD_NONE  Any request. For tasks that only show or read something, and for the ones that
	 *             prove their caller otherwise (API keys, signed payment and PunchOut callbacks,
	 *             one-time secrets in a link) - each such exemption says why where it is declared.
	 * GUARD_FORM  A POST that carries this session's form token (ConfigboxFormTokenHelper), in the
	 *             field cb_form_token or the header X-CB-Form-Token. THE DEFAULT for every task that
	 *             changes something.
	 * GUARD_API   A POST that carries the token, or that no browser sent from another site. For the
	 *             documented runtime API (ConfigboxRuntimeApiCatalog): its clients keep a cookie jar,
	 *             have no page to take a token from, and are not browsers - and a browser always says
	 *             where a request comes from (Sec-Fetch-Site / Origin).
	 * GUARD_LINK  Any method, but not from another site. For the few low-harm tasks that shop pages
	 *             and customized templates reach with a plain link (open a cart line in the
	 *             configurator, back from the checkout to the cart): a link on another site, or an image
	 *             tag there, is refused; the shop's own links keep working.
	 */
	const GUARD_NONE = '';
	const GUARD_FORM = 'form';
	const GUARD_API  = 'api';
	const GUARD_LINK = 'link';

	/**
	 * The first word of a task name (camelCase or snake_case, an `ajax` prefix ignored) that says the
	 * task changes something. A task whose name starts with one of these is GUARD_FORM unless its
	 * controller declares otherwise in getTaskGuards(); every other task is GUARD_NONE unless declared.
	 * (`cancel` is not one: the generic cancel only leaves a form, a task that cancels something is
	 * declared where it is.)
	 */
	const STATE_CHANGING_VERBS = array(
		'accept', 'activate', 'add', 'amend', 'apply', 'approve', 'archive', 'assign', 'attach', 'backfill',
		'bind', 'bulk', 'capture', 'change', 'checkout', 'clear', 'confirm', 'continue', 'copy',
		'create', 'deactivate', 'decide', 'decline', 'delete', 'detach', 'disable', 'dismiss', 'duplicate',
		'enable', 'finish', 'fix', 'import', 'invite', 'issue', 'lift', 'link', 'logout', 'mark', 'merge',
		'move', 'pause', 'place', 'process', 'publish', 'purge', 'put', 'reactivate', 'rebuild', 'register',
		'reject', 'release', 'remove', 'rename', 'reorder', 'replace', 'request', 'resend', 'reset',
		'restore', 'resume', 'revoke', 'run', 'save', 'seed', 'select', 'send', 'set', 'split', 'start',
		'store', 'submit', 'suspend', 'switch', 'sync', 'test', 'toggle', 'turn', 'unlink', 'unpublish',
		'update', 'upload', 'withdraw',
	);

	/**
	 * Above 0 while ConfigboxCliHelper::runTask() runs a task inside another one - the MCP server's tool
	 * calls, the chat advisor's cart changes. The request that got there was asked for properly and has
	 * been checked already; the task it runs is not a request of its own.
	 *
	 * @var int
	 */
	public static $internalDispatchDepth = 0;

	function __construct($component) {
		$this->component = $component;
	}

	/**
	 * Returns the model to be used for standard tasks
	 *
	 * @return KenedoModel|NULL $model Subclass of KenedoModel or null if controller uses no model
	 *
	 * @see KenedoModel::getModel()
	 */
	abstract protected function getDefaultModel();

	/**
	 * Returns the KenedoView subclass for displaying arbitrary content
	 *
	 * @return KenedoView|NULL $view Subclass of KenedoView or null if controller uses no views
	 *
	 * @see KenedoView::getView()
	 */
	abstract protected function getDefaultView();

	/**
	 * Returns the KenedoView subclass for displaying a list of records
	 *
	 * @return KenedoView|NULL $view Subclass of KenedoView or null if controller does not use views
	 *
	 * @see KenedoView::getView()
	 */
	abstract protected function getDefaultViewList();

	/**
	 * Returns the KenedoView subclass for editing the record
	 *
	 * @return KenedoView|NULL $view Subclass of KenedoView  or null if controller does not use views
	 *
	 * @see KenedoView::getView()
	 */
	abstract protected function getDefaultViewForm();

	/**
	 * Returns the controller singleton object by $className
	 * Finds the right file in customization or system automatically. You can also force the location with param $path.
	 *
	 * @param string $className Class name of the controller
	 * @param string $path (optional) Absolute path to the controller file
	 *
	 * @return KenedoController $controller KenedoController subclass
	 *
	 * @see KenedoController::getControllerClass()
	 * @throws Exception if $className is empty
	 */
	static function getController($className, $path = '') {

		// Legacy, remove with 2.7 for old client method (frontend made it load from components frontend folder, backend from backend - ignored in 2.6.0)
		if ($path == 'frontend' || $path == 'backend') {
			KLog::logLegacyCall('Method no longer uses frontend and backend as $path parameter. Use path to controller file instead if necessary.');
			$path = '';
		}

		if (trim($className) == '') {
			$identifier = KLog::log('Empty parameter $className. Parameters were '.var_export(func_get_args(), true), 'error');
			throw new Exception('A system error occured, see error log file. Identifier '.$identifier);
		}

		if (!isset(self::$instances[$className])) {

			$component = 'com_' . strtolower( substr($className, 0, strpos($className, 'Controller') ) );
			$filename = strtolower(substr($className, strpos($className, 'Controller') + 10 )).'.php';

			// MERGELEGACY
			if ($component == 'com_cbcheckout') {
				$component = 'com_configbox';
			}

			// Get the absolute path to the custom or system file
			$regularPath = KenedoPlatform::p()->getComponentDir($component) .'/controllers/'. $filename;
			$customPath = KenedoPlatform::p()->getDirCustomization() .'/controllers/'. $filename;

			// Overwrite $path to get the file from either customization or system
			if ($path == '') {
				if (is_file($regularPath)) {
					$path = $regularPath;
				}
				elseif (is_file($customPath)) {
					$path = $customPath;
				}
			}

			// Abort if the class file cannot be found anywhere
			if (!is_file($path)) {
				$logMessage = 'Controller file for class "'.$className.'" not found in path "'.$path.'".';
				$identifier = KLog::log($logMessage, 'error');
				$publicMessage = 'Controller file for class "'.$className.'" not found. See error log file (Identifier: '.$identifier.').';
				throw new Exception($publicMessage);
			}

			// Load the controller file, unless the class is there (a store's system_overrides/ may have defined the class at boot: loading core's as well would be fatal)
			if (class_exists($className, false) == false) {
				require_once($path);
			}

			// MERGELECACY
			$fallBackClass = str_replace('ConfigboxController', 'CbcheckoutController', $className);
			if (class_exists($className) == false && class_exists($fallBackClass)) {
				KLog::logLegacyCall('Change class name from "'.$fallBackClass.'" to "'.$className.'" in "'.$path.'" and change call in the file and line mentioned.');
				self::$instances[$className] = new $fallBackClass($component);
			}
			else {
				self::$instances[$className] = new $className($component);
			}

		}

		return self::$instances[$className];

	}

	/**
	 * @param string $className Class name of the controller
	 * @param string $path Optional path to the controller file
	 * @return bool
	 */
	static function controllerExists($className, $path = '') {

		// Shortcut in case we already instantiated one like this
		if (isset(self::$instances[$className])) {
			return true;
		}

		$component = 'com_' . strtolower( substr($className, 0, strpos($className, 'Controller') ) );
		$filename = strtolower(substr($className, strpos($className, 'Controller') + 10 )).'.php';

		// MERGELEGACY
		if ($component == 'com_cbcheckout') {
			$component = 'com_configbox';
		}

		// Get the absolute path to the custom or system file
		$regularPath = KenedoPlatform::p()->getComponentDir($component) .'/controllers/'. $filename;
		$customPath = KenedoPlatform::p()->getDirCustomization() .'/controllers/'. $filename;

		// Overwrite $path to get the file from either customization or system
		if ($path == '') {
			if (is_file($customPath)) {
				$path = $customPath;
			}
			elseif (is_file($regularPath)) {
				$path = $regularPath;
			}
		}

		// Abort if the class file cannot be found anywhere
		if (!is_file($path)) {
			return false;
		}

		// Load the controller file, unless the class is there (see getController())
		if (class_exists($className, false) == false) {
			require_once($path);
		}

		$fallBackClass = str_replace('ConfigboxController', 'CbcheckoutController', $className);
		if (class_exists($className) == true || class_exists($fallBackClass) == true) {
			return true;
		}
		else {
			return false;
		}

	}

	/**
	 * Gets you the controller class name based on the 3 parameters
	 *
	 * @param string $component Name of the component (e.g. com_configbox, typically comes in through $_REQUEST['option'])
	 * @param string $controllerName (optional if $view is supplied) Name of the controller (e.g. cart, typically comes in through $_REQUEST['controller'])
	 * @param string $viewName (optional if $controllerName is supplied) Name of the view (e.g. cart, typically comes in through $_REQUEST['view'])
	 *
	 * @return string $className Class name ready to be used in KenedoController::getController()
	 *
	 * @see KenedoController::getController()
	 * @throws Exception if neither $controller or $view is supplied
	 */
	static function getControllerClass($component, $controllerName = '', $viewName = '') {

		if ($controllerName) {
			$namePart = $controllerName;
		}
		elseif ($viewName) {
			$namePart = $viewName;
		}
		else {
			$identifier = KLog::log('Invalid parameters, both $controllerName and $viewName parameters are empty. Request URI was "'.$_SERVER['REQUEST_URI'].'", query string was "'.$_SERVER['QUERY_STRING'].'" Function parameters were '.var_export(func_get_args(), true), 'error');
			throw new Exception('Invalid parameters, both $controllerName and $viewName parameters are empty. Log identifier is '.$identifier, '400');
		}

		// Backward-compat: the "product listing" concept was renamed to "product list". Old links
		// (bookmarks, menu items, external references) still use the legacy controller/view names, so
		// normalize them to the new names here - the single chokepoint every dispatch path goes through.
		$legacyNameAliases = array(
			'productlisting'                 => 'productlist',
			'adminlistings'                  => 'adminlists',
			'adminlisting'                   => 'adminlist',
			'adminproductlistingassignments' => 'adminproductlistassignments',
		);
		$namePartKey = strtolower($namePart);
		if (isset($legacyNameAliases[$namePartKey])) {
			$namePart = $legacyNameAliases[$namePartKey];
		}

		$className = ucfirst(strtolower(substr($component, 4))).'Controller'.ucfirst(strtolower($namePart));

		return $className;

	}

	static function getControllerNameFromClass($className) {
		return strtolower(substr($className, strpos($className, 'Controller') + 10 ));
	}

	/**
	 * Executes a task. Basically calls a controller's method, but checks if the method exists and if it is public
	 *
	 * @param string $task Name of the task to be executed, typically comes from $_REQUEST['task']
	 *
	 * @throws Exception if the task does not exist or is not public
	 */
	public function execute($task) {

		// Check if exists
		if (method_exists($this, $task) == false) {

			$msg = 'Task "'.$task.'" was supplied, but does not exist in class. $_REQUEST variables were '.var_export($_REQUEST, true);
			if (!empty($_SERVER['HTTP_REFERER'])) {
				$msg .= '. Referer is '.$_SERVER['HTTP_REFERER'];
			}
			if (!empty($_SERVER['REQUEST_URI'])) {
				$msg .= '. Request URI was '.$_SERVER['REQUEST_URI'];
			}
			$identifier = KLog::log($msg, 'warning');
			throw new Exception('Task not found. See ConfigBox error log file. Log entry identifier is '.$identifier, 404);
		}

		// Check if public
		$reflection = new ReflectionMethod($this, $task);
		if ($reflection->isPublic() == false) {

			$msg = 'Task "'.$task.'" was supplied, but is not a public method. $_REQUEST variables were '.var_export($_REQUEST, true);
			if (!empty($_SERVER['HTTP_REFERER'])) {
				$msg .= '. Referer is '.$_SERVER['HTTP_REFERER'];
			}
			if (!empty($_SERVER['REQUEST_URI'])) {
				$msg .= '. Request URI was '.$_SERVER['REQUEST_URI'];
			}

			$identifier = KLog::log($msg, 'warning');
			throw new Exception('Task not found. See ConfigBox error log file. Log entry identifier is '.$identifier, 404);
		}

		// The name the method was DECLARED with. PHP looks methods up case-insensitively, so
		// `task=GETRECORDS` runs getRecords(); every decision below, and every override of
		// requiresBackOfficeAccess() or isAuthorized() comparing task names, sees the one spelling,
		// so a request cannot change its casing to slip past a comparison.
		$task = $reflection->getName();

		// Store the task name for reference
		$this->executedTask = $task;

		// THE BACK-OFFICE GATE, AT THE ONE PLACE EVERY TASK PASSES. It used to exist only as the
		// `$this->isAuthorized() or $this->abortUnauthorized();` line each task was supposed to open
		// with, so a task that forgot it was open to anybody - and several had: the post-install
		// wizard's store tasks, the order slip PDF, the payment event log, the chat journal's AJAX
		// tasks. The per-task lines stay (they cost nothing and run the same check); this is what
		// makes a missing one harmless. Storefront tasks are untouched - requiresBackOfficeAccess()
		// says no for them and nothing is asked.
		if ($this->requiresBackOfficeAccess($task) && $this->isAuthorized($task) == false) {
			$this->abortUnauthorized();
		}

		// THE SAME PLACE NARROWS A REGIONAL SALES MANAGER. A back-office user who is one sees their
		// own sales partners only: which screens and tasks they may run at all, and whether the
		// records this request names are theirs, is decided in one class for every controller.
		// Nothing happens for anybody else. @see ConfigboxCommerce2ManagerScope::assertMayRunTask()
		if ($this->requiresBackOfficeAccess($task) && substr(PHP_SAPI, 0, 3) != 'cli') {
			ConfigboxCommerce2ManagerScope::assertMayRunTask(KenedoController::getControllerNameFromClass(get_class($this)), $task);
		}

		// AND THE SAME PLACE ASKS FOR THE PART OF THE BACK OFFICE. A screen can need a capability
		// beyond the back-office login (changing the settings); which screen needs which is declared
		// once, for every controller. @see ConfigboxBackOfficePermissions::CONTROLLERS
		if ($this->requiresBackOfficeAccess($task) && substr(PHP_SAPI, 0, 3) != 'cli') {
			ConfigboxBackOfficePermissions::assertMayRunTask(KenedoController::getControllerNameFromClass(get_class($this)), $task);
		}

		// AND THE LICENCE: a screen of an add-on the licence lacks shows the "not in your licence"
		// card instead, any other task of it answers 403 ADDON_REQUIRED. @see ConfigboxLicense::CONTROLLERS
		if ($this->requiresBackOfficeAccess($task) && substr(PHP_SAPI, 0, 3) != 'cli' && class_exists('ConfigboxLicense')
			&& ConfigboxLicense::answerUnlicensedController(KenedoController::getControllerNameFromClass(get_class($this)), $task)) {
			return;
		}

		// AND HOW A TASK THAT CHANGES SOMETHING MAY BE ASKED FOR. A plain GET to the storefront's
		// `user&task=removeOrder&cid[0]=<id>` deleted the order - so a link, an image tag or a page on
		// any other site could make a signed-in visitor's browser do it (cross-site request forgery).
		// Every task that changes something now answers a POST carrying this session's form token only;
		// which task needs what is declared in getRequestGuard(). @see guardAllowsRequest()
		$guard = $this->getRequestGuard($task);
		if ($guard !== self::GUARD_NONE && self::$internalDispatchDepth === 0 && substr(PHP_SAPI, 0, 3) != 'cli'
			&& $this->guardAllowsRequest($guard) == false) {
			$this->refuseUnguardedRequest($task, $guard);
			return;
		}

		// AND THE RECORD OF WHO OPENED CUSTOMER DATA: opening, saving or removing a customer, order or quote in the
		// back office is written to the staff activity log. @see ConfigboxStaffAudit::CONTROLLERS
		if ($this->requiresBackOfficeAccess($task) && substr(PHP_SAPI, 0, 3) != 'cli' && class_exists('ConfigboxStaffAudit')) {
			ConfigboxStaffAudit::recordTask(KenedoController::getControllerNameFromClass(get_class($this)), $task);
		}

		// Go for it
		$this->$task();

	}

	/**
	 * Redirects the visitor. Settings are made in KenedoController::setRedirect()
	 * @see KenedoController::setRedirct()
	 */
	function redirect() {

		if ($this->redirectUrl) {
			if ($this->message) {
				KenedoPlatform::p()->sendSystemMessage($this->message, $this->messageType);
			}
			KenedoPlatform::p()->redirect($this->redirectUrl);
		}

	}

	/**
	 * By convention this method handles the default output to the browser for whatever the controller deals with.
	 * When dealing with data that has a list and an edit form, this method does the list
	 * Typically it uses a KenedoView to handle preparation of data and output.
	 * Output (as always) is thrown into the output buffer and is picked up by the entry file
	 */
	function display() {

		// Check authorization, abort if negative
		$this->isAuthorized() or $this->abortUnauthorized();

		// Get the view
		$view = $this->getDefaultView();

		if ($view == NULL) {
			throw new Exception('Display task called, but there is no view assigned to that controller. Check method getDefaultView.');
		}

		$view->listing = true;

		// Wrap the output of the views depending on the way the stuff should be shown
		$this->wrapViewAndDisplay($view);

	}

	/**
	 * By convention this method handles displays the edit form for the data it deals with.
	 * Typically it uses a KenedoView to handle preparation of data and output.
	 * Output (as always) is thrown into the output buffer and is picked up by the entry file
	 */
	function edit() {

		// Check authorization, abort if negative
		$this->isAuthorized() or $this->abortUnauthorized();

		// Get the view
		$view = $this->getDefaultViewForm();

		if (!$view) {
			throw new Exception('Edit task called, but there is no view assigned to that controller. Check method getDefaultView.');
		}

		// Hint the view that it's not a listing, but a form (KenedoView::display() uses it to set the right template file)
		$view->listing = false;

		// Wrap the output of the views depending on the way the stuff should be shown
		$this->wrapViewAndDisplay($view);

	}

	/**
	 * General purpose store method. Uses KenedoModel::store() to deal with the data.
	 *
	 * 'Flow':
	 *
	 * 1) Kenedo.executeDetailsTask kicks off saving by submitting POST data into an iframe (see KenedoView's
	 * default-form.php template for reference)
	 * 2) The method puts JS into the <head> of the iframe's HTML doc to instruct Kenedo what to do after saving
	 *
	 * Why all the fuzz? iframe for having file uploads along with the rest of the data, JS in the <head> because
	 * an iframe better be HTML. Method calls to Kenedo instead of providing data to be consistent with
	 * KenedoController::afterSave() which gives you flexibility in both server and browser side.
	 *
	 * @see KenedoModel::getDataFromRequest(), KenedoModel::prepareForStorage(), KenedoModel::validateData(), KenedoModel::store()
	 */
	function store() {

		// Check authorization, abort if negative
		$this->isAuthorized() or $this->abortUnauthorized();

		// Get the default model
		$model = $this->getDefaultModel();

		if (!$model) {
			throw new Exception('Store task called, but there is no model assigned to that controller. Check method getDefaultModel.');
		}


		// ...and a client may send only the fields it wants changed.
		$this->seedRequestFromExistingRecord($model);

		// Make a normalized data object from HTTP request data
		$data = $model->getDataFromRequest();

		// Preparing, validating and storing all report a refusal the same way - by throwing - so the
		// three of them share one pair of handlers rather than each inventing its own answer.
		//
		// The distinction the two catches make is the whole point of the exception types: a
		// KenedoValidationException is something the operator can fix and gets shown on the form; a
		// KenedoSystemException is not and gets an apology, with the detail left in the log.
		try {

			// ONE PIPELINE, SHARED WITH EVERY OTHER SURFACE. prepareForStorage / isInsert /
			// validateData / store / purge live in ConfigboxEntityApiHelper::runStorePipeline(), which
			// is also what the REST controller, the MCP tools and any in-process caller run. Only the
			// way a $data object is OBTAINED differs between them - a form post reads the request,
			// an API call reads a JSON body - and that difference is above this line, not below it.
			//
			// Some refusals only surface during the write (a uniqueness collision a concurrent save
			// created, a child entity rejecting its data). Those are still the caller's to fix, so
			// they arrive as the same typed exception and land in the same catch.
			$result = ConfigboxEntityApiHelper::runStorePipeline($model, $data);

			$isInsert = $result['wasInsert'];
			$success = true;

		}
		catch (KenedoValidationException $e) {

			// 422: well-formed request, unacceptable data - fix it and retry. Field-aware: each issue
			// names the property it belongs to, so a form can highlight it rather than printing a
			// sentence and leaving the operator to find the field.
			$this->sendValidationFailure($e);

			return;
		}
		catch (KenedoSystemException $e) {

			$this->sendSystemFailure($e, 'STORE_FAILED', KText::_('The record could not be saved.'));

			return;
		}

		// Run the afterSave stuff. Note this is the CONTROLLER's hook and is empty in the base class;
		// the per-entity one that actually does work (calculations wiping the other calc types, for
		// instance) is KenedoModel::afterStore(), which store() calls inside the pipeline - so every
		// surface gets it, not just this one.
		$this->afterStore($success);

		// The pipeline already purged the component cache. This hook stays because a customization may
		// override it to purge something of its own, and removing the call would silently stop that.
		$this->purgeCache();

		// Bring the good news
		// The pipeline's id: 0 for a model without a table key (one that stores a set of rows).
		$recordId = (int) $result['id'];
		$record = null;

		if ($recordId) {
			$model->forgetRecord($recordId);
			$record = $model->getRecord($recordId);
		}

		$payload = array(
			'id'        => $recordId,
			'wasInsert' => (bool) $isInsert,
			'record'    => $record,
		);

		// No redirectUrl. Storing is all this task does; where to go afterwards is the caller's decision
		// and the caller already has what it needs (a detail form carries its own return URL). Computing
		// navigation here was the server doing the client's job, and it meant the same endpoint had to
		// know whether it was being called by a form, a modal or a script.

		// 201 when a record came into existence, 200 when one was changed.
		$response = ($isInsert) ? ConfigboxApiResponse::created($payload) : ConfigboxApiResponse::ok($payload);

		if ($result['notices']) {
			$response->addMeta('notices', $result['notices']);
		}

		$response->addMeta('feedback', KText::_('Record saved.'))->send();

	}

	/**
	 * Fills in the fields an update did not send, from the record as it stands.
	 *
	 * getDataFromRequest() asks every property to read itself, and a property that finds nothing reads
	 * its default - so a request carrying only the field it wants to change would blank everything
	 * else. A browser never hits this because a form posts all of its inputs; an API client sending
	 * `{"title": …}` hits it immediately, and the first symptom is a NOT NULL column complaining, which
	 * says nothing about the real problem.
	 *
	 * Seeding from the stored record makes "not sent" mean "unchanged". A field the caller DID send
	 * wins, including when they sent it empty - that is how you clear a value, and a form post is
	 * exactly that case.
	 *
	 * Inserts are left alone: there is nothing to seed from, and defaults are the right answer there.
	 *
	 * @param KenedoModel $model
	 * @return void
	 */
	protected function seedRequestFromExistingRecord($model) {

		$id = KRequest::getInt($model->getTableKey(), 0);

		if (!$id) {
			return;
		}

		$existing = $model->getRecord($id);

		if (!$existing) {
			return;
		}

		// A property can be in the request without its key: checkboxes with none ticked post only their
		// marker (KenedoProperty::getRequestMarkerName()). Seeding those from the record would turn the
		// operator's "none" back into the stored set - unticking every box would never save.
		$properties = $model->getProperties();

		// getRecord() carries the per-language translation keys as well as the plain columns, so this
		// covers translatable fields without special-casing them.
		foreach (get_object_vars($existing) as $key => $value) {

			if (KRequest::getVar($key, null) !== null) {
				continue;
			}

			if (isset($properties[$key]) && $properties[$key]->isInRequest()) {
				continue;
			}

			if (is_scalar($value) || is_array($value) || $value === null) {
				// In the notation the request is read in (a stored 5.000 is 5,000 for a German admin)
				KRequest::setVar($key, isset($properties[$key]) ? $properties[$key]->getStoredValueAsRequestValue($value) : $value);
			}

		}

	}

	/**
	 * Answers a refusal the caller can fix with 422 and one issue per field.
	 *
	 * The field is the point. A response that only carries a sentence leaves the operator to work out
	 * which of twenty inputs it is about; an issue naming the property lets the form put the message
	 * where the problem is. Every task that can refuse data answers through here, so they cannot
	 * drift apart in shape.
	 *
	 * @param KenedoValidationException $e
	 * @param string $code Stable machine-readable code the caller branches on
	 * @return void
	 */
	protected function sendValidationFailure(KenedoValidationException $e, $code = 'VALIDATION_FAILED') {

		$response = $this->addRefusalDetail(ConfigboxApiResponse::validationFailed($code, $e->getMessage()), $e, $code);

		$this->addRefusalTrail($response, $e);

		$response->send();

	}

	/**
	 * Puts every reason a refusal carries onto a response, in BOTH of the shapes that read them.
	 *
	 * `validationIssues` is the useful one - each entry names its field, so a form can highlight the
	 * input rather than printing a sentence and leaving the operator to find it.
	 *
	 * The messages have to go on as `errors` as well, and that is not redundancy: ConfigboxApiResponse
	 * seeds errors[0] from the code and detail, i.e. the FIRST message only, and the admin form renders
	 * `errors` (see kenedo.js showResponseMessages). Without this, a save that refuses three fields
	 * would report all three in the body and show the operator one - which is the aggregation this
	 * conversion added, thrown away at the last step.
	 *
	 * @param ConfigboxApiResponse $response
	 * @param KenedoValidationException $e
	 * @param string $code
	 * @return ConfigboxApiResponse
	 */
	protected function addRefusalDetail($response, KenedoValidationException $e, $code) {

		foreach ($e->getIssues() as $issue) {

			// Only issues that name a field go in. A refusal can be about the record rather than any
			// one input - "cannot delete this, it is linked with these records" - and an entry with an
			// empty `field` gives a form nothing to highlight while looking like it should. Those
			// travel as `errors` below, which is where a message with no home belongs.
			if ($issue['field'] === '') {
				continue;
			}

			$response->addIssue($issue['field'], $code, $issue['message']);
		}

		$response->addErrorsFromMessages($code, array_slice($e->getMessages(), 1));

		return $response;

	}

	/**
	 * Answers a failure the caller cannot fix with 500 and DELIBERATELY NO DETAIL.
	 *
	 * The detail is already in the error log, where the exception put it. It stays there: this
	 * response may be read by a shop's customer, and a failed query's text tells them nothing they
	 * can act on. What does travel is the log identifier, which is what turns "it broke" into
	 * something an operator can look up and quote.
	 *
	 * @param KenedoSystemException $e
	 * @param string $code Stable machine-readable code the caller branches on
	 * @param string $message A generic, safe-to-show sentence
	 * @param string $page Where a browser that sent the form without its script goes on ('' = the answer is data for everyone)
	 * @return void
	 */
	protected function sendSystemFailure(KenedoSystemException $e, $code, $message, $page = '') {

		$response = ConfigboxApiResponse::serverError($code, $message);

		$identifier = $e->getIdentifier();

		if ($identifier !== '') {
			$response->addMeta('logIdentifier', $identifier);
		}

		$this->addRefusalTrail($response, $e);

		if ($page !== '') {
			$response->sendOrRedirect($page, $page);
			return;
		}

		$response->send();

	}

	/**
	 * Puts the path a failure travelled onto the response, when it travelled one.
	 *
	 * Copying recurses, so a reason can be raised three levels down - a question of a page of a
	 * product. The reason alone then names a record the operator never asked about; the trail is what
	 * makes it addressable ("copy of Adminproducts ID 12 -> copy of Adminpages ID 44 -> ...").
	 *
	 * It goes in `meta`, not in `detail`: it is context about where the failure happened, not the
	 * failure itself, and a 500's detail must stay generic. Absent for anything raised at the top
	 * level, so the common case adds nothing.
	 *
	 * @param ConfigboxApiResponse $response
	 * @param Throwable $e
	 * @return ConfigboxApiResponse
	 */
	protected function addRefusalTrail($response, $e) {

		if ($e instanceof KenedoException) {

			$trail = $e->getContextTrail();

			if (count($trail)) {
				$response->addMeta('failedAt', array_reverse($trail));
			}

		}

		return $response;

	}

	/**
	 * On the backend, the same as store. Frontend JS takes care of not redirecting.
	 *
	 * @see KenedoController::apply()
	 */
	function apply() {
		$this->store();
	}

    /**
     * On the backend, the same as store. Frontend JS takes care of not redirecting.
     *
     * @see KenedoController::apply()
     */
    function storeAndNew() {
        $this->store();
    }

    /**
	 * Method you can override in subclasses to add some logic after saving
	 *
	 * @param bool $success Indicates if saving was successful
	 */
	protected function afterStore($success) {

	}

	/**
	 * Reads one record as JSON.
	 *
	 * The read half of the API that the write tasks always implied: `store` reports what it stored and
	 * `delete` what it deleted, but until now the only way to READ a record without a browser was to
	 * render the edit form and scrape it.
	 *
	 * Takes 'id' (or the same 'ids'/'cid' the other tasks take, using the first). The record comes back
	 * as the model built it, minus the apiSensitive fields - so a translatable carries its plain key
	 * for the requested language AND the per-language `title_en_GB` keys. See ConfigboxApiRecord.
	 *
	 * @see ConfigboxApiRecord::project()
	 */
	function getRecord() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$ids = $this->getRequestedRecordIds();

		if (empty($ids)) {

			ConfigboxApiResponse::badRequest('NO_RECORD_SELECTED', KText::_('Please select a record'))->send();

			return;
		}

		$model = $this->getDefaultModel();

		$languageTag = KRequest::getString('language', '');

		if ($languageTag !== '' && !in_array($languageTag, KenedoLanguageHelper::getActiveLanguageTags(), true)) {

			ConfigboxApiResponse::badRequest('UNKNOWN_LANGUAGE', KText::sprintf('Language "%s" is not active on this store.', $languageTag))->send();

			return;
		}

		$record = $model->getRecord($ids[0], $languageTag);

		if (!$record) {

			ConfigboxApiResponse::notFound('RECORD_NOT_FOUND', KText::sprintf('No record found with id %s.', $ids[0]))->send();

			return;
		}

		ConfigboxApiResponse::ok(array('record' => ConfigboxApiRecord::project($model, $record)))->send();

	}

	/**
	 * Reads a page of records as JSON.
	 *
	 * `data` is always {items, total, offset, limit} - an object, never a bare array - so adding
	 * paging information later cannot change the response's shape, and `total` is the count BEFORE
	 * paging so a caller can size the pager without a second request.
	 *
	 * Filters are passed through to the model's own filtering, so the names are the ones the admin
	 * list uses (KenedoModel::getFilterNames()).
	 *
	 * @see ConfigboxApiRecord::projectMany()
	 */
	function getRecords() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$model = $this->getDefaultModel();

		$languageTag = KRequest::getString('language', '');

		if ($languageTag !== '' && !in_array($languageTag, KenedoLanguageHelper::getActiveLanguageTags(), true)) {

			ConfigboxApiResponse::badRequest('UNKNOWN_LANGUAGE', KText::sprintf('Language "%s" is not active on this store.', $languageTag))->send();

			return;
		}

		$limit  = KRequest::getInt('limit', self::RECORDS_DEFAULT_LIMIT);
		$offset = KRequest::getInt('offset', 0);

		$limit  = max(1, min(self::RECORDS_MAX_LIMIT, $limit));
		$offset = max(0, $offset);

		$filters = KRequest::getArray('filters', array());

		$records = $model->getRecords($filters, array('start' => $offset, 'limit' => $limit), array(), $languageTag);
		$total   = $model->getRecords($filters, array(), array(), $languageTag, true);

		ConfigboxApiResponse::ok(array(
			'items'  => ConfigboxApiRecord::projectMany($model, $records),
			'total'  => (int) $total,
			'offset' => $offset,
			'limit'  => $limit,
		))->send();

	}

	/**
	 * @deprecated Use delete(), which this now simply calls.
	 *
	 * ajaxDelete() existed because delete() could answer with a rendered list instead of data. delete()
	 * always answers with data now, so the two are the same task and the distinction is gone. Kept as
	 * an alias because existing links and customizations point at this name; it also still accepts the
	 * legacy 'cid' parameter, which getRequestedRecordIds() reads.
	 *
	 * @see KenedoController::delete()
	 */
	function ajaxDelete() {
		$this->delete();
	}

	/**
	 * Deletes the records named by 'ids' (comma-separated), 'id', or the legacy 'cid', and reports what
	 * happened.
	 *
	 * ALWAYS answers with JSON, and says what happened in the HTTP STATUS: 200 with the ids that went,
	 * 400 if nothing was selected, 409 if a record is still referenced and the delete was refused.
	 * Uses ConfigboxApiResponse (the migrated-endpoint type), not ConfigboxJsonResponse.
	 * It used to have three answers depending on request flags: JSON, a freshly rendered HTML list
	 * (show_list=1), or a redirect back to the referer (quickedit=1). A caller could not know which it
	 * would get without knowing the flags, which is why nothing could rely on this task.
	 *
	 * Both alternatives are gone. `show_list` had no senders left in the product at all — it was dead
	 * code. `quickedit` was used by the four frontend quick-edit delete buttons, which now call this
	 * task and reload the page themselves (see ConfigboxQuickeditHelper): first delete, check the
	 * response, then load what you want to show.
	 *
	 * ajaxDelete() is folded in here too — it existed only to get JSON out of this task, which is now
	 * the only thing it does.
	 *
	 * @see KenedoModel::delete()
	 * @see KenedoController::getRequestedRecordIds()
	 * @see docs/technical/com_configbox_api_contract.md §6
	 */
	function delete() {

		// Check authorization, abort if negative
		$this->isAuthorized() or $this->abortUnauthorized();

		$ids = $this->getRequestedRecordIds();

		if (empty($ids)) {

			ConfigboxApiResponse::badRequest('NO_RECORDS_SELECTED', KText::_('Please select a record to delete'))->send();

			return;
		}

		$model = $this->getDefaultModel();

		try {
			// THE SAME PIPELINE AS EVERY OTHER SURFACE. The service is where the delete happens and
			// the caches are forgotten - the REST controller and the MCP tools run the identical
			// call - so a surface cannot forget the purge or invent its own semantics. Only how the
			// ids are OBTAINED differs, and that is above this line.
			ConfigboxEntityApiHelper::deleteManyForModel($model, $ids);
		}
		catch (KenedoValidationException $e) {

			$this->purgeCache();
			$model->forgetRecords();

			// 409, not 422 and not 200. The request is well-formed and the caller did nothing wrong;
			// the STATE forbids it - KenedoModel::delete() pre-checks canDelete() for every id and
			// refuses the whole batch if any record is still referenced. Retrying it unchanged will
			// fail again until something else changes, which is precisely what Conflict means.
			// The model's own explanation ("...because it is linked with these records: ...") is far
			// more useful than a generic sentence, so it is what travels.
			$this->addRefusalDetail(ConfigboxApiResponse::conflict('RECORD_IN_USE', $e->getMessage()), $e, 'RECORD_IN_USE')->send();

			return;
		}
		catch (KenedoSystemException $e) {

			$this->purgeCache();
			$model->forgetRecords();

			$this->sendSystemFailure($e, 'DELETE_FAILED', KText::_('Records could not be deleted.'));

			return;
		}

		// The wording is server-side because that is where the translations are; it lives in `meta`
		// because it is about the response, not about the resource. It does NOT report the outcome -
		// the 200 does that.
		ConfigboxApiResponse::ok(array('ids' => $ids, 'deleted' => count($ids)))
			->addMeta('feedback', KText::_('Records deleted.'))
			->send();

	}

	/**
	 * Takes in parameter id of the record (or comma-separated 'ids' for multiple records) and it will copy the record(s)
	 * and its child records.
	 * Responds with a JSON string or returns the Kenedo List HTML if parameter tmpl=component
	 */
    public function copy() {

		// check authorization, abort if negative
		$this->isAuthorized() or $this->abortUnauthorized();

		$ids = $this->getRequestedRecordIds();

		if (empty($ids)) {

			ConfigboxApiResponse::badRequest('NO_RECORDS_SELECTED', KText::_('Please select a record to copy'))->send();

			return;
		}

		KLog::log('Starting copying data for Controller "' . get_class($this) . '". - ' . KLog::time('ModelCopyMethod'), 'custom_copying');

		// Start a transaction, if any record fails to copy, we roll back all DB changes.
		KLog::log('Controller '.get_class($this). ' starts its transaction.', 'custom_copying');
		KenedoPlatform::getDb()->startTransaction();

		try {

			$newId = null;
			$newIds = array();

			// Get the model and the record we gotta copy
			$model = $this->getDefaultModel();
			// Prepare the language tags
			$languageTags = KenedoLanguageHelper::getActiveLanguageTags();

			// loop trough ids
			foreach ($ids as $id) {

				$record = $model->getRecord($id);

				// An id with no record behind it is the operator's problem, not a system fault, and it
				// has to be caught HERE: getRecord() answers NULL, and handing that to copy() warned
				// on the way past ("Attempt to read property id on null") and then died on `clone
				// NULL` - arriving in the catch below as a Throwable indistinguishable from a broken
				// database, so the operator was told to contact their service provider about an id
				// that simply no longer exists.
				if (!$record) {
					throw new KenedoNotFoundException(KText::sprintf('There is no record with ID %s to copy.', $id));
				}

				// Until we got a better way, assume there is a title (or otherwise a name) and append 'Copy' to it
				foreach ($languageTags as $languageTag) {

					if (!empty($record->{'title-' . $languageTag})) {
						$record->{'title-' . $languageTag} = $record->{'title-' . $languageTag} . ' (' . KText::_('COPY_NOUN') . ')';
					}
					elseif (!empty($record->{'name-' . $languageTag})) {
						$record->{'name-' . $languageTag} = $record->{'name-' . $languageTag} . ' (' . KText::_('COPY_NOUN') . ')';
					}

				}

				// Copy the record. A failure THROWS, and the exception says whose problem it is - there
				// is no false to check for any more, and nothing left that turns an operator-fixable
				// refusal into "a system error occurred" on the way here.
				//
				// Each record is a copy of its own: the old-to-new id map starts empty for it. Left over
				// from the record before, it pointed this copy's answers at the previous copy's
				// calculations (several products ticked and copied in one go).
				KenedoModel::$copyIds = array();
				$newIds[] = $newId = $model->copy($record);

			}

			// success
			KLog::log('Controller '.get_class($this). ' commits its transaction.', 'custom_copying');
			KenedoPlatform::getDb()->commitTransaction();

			$controllerName = KenedoController::getControllerNameFromClass(get_class($this));

			// Purge the cache
			$this->purgeCache();

			ConfigboxApiResponse::created(array(
					'ids'         => $newIds,
					'newId'       => $newId,
					// Advisory: where a client may want to go. The server does not redirect.
					'redirectUrl' => KLink::getRoute('index.php?option=' . $this->component . '&controller=' . $controllerName . '&task=edit&id=' . $newId, false),
				))
				->addMeta('feedback', KText::_('Records copied'))
				->send();

			return;

		}
		// Throwable, not Exception. An Error reaching here without a rollback would leave the
		// controller's own transaction open for the rest of the request.
		catch (Throwable $e) {

			KLog::log('Controller '.get_class($this). ' rolls back its transaction.', 'custom_copying');
			KLog::log($e->getMessage(), 'custom_copying');

			KenedoPlatform::getDb()->rollbackTransaction();

			// Purge the cache
			$this->purgeCache();

			// Some records simply cannot be copied - a unique value with no rule for making a copy
			// distinct, for instance. That is a fact about the record, not a fault, and the operator
			// can act on it, so it gets the actual reason and a 409 instead of being told to contact
			// their service provider about a system error.
			if ($e->getCode() === KenedoProperty::ERROR_COPY_NOT_POSSIBLE) {
				$response = ConfigboxApiResponse::conflict('COPY_NOT_POSSIBLE', $e->getMessage());
				$this->addRefusalTrail($response, $e);
				$response->send();
				return;
			}

			// A copy can be refused for exactly the reasons a save can - a unique field, a required
			// value the copy cannot invent. THIS IS THE CASE THE CONVERSION EXISTS FOR: it used to
			// arrive here as `false` from a recursion several levels deep, indistinguishable from a
			// broken database, and the operator was told to notify their service provider about
			// something they could have fixed themselves in seconds.
			if ($e instanceof KenedoValidationException) {
				$response = $this->addRefusalDetail(ConfigboxApiResponse::conflict('COPY_NOT_POSSIBLE', $e->getMessage()), $e, 'COPY_NOT_POSSIBLE');
				$this->addRefusalTrail($response, $e);
				$response->send();
				return;
			}

			// An id that does not exist is squarely the caller's, and it says which one - it must not
			// fall through to the 5xx below, which tells the operator to notify their service provider.
			if ($e instanceof KenedoNotFoundException) {
				ConfigboxApiResponse::notFound('RECORD_NOT_FOUND', $e->getMessage())->send();
				return;
			}

			// The transaction was rolled back, so nothing half-happened - but the caller cannot fix this
			// by changing the request, which is what makes it a 5xx rather than a 4xx.
			$errorMsg = KText::_('A system error occurred during copying. Diagnostic data is in the ConfigBox error log. Please notify your service provider.');

			if ($e instanceof KenedoSystemException) {
				$this->sendSystemFailure($e, 'COPY_FAILED', $errorMsg);
				return;
			}


			// Anything that reached here raw was never logged with its detail, so log it now.
			KLog::logException($e);

			ConfigboxApiResponse::serverError('COPY_FAILED', $errorMsg)->send();

			return;
		}
    }

	/**
	 * Basically changes the field `published` in a record, but returns json
	 *
	 * @param bool $publish (optional) omit or true to publish, false to unpublish
	 *
	 * @see KenedoController::publish(), KenedoModel::publish()
	 */
	/**
	 * @deprecated Use publish(), which this now simply calls.
	 *
	 * Like ajaxDelete before it, this existed only because publish() rendered a list instead of
	 * answering. publish() always answers with data now, so the two are the same task.
	 *
	 * @see KenedoController::publish()
	 */
	function ajaxPublish($publish = true) {
		$this->publish($publish);
	}

	/**
	 * @see KenedoController::ajaxPublish()
	 */
	function ajaxUnpublish() {
		$this->ajaxPublish(false);
	}

	/**
	 * Basically changes the field `published` in a record
	 *
	 * @param bool $publish true to publish, false to unpublish
	 * @see KenedoModel::publish()
	 */
	function publish($publish = true) {

		// Check authorization, abort if negative
		$this->isAuthorized() or $this->abortUnauthorized();

		$ids = $this->getRequestedRecordIds();

		if (empty($ids)) {

			ConfigboxApiResponse::badRequest('NO_RECORDS_SELECTED', KText::_('Please select a record'))->send();

			return;
		}

		$model = $this->getDefaultModel();

		try {
			$model->publish($ids, $publish);
		}
		catch (KenedoValidationException $e) {

			// 409 rather than 422: the ids were fine, the state is what refuses.
			ConfigboxApiResponse::conflict('PUBLISH_FAILED', $e->getMessage())
				->addErrorsFromMessages('PUBLISH_FAILED', array_slice($e->getMessages(), 1))
				->send();

			return;
		}
		catch (KenedoSystemException $e) {

			$this->sendSystemFailure($e, 'PUBLISH_FAILED', KText::_('The records could not be changed.'));

			return;
		}

		$this->purgeCache();

		// It used to end with $this->display(), i.e. re-rendering the whole list as HTML, and it never
		// looked at whether the publish had actually worked. A mutation reports what it did; a caller
		// that wants a fresh list asks for one.
		ConfigboxApiResponse::ok(array('ids' => $ids, 'published' => (bool) $publish))
			->addMeta('feedback', KText::_('Records saved.'))
			->send();

	}

	/**
	 * @see KenedoController::publish()
	 */
	function unpublish() {
		$this->publish(false);
	}

	/**
	 * Takes in 'updates' (JSON-encoded object, keys record ids, values ordering numbers)
	 *
	 * See JS module kenedo storeOrdering.
	 *
	 * @see KenedoModel::storeOrdering()
	 */
	function storeOrdering() {

		// Check authorization, abort if negative
		$this->isAuthorized() or $this->abortUnauthorized();

		$model = $this->getDefaultModel();

		$json = KRequest::getVar('updates');
		$updates = json_decode($json, true);

		// Unparseable or missing `updates` is a malformed request, not a failed one. It used to reach
		// foreach() and emit a PHP warning per call.
		if (!is_array($updates)) {

			ConfigboxApiResponse::badRequest('INVALID_ORDERING', KText::_('The ordering data could not be read.'))->send();

			return;
		}

		$ordering = array();
		foreach ($updates as $recordId=>$position) {
			$ordering[(int)$recordId] = (int)$position;
		}

		// KenedoModel::storeOrdering() runs a bare UPDATE ... SET `ordering` on the model's table, with
		// no check that the column exists - so asking an unorderable model (products, say) to reorder
		// used to surface as an uncaught DB exception and the host's error page. A 500 is the right
		// answer, but it has to be a 500 the caller can read.
		try {
			$success = $model->storeOrdering($ordering);
		}
		catch (KenedoSystemException $e) {

			$this->sendSystemFailure($e, 'ORDERING_FAILED', KText::_('The ordering could not be saved.'));

			return;
		}
		catch (Throwable $e) {

			// KLog::logException() writes the entry but hands back nothing, so the identifier this used
			// to quote was always empty. Going through the exception type gets a real one.
			$this->sendSystemFailure(KenedoSystemException::fromException($e, 'Storing record ordering for model "'.$model->getModelName().'"'), 'ORDERING_FAILED', KText::_('The ordering could not be saved.'));

			return;
		}

		if ($success === false) {

			$this->sendSystemFailure(KenedoSystemException::logged('Storing record ordering for model "'.$model->getModelName().'" returned false and raised no exception.'), 'ORDERING_FAILED', KText::_('The ordering could not be saved.'));

			return;
		}

		$this->purgeCache();

		ConfigboxApiResponse::ok(array('ordered' => count($ordering)))->send();

	}

	/**
	 * Essentially sets redirection, but you can use for whatever needs to be done when the user clicks 'cancel'
	 */
	function cancel() {

		if (KRequest::getVar('return')) {
			$url = KLink::base64UrlDecode(KRequest::getVar('return'));
		}
		else {
			$controllerName = KenedoController::getControllerNameFromClass(get_class($this));
			$url = KLink::getRoute('index.php?option='.$this->component.'&controller='.$controllerName, false);
		}

		$this->setRedirect($url);

	}

	/**
	 * Figures out if the current user is authorized to execute the given task.
	 *
	 * A back-office task (see requiresBackOfficeAccess()) needs the host's `core.manage` permission;
	 * any other task is the storefront's and is not asked about here - a storefront task that deals
	 * with somebody's cart, order or quote checks ownership itself.
	 *
	 * Override it for a finer policy (a narrower permission, a feature switch). execute() calls it for
	 * every back-office task and passes the task by its declared name.
	 *
	 * @param string $task (optional) Task to check for (uses KenedoController::$executedTask if omitted)
	 *
	 * @return bool
	 */
	public function isAuthorized($task = '') {

		if ($task === '') {
			$task = $this->executedTask;
		}

		if ($this->requiresBackOfficeAccess($task) == false) {
			return true;
		}

		// A CLI PROCESS PASSES THE ADMIN GATE. Decided 2026-07-31, resolving what the surfaces
		// doc recorded as an incoherence: the CLI's trust boundary is shell access to the site,
		// exactly like MCP's - whoever can run cli/joomla.php can already read and edit the
		// database directly, so asking the host for a logged-in admin (which a CLI process can
		// never have) refused the honest front door while the back door stood open. Web requests
		// are never CLI, so the host's core.manage check below is untouched for every browser
		// and HTTP caller on every platform.
		if (substr(PHP_SAPI, 0, 3) == 'cli') {
			return true;
		}

		$asset = $this->component.'.core.manage';

		return (KenedoPlatform::p()->isAuthorized($asset, NULL, 20) == true);
	}

	/**
	 * Whether $task serves the back office only, and therefore needs a back-office login.
	 *
	 * THE NAME USED TO BE THE WHOLE ANSWER: a controller whose name starts with "admin" was back
	 * office, every other one answered anybody. Controllers that serve the back office under other
	 * names were open to anonymous requests - the Commerce 2 mode switch flipped the site's checkout
	 * for a guest, and its record screens listed, stored and deleted parties, addresses, quotes and
	 * orders. So a controller now DECLARES it: override this method and return true for the tasks
	 * (or the whole controller) that only the back office may run. The default keeps the name rule
	 * and adds one thing, the generic record tasks (see isGenericRecordTask()).
	 *
	 * $task arrives by its declared name (execute() normalises it), so a plain in_array() against
	 * the method names is a safe comparison.
	 *
	 * Deciding HERE rather than inside isAuthorized() keeps the two questions apart: this one is
	 * about the task ("is it back office?"), isAuthorized() about the user ("may they?"), and an
	 * override of either does not have to repeat the other.
	 *
	 * @param string $task Task name, as declared
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {

		$controllerName = KenedoController::getControllerNameFromClass(get_class($this));

		if (strpos($controllerName, 'admin') === 0) {
			return true;
		}

		return $this->isGenericRecordTask($task);
	}

	/**
	 * Whether $task is one of the generic record tasks exactly as this class implements it.
	 *
	 * Those tasks work on ANY record of the controller's model - list them all, overwrite, delete,
	 * copy, publish - with no ownership check, which is what an admin screen wants and a storefront
	 * never does. Every controller inherits them, so a storefront controller with a table-backed
	 * model offered its whole table to anybody: `commerce2order` listed every Commerce 2 order,
	 * `reviews` could publish or delete any review. They are back office wherever they are inherited.
	 *
	 * A controller that writes its OWN version of one (user::store saves the customer's own
	 * profile, commerce2addresses::save forces the current party) has taken the task over, and its
	 * version decides for itself. An alias counts as generic only while everything it leads to is
	 * still this class's code.
	 *
	 * @param string $task Task name, as declared
	 * @return bool
	 */
	protected function isGenericRecordTask($task) {

		while (isset(self::GENERIC_RECORD_TASKS[$task])) {

			$method = new ReflectionMethod($this, $task);

			if ($method->getDeclaringClass()->getName() !== self::class) {
				return false;
			}

			if (self::GENERIC_RECORD_TASKS[$task] === '') {
				return true;
			}

			$task = self::GENERIC_RECORD_TASKS[$task];
		}

		return false;
	}

	/**
	 * How $task has to be asked for - one of the GUARD_* constants. execute() refuses a request the
	 * guard does not allow before the task runs.
	 *
	 * The answer, in order: what the controller declares in getTaskGuards(); for the generic record
	 * tasks, GUARD_FORM for every one that writes (store, delete, copy, publish, ordering - inherited
	 * or a controller's own version) and GUARD_NONE for the ones that read; for every other task, its
	 * name - a task whose name starts with one of STATE_CHANGING_VERBS is GUARD_FORM.
	 *
	 * @param string $task Task name, as declared
	 * @return string GUARD_*
	 */
	public function getRequestGuard($task) {

		$declared = $this->getTaskGuards();

		if (isset($declared[$task])) {
			return $declared[$task];
		}

		if (isset(self::GENERIC_RECORD_TASKS[$task])) {
			return in_array($task, array('edit', 'getRecord', 'getRecords'), true) ? self::GUARD_NONE : self::GUARD_FORM;
		}

		return self::taskNameChangesState($task) ? self::GUARD_FORM : self::GUARD_NONE;
	}

	/**
	 * This controller's tasks whose guard the name rule gets wrong - a task that changes something
	 * although its name does not say so (`decide`, `markPaid`), the runtime API's tasks (GUARD_API), a
	 * callback that proves its caller itself (GUARD_NONE, with the reason in a comment). Override and
	 * return task => GUARD_*; tasks by their declared names.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array();
	}

	/**
	 * Whether a task name says the task changes something: its first word is one of
	 * STATE_CHANGING_VERBS. `ajaxDelete` counts as `delete`, `release_invoice` as `release`.
	 *
	 * @param string $task
	 * @return bool
	 */
	public static function taskNameChangesState($task) {

		$name = (string) $task;

		if (strpos($name, 'ajax') === 0 && strlen($name) > 4) {
			$name = lcfirst(substr($name, 4));
		}

		if (!preg_match('/^[a-z]+/', $name, $match)) {
			return false;
		}

		return in_array($match[0], self::STATE_CHANGING_VERBS, true);
	}

	/**
	 * Whether this request may run a task with $guard. See the GUARD_* constants.
	 *
	 * @param string $guard GUARD_*
	 * @return bool
	 */
	protected function guardAllowsRequest($guard) {

		if ($guard === self::GUARD_NONE) {
			return true;
		}

		if ($guard === self::GUARD_LINK) {
			return self::requestComesFromAnotherSite() == false;
		}

		if (self::requestIsPost() == false) {
			return false;
		}

		if (ConfigboxFormTokenHelper::requestHasValidToken()) {
			return true;
		}

		return ($guard === self::GUARD_API && self::requestComesFromAnotherSite() == false);
	}

	/**
	 * @return bool Whether the request was sent with the POST method
	 */
	public static function requestIsPost() {
		return (isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST');
	}

	/**
	 * Whether a browser says this request was started by a page of another site. Browsers send
	 * Sec-Fetch-Site with every request (cross-site, same-site, same-origin, or none when the visitor
	 * typed the address); one too old for that sends Origin with a POST and normally a Referer. A
	 * request with none of the three is not a browser's, or one that shows nothing about itself - an
	 * API client with a cookie jar, which nobody can make send anything.
	 *
	 * A sibling subdomain (same-site) counts as another site: it may be somebody else's.
	 *
	 * @return bool
	 */
	public static function requestComesFromAnotherSite() {

		if (!empty($_SERVER['HTTP_SEC_FETCH_SITE'])) {
			return !in_array(strtolower((string) $_SERVER['HTTP_SEC_FETCH_SITE']), array('same-origin', 'none'), true);
		}

		$ownHost = strtolower((string) (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : ''));

		foreach (array('HTTP_ORIGIN', 'HTTP_REFERER') as $header) {

			if (empty($_SERVER[$header])) {
				continue;
			}

			$value = (string) $_SERVER[$header];

			// Origin "null": a sandboxed frame, a data: URL, a redirect across sites - not this site.
			if ($value === 'null') {
				return true;
			}

			$host = (string) parse_url($value, PHP_URL_HOST);
			$port = parse_url($value, PHP_URL_PORT);
			if ($port) {
				$host .= ':'.$port;
			}

			return ($ownHost === '' || strtolower($host) !== $ownHost);
		}

		return false;
	}

	/**
	 * Answers a request that $guard does not allow, and runs nothing.
	 *
	 * Not a POST: 405 with `Allow: POST` - or, when a visitor's browser opened the address as a page
	 * (an old bookmark, a link a customization still has), the message on the page they came from (or
	 * the start page). A POST without the token: 403 FORM_TOKEN_INVALID with the session's current
	 * token in meta.formToken - configbox/server sends the request once more with it (a page that was
	 * open while the session ended, a page from a full-page cache); a page of another site cannot read
	 * the answer, so it learns nothing. A plain form post gets the message and goes back to the form.
	 *
	 * @param string $task
	 * @param string $guard GUARD_*
	 * @return void
	 */
	protected function refuseUnguardedRequest($task, $guard) {

		KLog::log('Refused '.get_class($this).'::'.$task.' (guard "'.$guard.'"): method '.(isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '?')
			.', site '.(isset($_SERVER['HTTP_SEC_FETCH_SITE']) ? $_SERVER['HTTP_SEC_FETCH_SITE'] : '-')
			.', referer '.(isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '-'), 'authorization');

		$platform = KenedoPlatform::p();
		$cameFrom = ConfigboxLoginHelper::toSafeReturnUrl(isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : '');
		$isPageLoad = empty($_SERVER['HTTP_X_REQUESTED_WITH'])
			&& (!empty($_SERVER['HTTP_SEC_FETCH_MODE'])
				? strtolower((string) $_SERVER['HTTP_SEC_FETCH_MODE']) === 'navigate'
				: stripos(isset($_SERVER['HTTP_ACCEPT']) ? (string) $_SERVER['HTTP_ACCEPT'] : '', 'text/html') !== false);

		if ($guard === self::GUARD_LINK) {
			if ($isPageLoad) {
				$platform->sendSystemMessage(KText::_('REQUEST_GUARD_OTHER_SITE', 'A link on another website tried to do this in the shop. Nothing was changed.'), 'error');
				$platform->redirect($platform->getUrlBase());
				return;
			}
			ConfigboxApiResponse::forbidden('CROSS_SITE_REQUEST', KText::_('REQUEST_GUARD_OTHER_SITE', 'A link on another website tried to do this in the shop. Nothing was changed.'))->send();
			return;
		}

		if (self::requestIsPost() == false) {

			$message = KText::_('REQUEST_GUARD_NEEDS_BUTTON', 'This can only be done with a button on the page. Nothing was changed.');

			if ($isPageLoad) {
				$platform->sendSystemMessage($message, 'error');
				$platform->redirect(($cameFrom !== '') ? $cameFrom : $platform->getUrlBase());
				return;
			}

			$platform->setResponseHeader('Allow', 'POST');
			ConfigboxApiResponse::problem(405, 'METHOD_NOT_ALLOWED', $message)->send();
			return;
		}

		$response = ConfigboxApiResponse::forbidden('FORM_TOKEN_INVALID', ConfigboxFormTokenHelper::getRefusalMessage());
		$response->addMeta('formToken', ConfigboxFormTokenHelper::getToken());
		$response->sendOrRedirect('', $cameFrom);
	}

	/**
	 * Convenience method to shorten tasks that handle unauthorized access with an exception
	 *
	 * @throws Exception
	 */
	protected function abortUnauthorized() {
		$identifier = KLog::log('Unauthorized execution of controller task  "'.$this->executedTask.'" was attempted. Request variables were '.var_export(KRequest::getAll(), true), 'authorization');
		throw new Exception('Application authentication and authorization needed. See authorization log file, identifier '.$identifier, 403);
	}

	/**
	 * Takes a KenedoView and wraps another view around it, depending on output mode
	 * @param KenedoView $view
	 */
	protected function wrapViewAndDisplay($view) {

	    $outputMode = KenedoPlatform::p()->getOutputMode();

	    if ($outputMode == 'view_only') {
            $view->display();
        }
        elseif ($outputMode == 'in_html_doc') {
            $view->display();
        }
        elseif ((strpos($view->view,'admin') === 0 && $view->view != 'admin') || (!empty($view->usesAdminFrame) && KenedoPlatform::p()->isAdminArea())) {
            $wrapperView = KenedoView::getView('ConfigboxViewAdmin');
            $wrapperView->contentHtml = $view->getHtml();
            $wrapperView->display();
        }
	    else {
            $view->display();
        }

	}

	/**
	 * Sends a JSON response as the task's output, then lets the task return normally.
	 *
	 * This is how a JSON task ENDS: it echoes and returns. It must not exit — the entry script still
	 * has to collect the buffered output, run the onBeforeRender observers and hand it to the
	 * platform (see components/com_configbox/configbox.php).
	 *
	 * What keeps the host template off a JSON response is the RAW OUTPUT MODE, not an exit: a request
	 * carrying output_mode=view_only is mapped to the host's raw document (on Joomla the System -
	 * ConfigBox plugin sets format=raw), which renders the component output and nothing else. Every
	 * caller of a JSON task is expected to pass it — KenedoPlatform::getEndpointUrl() and the admin
	 * JS both do.
	 *
	 * If a caller forgets, the response is valid JSON buried in a full host page. That used to be
	 * papered over with die(), which "worked" but hid the mistake, killed the request mid-flight and
	 * made these tasks unusable from any long-running process (CLI, the MCP server). We log it
	 * instead, so the cause is one grep away rather than a mystery in the browser console.
	 *
	 * @param mixed $data Anything json_encode() can take.
	 * @return void
	 */
	protected function sendJsonResponse($data) {

		KenedoPlatform::p()->setDocumentMimeType('application/json');

		if (KenedoPlatform::p()->getOutputMode() != 'view_only') {
			$controllerName = KenedoController::getControllerNameFromClass(get_class($this));
			KLog::log('Task "'.$this->executedTask.'" of controller "'.$controllerName.'" sent a JSON response, but the request is not in the "view_only" output mode (it is "'.KenedoPlatform::p()->getOutputMode().'"). The host will wrap the JSON in a full page and the caller will fail to parse it. Add output_mode=view_only to the request URL.', 'warning');
		}

		// Accept the response builder as well as a plain structure, so a task can use
		// ConfigboxJsonResponse (the shape the API contract standardises on) without having to
		// bypass this method and lose the output-mode check above.
		if ($data instanceof ConfigboxJsonResponse) {
			echo $data->toJson();
			return;
		}

		echo json_encode($data);

	}

	/**
	 * Collects the record ids a task was pointed at, from whichever parameter the caller used.
	 *
	 * Three spellings are accepted because three have been in use: 'ids' (comma-separated, what the
	 * admin list sends), 'id' (a single record), and the legacy 'cid' that ajaxDelete() read before it
	 * was folded into delete(). Everything is intval'd — this is the only input sanitation these tasks
	 * do, and the ids go into SQL.
	 *
	 * @return int[] Possibly empty; the caller decides whether that is an error.
	 */
	protected function getRequestedRecordIds() {

		$ids = KRequest::getString('ids');

		if (!empty($ids)) {
			$ids = explode(',', $ids);
		}
		else {
			$single = KRequest::getInt('id');
			$legacy = KRequest::getVar('cid', NULL);

			// Legacy param name, from the folded-in ajaxDelete(). Sent as a list (cid[]=12, the old list
			// forms), it is taken as one: read as a number, any list was 1, and the record with the ID 1
			// was deleted in place of the one asked for (found by G12, December 2026).
			if (!$single && is_array($legacy)) {
				$ids = $legacy;
			}
			else {
				if (!$single) {
					$single = KRequest::getInt('cid');
				}
				$ids = ($single) ? array($single) : array();
			}
		}

		foreach ($ids as &$id) {
			// A list inside the list is no ID (intval() would make it 1)
			$id = is_scalar($id) ? intval($id) : 0;
		}
		unset($id);

		// A stray comma ("1,,2") would otherwise delete nothing under the id 0.
		return array_values(array_filter($ids));

	}

	/**
	 * Ends the whole request, for a task that has already streamed a COMPLETE response.
	 *
	 * Only for responses nothing may be appended to and which the host cannot render for us — a PDF
	 * or other file download, a payment-provider webhook reply whose body must match byte for byte.
	 * Anything whose output is meant to be rendered by the platform must simply return; see
	 * sendJsonResponse() above.
	 *
	 * Prefer raw output mode over this wherever the caller can pass output_mode=view_only. Ending the
	 * request skips the onBeforeRender observers and the platform's own render step, so it is the
	 * blunter instrument — it is right for a file download and wrong for everything else.
	 *
	 * @param int $code Process exit code.
	 * @return void
	 * @see InterfaceKenedoPlatform::endRequest()
	 */
	protected function finishResponse($code = 0) {
		KenedoPlatform::p()->endRequest($code);
	}

	/**
	 * Instructs the app to redirect after the task is executed
	 *
	 * @param string $url URL to redirect to (Use a complete URI)
	 * @param string $message User feedback to send (through the platform)
	 * @param string $messageType Type of the user feedback (error|notice|message)
	 */
	protected function setRedirect($url, $message = '', $messageType = 'message') {
		$this->redirectUrl = $url;
		$this->message = $message;
		$this->messageType = $messageType;
	}

	/**
	 * Purges all cache values
	 */
	protected function purgeCache() {
		ConfigboxCacheHelper::purgeCache();
	}

	/**
	 * Helper method for Joomla router function xBuildRoute. Returns the right URL segments and removes the right
	 * things from $queryParameters
	 * @param string[] $queryParameters Query parameters like we deal with in Joomla's buildRoute function
	 * @return string[] $segments URL segments like we deal with in Joomla's parseRoute function
	 */
	public function getUrlSegments(&$queryParameters) {
		return array();
	}

	/**
	 * Helper method for Joomla router function xParseRoute. Checks the active view name and segments and tells what
	 * view to use. Classic case: one controller deals with a list of items with links to a detail view. These links
	 * want to get SEFed. getUrlSegments makes segments, Itemid is still there referring to the list controller. Now
	 * this method takes the active menu item's view name and tells what view name is responsible for the detail view.
	 * @param string[] $segments URL segments like we deal with in Joomla's parseRoute function
	 * @return string
	 */
	public function getViewNameFromUrlSegments($segments) {
		//TODO: See if the out-commented line below works right

		// return KenedoView::getViewNameFromClass(get_class($this->getDefaultView()));
		return self::getControllerNameFromClass(get_class($this));
	}

	/**
	 * Helper method for Joomla router function xParseRoute. Matches the given $segments with query parameter names
	 * @param string $activeViewName This is the name of the view we have in the active menu item
	 * @param string[] $segments URL segments like we deal with in Joomla's parseRoute function
	 * @return string[]
	 */
	public function getSegmentMatching($activeViewName, $segments) {
		return array();
	}

	/**
	 * @param string $activeViewName This is the name of the view we have in the active menu item
	 * @param string[] $segments URL segments like we deal with in Joomla's parseRoute function
	 * @return callable[]
	 */
	public function getSegmentParsing($activeViewName, $segments) {
		return array();
	}

	/**
	 * @deprecated use store() instead
	 */
	function save() {
		$this->store();
	}

	/**
	 * @deprecated use delete instead
	 */
	function remove() {
		$this->delete();
	}

	/**
	 * @deprecated use ajaxDelete instead
	 */
	function ajaxRemove() {
		$this->ajaxDelete();
	}

}
