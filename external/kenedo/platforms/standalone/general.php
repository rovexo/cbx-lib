<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The platform object of a host without accounts that keeps the sign-in factors in ConfigBox's own store
 * (ConfigboxSignInFactorStore, table #__cbx_signin_factors). The checks of that store run through this class on
 * every host (testautomation task accountSecurity, op ownStore). For everything else see OldPlatform.
 *
 * A standalone installation is Rovexo\CbxCore\Framework\Platform\Standalone\StandaloneHost.
 *
 * @see docs/technical/com_configbox_account_security.md ("ConfigBox's own factor store")
 */
class KenedoPlatformStandalone extends \Rovexo\CbxCore\Framework\Platform\OldPlatform {

	// Nobody is signed in, also when the class works on a host that has accounts
	public function getUserId() {
		return 0;
	}

	public function getUserName($userId = NULL) {
		return '';
	}

	public function getUserFullName($userId = NULL) {
		return '';
	}

	protected $signInFactorStore = null;

	/**
	 * @return ConfigboxSignInFactorStore
	 */
	protected function getSignInFactorStore() {
		if ($this->signInFactorStore === null) {
			$this->signInFactorStore = new ConfigboxSignInFactorStore($this);
		}
		return $this->signInFactorStore;
	}

	/** @inheritDoc */
	public function getAccountSecuritySupport() {
		return ConfigboxSignInFactorStore::getSupport();
	}

	/** @inheritDoc */
	public function getSignInFactors($platformUserId) {
		return $this->getSignInFactorStore()->getSignInFactors($platformUserId);
	}

	/** @inheritDoc */
	public function needsSecondSignInStep($platformUserId) {
		return $this->getSignInFactorStore()->needsSecondSignInStep($platformUserId);
	}

	/** @inheritDoc */
	public function startAuthenticatorSetup($platformUserId, $accountLabel, $issuer) {
		return $this->getSignInFactorStore()->startAuthenticatorSetup($platformUserId, $accountLabel, $issuer);
	}

	/** @inheritDoc */
	public function confirmAuthenticatorSetup($platformUserId, $code, $title) {
		return $this->getSignInFactorStore()->confirmAuthenticatorSetup($platformUserId, $code, $title);
	}

	/** @inheritDoc */
	public function createBackupCodes($platformUserId) {
		return $this->getSignInFactorStore()->createBackupCodes($platformUserId);
	}

	/** @inheritDoc */
	public function checkSecondFactorCode($platformUserId, $kind, $code) {
		return $this->getSignInFactorStore()->checkSecondFactorCode($platformUserId, $kind, $code);
	}

	/** @inheritDoc */
	public function removeSignInFactor($platformUserId, $factorId) {
		return $this->getSignInFactorStore()->removeSignInFactor($platformUserId, $factorId);
	}

	/** @inheritDoc */
	public function removeAllSignInFactors($platformUserId) {
		return $this->getSignInFactorStore()->removeAllSignInFactors($platformUserId);
	}

	/** @inheritDoc */
	public function getPasskeyRegistrationOptions($platformUserId) {
		return $this->getSignInFactorStore()->getPasskeyRegistrationOptions($platformUserId);
	}

	/** @inheritDoc */
	public function savePasskey($platformUserId, $response, $title) {
		return $this->getSignInFactorStore()->savePasskey($platformUserId, $response, $title);
	}

	/** @inheritDoc */
	public function renamePasskey($platformUserId, $factorId, $title) {
		return $this->getSignInFactorStore()->renamePasskey($platformUserId, $factorId, $title);
	}

	/** @inheritDoc */
	public function getPasskeySignInOptions($platformUserId) {
		return $this->getSignInFactorStore()->getPasskeySignInOptions($platformUserId);
	}

	/** @inheritDoc */
	public function checkPasskeySignIn($platformUserId, $response) {
		return $this->getSignInFactorStore()->checkPasskeySignIn($platformUserId, $response);
	}

	/** @inheritDoc */
	public function confirmSecondSignInStep() {
		$this->getSignInFactorStore()->confirmSecondSignInStep();
	}

	/**
	 * Every factor of the own store is checked on ConfigBox's sign-in card - the platform has no
	 * page of its own for it.
	 *
	 * @inheritDoc
	 */
	public function getSecondSignInStepUrl($returnUrl) {
		return '';
	}

}
