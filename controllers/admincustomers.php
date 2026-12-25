<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdmincustomers extends KenedoController {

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
			$result = ConfigboxAccountSecurity::resetFactors($customerId, KRequest::getString('reason', ''));
			KenedoPlatform::p()->sendSystemMessage($result['ok'] ? KText::_('ACCOUNT_SECURITY_RESET_DONE', 'The second sign-in step is reset. The customer was e-mailed and signs in with their password now; they are asked to set it up again.') : $result['message'], $result['ok'] ? 'notice' : 'error');
		}

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=admincustomers&task=edit&id='.$customerId, false));
		$this->redirect();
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
