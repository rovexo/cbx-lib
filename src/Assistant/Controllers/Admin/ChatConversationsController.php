<?php

namespace Rovexo\CbxCore\Assistant\Controllers\Admin;

use ConfigboxChatAdvisorHelper;
use ConfigboxChatAnalysisScheduleHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Assistant\Controllers\Admin\ChatConversationsController as ConfigboxControllerAdminchatconversations;
use Rovexo\CbxCore\Assistant\Models\ChatConversationsModel as ConfigboxModelChatConversations;
use Rovexo\CbxCore\Assistant\Views\Admin\ChatConversationsView as ConfigboxViewAdminchatconversations;
use Rovexo\CbxCore\Assistant\Views\Admin\ChatConversationView as ConfigboxViewAdminchatconversation;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function preg_replace;
use function rawurlencode;
use function set_time_limit;
use function strlen;
use function strtoupper;

/**
 * The chat advisor's diagnostic journal in the administration: the conversation list (with the
 * attention signals), the color-coded conversation detail, and the lessons-learned trigger.
 *
 * Read-only by design except for the analysis annotation - the journal is an observation record;
 * curating it happens in code, not in forms.
 *
 * @see ConfigboxChatAdvisorHelper the writer of everything this shows
 */
#[LegacyName('ConfigboxControllerAdminchatconversations')]
class ChatConversationsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminchatconversations';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * Analysing a conversation stores the analysis.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'analyze'     => KenedoController::GUARD_FORM,
			'analyzeAjax' => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * The journal shows visitor conversations verbatim, so it is gated STRICTER than the general
	 * admin area: Joomla Super Users / WordPress administrators / the admin-area ACL on Magento 2.
	 *
	 * @param string $task
	 * @return bool
	 * @see ConfigboxChatAdvisorHelper::currentUserMayViewJournal()
	 */
	public function isAuthorized($task = '') {

		if (parent::isAuthorized($task) == false) {
			return false;
		}

		return ConfigboxChatAdvisorHelper::currentUserMayViewJournal();

	}

	/**
	 * @return ConfigboxModelChatConversations
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelChatConversations');
	}

	/**
	 * @return ConfigboxViewAdminchatconversations
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminchatconversations
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminchatconversations');
	}

	/**
	 * @return ConfigboxViewAdminchatconversation
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminchatconversation');
	}

	/**
	 * The list, or - with an id - one conversation's timeline. Wrapped like every other backend
	 * screen (logo, ConfigBox menu, help drawer) - calling $view->display() directly skips the
	 * admin chrome and leaves the journal looking like a stray page.
	 */
	function display() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$id = KRequest::getInt('id', 0);

		$view = $id ? $this->getDefaultViewForm() : $this->getDefaultViewList();

		$this->wrapViewAndDisplay($view);

	}

	/**
	 * Runs (or re-runs) the lessons-learned analysis for one conversation, then returns to its
	 * detail page. One Claude call; failures land as a system message rather than a broken page.
	 */
	function analyze() {

		$id = KRequest::getInt('id', 0);

		try {

			if (!$id) {
				throw new Exception('No conversation id provided.');
			}

			ConfigboxChatAdvisorHelper::analyzeConversation($id);

			KenedoPlatform::p()->sendSystemMessage(KText::_('Lessons learned were written for this conversation.'), 'notice');

		}
		catch (Exception $e) {
			KLog::logException($e);
			KenedoPlatform::p()->sendSystemMessage(KText::sprintf('The analysis failed: %s', $e->getMessage()), 'error');
		}

		// Where the page's Close button leads travels along (the view checks it).
		$return = KRequest::getString('return', '');

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=adminchatconversations&id='.(int) $id
			.(($return !== '') ? '&return='.rawurlencode($return) : ''), false));

	}

	/**
	 * The same analysis, without throwing the page away.
	 *
	 * The plain POST above reloads the whole detail screen, which on a long conversation means the
	 * reader loses their place and finds the result announced in a Joomla system message above a
	 * fresh render. This answers with the lessons panel RE-RENDERED FROM ITS OWN TEMPLATE, so the
	 * page swaps one element and there is still exactly one place that knows what an analysed
	 * conversation looks like. The POST stays for anyone without JavaScript.
	 */
	function analyzeAjax() {

		try {

			$this->isAuthorized() or $this->abortUnauthorized();

			$id = KRequest::getInt('id', 0);

			if (!$id) {
				throw new Exception('No conversation id provided.');
			}

			ConfigboxChatAdvisorHelper::analyzeConversation($id);

			$view = $this->getDefaultViewForm();
			$view->prepareTemplateVars();

			if (!$view->conversation) {
				throw new Exception('The conversation could not be read back after the analysis.');
			}

			$this->sendJsonResponse(array(
				'success' => true,
				'data' => array('html' => $view->getViewOutput('lessons')),
			));

		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->sendJsonResponse(array(
				'success' => false,
				'errors' => array(KText::sprintf('The analysis failed: %s', $e->getMessage())),
			));
		}

	}

	/**
	 * Does once what the scheduled job does - the journal's "Run the analysis now".
	 *
	 * The same call the console command makes (ConfigboxChatAdvisorHelper::analyzeIdleConversations()),
	 * with a smaller batch: every conversation is a model call, and this request has to come back
	 * to a browser. That call holds the lock, so a click while the scheduled job is at it - or a
	 * second click - is told so and starts nothing. POST only: a link somebody follows must not
	 * spend the store's API budget.
	 */
	function runAnalysisAjax() {

		try {

			$this->isAuthorized() or $this->abortUnauthorized();

			if ((!isset($_SERVER['REQUEST_METHOD']) || strtoupper((string) $_SERVER['REQUEST_METHOD']) !== 'POST')) {
				throw new Exception('This task takes POST requests only.');
			}

			@set_time_limit(600);

			$answer = ConfigboxChatAnalysisScheduleHelper::runNow();

			$this->sendJsonResponse(array(
				'success' => true,
				'data' => $answer,
			));

		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->sendJsonResponse(array(
				'success' => false,
				'errors' => array(KText::sprintf('The analysis failed: %s', $e->getMessage())),
			));
		}

	}

	/**
	 * One conversation as a Markdown file.
	 *
	 * A shop team that wants to send us a conversation that went wrong had no way to hand it over -
	 * the screen is behind their admin login, and a screenshot loses the tool calls, which are the
	 * half that says what happened. Markdown because it survives being pasted into a mail, a ticket
	 * or a chat, and reads as plain text where it is not rendered.
	 */
	function export() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$id = KRequest::getInt('id', 0);

		$view = $this->getDefaultViewForm();
		$view->prepareTemplateVars();

		if (!$id || !$view->conversation) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('This conversation does not exist (anymore).'), 'error');
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=adminchatconversations', false));
			return;
		}

		$markdown = $view->renderMarkdown();
		$filename = preg_replace('/[^A-Za-z0-9\-]/', '', (string) $view->conversation->reference).'.md';

		return $this->getResponses()->download($markdown, $filename, 'text/markdown; charset=utf-8')
			->setHeader('Content-Length', (string) strlen($markdown))
			->setHeader('Cache-Control', 'no-cache, must-revalidate');

	}

}
