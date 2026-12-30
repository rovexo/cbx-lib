<?php

namespace Rovexo\CbxCore\Assistant\Controllers\Admin;

use ConfigboxAdminAssistantHelper;
use ConfigboxAiProviderException;
use ConfigboxApiResponse;
use ConfigboxBackOfficeAccounts;
use ConfigboxBuilderAssistant;
use ConfigboxBuilderSession;
use Exception;
use KRequest;
use Rovexo\CbxCore\Assistant\Controllers\Admin\AssistantController as ConfigboxControllerAdminassistant;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function function_exists;
use function ignore_user_abort;
use function is_array;
use function json_decode;
use function trim;

/**
 * HTTP endpoint of the back-office authoring assistant - the panel in the admin shell talks to this.
 *
 * THE PERMISSION CHECK IS THE POINT OF THIS FILE. The tool layer it calls into deliberately carries
 * no authorization of its own: the stdio MCP server takes the key in CBX_KEY, and the HTTP
 * transport authenticates its bearer key before ever reaching the registry. A new in-process
 * caller inherits neither, so without the check below any logged-in back-end user - a shop assistant
 * with access to one order screen - would hold catalog:manage through a chat box.
 *
 * `isAuthorized()` does that check because this controller's name starts with "admin": KenedoController
 * routes those to the host's `com_configbox.core.manage`. The naming is load-bearing, not cosmetic.
 *
 * Everything of substance is in ConfigboxAdminAssistantHelper. This validates the input shape,
 * enforces the permission, and translates exceptions into JSON the panel can show.
 *
 * @see ConfigboxAdminAssistantHelper
 */
#[LegacyName('ConfigboxControllerAdminassistant')]
class AssistantController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminassistant';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * Stopping a turn changes the conversation.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'stopTurn' => KenedoController::GUARD_FORM,
			'undoTurn' => KenedoController::GUARD_FORM,
			'connectProvider' => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * The builder on the storefront talks to this controller too: there the administrator is the one the builder was
	 * opened for (ConfigboxBuilderSession), not somebody signed in to the website.
	 *
	 * @param string $task
	 * @return bool
	 */
	public function isAuthorized($task = '') {
		return ConfigboxBuilderSession::actAsAdministrator() || parent::isAuthorized($task);
	}

	protected function getDefaultModel() {
		return NULL;
	}

	protected function getDefaultView() {
		return NULL;
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * Runs one turn and answers with the reply, the activity trail and any navigation the assistant
	 * asked for.
	 *
	 * This request is LONG - a build is dozens of tool calls - and the panel polls getActivity()
	 * meanwhile rather than waiting in the dark.
	 */
	function sendMessage() {

		$this->isAuthorized() or $this->abortUnauthorized();

		try {

			if (!ConfigboxAdminAssistantHelper::isConfigured()) {
				throw new Exception(KText::_('The authoring assistant is not switched on for this store. Switch it on in the store settings, under AI.'));
			}

			$messages = json_decode(KRequest::getString('messages', '[]'), true);

			if (!is_array($messages)) {
				throw new Exception('Parameter "messages" must be a JSON array.');
			}

			// The browser may well be gone by the time this finishes: the admin navigated, or closed
			// the tab. The work must finish anyway - half a built product with no journal entry is
			// far worse than a completed one nobody watched, and the trail is what the panel picks
			// the conversation back up from.
			if (function_exists('ignore_user_abort')) {
				ignore_user_abort(true);
			}

			ConfigboxBuilderAssistant::setPlace((array) json_decode(KRequest::getString('place', '[]'), true));

			// The screen the admin is looking at, as the panel read it (ConfigboxAdminAssistantScreen::setContext())
			$context = json_decode(KRequest::getVar('context', '', 'METHOD', 'raw'), true);

			$result = ConfigboxAdminAssistantHelper::handleMessage(
				$messages,
				KRequest::getString('reference', ''),
				KRequest::getKeyword('screen', ''),
				is_array($context) ? $context : array(),
				KRequest::getString('model', '')
			);

			// ConfigboxApiResponse, not ConfigboxJsonResponse, and the difference is not cosmetic:
			// setCustomData() puts its keys at the TOP LEVEL of the body, while the client's one
			// response reader (server.normaliseResponse) takes a legacy body's payload from `data`.
			// A legacy response therefore arrives at the panel as an empty object - the turn runs,
			// the catalog is built, the journal is written, and the panel shows nothing at all. This
			// shape is the migrated one the reader understands, and the one adminhelp already uses.
			ConfigboxApiResponse::ok($result)->send();

		}
		catch (ConfigboxAiProviderException $e) {

			// The provider did not answer or refused the key: the panel shows a card of its own for each, with
			// "Try again", "Ask <another provider> instead" or a field for a new key (part errors)
			$failure = ConfigboxAdminAssistantHelper::describeFailure($e, KRequest::getString('model', ''));

			ConfigboxApiResponse::serverError($failure['kind'] === 'key' ? 'ASSISTANT_KEY_REFUSED' : 'ASSISTANT_PROVIDER_DOWN', $e->getMessage())
				->setExtension('assistant', $failure)
				->send();

		}
		catch (Exception $e) {

			KLog::logException($e);

			ConfigboxApiResponse::serverError('ASSISTANT_FAILED', $e->getMessage())->send();

		}

	}

	/**
	 * Connects an AI provider from the panel (no key yet, or a key that was refused). Parameters: provider, key.
	 * Answers 422 with the provider's words when the key does not work.
	 */
	function connectProvider() {

		$this->isAuthorized() or $this->abortUnauthorized();

		try {
			ConfigboxAdminAssistantHelper::connectProvider(KRequest::getKeyword('provider', ''), trim((string) KRequest::getVar('key', '', 'METHOD', 'raw')));
			ConfigboxApiResponse::ok(array('modelLabel' => ConfigboxAdminAssistantHelper::getModelLabel()))->send();
		}
		catch (KenedoValidationException $e) {
			$this->sendValidationFailure($e);
		}
		catch (Exception $e) {
			ConfigboxApiResponse::forbidden('NOT_PERMITTED', $e->getMessage())->send();
		}

	}

	/**
	 * "Undo all" of the panel's "What I changed". Parameters: reference, turnId.
	 */
	function undoTurn() {

		$this->isAuthorized() or $this->abortUnauthorized();

		try {
			ConfigboxApiResponse::ok(ConfigboxAdminAssistantHelper::undoTurn(KRequest::getString('reference', ''), KRequest::getInt('turnId', 0)))->send();
		}
		catch (Exception $e) {
			ConfigboxApiResponse::conflict('UNDO_FAILED', $e->getMessage())->send();
		}

	}

	/**
	 * A link that opens the builder on the storefront for this administrator, once (ConfigboxBuilderSession).
	 * Optional parameter `productId`: the product to open.
	 */
	function createBuilderLink() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$userId = ConfigboxBackOfficeAccounts::getCurrentUserId();

		if (!ConfigboxBuilderSession::mayBuild($userId)) {
			ConfigboxApiResponse::forbidden('BUILDER_NOT_AVAILABLE', KText::_('The authoring assistant is not switched on for this store. Switch it on in the store settings, under AI.'))->send();
			return;
		}

		ConfigboxApiResponse::created(array('url' => ConfigboxBuilderSession::createLink($userId, KRequest::getInt('productId', 0))))->send();
	}

	/**
	 * Opens a conversation and hands back its reference.
	 *
	 * The panel calls this once, before its FIRST message, so it has something to poll the activity
	 * trail by while the long sendMessage request is still running. Without it the first build of
	 * every conversation - the one that matters - runs behind an empty trail.
	 */
	function startConversation() {

		$this->isAuthorized() or $this->abortUnauthorized();

		try {

			if (!ConfigboxAdminAssistantHelper::isConfigured()) {
				throw new Exception(KText::_('The authoring assistant is not switched on for this store.'));
			}

			ConfigboxApiResponse::ok(array(
				'reference' => ConfigboxAdminAssistantHelper::startConversation(KRequest::getKeyword('screen', '')),
			))->send();

		}
		catch (Exception $e) {

			ConfigboxApiResponse::badRequest('ASSISTANT_UNAVAILABLE', $e->getMessage())->send();

		}

	}

	/**
	 * The admin's own conversations, for the panel's list.
	 *
	 * Every one of these three is gated the same way the activity endpoint is - `core.manage` says
	 * someone may run the assistant, not that they may read or delete anybody else's work. The
	 * ownership predicate lives in the helper, in the WHERE rather than in a check afterwards.
	 */
	function listConversations() {

		$this->isAuthorized() or $this->abortUnauthorized();

		try {

			$search = KRequest::getString('search', '');

			ConfigboxApiResponse::ok(array(
				'conversations' => ConfigboxAdminAssistantHelper::listConversations(50, $search),
				// Echoed, so a panel that typed ahead can tell a stale answer from the current one.
				'search'        => $search,
				// Said here because the list is where it matters: these expire, and a way back that
				// quietly has a deadline is worse than none.
				'retentionDays' => ConfigboxAdminAssistantHelper::CONVERSATION_RETENTION_DAYS,
			))->send();

		}
		catch (Exception $e) {

			ConfigboxApiResponse::badRequest('CONVERSATIONS_FAILED', $e->getMessage())->send();

		}

	}

	/**
	 * Keeps an image the admin added to the chat box, and answers with its id.
	 *
	 * Uploaded on its own, before the message is sent, rather than inside sendMessage: the message is a
	 * long request that deliberately outlives the page, and an image that failed its checks should be
	 * refused while the admin is still looking at the box they put it in.
	 */
	function uploadImage() {

		$this->isAuthorized() or $this->abortUnauthorized();

		try {

			if (!ConfigboxAdminAssistantHelper::isConfigured()) {
				throw new Exception(KText::_('The authoring assistant is not switched on for this store.'));
			}

			$upload = (isset($_FILES['image']) && is_array($_FILES['image'])) ? $_FILES['image'] : array();

			ConfigboxApiResponse::ok(array(
				'upload' => ConfigboxAdminAssistantHelper::storeUpload($upload),
			))->send();

		}
		catch (Exception $e) {

			ConfigboxApiResponse::badRequest('UPLOAD_REFUSED', $e->getMessage())->send();

		}

	}

	/**
	 * One conversation in full - its turns, their trails and their replies - so the panel can rebuild
	 * a thread whose browser state is long gone.
	 */
	function loadConversation() {

		$this->isAuthorized() or $this->abortUnauthorized();

		try {

			$loaded = ConfigboxAdminAssistantHelper::loadConversation(KRequest::getString('reference', ''));

			if ($loaded === null) {
				throw new Exception(KText::_('That conversation is not there any more.'));
			}

			ConfigboxApiResponse::ok($loaded)->send();

		}
		catch (Exception $e) {

			ConfigboxApiResponse::badRequest('CONVERSATION_NOT_FOUND', $e->getMessage())->send();

		}

	}

	/**
	 * Deletes one of the caller's own conversations, with everything journalled under it.
	 */
	function deleteConversation() {

		$this->isAuthorized() or $this->abortUnauthorized();

		try {

			ConfigboxApiResponse::ok(array(
				'deleted' => ConfigboxAdminAssistantHelper::deleteConversation(KRequest::getString('reference', '')),
			))->send();

		}
		catch (Exception $e) {

			ConfigboxApiResponse::badRequest('CONVERSATION_DELETE_FAILED', $e->getMessage())->send();

		}

	}

	/**
	 * Asks a running turn to stop after its current step.
	 *
	 * Answers immediately - the turn itself is in another request and reads the request between
	 * rounds, so this reports that the ask was recorded, not that the work has ended.
	 */
	function stopTurn() {

		$this->isAuthorized() or $this->abortUnauthorized();

		try {

			ConfigboxApiResponse::ok(array(
				'stopping' => ConfigboxAdminAssistantHelper::requestStop(KRequest::getString('reference', '')),
			))->send();

		}
		catch (Exception $e) {

			ConfigboxApiResponse::badRequest('STOP_FAILED', $e->getMessage())->send();

		}

	}

	/**
	 * The activity trail since a given event - polled by the panel while a turn runs, and used to
	 * replay a conversation the browser lost.
	 *
	 * Deliberately tiny and deliberately a plain table read: it is called every second or so while a
	 * build is running, and anything that touched the catalog caches here would cost more than the
	 * work it is reporting on.
	 */
	function getActivity() {

		$this->isAuthorized() or $this->abortUnauthorized();

		try {

			$reference = KRequest::getString('reference', '');

			if ($reference === '') {
				throw new Exception('Parameter "reference" is required.');
			}

			// The reply travels with the running flag rather than only in sendMessage's response: a
			// page that reloaded mid-turn has no such response coming, and this poll is all it has.
			$turn = ConfigboxAdminAssistantHelper::getTurnState($reference);

			ConfigboxApiResponse::ok(array(
				'events'    => ConfigboxAdminAssistantHelper::getEvents($reference, KRequest::getInt('sinceId', 0)),
				'running'   => $turn['running'],
				'now'       => $turn['now'],
				'elapsedMs' => $turn['elapsedMs'],
				'durationMs' => $turn['durationMs'],
				'turnId'    => $turn['turnId'],
				'reply'     => $turn['reply'],
				'replyHtml' => $turn['replyHtml'],
			))->send();

		}
		catch (Exception $e) {

			ConfigboxApiResponse::badRequest('ACTIVITY_FAILED', $e->getMessage())->send();

		}

	}

}
