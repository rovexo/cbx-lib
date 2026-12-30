<?php

/**
 * Checks an admin user of Magento for the staff sign-in on the website (Rovexo\CbxCore\Access\Website\StaffSignIn), by the
 * rules of Magento's own sign-in: its lock after wrong passwords, passwords that ran out, and Two-Factor Authentication.
 * Nobody is signed in to the administration by it.
 *
 * @see \Rovexo\CbxCore\Framework\Platform\BackOfficeSignIn
 * @see docs/technical/com_configbox_approvals.md, "Magento 2"
 */
class KenedoPlatformMagento2StaffSignIn {

	/** What asks for the second step => Magento's code of it */
	const WAYS = array('app' => 'google', 'service' => 'authy', 'key' => 'u2fkey');

	protected function getObjectManager() {
		return \Magento\Framework\App\ObjectManager::getInstance();
	}

	/**
	 * @param string $userName
	 * @param string $password
	 * @return array outcome (ok, refused, host_only) and userId
	 */
	public function checkPassword($userName, $password) {

		$refused = array('outcome' => 'refused', 'userId' => 0);

		try {
			/** @var \Magento\User\Model\User $user */
			$user = $this->getObjectManager()->create('Magento\User\Model\User');
			// A copy knows the user when the password was wrong: authenticate() empties its own then
			$known = $this->getObjectManager()->create('Magento\User\Model\User')->loadByUsername((string) $userName);
			$isRight = (bool) $user->authenticate((string) $userName, (string) $password);
		}
		catch (\Magento\Framework\Exception\Plugin\AuthenticationException $e) {
			// Magento asks for the characters of a picture after some wrong passwords (Admin > Security > CAPTCHA)
			return array('outcome' => 'host_only', 'userId' => 0);
		}
		catch (\Magento\Framework\Exception\LocalizedException $e) {
			return $refused;
		}
		catch (\Throwable $e) {
			KLog::log('The sign-in of an admin user could not be checked: '.$e->getMessage(), 'error');
			return $refused;
		}

		if (!$known->getId()) {
			return $refused;
		}

		// Magento counts wrong passwords and locks the user in an observer it has in the administration only
		// (Magento\User\Observer\Backend\AuthObserver). In the administration it has run already.
		if ($this->observerHasRun() == false) {
			if ($isRight == false) {
				$this->countWrongPassword($known);
			}
			if ($this->isLocked($known)) {
				return $refused;
			}
			if ($isRight) {
				$this->getResource()->unlock($known->getId());
			}
		}

		if ($isRight == false) {
			return $refused;
		}

		if ($this->hasToChangePassword((int) $known->getId())) {
			return array('outcome' => 'host_only', 'userId' => 0);
		}

		return array('outcome' => 'ok', 'userId' => (int) $known->getId());
	}

	/** @return \Magento\User\Model\ResourceModel\User */
	protected function getResource() {
		return $this->getObjectManager()->get('Magento\User\Model\ResourceModel\User');
	}

	/** @return \Magento\User\Model\Backend\Config\ObserverConfig */
	protected function getRules() {
		return $this->getObjectManager()->get('Magento\User\Model\Backend\Config\ObserverConfig');
	}

	protected function observerHasRun() {
		try {
			return $this->getObjectManager()->get('Magento\Framework\App\State')->getAreaCode() === 'adminhtml';
		}
		catch (\Throwable $e) {
			return false;
		}
	}

	/**
	 * As AuthObserver::_updateLockingInformation() does it.
	 *
	 * @param \Magento\User\Model\User $user
	 */
	protected function countWrongPassword($user) {

		$seconds = (int) $this->getRules()->getAdminLockThreshold();
		$most = (int) $this->getRules()->getMaxFailures();

		if (!$seconds || !$most) {
			return;
		}

		$now = new \DateTime();
		$failures = (int) $user->getFailuresNum() + 1;
		$first = $user->getFirstFailure() ? new \DateTime($user->getFirstFailure()) : null;
		$isNewSeries = ($failures === 1 || !$first || ($now->getTimestamp() - $first->getTimestamp()) > $seconds);
		$lockUntil = (!$isNewSeries && $failures >= $most) ? (clone $now)->add(new \DateInterval('PT'.$seconds.'S')) : false;

		$this->getResource()->updateFailure($user, $lockUntil, $isNewSeries ? $now : false);
	}

	/**
	 * @param \Magento\User\Model\User $user
	 * @return bool
	 */
	protected function isLocked($user) {
		return $user->getLockExpires() && new \DateTime($user->getLockExpires()) > new \DateTime();
	}

	/**
	 * @param int $userId
	 * @return bool Whether the password ran out and Magento lets nobody work before it is changed
	 */
	protected function hasToChangePassword($userId) {
		$latest = $this->getResource()->getLatestPassword($userId);
		return $latest && $this->getRules()->_isLatestPasswordExpired($latest) && $this->getRules()->isPasswordChangeForced();
	}

	/**
	 * @param int $userId
	 * @return \Magento\User\Model\User|null The user while they may sign in to the administration
	 */
	protected function getUser($userId) {
		$user = $this->getObjectManager()->create('Magento\User\Model\User')->load((int) $userId);
		return ($user->getId() && (int) $user->getIsActive() === 1 && $user->hasAssigned2Role($user->getId())) ? $user : null;
	}

	/**
	 * @param int $userId
	 * @return string
	 */
	public function getMark($userId) {
		$user = $this->getUser($userId);
		return $user ? hash('sha256', $user->getId().':'.$user->getPassword()) : '';
	}

	/** @return \Magento\TwoFactorAuth\Api\TfaInterface|null Null where Magento_TwoFactorAuth is switched off */
	protected function getTfa() {
		$modules = $this->getObjectManager()->get('Magento\Framework\Module\Manager');
		return $modules->isEnabled('Magento_TwoFactorAuth') ? $this->getObjectManager()->get('Magento\TwoFactorAuth\Api\TfaInterface') : null;
	}

	/**
	 * @param int $userId
	 * @return array needed and ways: the ones Magento allows and the person has set up
	 */
	public function getSecondStep($userId) {

		$tfa = $this->getTfa();

		if (!$tfa) {
			return array('needed' => false, 'ways' => array());
		}

		$ways = array();

		foreach ($tfa->getUserProviders((int) $userId) as $provider) {

			if (!$provider->isActive((int) $userId)) {
				continue;
			}

			$way = array_search($provider->getCode(), self::WAYS, true);

			// A security key answers only on the address it was set up for. Duo comes back to the administration.
			$ways[] = ($way === false || ($way === 'key' && $this->keyWorksHere() == false)) ? 'host_only' : $way;
		}

		return array('needed' => true, 'ways' => array_values(array_unique($ways)));
	}

	protected function keyWorksHere() {
		try {
			$domain = $this->getObjectManager()->get('Magento\TwoFactorAuth\Api\U2fKeyConfigReaderInterface')->getDomain();
			$here = $this->getObjectManager()->get('Magento\Framework\App\Request\Http')->getHttpHost();
			return $domain !== '' && strtolower($domain) === strtolower((string) $here);
		}
		catch (\Throwable $e) {
			return false;
		}
	}

	/**
	 * @param int    $userId
	 * @param string $way app or service
	 * @param string $code
	 * @return bool
	 */
	public function checkCode($userId, $way, $code) {
		return $way !== 'key' && (string) $code !== '' && $this->verify($userId, $way, array('tfa_code' => (string) $code));
	}

	/**
	 * @param int    $userId
	 * @param string $way
	 * @param array  $data What Magento's engine takes
	 * @return bool
	 */
	protected function verify($userId, $way, array $data) {

		$tfa = $this->getTfa();
		$user = $this->getUser($userId);
		$code = isset(self::WAYS[$way]) ? self::WAYS[$way] : '';

		if (!$tfa || !$user || $code === '' || !$tfa->getProviderIsAllowed((int) $userId, $code)) {
			return false;
		}

		try {
			$provider = $tfa->getProvider($code);
			return $provider && $provider->isActive((int) $userId) && $provider->getEngine()->verify($user, new \Magento\Framework\DataObject($data)) === true;
		}
		catch (\Throwable $e) {
			// The engines throw for a wrong key and for a code the service refuses
			KLog::log('The second step of admin user '.(int) $userId.' was refused: '.$e->getMessage(), 'info');
			return false;
		}
	}

	/**
	 * @param int $userId
	 * @return array options (JSON) and challenge (base64)
	 */
	public function getKeyRequest($userId) {

		$none = array('options' => '', 'challenge' => '');
		$tfa = $this->getTfa();
		$user = $this->getUser($userId);

		if (!$tfa || !$user || in_array('key', $this->getSecondStep($userId)['ways'], true) == false) {
			return $none;
		}

		try {
			$options = $tfa->getProvider(self::WAYS['key'])->getEngine()->getAuthenticateData($user)['credentialRequestOptions'];
		}
		catch (\Throwable $e) {
			KLog::log('Magento gave no request for the security key of admin user '.(int) $userId.': '.$e->getMessage(), 'error');
			return $none;
		}

		$toText = static function(array $bytes) {
			return base64_encode(implode('', array_map('chr', $bytes)));
		};

		$challenge = $toText($options['challenge']);
		$keys = array();
		foreach ($options['allowCredentials'] as $key) {
			$keys[] = array('type' => $key['type'], 'id' => $toText($key['id']));
		}

		return array('challenge' => $challenge, 'options' => json_encode(array(
			'challenge'        => $challenge,
			'timeout'          => $options['timeout'],
			'allowCredentials' => $keys,
			'userVerification' => $options['userVerification'],
			'rpId'             => $options['rpId'],
		)));
	}

	/**
	 * @param int    $userId
	 * @param string $answer    base64 of JSON (configbox/passkeys, getAssertion())
	 * @param string $challenge base64
	 * @return bool
	 */
	public function checkKey($userId, $answer, $challenge) {

		$given = json_decode((string) base64_decode((string) $answer, true), true);
		$response = is_array($given) && isset($given['response']) && is_array($given['response']) ? $given['response'] : array();

		foreach (array('authenticatorData', 'clientDataJSON', 'signature') as $part) {
			if (empty($response[$part]) || !is_string($response[$part])) {
				return false;
			}
		}

		$clientText = (string) base64_decode($response['clientDataJSON'], true);
		$client = json_decode($clientText, true);
		$bytes = (string) base64_decode((string) $challenge, true);

		if ($bytes === '' || empty($given['rawId']) || !is_string($given['rawId']) || !is_array($client) || !isset($client['challenge'], $client['origin'], $client['type'])) {
			return false;
		}

		return $this->verify($userId, 'key', array(
			'originalChallenge'   => array_map('ord', str_split($bytes)),
			'publicKeyCredential' => array(
				'type'     => 'public-key',
				'id'       => $given['rawId'],
				'response' => array(
					'authenticatorData' => $response['authenticatorData'],
					'clientData'        => $client,
					'clientDataJSON'    => $clientText,
					'signature'         => $response['signature'],
				),
			),
		));
	}

}
