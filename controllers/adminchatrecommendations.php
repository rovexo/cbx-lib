<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The Recommendations page: the recommendations from the conversations with the AI assistant as work
 * for people (3.8.290) - a list with filters, a detail with the evidence, the notes thread, the status
 * buttons, assignment and deadline, and the review of what goes to the software vendor.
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
class ConfigboxControllerAdminchatrecommendations extends KenedoController {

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
	 * Answers a workflow task: the recommendation as the list and the detail show it now, or why not.
	 *
	 * @param callable $work function(): object|array the changed row, or an array with 'rec' and more
	 */
	protected function answerWorkflow($work) {

		try {

			$result = $work();
			$rec = is_array($result) ? $result['rec'] : $result;
			$extra = is_array($result) ? $result : array();
			unset($extra['rec']);

			$ok = !isset($extra['ok']) || $extra['ok'];
			$view = $this->getDefaultView();

			$this->sendJsonResponse(array(
				'success' => $ok,
				'data' => array_merge($extra, array(
					'id' => (int) $rec->id,
					'status' => (string) $rec->status,
					'rowHtml' => $view->renderRowFor((int) $rec->id),
					'detailHtml' => $view->renderDetail((int) $rec->id),
				)),
				'errors' => $ok ? array() : array((string) $extra['message']),
			));
		}
		catch (KenedoValidationException $e) {
			$this->sendJsonResponse(array('success' => false, 'errors' => $e->getMessages() ?: array($e->getMessage())));
		}
		catch (KenedoNotFoundException $e) {
			$this->sendJsonResponse(array('success' => false, 'errors' => array($e->getMessage())));
		}
		catch (Exception $e) {
			KLog::logException($e);
			$this->sendJsonResponse(array('success' => false, 'errors' => array(KText::_('RECOMMENDATION_TASK_FAILED', 'That did not work. Try again, or reload the page.'))));
		}
	}

	/**
	 * The detail of one recommendation, as HTML for the dialog.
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
			return ConfigboxRecommendationWorkflow::assign(KRequest::getInt('recommendation_id', 0), KRequest::getInt('user_id', 0), ($deadline === NULL) ? null : (string) $deadline, KRequest::getString('note', ''));
		});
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
			return ConfigboxRecommendationWorkflow::getRecommendation($id);
		});
	}

	/**
	 * A recommendation of one's own - it then behaves like those of the analysis.
	 */
	function createAjax() {
		$this->answerWorkflow(function() {
			return ConfigboxRecommendationWorkflow::create(array(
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
		});
	}

	/**
	 * Edits what goes to the software vendor: title, text, the summing-up question and the visitor
	 * quotes (quote[<evidence id>]; empty removes the quote).
	 */
	function vendorReviseAjax() {
		$this->answerWorkflow(function() {
			$data = array(
				'title' => KRequest::getString('title', ''),
				'body' => KRequest::getString('body', ''),
				'quotes' => (array) KRequest::getArray('quote', array()),
			);
			if (KRequest::getVar('customer_question', NULL) !== NULL) {
				$data['customer_question'] = KRequest::getString('customer_question', '');
			}
			return ConfigboxRecommendationWorkflow::reviseForVendor(KRequest::getInt('recommendation_id', 0), $data);
		});
	}

	/**
	 * Sends it to the software vendor now, and answers with what the vendor's hub said.
	 */
	function vendorSendAjax() {
		$this->answerWorkflow(function() {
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
				'success' => true,
				'data' => $summary,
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
