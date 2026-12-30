<?php

namespace Rovexo\CbxCore\Assistant\Controllers\Admin;

use ConfigboxChatAdvisorHelper;
use ConfigboxChatOutreachHelper;
use ConfigboxChatReconcilerHelper;
use ConfigboxChatVendorRelayHelper;
use ConfigboxRecommendationWorkflow;
use Exception;
use KRequest;
use Rovexo\CbxCore\Assistant\Controllers\Admin\ChatRecommendationsController as ConfigboxControllerAdminchatrecommendations;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\NotFoundException as KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function array_column;
use function array_filter;
use function array_map;
use function array_merge;
use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function explode;
use function get_object_vars;
use function is_array;
use function sprintf;

/**
 * The Recommendations page: the recommendations from the conversations with the AI assistant as work
 * for people (3.8.290) - a list with filters, a page per recommendation with the evidence, the notes,
 * the status, who has it and by when, and the review of what goes to the software vendor.
 *
 * EVERY SAVE is a request of its own that answers with the page as it is now (`detailHtml` or `listHtml`)
 * or with what is wrong: `data.issues` (field name => message) marks the fields of the form it came from,
 * `errors` is said on top of it. Nothing reloads (assets/javascript/adminChatRecommendations.js).
 *
 * WHO: whoever has recommendations on their list (ConfigboxRecommendationWorkflow::maySeeList() - the
 * supervisor, each group's people, assignees, Super Users and holders of "See all recommendations").
 * Every task checks the one recommendation it touches (the workflow refuses one that is not theirs).
 * The journal's own tools - folding in, the relay preview, the AI-written e-mail - stay for those who
 * may read the journal (ConfigboxChatAdvisorHelper::currentUserMayViewJournal()).
 *
 * Composing and sending the AI-written e-mail are two separate tasks on purpose: a composed e-mail is
 * shown for review, and only an explicit second action sends it.
 *
 * @see ConfigboxRecommendationWorkflow
 * @see ConfigboxChatOutreachHelper
 * @see ConfigboxChatReconcilerHelper
 */
#[LegacyName('ConfigboxControllerAdminchatrecommendations')]
class ChatRecommendationsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminchatrecommendations';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * The recommendation queue's AJAX tasks that change a recommendation.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'statusAjax'       => KenedoController::GUARD_FORM,
			'deadlineAjax'     => KenedoController::GUARD_FORM,
			'noteAjax'         => KenedoController::GUARD_FORM,
			'vendorReviseAjax' => KenedoController::GUARD_FORM,
			'vendorSendAjax'   => KenedoController::GUARD_FORM,
			'vendorKeepAjax'   => KenedoController::GUARD_FORM,
			'dismissSelectedAjax'    => KenedoController::GUARD_FORM,
			'vendorSendSelectedAjax' => KenedoController::GUARD_FORM,
			'vendorKeepSelectedAjax' => KenedoController::GUARD_FORM,
			'composeAjax'      => KenedoController::GUARD_FORM,
			'reconcileAjax'    => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * @param string $task
	 * @return bool
	 * @see ConfigboxRecommendationWorkflow::maySeeList()
	 */
	public function isAuthorized($task = '') {

		if (parent::isAuthorized($task) == false) {
			return false;
		}

		return ConfigboxRecommendationWorkflow::maySeeList();

	}

	/**
	 * The journal's tools (folding in, the relay preview, the AI-written e-mail): for who may read the
	 * journal - the visitors' conversations themselves.
	 */
	protected function assertMayUseJournalTools() {
		if (!ConfigboxChatAdvisorHelper::currentUserMayViewJournal()) {
			$this->abortUnauthorized();
		}
	}

	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelChatRecommendations');
	}

	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminchatrecommendations');
	}

	protected function getDefaultViewList() {
		return $this->getDefaultView();
	}

	protected function getDefaultViewForm() {
		return $this->getDefaultView();
	}

	// ================================================================================================
	// The workflow
	// ================================================================================================

	/**
	 * Answers a workflow task: the recommendation as its page shows it now, or why not.
	 *
	 * @param callable $work function(): object|array the changed row, or an array with 'rec', 'message' (said
	 *                       above the page) and more
	 * @param string[] $fieldNames What the form calls a field, where that is not the workflow's name for it
	 */
	protected function answerWorkflow($work, array $fieldNames = array()) {

		try {

			$result = $work();
			$rec = is_array($result) ? $result['rec'] : $result;
			$extra = is_array($result) ? $result : array();
			unset($extra['rec']);

			$ok = !isset($extra['ok']) || $extra['ok'];

			$this->sendJsonResponse(array(
				'success' => $ok,
				'data' => array_merge(array('message' => KText::_('RECOMMENDATION_SAVED', 'Saved.')), $extra, array(
					'id' => (int) $rec->id,
					'status' => (string) $rec->status,
					'detailHtml' => $this->getDefaultView()->renderDetail((int) $rec->id),
				)),
				'errors' => $ok ? array() : array((string) $extra['message']),
			));
		}
		catch (KenedoValidationException $e) {

			$issues = array();
			foreach ($e->getMessagesByField() as $field => $message) {
				$issues[isset($fieldNames[$field]) ? $fieldNames[$field] : $field] = $message;
			}

			// What names no field is said on top of the form.
			$general = array();
			foreach ($e->getIssues() as $issue) {
				if ($issue['field'] === '') {
					$general[] = $issue['message'];
				}
			}

			$this->sendJsonResponse(array('success' => false, 'data' => array('issues' => (object) $issues), 'errors' => $general));
		}
		catch (KenedoNotFoundException $e) {
			$this->sendJsonResponse(array('success' => false, 'errors' => array($e->getMessage())));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->sendJsonResponse(array('success' => false, 'errors' => array(KText::_('RECOMMENDATION_SAVE_FAILED', 'That did not save. Your text is still here. Try again in a moment.'))));
		}
	}

	/**
	 * One recommendation's page, as HTML - after something else changed it (the assistant worked on it).
	 */
	function detailAjax() {

		$id = KRequest::getInt('recommendation_id', 0);
		$rec = ConfigboxRecommendationWorkflow::getRecommendation($id);

		if (!$rec || !ConfigboxRecommendationWorkflow::maySee($rec)) {
			$this->sendJsonResponse(array('success' => false, 'errors' => array(KText::_('RECOMMENDATION_NOT_YOURS', 'This recommendation is not yours to see.'))));
			return;
		}

		$this->sendJsonResponse(array('success' => true, 'data' => array('id' => $id, 'detailHtml' => $this->getDefaultView()->renderDetail($id))));
	}

	/**
	 * The tabs and the open tab's list with the filters of the request, as HTML - after a save that changes
	 * the list (adding one, bringing analysed conversations in).
	 */
	function listAjax() {
		$this->sendJsonResponse(array('success' => true, 'data' => array('listHtml' => $this->getDefaultView()->renderContent())));
	}

	/**
	 * Sets the status - with a note (required to dismiss).
	 */
	function statusAjax() {
		$this->answerWorkflow(function() {
			return ConfigboxRecommendationWorkflow::setStatus(KRequest::getInt('recommendation_id', 0), KRequest::getString('status', ''), KRequest::getString('note', ''));
		});
	}

	/**
	 * Hands it to an account (0: nobody), optionally with a deadline and a note for them.
	 */
	function assignAjax() {
		$this->answerWorkflow(function() {
			$deadline = KRequest::getVar('deadline', NULL);
			// Somebody searched for goes before the people offered.
			$userId = KRequest::getInt('user_other', 0) ?: KRequest::getInt('user_id', 0);
			$rec = ConfigboxRecommendationWorkflow::assign(KRequest::getInt('recommendation_id', 0), $userId, ($deadline === NULL) ? null : (string) $deadline, KRequest::getString('note', ''));
			return array('rec' => $rec, 'message' => ($rec->assigned_to_id !== null)
				? sprintf(KText::_('RECOMMENDATION_SAVED_ASSIGNED', 'Saved. %s has it now.'), $rec->assigned_to_name)
				: KText::_('RECOMMENDATION_SAVED', 'Saved.'));
		}, array('assigned_to_id' => 'user_other'));
	}

	/**
	 * Sets or clears the deadline.
	 */
	function deadlineAjax() {
		$this->answerWorkflow(function() {
			return ConfigboxRecommendationWorkflow::setDeadline(KRequest::getInt('recommendation_id', 0), KRequest::getString('deadline', ''));
		});
	}

	/**
	 * Adds a note to the thread.
	 */
	function noteAjax() {
		$this->answerWorkflow(function() {
			$id = KRequest::getInt('recommendation_id', 0);
			ConfigboxRecommendationWorkflow::addNote($id, KRequest::getString('note', ''));
			return array('rec' => ConfigboxRecommendationWorkflow::getRecommendation($id), 'message' => KText::_('RECOMMENDATION_SAVED_NOTE', 'Your note is saved.'));
		});
	}

	/**
	 * A recommendation of one's own - it then behaves like those of the analysis.
	 */
	function createAjax() {
		$this->answerWorkflow(function() {

			$model = $this->getDefaultModel();
			$own = new stdClass();
			$issues = array();

			// The store's own fields (ConfigboxModelChatRecommendations::getStoreProperties()): checked first,
			// so that nothing is added while one of them is wrong.
			foreach ($model->getStoreProperties() as $name => $property) {
				// Not in the form that was sent (a dialog of the store's own without it): left alone.
				if (KRequest::getVar($name, null) === null) {
					continue;
				}
				$property->getDataFromRequest($own);
				try {
					$property->check($own);
				}
				catch (KenedoValidationException $e) {
					$issues[] = array('field' => $name, 'label' => '', 'message' => $e->getMessage());
				}
			}

			if ($issues) {
				throw new KenedoValidationException('', $issues);
			}

			$rec = ConfigboxRecommendationWorkflow::create(array(
				'title'          => KRequest::getString('title', ''),
				'body'           => KRequest::getString('body', ''),
				'stakeholder'    => KRequest::getString('stakeholder', ''),
				'effect'         => KRequest::getInt('effect', 3),
				'effort'         => KRequest::getInt('effort', 3),
				'severity'       => KRequest::getString('severity', ''),
				'blocks_purchase' => KRequest::getInt('blocks_purchase', 0),
				'evidence_notes' => KRequest::getString('evidence_notes', ''),
				'assigned_to_id' => KRequest::getInt('user_id', 0),
				'deadline'       => KRequest::getString('deadline', ''),
			));

			if (get_object_vars($own)) {
				$own->id = (int) $rec->id;
				$model->store($own);
			}

			return array('rec' => $rec, 'message' => sprintf(KText::_('RECOMMENDATION_SAVED_CREATED', 'Added: %s'), $rec->title),
				'url' => $this->getDefaultView()->getRecommendationUrl((int) $rec->id));
		}, array('assigned_to_id' => 'user_id'));
	}

	/**
	 * Edits what goes to the software vendor: title, text, the summing-up question and the visitor
	 * quotes (quote[<evidence id>]; empty removes the quote).
	 */
	function vendorReviseAjax() {
		$this->answerWorkflow(function() {
			return ConfigboxRecommendationWorkflow::reviseForVendor(KRequest::getInt('recommendation_id', 0), $this->getVendorFormData());
		});
	}

	/**
	 * @return array What the form "What the software vendor will get" posted
	 */
	protected function getVendorFormData() {

		$data = array(
			'title' => KRequest::getString('title', ''),
			'body' => KRequest::getString('body', ''),
			'quotes' => (array) KRequest::getArray('quote', array()),
		);

		if (KRequest::getVar('customer_question', NULL) !== NULL) {
			$data['customer_question'] = KRequest::getString('customer_question', '');
		}

		return $data;
	}

	/**
	 * Sends it to the software vendor now, and answers with what the vendor's hub said. The text in the form
	 * is saved first, so what leaves is what was read.
	 */
	function vendorSendAjax() {
		$this->answerWorkflow(function() {
			if (KRequest::getVar('title', NULL) !== NULL) {
				ConfigboxRecommendationWorkflow::reviseForVendor(KRequest::getInt('recommendation_id', 0), $this->getVendorFormData());
			}
			return ConfigboxRecommendationWorkflow::sendToVendor(KRequest::getInt('recommendation_id', 0));
		});
	}

	/**
	 * Keeps it from the software vendor, with a reason.
	 */
	function vendorKeepAjax() {
		$this->answerWorkflow(function() {
			return ConfigboxRecommendationWorkflow::keepFromVendor(KRequest::getInt('recommendation_id', 0), KRequest::getString('note', ''));
		});
	}

	// ================================================================================================
	// Several at once
	// ================================================================================================

	/** The most that one request works on. */
	const MAX_SELECTED = 500;

	/**
	 * Answers a change to ticked recommendations: how many it was done for, and why not for the others.
	 *
	 * @param callable $work function(int[] $ids): array{done: int[], failed: array<int, string>}
	 * @param string $one What is said for one
	 * @param string $many What is said for several, with %s for the number
	 */
	protected function answerSelected($work, $one, $many) {

		$ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', KRequest::getString('recommendation_ids', '')))))), 0, self::MAX_SELECTED);

		if (!$ids) {
			$this->sendJsonResponse(array('success' => false, 'errors' => array(KText::_('RECOMMENDATIONS_SELECTED_NONE', 'Tick at least one recommendation.'))));
			return;
		}

		try {

			$result = $work($ids);
			$doneCount = count($result['done']);
			$failed = array();

			foreach ($result['failed'] as $id => $message) {
				$rec = ConfigboxRecommendationWorkflow::getRecommendation($id);
				$failed[] = array(
					'id' => (int) $id,
					'title' => ($rec && ConfigboxRecommendationWorkflow::maySee($rec)) ? (string) $rec->title : '#'.(int) $id,
					'message' => (string) $message,
				);
			}

			$this->sendJsonResponse(array(
				'success' => ($doneCount > 0),
				'data' => array(
					'done' => $result['done'],
					'failed' => $failed,
					'message' => $doneCount ? (($doneCount === 1) ? $one : sprintf($many, $doneCount)) : '',
					'failedMessage' => !$failed ? '' : ((count($failed) === 1)
						? KText::_('RECOMMENDATIONS_SELECTED_FAILED_ONE', 'One is as it was:')
						: sprintf(KText::_('RECOMMENDATIONS_SELECTED_FAILED_MANY', '%s are as they were:'), count($failed))),
				),
				// Mostly the same for all of them (the vendor does not answer): said once.
				'errors' => $doneCount ? array() : array_values(array_unique(array_column($failed, 'message'))),
			));
		}
		catch (KenedoValidationException $e) {
			$this->sendJsonResponse(array('success' => false, 'data' => array('issues' => (object) $e->getMessagesByField()), 'errors' => array()));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->sendJsonResponse(array('success' => false, 'errors' => array(KText::_('RECOMMENDATION_SAVE_FAILED', 'That did not save. Your text is still here. Try again in a moment.'))));
		}
	}

	/**
	 * Dismisses the ticked ones with one reason.
	 */
	function dismissSelectedAjax() {
		$this->answerSelected(function(array $ids) {
			return ConfigboxRecommendationWorkflow::dismissMany($ids, KRequest::getString('note', ''));
		}, KText::_('RECOMMENDATIONS_DISMISSED_ONE', '1 recommendation dismissed.'), KText::_('RECOMMENDATIONS_DISMISSED_MANY', '%s recommendations dismissed.'));
	}

	/**
	 * Sends the ticked ones to the software vendor.
	 */
	function vendorSendSelectedAjax() {
		$this->answerSelected(function(array $ids) {
			return ConfigboxRecommendationWorkflow::sendManyToVendor($ids);
		}, KText::_('RECOMMENDATIONS_SENT_ONE', 'The software vendor received 1 recommendation.'), KText::_('RECOMMENDATIONS_SENT_MANY', 'The software vendor received %s recommendations.'));
	}

	/**
	 * Keeps the ticked ones from the software vendor, with one reason.
	 */
	function vendorKeepSelectedAjax() {
		$this->answerSelected(function(array $ids) {
			return ConfigboxRecommendationWorkflow::dismissMany($ids, KRequest::getString('note', ''), true);
		}, KText::_('RECOMMENDATIONS_KEPT_ONE', '1 recommendation stays here.'), KText::_('RECOMMENDATIONS_KEPT_MANY', '%s recommendations stay here.'));
	}

	// ================================================================================================
	// The journal's tools
	// ================================================================================================

	/**
	 * Writes the e-mail for one group's open recommendations and answers with it for review. Sends
	 * nothing.
	 */
	function composeAjax() {

		$this->assertMayUseJournalTools();

		try {

			$stakeholder = KRequest::getString('stakeholder', '');

			$composed = ConfigboxChatOutreachHelper::composeEmail($stakeholder);
			$contact = ConfigboxChatOutreachHelper::getContact($stakeholder);

			$this->sendJsonResponse(array(
				'success' => true,
				'data' => array(
					'subject'           => $composed['subject'],
					'body'              => $composed['body'],
					'findingCount'      => $composed['findingCount'],
					'recommendationIds' => $composed['recommendationIds'],
					'truncated'         => $composed['truncated'],
					'contactName'       => $contact['name'],
					'contactEmail'      => $contact['email'],
				),
			));

		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->sendJsonResponse(array(
				'success' => false,
				'errors' => array(KText::sprintf('The email could not be written: %s', $e->getMessage())),
			));
		}

	}

	/**
	 * Sends the reviewed e-mail to the group's people and records it (an outreach row with the exact
	 * text, a history row on each covered recommendation).
	 */
	function sendAjax() {

		$this->assertMayUseJournalTools();

		try {

			$stakeholder = KRequest::getString('stakeholder', '');
			$subject = KRequest::getString('subject', '');
			$body = KRequest::getString('body', '');

			$ids = array_values(array_filter(array_map('intval', explode(',', KRequest::getString('recommendation_ids', '')))));

			ConfigboxChatOutreachHelper::sendToContact($stakeholder, $subject, $body, $ids);

			$contact = ConfigboxChatOutreachHelper::getContact($stakeholder);

			$this->sendJsonResponse(array(
				'success' => true,
				'data' => array(
					'message' => KText::sprintf('Sent to %s.', $contact['email']),
				),
			));

		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->sendJsonResponse(array(
				'success' => false,
				'errors' => array(KText::sprintf('The email could not be sent: %s', $e->getMessage())),
			));
		}

	}

	/**
	 * The relay's transparency window: the EXACT envelope the vendor relay would send right now,
	 * without sending or stamping anything.
	 */
	function relayPreviewAjax() {

		$this->assertMayUseJournalTools();

		try {

			$result = ConfigboxChatVendorRelayHelper::relayPending(true);

			// A long backlog goes in several requests; the preview shows the first, and says so.
			$shown = is_array($result['payload']) ? count($result['payload']['recommendations']) : 0;
			$note = ($shown > 0 && $shown < (int) $result['due'])
				? KText::sprintf('%1$s recommendation(s) are pending; this is the first request, with %2$s of them. The rest go in further requests.', $result['due'], $shown)
				: '';

			$this->sendJsonResponse(array(
				'success' => true,
				'data' => array(
					'due' => (int) $result['due'],
					'payload' => $result['payload'],
					'note' => $note,
				),
			));

		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->sendJsonResponse(array(
				'success' => false,
				'errors' => array($e->getMessage()),
			));
		}

	}

	/**
	 * Folds analysed-but-unreconciled conversations into the backlog right now - the impatient
	 * sibling of the scheduled run. Answers with what changed so the panel can say it.
	 */
	function reconcileAjax() {

		$this->assertMayUseJournalTools();

		try {

			$summary = ConfigboxChatReconcilerHelper::reconcile();
			ConfigboxRecommendationWorkflow::markVendorReviewDue();

			$this->sendJsonResponse(array(
				'success' => empty($summary['failed']) || !empty($summary['processed']),
				'data' => $summary + array('message' => sprintf(KText::_('RECOMMENDATIONS_FOLDED_IN', 'Done. %1$s new recommendations, %2$s got another conversation, %3$s came back.'),
					(int) $summary['opened'], (int) $summary['attached'], (int) $summary['regressed'])),
				'errors' => (empty($summary['failed']) || !empty($summary['processed'])) ? array() : array(KText::_('RECOMMENDATIONS_FOLD_IN_FAILED', 'The conversations could not be brought in. Try again in a moment.')),
			));

		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->sendJsonResponse(array(
				'success' => false,
				'errors' => array(KText::sprintf('The refresh failed: %s', $e->getMessage())),
			));
		}

	}

}
