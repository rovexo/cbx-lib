<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The setup assistant (ConfigboxSetupAssistant): one step per page, `step=<key>`. The tasks answer
 * JSON (ConfigboxApiResponse) and take POST only, with the session's form token, from somebody who
 * may change the settings - the same rules as the dashboard's setup checklist tasks.
 *
 * @see ConfigboxSetupAssistant
 * @see ConfigboxViewAdminsetupassistant
 */
class ConfigboxControllerAdminsetupassistant extends KenedoController {

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * Skipping a step is stored.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'skipStep' => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewAdminsetupassistant
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminsetupassistant');
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * @return bool Whether the request may change the store; answered with a 403 otherwise.
	 */
	protected function mayChangeSetup() {

		$this->isAuthorized() or $this->abortUnauthorized();

		if (!isset($_SERVER['REQUEST_METHOD']) || strtoupper((string) $_SERVER['REQUEST_METHOD']) !== 'POST') {
			ConfigboxApiResponse::forbidden('POST_REQUIRED', KText::_('SETUP_CHECK_NOT_PERMITTED', 'Only somebody who may change the settings can do this.'))->send();
			return false;
		}

		if (ConfigboxFormTokenHelper::requestHasValidToken() == false) {
			ConfigboxApiResponse::forbidden('INVALID_TOKEN', ConfigboxFormTokenHelper::getRefusalMessage())->send();
			return false;
		}

		if (ConfigboxBackOfficePermissions::canEditSettings() == false) {
			ConfigboxApiResponse::forbidden('NOT_PERMITTED', KText::_('SETUP_CHECK_NOT_PERMITTED', 'Only somebody who may change the settings can do this.'))->send();
			return false;
		}

		return true;
	}

	/**
	 * @param string $stepKey
	 * @return array|null The step of this store's steps, or null (answered with a 404)
	 */
	protected function getRequestedStep($stepKey) {

		$steps = ConfigboxSetupAssistant::getStepsForStore();

		if (!isset($steps[$stepKey])) {
			ConfigboxApiResponse::notFound('STEP_NOT_FOUND', KText::_('SETUP_ASSISTANT_STEP_NOT_FOUND', 'This step is not part of your store\'s setup.'))->send();
			return null;
		}

		return $steps[$stepKey];
	}

	/**
	 * @param string $stepKey
	 * @return string The page of the step after it (the end for the last)
	 */
	protected function getNextUrl($stepKey) {

		$keys = array_keys(ConfigboxSetupAssistant::getStepsForStore());
		$position = array_search($stepKey, $keys, true);
		$next = ($position === false || !isset($keys[$position + 1])) ? end($keys) : $keys[$position + 1];

		return ConfigboxViewAdminsetupassistant::getStepUrl($next);
	}

	/**
	 * Stores what the store will use and switches on what that needs. Parameter: features[].
	 */
	function storeFeatures() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		try {
			$features = ConfigboxSetupAssistant::chooseFeatures((array) KRequest::getArray('features', array()));
		}
		catch (KenedoValidationException $e) {
			$this->sendValidationFailure($e);
			return;
		}
		catch (KenedoSystemException $e) {
			$this->sendSystemFailure($e, 'SETUP_STEP_FAILED', KText::_('This step could not be completed.'));
			return;
		}

		ConfigboxSetupAssistant::markDone('features');

		ConfigboxApiResponse::ok(array('features' => $features, 'nextUrl' => $this->getNextUrl('features')))->send();
	}

	/**
	 * Stores a step's settings through the Settings screen's pipeline. Parameters: step, and the step's
	 * fields as the Settings form posts them.
	 */
	function storeStep() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		$stepKey = KRequest::getKeyword('step', '');
		$step = $this->getRequestedStep($stepKey);

		if ($step === null) {
			return;
		}

		if ($step['type'] !== 'fields') {
			ConfigboxApiResponse::conflict('STEP_HAS_NO_FIELDS', KText::_('This step could not be completed.'))->send();
			return;
		}

		$roles = array('later' => false);

		try {
			// Asked before the save: whether the evaluation of the conversations moves with the chat's model.
			$analysisMoves = ($stepKey === 'assistant' && ConfigboxSetupAssistant::getSeparateAnalysisModel() === '');

			if ($step['fields']) {
				ConfigboxSetupAssistant::storeFields($step['model'], $step['recordId'], $step['fields']);
			}
			if ($analysisMoves) {
				ConfigboxSetupAssistant::moveAnalysisToChatModel();
			}
			// The people for the step's roles (roles[<role>__<row>]): an account, keep, same or later.
			if ($step['roles']) {
				$posted = (array) KRequest::getArray('roles', array());
				$postedOther = (array) KRequest::getArray('roles_other', array());
				foreach ($posted as $field => $choice) {
					if ($choice === 'other') {
						$posted[$field] = isset($postedOther[$field]) ? (string) $postedOther[$field] : '';
					}
				}
				$roles = ConfigboxSetupAssistant::storeRoles($step['roles'], $posted);
			}
		}
		catch (KenedoValidationException $e) {
			$this->sendValidationFailure($e);
			return;
		}
		catch (KenedoSystemException $e) {
			$this->sendSystemFailure($e, 'SETUP_STEP_FAILED', KText::_('This step could not be completed.'));
			return;
		}

		// "Decide later" is a choice: what was saved stays saved, but the step counts as skipped - its
		// checklist items stay on the dashboard, marked so.
		if ($roles['later']) {
			ConfigboxSetupAssistant::markSkipped($stepKey);
		}
		else {
			ConfigboxSetupAssistant::markDone($stepKey);
		}

		$this->sendStepAnswer($stepKey);
	}

	/**
	 * The owner confirms a step without fields (they looked at the links, ran the action, added the
	 * jobs). Parameter: step.
	 */
	function confirmStep() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		$stepKey = KRequest::getKeyword('step', '');

		if ($this->getRequestedStep($stepKey) === null) {
			return;
		}

		ConfigboxSetupAssistant::markDone($stepKey);

		$this->sendStepAnswer($stepKey);
	}

	/**
	 * The owner skips a step; its checklist items stay on the dashboard. Parameter: step.
	 */
	function skipStep() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		$stepKey = KRequest::getKeyword('step', '');

		if ($this->getRequestedStep($stepKey) === null) {
			return;
		}

		ConfigboxSetupAssistant::markSkipped($stepKey);

		$this->sendStepAnswer($stepKey);
	}

	/**
	 * The owner reached the end.
	 */
	function finish() {

		if ($this->mayChangeSetup() == false) {
			return;
		}

		ConfigboxSetupAssistant::markFinished();

		ConfigboxApiResponse::ok(array('nextUrl' => KLink::getRoute('index.php?option=com_configbox&controller=admindashboard', false)))->send();
	}

	/**
	 * Where a step stands now - the "Check again" of a step. Parameter: step. GET is fine: it changes nothing.
	 */
	function getStepState() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$stepKey = KRequest::getKeyword('step', '');

		if ($this->getRequestedStep($stepKey) === null) {
			return;
		}

		ConfigboxApiResponse::ok(array('step' => $stepKey) + $this->getStateForClient($stepKey))->send();
	}

	/**
	 * The groups step's shortcut: puts accounts left in no group into a website group of the store, and
	 * optionally a customer group - the rules of the lists' bulk tool (ConfigboxGroupAssignment).
	 * Parameters: ids (website account ids, comma-separated), website_group_id, customer_group_id
	 * (optional, '' or 0 keeps theirs).
	 *
	 * Answers what it did (message, skipped, notes), the accounts that are now placed (placed: ids) and
	 * where the step stands.
	 */
	function assignAccounts() {

		if ($this->mayChangeSetup() == false || $this->getRequestedStep('groups') === null) {
			return;
		}

		$ids = ConfigboxGroupAssignment::cleanIds(KRequest::getString('ids', ''));
		$websiteGroupId = trim(KRequest::getString('website_group_id', ''));
		$customerGroupId = KRequest::getInt('customer_group_id', 0);

		$response = ConfigboxApiResponse::validationFailed('VALIDATION_FAILED', KText::_('SETUP_ASSIGN_CHECK', 'Please check the choices.'));
		$hasIssues = false;

		if (!$ids) {
			$response->addIssue('ids', 'REQUIRED', KText::_('SETUP_ASSIGN_NONE_SELECTED', 'Tick at least one account.'));
			$hasIssues = true;
		}

		if ($websiteGroupId === '') {
			$response->addIssue('website_group_id', 'REQUIRED', KText::_('SETUP_ASSIGN_CHOOSE_GROUP', 'Choose the group to put them in.'));
			$hasIssues = true;
		}

		if ($customerGroupId && !ConfigboxUserHelper::getGroupData($customerGroupId)) {
			$response->addIssue('customer_group_id', 'NOT_FOUND', KText::_('SETUP_ASSIGN_CUSTOMER_GROUP_GONE', 'This customer group is not there any more - choose another.'));
			$hasIssues = true;
		}

		if ($hasIssues) {
			$response->send();
			return;
		}

		$result = ConfigboxSetupAssistant::assignUnplacedAccounts($ids, $websiteGroupId, $customerGroupId);

		if ($result === null) {
			ConfigboxApiResponse::conflict('NOTHING_TO_ASSIGN', KText::_('SETUP_ASSIGN_NOT_LISTED', 'These accounts are in a group already - reload the page to see the list as it is now.'))->send();
			return;
		}

		if (!$result['success']) {
			ConfigboxApiResponse::badRequest('ASSIGN_REFUSED', $result['message'])->send();
			return;
		}

		ConfigboxApiResponse::ok(array('step' => 'groups') + $result + $this->getStateForClient('groups'))->send();
	}

	/**
	 * The customer groups, for the groups step's list after the customer groups were changed in the
	 * dialog. GET is fine: it changes nothing.
	 */
	function getCustomerGroups() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$groups = array();
		foreach (ConfigboxGroupAssignment::getCustomerGroupChoices() as $id => $title) {
			$groups[] = array('id' => (int) $id, 'title' => (string) $title);
		}

		ConfigboxApiResponse::ok(array('groups' => $groups))->send();
	}

	/**
	 * The sales partners step's one-click fix: lets the quotes of the flagged partners be calculated
	 * right away (ConfigboxSetupAssistant::fixPartnerPricing()). Parameter: ids (the partners the
	 * confirm listed, comma-separated).
	 */
	function fixPartnerPricing() {

		if ($this->mayChangeSetup() == false || $this->getRequestedStep('partners') === null) {
			return;
		}

		$ids = ConfigboxGroupAssignment::cleanIds(KRequest::getString('ids', ''));

		if (!$ids) {
			ConfigboxApiResponse::badRequest('NOTHING_SELECTED', KText::_('SETUP_PARTNER_FIX_NONE', 'There is no sales partner to change.'))->send();
			return;
		}

		$result = ConfigboxSetupAssistant::fixPartnerPricing($ids);

		ConfigboxApiResponse::ok(array(
			'step' => 'partners',
			'changed' => $result['changed'],
			'skipped' => $result['skipped'],
			'message' => sprintf(KText::_('SETUP_PARTNER_FIX_DONE', 'Changed to automatic pricing: %d.'), count($result['changed'])),
			'plan' => ConfigboxSetupAssistant::getPartnerPricingFixPlan(),
		) + $this->getStateForClient('partners'))->send();
	}

	/**
	 * @param string $stepKey
	 */
	protected function sendStepAnswer($stepKey) {
		ConfigboxApiResponse::ok(array('step' => $stepKey, 'nextUrl' => $this->getNextUrl($stepKey)) + $this->getStateForClient($stepKey))->send();
	}

	/**
	 * @param string $stepKey
	 * @return array state, stateLabel, items, jobs
	 */
	protected function getStateForClient($stepKey) {
		$state = ConfigboxSetupAssistant::getStepState($stepKey);
		$state['stateLabel'] = ConfigboxSetupAssistant::getStateLabel($state['state']);
		// The sales partners step lists its partners from the fix's plan (each opens in a dialog).
		if ($stepKey === 'partners') {
			$state['plan'] = ConfigboxSetupAssistant::getPartnerPricingFixPlan();
		}
		return $state;
	}

}
