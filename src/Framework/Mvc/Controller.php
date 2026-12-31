<?php

namespace Rovexo\CbxCore\Framework\Mvc;

use ConfigboxApiRecord;
use ConfigboxApiResponse;
use ConfigboxCacheHelper;
use ConfigboxEntityApiHelper;
use ConfigboxJsonResponse;
use Exception;
use InterfaceKenedoPlatform;
use KenedoPlatform;
use KRequest;
use ReflectionMethod;
use Rovexo\CbxCore\Access\TaskPermissionGate;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\FrameworkException as KenedoException;
use Rovexo\CbxCore\Framework\Errors\NotFoundException as KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Mvc\Screens\BackOfficeFrame;
use Rovexo\CbxCore\Framework\Mvc\Tasks\BackOfficeTasks;
use Rovexo\CbxCore\Framework\Mvc\Tasks\JsonOutput;
use Rovexo\CbxCore\Framework\Mvc\Tasks\RecordAnswers;
use Rovexo\CbxCore\Framework\Mvc\Tasks\RecordCopies;
use Rovexo\CbxCore\Framework\Mvc\Tasks\RequestedRecords;
use Rovexo\CbxCore\Framework\Mvc\Tasks\TaskNames;
use Rovexo\CbxCore\Framework\Mvc\Tasks\UnguardedRequests;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Throwable;

use function array_reverse;
use function array_slice;
use function count;
use function get_class;
use function in_array;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;
use function strpos;
use function var_export;

defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Runtime;
use Rovexo\CbxCore\Framework\Http\Legacy\PlatformDelivery;
use Rovexo\CbxCore\Framework\Http\RedirectResponse;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Http\Response;
use Rovexo\CbxCore\Framework\Http\Responses;
use Rovexo\CbxCore\Framework\Http\TaskEnded;
use Rovexo\CbxCore\Framework\Kernel;
use Rovexo\CbxCore\Framework\Security\RequestGuard;

// A store's class may set a property it does not declare, as before PHP 8.2 (no notice in its logs). The
// component's own classes declare theirs: the level 0 analysis of the moved classes reports one that does not.
#[\AllowDynamicProperties]
#[LegacyName('KenedoController')]
abstract class Controller {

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
	 *             posted field cb_form_token or the header X-CB-Form-Token (never in the address: a
	 *             request with the field in its query string has no field). THE DEFAULT for every task that
	 *             changes something. A guard that is none of the four is held to this rule.
	 * GUARD_API   A POST that carries the token, or that no browser sent from another site. For the
	 *             documented runtime API (ConfigboxRuntimeApiCatalog): its clients keep a cookie jar,
	 *             have no page to take a token from, and are not browsers - and a browser always says
	 *             where a request comes from (Sec-Fetch-Site / Origin).
	 * GUARD_LINK  Any method, but not from another site. For the few low-harm tasks that shop pages
	 *             and customized templates reach with a plain link (open a cart line in the
	 *             configurator, back from the checkout to the cart): a link on another site, or an image
	 *             tag there, is refused; the shop's own links keep working.
	 *
	 * Whether a request meets a guard is decided by Rovexo\CbxCore\Framework\Security\RequestGuard, from the
	 * request that is being answered (Rovexo\CbxCore\Framework\Http\Request) - not from PHP's superglobals.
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
		return Cbx::get(Controllers::class)->get((string) $className, (string) $path);
	}

	/**
	 * @param string $className Class name of the controller
	 * @param string $path Optional path to the controller file
	 * @return bool
	 */
	static function controllerExists($className, $path = '') {
		return Cbx::get(Controllers::class)->exists((string) $className, (string) $path);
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
		return Cbx::get(Controllers::class)->getClassName((string) $component, (string) $controllerName, (string) $viewName);
	}

	static function getControllerNameFromClass($className) {
		return ClassNames::slugOf((string) $className, ClassNames::CONTROLLER);
	}

	/**
	 * Executes a task. Basically calls a controller's method, but checks if the method exists and if it is public
	 *
	 * A task may return a response (Rovexo\CbxCore\Framework\Http\Response), and anything it calls may end it
	 * with one (TaskEnded). The response goes to the kernel that runs the task. When no kernel does -
	 * a host whose own dispatch calls this method, a store's own entry - or when the task is run by another
	 * task, the response is played out the way tasks always answered: a redirect is noted for redirect(),
	 * anything else is echoed with its status and type told to the platform. So a caller that knows nothing
	 * of responses keeps working.
	 *
	 * @param string $task Name of the task to be executed, typically comes from $_REQUEST['task']
	 * @return mixed What the task returned: a Response, or NULL for a task that echoes
	 *
	 * @throws Exception if the task does not exist or is not public
	 * @see Rovexo\CbxCore\Framework\Kernel
	 */
	public function execute($task) {

		$pending = Cbx::get(Kernel::class)->getPendingResponse();

		// The task the kernel runs - or one that another task runs itself (the sales partner portal, the
		// customer account), whose answer is part of that task's output
		$isKernelsTask = ($pending !== NULL && $pending->startTask());

		try {
			$returned = $this->executeTask($task);
		}
		catch (TaskEnded $ended) {
			// It ends the task the kernel runs, from however deep: what was echoed so far is dropped there
			if ($pending !== NULL) {
				throw $ended;
			}
			$returned = $ended->getResponse();
		}

		if ($returned instanceof Response) {
			if ($isKernelsTask) {
				// Noted besides being returned: a controller that passes the task on to another one
				// (ConfigboxControllerCustomview) has an execute() of its own that returns nothing
				$pending->setResponse($returned);
			}
			else {
				$this->playOutResponse($returned);
			}
		}

		return $returned;

	}

	/**
	 * Answers with a response the way tasks did before there were responses, for a dispatch that does not ask
	 * the kernel: see execute().
	 *
	 * @param Response $response
	 */
	protected function playOutResponse($response) {

		// The usual redirect after a task: the dispatch asks redirect() for it, as it does after setRedirect()
		if ($response instanceof RedirectResponse && $response->getStatus() == 303) {
			$this->setRedirect($response->getUrl(), $response->getMessage(), $response->getMessageType());
			return;
		}

		Cbx::get(PlatformDelivery::class)->deliverAsOutput($response);

	}

	/**
	 * The redirect a task asked for with setRedirect(), taken away from the controller: it is kept for the
	 * whole process, and the next task it runs must not find the redirect of the one before.
	 *
	 * @return array{url: string, message: string, messageType: string}|null NULL when no redirect was asked for
	 */
	public function takeRedirect() {

		if (!$this->redirectUrl) {
			return NULL;
		}

		$redirect = array(
			'url' => (string) $this->redirectUrl,
			'message' => (string) $this->message,
			'messageType' => (string) $this->messageType,
		);

		$this->redirectUrl = NULL;
		$this->message = NULL;
		$this->messageType = NULL;

		return $redirect;

	}

	/**
	 * Checks whether the task may run for this request, and runs it. In this order: the task is there and public; the
	 * back-office sign-in; a regional sales manager's scope, the permission and the licence (BackOfficeTasks); how the
	 * request was asked (getRequestGuard()). Then the staff activity log, and the task.
	 *
	 * @param string $task
	 * @return mixed What the task returned
	 * @throws Exception if the task does not exist, is not public, or is not for whoever asks
	 */
	protected function executeTask($task) {
		$task = Cbx::get(TaskNames::class)->getDeclaredName($this, (string) $task);
		$this->executedTask = $task;

		$isBackOffice = $this->requiresBackOfficeAccess($task);

		// Every task passes here, so one that forgets its own isAuthorized() line is closed all the same
		if ($isBackOffice && $this->isAuthorized($task) == false) {
			$this->abortUnauthorized();
		}

		$controllerName = KenedoController::getControllerNameFromClass(get_class($this));

		if ($isBackOffice && !Cbx::get(BackOfficeTasks::class)->mayRun($controllerName, $task, $this->taskChangesSomething($task), $this->getPermissionArea(), $this->getTaskPermissions())) {
			return NULL;
		}

		// How a task that changes something may be asked for: see getRequestGuard(). A guard that is no text is held to the
		// strictest rule
		$guard = $this->getRequestGuard($task);

		if ($guard !== self::GUARD_NONE && Cbx::get(RequestGuard::class)->isAskedFor(is_string($guard) ? $guard : self::GUARD_FORM) && $this->guardAllowsRequest($guard) == false) {
			$this->refuseUnguardedRequest($task, $guard);
			return NULL;
		}

		if ($isBackOffice) {
			Cbx::get(BackOfficeTasks::class)->noteStart($controllerName, $task);
		}

		return $this->$task();
	}

	/**
	 * @return string Where the request came from and what it asked for, for the log line of a task that is not
	 *                there: '. Referer is ...' and '. Request URI was ...', each only when the request has one
	 */
	protected function getRefererAndUriForLog() {
		return Cbx::get(TaskNames::class)->describeOrigin();
	}

	/**
	 * Redirects the visitor. Settings are made in KenedoController::setRedirect()
	 * @see KenedoController::setRedirct()
	 */
	function redirect() {

		if ($this->redirectUrl) {

			// A kernel that catches the ends of tasks gets the redirect as the task's response, with the message on
			// it, in the place of a process that ends here. @see Kernel::catchesTaskEnds()
			$kernel = Cbx::get(Kernel::class);
			if ($kernel->catchesTaskEnds()) {
				$redirect = $this->takeRedirect();
				$kernel->endTask($this->getResponses()->redirect($redirect['url'], 303, $redirect['message'], $redirect['messageType']));
			}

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
			// Its tasks are called by other pages or programs: somebody who opens its address finds no page
			throw new KenedoNotFoundException('This controller has no page of its own: getDefaultView() gives no view.', 404);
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

		// A client may send only the fields it wants changed
		$this->seedRequestFromExistingRecord($model);

		$data = $model->getDataFromRequest();

		// A KenedoValidationException is something the operator can fix and is shown at the field. A
		// KenedoSystemException is not: it gets an apology, the detail is in the log.
		try {
			// The same pipeline as for the REST API, the MCP tools and everybody else who stores a record
			$result = ConfigboxEntityApiHelper::runStorePipeline($model, $data);
		}
		catch (KenedoValidationException $e) {

			$this->sendValidationFailure($e);

			return;
		}
		catch (KenedoSystemException $e) {

			$this->sendSystemFailure($e, 'STORE_FAILED', KText::_('The record could not be saved.'));

			return;
		}

		// The controller's hook; a model's own is KenedoModel::afterStore(), in the pipeline
		$this->afterStore(true);

		// The pipeline has done it for the caches of the component: this is for a controller that overrides it
		$this->purgeCacheAfterChanges();

		Cbx::get(RecordAnswers::class)->stored($model, $result)->send();

	}

	/**
	 * Fills in the fields an update did not send, from the record as it stands: not sent means unchanged. A field that was
	 * sent wins, also an empty one.
	 *
	 * @param KenedoModel $model
	 * @return void
	 * @see RequestedRecords::fillUnsent()
	 */
	protected function seedRequestFromExistingRecord($model) {
		Cbx::get(RequestedRecords::class)->fillUnsent($model);
	}

	/**
	 * Answers a refusal the caller can fix: 422 with one issue per field, so that a form can show it there. Every task that can
	 * refuse data answers through here.
	 *
	 * @param KenedoValidationException $e
	 * @param string $code Stable code the caller branches on
	 * @return void
	 */
	protected function sendValidationFailure(KenedoValidationException $e, $code = 'VALIDATION_FAILED') {

		$response = $this->addRefusalDetail(ConfigboxApiResponse::validationFailed($code, $e->getMessage()), $e, $code);

		$this->addRefusalTrail($response, $e);

		$response->send();

	}

	/**
	 * Puts every reason of a refusal on a response: the ones that name a field as `validationIssues`, and all of them as
	 * `errors`, which the back office's forms show. A reason about the record as a whole ("it is linked with these records") has
	 * no field and is in `errors` only. (The response has the first message there already.)
	 *
	 * @param ConfigboxApiResponse $response
	 * @param KenedoValidationException $e
	 * @param string $code
	 * @return ConfigboxApiResponse
	 */
	protected function addRefusalDetail($response, KenedoValidationException $e, $code) {

		foreach ($e->getIssues() as $issue) {
			if ($issue['field'] !== '') {
				$response->addIssue($issue['field'], $code, $issue['message'], $issue['label'] ?? '');
			}
		}

		$response->addErrorsFromMessages($code, array_slice($e->getMessages(), 1));

		return $response;

	}

	/**
	 * Answers a failure the caller cannot fix: 500 without any detail, since a shop's customer may read it. The detail is in
	 * the error log; the identifier of its entry goes along.
	 *
	 * @param KenedoSystemException $e
	 * @param string $code Stable code the caller branches on
	 * @param string $message A general sentence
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
	 * Puts the way a failure took on the response (`meta.failedAt`): a copy goes down from the product to its pages and
	 * questions, and the reason alone names a record nobody asked for. Nothing for a failure at the top.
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
	 * Reads one record as JSON: the one named by 'id' ('ids' and 'cid' work, too: the first), in the language 'language'.
	 * The record comes as the model has it, without the fields that are not for the API: a translatable field has its plain
	 * name for that language and one name per language (`title-en-GB`).
	 *
	 * @see ConfigboxApiRecord::project()
	 */
	function getRecord() {
		$this->isAuthorized() or $this->abortUnauthorized();

		$ids = $this->getRequestedRecordIds();

		if (empty($ids)) {
			Cbx::get(RecordAnswers::class)->nothingSelected(KText::_('Please select a record'), 'NO_RECORD_SELECTED')->send();
			return;
		}

		Cbx::get(RecordAnswers::class)->one(Cbx::get(RequestedRecords::class)->needModel($this->getDefaultModel()), $ids[0])->send();
	}

	/**
	 * Reads a page of records as JSON: {items, total, offset, limit}, always an object. 'total' counts the records of all
	 * pages. The names in 'filters' are those of the back office's list (KenedoModel::getFilterNames()).
	 *
	 * @see ConfigboxApiRecord::projectMany()
	 */
	function getRecords() {
		$this->isAuthorized() or $this->abortUnauthorized();

		Cbx::get(RecordAnswers::class)->many(Cbx::get(RequestedRecords::class)->needModel($this->getDefaultModel()))->send();
	}

	/**
	 * @deprecated Use delete(), which this calls. Links and customizations have this name.
	 */
	function ajaxDelete() {
		$this->delete();
	}

	/**
	 * Deletes the records named by 'ids' (comma-separated), 'id' or the old 'cid'.
	 *
	 * Always answers with JSON, and says how it went in the HTTP status: 200 with the ids that went, 400 when none was named,
	 * 409 when a record is still in use (then none is deleted).
	 *
	 * @see KenedoModel::delete()
	 * @see docs/technical/com_configbox_api_contract.md §6
	 */
	function delete() {

		// Check authorization, abort if negative
		$this->isAuthorized() or $this->abortUnauthorized();

		$ids = $this->getRequestedRecordIds();

		if (empty($ids)) {

			Cbx::get(RecordAnswers::class)->nothingSelected(KText::_('Please select a record to delete'))->send();

			return;
		}

		$model = Cbx::get(RequestedRecords::class)->needModel($this->getDefaultModel());

		try {
			// The same pipeline as for the REST API and the MCP tools: it deletes, and leaves the caches behind
			ConfigboxEntityApiHelper::deleteManyForModel($model, $ids);
		}
		catch (KenedoValidationException $e) {

			$this->purgeCacheAfterChanges();
			$model->forgetRecords();

			// 409: nothing is wrong with the request, a record is still in use. The model says where
			$this->addRefusalDetail(ConfigboxApiResponse::conflict('RECORD_IN_USE', $e->getMessage()), $e, 'RECORD_IN_USE')->send();

			return;
		}
		catch (KenedoSystemException $e) {

			$this->purgeCacheAfterChanges();
			$model->forgetRecords();

			$this->sendSystemFailure($e, 'DELETE_FAILED', KText::_('Records could not be deleted.'));

			return;
		}

		ConfigboxApiResponse::ok(array('ids' => $ids, 'deleted' => count($ids)))
			->addMeta('feedback', KText::_('Records deleted.'))
			->send();

	}

	/**
	 * Copies the records named by 'ids' (comma-separated) or 'id', with their child records: all of them, or none. Answers
	 * with JSON: 201 and the new ids.
	 */
	public function copy() {
		$this->isAuthorized() or $this->abortUnauthorized();

		$ids = $this->getRequestedRecordIds();

		if (empty($ids)) {
			Cbx::get(RecordAnswers::class)->nothingSelected(KText::_('Please select a record to copy'))->send();
			return;
		}

		try {
			$newIds = Cbx::get(RecordCopies::class)->copy(Cbx::get(RequestedRecords::class)->needModel($this->getDefaultModel()), $ids, get_class($this));
		}
		catch (Throwable $e) {

			$this->purgeCacheAfterChanges();
			$message = KText::_('A system error occurred during copying. Diagnostic data is in the ConfigBox error log. Please notify your service provider.');

			// 409 with the reason: a fact about the record, the operator can act on it (a unique value, say, with no
			// rule for a copy's)
			if ($e->getCode() === KenedoProperty::ERROR_COPY_NOT_POSSIBLE) {
				$this->addRefusalTrail(ConfigboxApiResponse::conflict('COPY_NOT_POSSIBLE', $e->getMessage()), $e)->send();
			}
			elseif ($e instanceof KenedoValidationException) {
				$response = $this->addRefusalDetail(ConfigboxApiResponse::conflict('COPY_NOT_POSSIBLE', $e->getMessage()), $e, 'COPY_NOT_POSSIBLE');
				$this->addRefusalTrail($response, $e)->send();
			}
			elseif ($e instanceof KenedoNotFoundException) {
				ConfigboxApiResponse::notFound('RECORD_NOT_FOUND', $e->getMessage())->send();
			}
			elseif ($e instanceof KenedoSystemException) {
				$this->sendSystemFailure($e, 'COPY_FAILED', $message);
			}
			else {
				KLog::logException($e);
				ConfigboxApiResponse::serverError('COPY_FAILED', $message)->send();
			}

			return;
		}

		$this->purgeCacheAfterChanges();

		$newId = $newIds[count($newIds) - 1];
		$controllerName = KenedoController::getControllerNameFromClass(get_class($this));

		ConfigboxApiResponse::created(array(
				'ids'         => $newIds,
				'newId'       => $newId,
				// Where a client may want to go. The server does not redirect
				'redirectUrl' => KLink::getRoute('index.php?option='.$this->component.'&controller='.$controllerName.'&task=edit&id='.$newId, false),
			))
			->addMeta('feedback', KText::_('Records copied'))
			->send();
	}

	/**
	 * @deprecated Use publish(), which this calls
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

			Cbx::get(RecordAnswers::class)->nothingSelected(KText::_('Please select a record'))->send();

			return;
		}

		$model = Cbx::get(RequestedRecords::class)->needModel($this->getDefaultModel());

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

		$this->purgeCacheAfterChanges();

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
		$this->isAuthorized() or $this->abortUnauthorized();

		$json = KRequest::getVar('updates');
		$updates = is_string($json) ? json_decode($json, true) : null;

		if (!is_array($updates)) {
			ConfigboxApiResponse::badRequest('INVALID_ORDERING', KText::_('The ordering data could not be read.'))->send();
			return;
		}

		$ordering = array();
		foreach ($updates as $recordId => $position) {
			$ordering[(int) $recordId] = (int) $position;
		}

		$model = Cbx::get(RequestedRecords::class)->needModel($this->getDefaultModel());
		$what = 'Storing record ordering for model "'.$model->getModelName().'"';

		// A model whose records have no order (products, say) lacks the column: an answer the caller can read, too
		try {
			if ($model->storeOrdering($ordering) === false) {
				throw KenedoSystemException::logged($what.' returned false and raised no exception.');
			}
		}
		catch (Throwable $e) {
			$failure = ($e instanceof KenedoSystemException) ? $e : KenedoSystemException::fromException($e, $what);
			$this->sendSystemFailure($failure, 'ORDERING_FAILED', KText::_('The ordering could not be saved.'));
			return;
		}

		$this->purgeCacheAfterChanges();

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
	 * Whether this screen exists on this platform at all, whoever asks. False where the host does the work itself (the tax
	 * figures and tax exemptions on Magento 2, whose checkout computes the tax): the screen is then refused like one the
	 * account may not open, and what CBX tells assistants and other programs (ConfigboxMcpHelper::getEntities()) leaves
	 * its records out, so that nobody is offered to change what no screen shows and nothing uses.
	 *
	 * Override it in a controller of the store's own as in TaxExemptionsController.
	 *
	 * @return bool
	 */
	public static function isOfferedHere() {
		return true;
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

		// A CLI PROCESS PASSES THE ADMIN GATE - more exactly: a process whose entry point says its caller is trusted
		// (Rovexo\CbxCore\Framework\Runtime), which is the console unless a host said otherwise. It has no signed-in host
		// user to ask about. The permission of the task is asked of the key it runs with (TaskPermissionGate).
		if (Cbx::get(Runtime::class)->isTrusted()) {
			return true;
		}

		$asset = $this->component.'.core.manage';

		return (KenedoPlatform::p()->isAuthorized($asset, NULL, 20) == true);
	}

	/**
	 * Whether $task serves the back office only, and needs a back-office login. By default: every task of a controller whose
	 * name starts with "admin", and the generic record tasks of any (see isGenericRecordTask()).
	 *
	 * A controller for the back office with another name overrides this and says which tasks, or all. $task arrives by its
	 * declared name, so an in_array() against the method names is safe. This is about the task; isAuthorized() is about the
	 * person.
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
	 * Whether $task is one of the generic record tasks (GENERIC_RECORD_TASKS) exactly as this class has it. They work on any
	 * record of the controller's model and ask nobody whose it is, so they are for the back office wherever they are inherited.
	 * A controller that writes its own version of one (user::store saves the customer's own profile) decides for itself.
	 *
	 * @param string $task Task name, as declared
	 * @return bool
	 * @see TaskNames::isGeneric()
	 */
	protected function isGenericRecordTask($task) {
		return Cbx::get(TaskNames::class)->isGeneric($this, (string) $task);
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

		return $declared[$task] ?? Cbx::get(TaskNames::class)->getGuard((string) $task);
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
	 * Whether a task changes something, for the permission it needs (view or manage): its name says so, or a request
	 * may only ask for it with the form token.
	 *
	 * @param string $task By its declared name
	 * @return bool
	 */
	public function taskChangesSomething($task) {
		$guard = $this->getRequestGuard($task);
		return $guard !== self::GUARD_NONE || self::taskNameChangesState($task);
	}

	/**
	 * Whether whoever acts has the permission a task of this controller needs: for a button or a link to it.
	 *
	 * @param string $task By its declared name
	 * @return bool
	 */
	public function mayRunTask($task) {
		// "add" opens the form without a record: there is nothing to look at in it
		$changes = ($task === 'add' || $this->taskChangesSomething($task));
		return Cbx::get(TaskPermissionGate::class)->mayRun(KenedoController::getControllerNameFromClass(get_class($this)), $task, $changes, $this->getPermissionArea(), $this->getTaskPermissions());
	}

	/**
	 * The area of the back office this controller belongs to (Rovexo\CbxCore\Access\Permissions): 'catalog', 'orders'
	 * ... Reading needs its `view`, changing its `manage`. For a controller of a store; the core's are listed in
	 * ScreenPermissions::AREAS. A back-office controller that names no area opens for full administrators only.
	 *
	 * @return string
	 */
	protected function getPermissionArea() {
		return '';
	}

	/**
	 * What single tasks need instead, by their declared names: task => a permission, or a list any one of which is
	 * enough.
	 *
	 * @return array<string, string|string[]>
	 */
	protected function getTaskPermissions() {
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
		return Cbx::get(TaskNames::class)->saysChange((string) $task);
	}

	/**
	 * Whether this request may run a task with $guard. See the GUARD_* constants.
	 *
	 * The decision is the request guard's (Rovexo\CbxCore\Framework\Security\RequestGuard::allows()), made from
	 * the request that is being answered and the session's form token. Override this method for one
	 * controller; a store that wants another rule everywhere replaces the service.
	 *
	 * @param string $guard GUARD_*
	 * @return bool
	 */
	protected function guardAllowsRequest($guard) {
		// What is no text is no guard the request guard knows: held to the strictest rule, as it always was
		return Cbx::get(RequestGuard::class)->allows(is_string($guard) ? $guard : self::GUARD_FORM);
	}

	/**
	 * @return bool Whether the request was sent with the POST method
	 * @see RequestGuard::isPost()
	 */
	public static function requestIsPost() {
		return Cbx::get(RequestGuard::class)->isPost();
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
	 * @see RequestGuard::comesFromAnotherSite()
	 */
	public static function requestComesFromAnotherSite() {
		return Cbx::get(RequestGuard::class)->comesFromAnotherSite();
	}

	/**
	 * Answers a request that $guard does not allow, and runs nothing: a page goes back with a message, everybody else gets
	 * 405 or 403.
	 *
	 * @param string $task
	 * @param string $guard GUARD_*
	 * @return void
	 * @see UnguardedRequests
	 */
	protected function refuseUnguardedRequest($task, $guard) {
		Cbx::get(UnguardedRequests::class)->refuse(get_class($this), (string) $task, is_string($guard) ? $guard : '?');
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
	 * Shows a view, with the back office's frame around a screen of the back office
	 *
	 * @param KenedoView $view
	 * @see BackOfficeFrame
	 */
	protected function wrapViewAndDisplay($view) {
		Cbx::get(BackOfficeFrame::class)->show($view);
	}

	/**
	 * Sends JSON as the task's output. The task returns afterwards; it must not exit.
	 *
	 * The request needs output_mode=view_only (KenedoPlatform::getEndpointUrl() and the back office's scripts add it): without it
	 * the host puts its page around the JSON, and the log says so.
	 *
	 * @param mixed $data Anything json_encode() can take, or a ConfigboxJsonResponse
	 * @return void
	 * @see JsonOutput
	 */
	protected function sendJsonResponse($data) {
		Cbx::get(JsonOutput::class)->send($data, KenedoController::getControllerNameFromClass(get_class($this)), (string) $this->executedTask);
	}

	/**
	 * The record ids a request names: 'ids' (comma-separated), 'id', or the old 'cid' (one, or a list).
	 *
	 * @return int[] Possibly empty; the caller decides whether that is an error
	 */
	protected function getRequestedRecordIds() {
		return Cbx::get(RequestedRecords::class)->getIds();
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
	 * Makes the responses a task returns in place of echoing:
	 *
	 *     return $this->getResponses()->json($data);
	 *     return $this->getResponses()->html($view->getHtml());
	 *     return $this->getResponses()->redirect($url, 303, $message, 'notice');
	 *
	 * @return Responses The factory from the container: a store's own stands in for it
	 */
	protected function getResponses() {
		return Cbx::get(Responses::class);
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
	 * After this controller stored, deleted, copied or ordered records: leaves behind the cache entries that
	 * were made from the tables the request changed, and keeps the others
	 * (ConfigboxCacheHelper::purgeCacheAfterChanges()).
	 *
	 * A controller that overrides purgeCache() - to clear something of its own after every save, say - is
	 * asked that way, as before.
	 */
	protected function purgeCacheAfterChanges() {

		$method = new ReflectionMethod($this, 'purgeCache');

		if ($method->getDeclaringClass()->getName() !== __CLASS__) {
			$this->purgeCache();
			return;
		}

		ConfigboxCacheHelper::purgeCacheAfterChanges();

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
