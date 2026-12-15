<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxControllerMachineaccesses - the back office's "System accesses": every access a company,
 * a sales partner or a customer has (or asked for) for a purchasing or ERP system, with the request
 * history, and the store's two acts on them - deciding a request (from the Account requests card)
 * and ending an access.
 *
 * @see ConfigboxMachineAccess
 * @see ConfigboxViewMachineaccesses
 */
class ConfigboxControllerMachineaccesses extends KenedoController {

	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewMachineaccesses
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewMachineaccesses');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * Back office, every task: the name carries no `admin` prefix.
	 *
	 * @param string $task
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {
		return true;
	}

	function display() {
		$this->wrapViewAndDisplay($this->getDefaultView());
	}

	/** Approve or decline a request - from its card under Account requests. */
	function decide() {

		$decision = KRequest::getString('decision', '');

		try {

			$access = ConfigboxMachineAccess::get(KRequest::getInt('access_id'));

			if (!$access || !ConfigboxMachineAccess::mayDecide($access)) {
				throw new KenedoValidationException(KText::_('You are not permitted to do this.'));
			}

			if ($decision !== 'approve' && $decision !== 'reject') {
				throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_DECIDE_INVALID', 'Choose to approve or to decline.'));
			}

			$access = ConfigboxMachineAccess::decide((int) $access->id, ($decision === 'approve'), KRequest::getString('decision_note', ''), (int) KenedoPlatform::p()->getUserId());

			KenedoPlatform::p()->sendSystemMessage(sprintf(($decision === 'approve')
				? KText::_('MACHINE_ACCESS_APPROVED_MESSAGE', 'The access for %s is approved. The customer was told by e-mail and creates the secret themselves.')
				: KText::_('MACHINE_ACCESS_DECLINED_MESSAGE', 'The request for %s was declined. The customer was told by e-mail.'), $access->name), 'notice');
		}
		catch (Exception $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage());
		}

		$type = KRequest::getKeyword('request_type', '');
		$this->setRedirect(KLink::getRoute(ConfigboxViewCompanies::getRequestsLink().($type !== '' ? '&request_type='.$type : ''), false));
		$this->redirect();
	}

	/** End an access, as the store. */
	function revoke() {

		try {

			if (ConfigboxCommerce2ManagerScope::isRestricted()) {
				throw new KenedoValidationException(KText::_('You are not permitted to do this.'));
			}

			if (!ConfigboxFormTokenHelper::requestHasValidToken()) {
				throw new KenedoValidationException(ConfigboxFormTokenHelper::getRefusalMessage());
			}

			$access = ConfigboxMachineAccess::revoke(KRequest::getInt('access_id'), 'store');

			KenedoPlatform::p()->sendSystemMessage(sprintf(KText::_('MACHINE_ACCESS_REVOKED_MESSAGE', 'The access of %s has ended. The customer was told by e-mail.'), $access->name), 'notice');
		}
		catch (Exception $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage());
		}

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=machineaccesses', false));
		$this->redirect();
	}

}
