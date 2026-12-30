<?php

namespace Rovexo\CbxCore\Agents\Controllers;

use ConfigboxApprovals;
use ConfigboxCommerce2ManagerScope;
use ConfigboxFormTokenHelper;
use ConfigboxMachineAccess;
use ConfigboxXhrFormHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Agents\Controllers\MachineAccessesController as ConfigboxControllerMachineaccesses;
use Rovexo\CbxCore\Agents\Views\MachineAccessesView as ConfigboxViewMachineaccesses;
use Rovexo\CbxCore\Customer\Views\CompaniesView as ConfigboxViewCompanies;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function sprintf;

/**
 * ConfigboxControllerMachineaccesses - the back office's "System accesses": every access a company,
 * a sales partner or a customer has (or asked for) for a purchasing or ERP system, with the request
 * history, and the store's two acts on them - deciding a request (from the Account requests card)
 * and ending an access.
 *
 * @see ConfigboxMachineAccess
 * @see ConfigboxViewMachineaccesses
 */
#[LegacyName('ConfigboxControllerMachineaccesses')]
class MachineAccessesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'machineaccesses';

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

			// The back-office user (on Magento an admin user, not the storefront's customer), marked as one
			$access = ConfigboxMachineAccess::decide((int) $access->id, ($decision === 'approve'), KRequest::getString('decision_note', ''), ConfigboxApprovals::getDeciderUserId());
			ConfigboxApprovals::recordWhereDecided(ConfigboxApprovals::TYPE_MACHINE_ACCESS, (int) $access->id, ConfigboxApprovals::decidesInBackOffice());

			$message = sprintf(($decision === 'approve')
				? KText::_('MACHINE_ACCESS_APPROVED_MESSAGE', 'The access for %s is approved. The customer was told by e-mail and creates the secret themselves.')
				: KText::_('MACHINE_ACCESS_DECLINED_MESSAGE', 'The request for %s was declined. The customer was told by e-mail.'), $access->name);

			// Sent in the background by the Account requests screen (configbox/requestRows).
			if (KRequest::getInt('ajax', 0) === 1) {
				$this->sendJsonResponse(ConfigboxXhrFormHelper::getDecidedAnswer($message));
				return;
			}

			KenedoPlatform::p()->sendSystemMessage($message, 'notice');
		}
		catch (Exception $e) {

			if (KRequest::getInt('ajax', 0) === 1) {
				$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer($e->getMessage()));
				return;
			}

			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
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
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
		}

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=machineaccesses', false));
		$this->redirect();
	}

}
