<?php

namespace Rovexo\CbxCore\Customer\Controllers\Admin;

use ConfigboxAccountSecurity;
use ConfigboxFormTokenHelper;
use ConfigboxSignInLockout;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\ResetRights;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\SignInResets;
use Rovexo\CbxCore\Customer\Controllers\Admin\CustomersController as ConfigboxControllerAdmincustomers;
use Rovexo\CbxCore\Customer\Models\CustomersModel as ConfigboxModelCustomers;
use Rovexo\CbxCore\Customer\Views\Admin\CustomersView as ConfigboxViewAdmincustomers;
use Rovexo\CbxCore\Customer\Views\Admin\CustomerView as ConfigboxViewAdmincustomer;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function strtoupper;

#[LegacyName('ConfigboxControllerAdmincustomers')]
class CustomersController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincustomers';

	/**
	 * @return ConfigboxModelCustomers
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCustomers');
	}

	/**
	 * @return ConfigboxViewAdmincustomers
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdmincustomers
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdmincustomers');
	}

	/**
	 * @return ConfigboxViewAdmincustomer
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdmincustomer');
	}

	/**
	 * "Reset two-factor sign-in" on the customer record: the customer lost their phone and backup
	 * codes. Authenticator apps, backup codes and passkeys go; the reset is logged with its reason and
	 * who did it; the customer is e-mailed and asked to set up again. Params: customer_id, reason.
	 *
	 * @see ConfigboxAccountSecurity::resetFactors()
	 */
	function resetSignInSecurity() {

		$customerId = KRequest::getInt('customer_id');
		$isPost = (isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST');

		if ($isPost == false || ConfigboxFormTokenHelper::requestHasValidToken() == false) {
			KenedoPlatform::p()->sendSystemMessage(ConfigboxFormTokenHelper::getRefusalMessage(), 'error');
		}
		else {
			$result = $this->resetSignInOf($customerId);
			KenedoPlatform::p()->sendSystemMessage($result['message'], $result['ok'] ? 'notice' : 'error');
		}

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=admincustomers&task=edit&id='.$customerId, false));
		$this->redirect();
	}

	/**
	 * @param int $customerId
	 * @return array{ok: bool, message: string}
	 */
	protected function resetSignInOf($customerId) {

		$accountId = ConfigboxAccountSecurity::getPlatformUserId($customerId);

		if (!$accountId) {
			return array('ok' => false, 'message' => (string) KText::_('ACCOUNT_SECURITY_RESET_NO_ACCOUNT', 'This person has no shop account to reset.'));
		}

		$resets = Cbx::get(SignInResets::class);

		try {
			$wasSent = $resets->reset($accountId, (string) KRequest::getString('reason', ''), KRequest::getInt('spoken') === 1, KRequest::getInt('stolen') === 1);
		}
		catch (ValidationException $e) {
			return array('ok' => false, 'message' => implode(' ', $e->getMessagesByField()) ?: $e->getMessage());
		}

		return array('ok' => $wasSent, 'message' => $resets->getFeedback($wasSent, Cbx::get(ResetRights::class)->getName($accountId)));
	}

	/**
	 * "Unlock now" on the customer record: the account had too many wrong passwords and is locked (or
	 * close to it). The lock and the count go; the customer can sign in with their password at once.
	 * Params: customer_id.
	 *
	 * @see ConfigboxSignInLockout::clearForPlatformUser()
	 */
	function unlockSignIn() {

		$customerId = KRequest::getInt('customer_id');
		$isPost = (isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST');

		if ($isPost == false || ConfigboxFormTokenHelper::requestHasValidToken() == false) {
			KenedoPlatform::p()->sendSystemMessage(ConfigboxFormTokenHelper::getRefusalMessage(), 'error');
		}
		else {
			$platformUserId = ConfigboxAccountSecurity::getPlatformUserId($customerId);
			if ($platformUserId) {
				ConfigboxSignInLockout::clearForPlatformUser($platformUserId, 'staff');
				KenedoPlatform::p()->sendSystemMessage(KText::_('SIGNIN_LOCK_ADMIN_UNLOCKED', 'The account is unlocked. The customer can sign in with their password again.'), 'notice');
			}
			else {
				KenedoPlatform::p()->sendSystemMessage(KText::_('SIGNIN_LOCK_ADMIN_NO_ACCOUNT', 'This customer has no account to unlock.'), 'error');
			}
		}

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=admincustomers&task=edit&id='.$customerId, false));
		$this->redirect();
	}

}
