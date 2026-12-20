<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigBox's own store of sign-in factors - for the platforms that have no store a storefront
 * customer's factors could live in (WordPress: none in core; Magento 2: Magento_TwoFactorAuth is for
 * admin users only; standalone). The platform's account security methods (InterfaceKenedoPlatform,
 * section "Account security") delegate here one by one; Joomla does not use it (Joomla's own MFA and
 * passkeys).
 *
 * One table, #__configbox_signin_factors (migration 3.8.147), one row per factor:
 *   - authenticator: the TOTP secret, ENCRYPTED (ConfigboxSecretStore: sodium secretbox, key derived
 *     from the platform's own secret - WordPress AUTH_KEY, Magento's crypt key); `last_step` - the
 *     time step of the last accepted code, so a code is good once (Joomla's TOTP has no such check);
 *   - backup_codes: ten codes as keyed hashes (HMAC-SHA256 with a key derived from the same secret) -
 *     a database dump alone cannot be brute-forced; a used code's hash is blanked;
 *   - passkey: the credential id and the PUBLIC key (PEM), the signature counter. Nothing secret.
 *
 * What waits between two requests (a new app's secret, a passkey challenge) is in ConfigBox's own
 * session (KSession), the secret encrypted there too.
 *
 * Factor ids: "own:<row id>".
 *
 * @see docs/technical/com_configbox_account_security.md ("ConfigBox's own factor store")
 */
class ConfigboxSignInFactorStore {

	const TABLE = '#__configbox_signin_factors';
	const FACTOR_PREFIX = 'own:';
	const BACKUP_CODE_COUNT = 10;

	/** How long a passkey challenge stays good */
	const CHALLENGE_SECONDS = 300;

	const SESSION_TOTP = 'cbx_own_totp_setup';
	const SESSION_CHALLENGE = 'cbx_own_webauthn_challenge';
	const SESSION_CONFIRMED = 'cbx_own_second_step_confirmed';

	/** @var InterfaceKenedoPlatform */
	protected $platform;

	/**
	 * @param InterfaceKenedoPlatform $platform The platform the store serves (its user names, its address)
	 */
	public function __construct($platform) {
		$this->platform = $platform;
	}

	/**
	 * Whether the store can work at all: sodium for the encryption, OpenSSL for the passkey signatures.
	 *
	 * @return array secondFactor, passkeys
	 */
	public static function getSupport() {

		$sodium = function_exists('sodium_crypto_secretbox');

		return array(
			'secondFactor' => $sodium,
			'passkeys' => $sodium && function_exists('openssl_verify'),
		);
	}

	// ---------------------------------------------------------------------------------------------
	// Factors
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param int|string $platformUserId
	 * @return array[]
	 */
	public function getSignInFactors($platformUserId) {

		$factors = array();

		foreach ($this->getRows($platformUserId) as $row) {

			$remaining = null;
			if ($row->kind === 'backup_codes') {
				$remaining = count(array_filter($this->getBackupHashes($row), 'strlen'));
			}

			$factors[] = array(
				'id' => self::FACTOR_PREFIX.(int) $row->id,
				'kind' => (string) $row->kind,
				'method' => (string) $row->kind,
				'title' => (string) $row->title,
				'createdAt' => (string) $row->created_at,
				'lastUsedAt' => (string) $row->last_used_at,
				'remaining' => $remaining,
				'checkedHere' => true,
			);
		}

		return $factors;
	}

	/**
	 * An authenticator app asks for the second step - as on Joomla, where a passkey signs in on its own
	 * but does not make the password ask for more (a customer with only a passkey keeps the password as
	 * the way in on a new device; backup codes come only with an app). Backup codes alone do not.
	 *
	 * @param int|string $platformUserId
	 * @return bool
	 */
	public function needsSecondSignInStep($platformUserId) {

		foreach ($this->getRows($platformUserId) as $row) {
			if ($row->kind === 'authenticator') {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param int|string $platformUserId
	 * @param string     $factorId
	 * @return bool
	 */
	public function removeSignInFactor($platformUserId, $factorId) {

		$row = $this->getRowByFactorId($platformUserId, $factorId);

		if (!$row || $row->kind === 'backup_codes') {
			return false;
		}

		$this->deleteRow($row->id);

		// The backup codes go with the last app (as on Joomla): they stand in for an app.
		if ($row->kind === 'authenticator' && !$this->getRowsOfKind($platformUserId, 'authenticator')) {
			foreach ($this->getRowsOfKind($platformUserId, 'backup_codes') as $codes) {
				$this->deleteRow($codes->id);
			}
		}

		return true;
	}

	/**
	 * @param int|string $platformUserId
	 * @return bool
	 */
	public function removeAllSignInFactors($platformUserId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("DELETE FROM `".self::TABLE."` WHERE `platform_user_id` = :user", array('user' => (string) $platformUserId));
		$db->query();

		return true;
	}

	// ---------------------------------------------------------------------------------------------
	// Authenticator app
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param int|string $platformUserId
	 * @param string     $accountLabel
	 * @param string     $issuer
	 * @return array secret, uri
	 */
	public function startAuthenticatorSetup($platformUserId, $accountLabel, $issuer) {

		$pending = KSession::get(self::SESSION_TOTP);
		$secret = '';

		if (is_array($pending) && ($pending['user'] ?? null) === (string) $platformUserId) {
			$secret = ConfigboxSecretStore::decrypt((string) $pending['secret']);
		}

		if ($secret === '') {
			$secret = ConfigboxTotp::generateSecret();
			KSession::set(self::SESSION_TOTP, array('user' => (string) $platformUserId, 'secret' => ConfigboxSecretStore::encrypt($secret)));
		}

		return array('secret' => $secret, 'uri' => ConfigboxTotp::getUri($accountLabel, $issuer, $secret));
	}

	/**
	 * @param int|string $platformUserId
	 * @param string     $code
	 * @param string     $title
	 * @return array ok, factorId, backupCodes, message
	 */
	public function confirmAuthenticatorSetup($platformUserId, $code, $title) {

		$answer = array('ok' => false, 'factorId' => '', 'backupCodes' => array(), 'message' => '');
		$pending = KSession::get(self::SESSION_TOTP);

		if (!is_array($pending) || ($pending['user'] ?? null) !== (string) $platformUserId) {
			$answer['message'] = 'NO_SETUP';
			return $answer;
		}

		$secret = ConfigboxSecretStore::decrypt((string) $pending['secret']);
		$step = ConfigboxTotp::verify($secret, $code);

		if ($secret === '' || $step === 0) {
			$answer['message'] = ($secret === '') ? 'NO_SETUP' : 'WRONG_CODE';
			return $answer;
		}

		$title = mb_substr(trim((string) $title), 0, 180);
		$id = $this->insertRow($platformUserId, 'authenticator', ($title !== '') ? $title : ConfigboxAccountSecurity::getFactorKindLabel('authenticator'), array(
			'secret' => ConfigboxSecretStore::encrypt($secret),
			'last_step' => $step,
		));

		KSession::delete(self::SESSION_TOTP);

		$answer['ok'] = true;
		$answer['factorId'] = self::FACTOR_PREFIX.$id;

		if (!$this->getRowsOfKind($platformUserId, 'backup_codes')) {
			$answer['backupCodes'] = $this->createBackupCodes($platformUserId);
		}

		return $answer;
	}

	// ---------------------------------------------------------------------------------------------
	// Backup codes
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param int|string $platformUserId
	 * @return string[] The new codes (8 digits each)
	 */
	public function createBackupCodes($platformUserId) {

		$codes = array();
		$hashes = array();

		while (count($codes) < self::BACKUP_CODE_COUNT) {
			$code = str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
			if (!in_array($code, $codes, true)) {
				$codes[] = $code;
				$hashes[] = $this->hashBackupCode($code);
			}
		}

		foreach ($this->getRowsOfKind($platformUserId, 'backup_codes') as $row) {
			$this->deleteRow($row->id);
		}

		$this->insertRow($platformUserId, 'backup_codes', ConfigboxAccountSecurity::getFactorKindLabel('backup_codes'), array('secret' => json_encode($hashes)));

		return $codes;
	}

	// ---------------------------------------------------------------------------------------------
	// The second step
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param int|string $platformUserId
	 * @param string     $kind authenticator | backup_code
	 * @param string     $code
	 * @return bool
	 */
	public function checkSecondFactorCode($platformUserId, $kind, $code) {

		$code = preg_replace('/\D/', '', (string) $code);
		$db = KenedoPlatform::getDb();

		if ($kind === 'backup_code') {

			if (strlen($code) !== 8) {
				return false;
			}

			$hash = $this->hashBackupCode($code);

			foreach ($this->getRowsOfKind($platformUserId, 'backup_codes') as $row) {

				$hashes = $this->getBackupHashes($row);
				foreach ($hashes as $index => $stored) {
					if ($stored !== '' && hash_equals($stored, $hash)) {
						$hashes[$index] = '';
						// Used up only if nobody used it in between (the stored list is unchanged).
						$db->setPreparedQuery(
							"UPDATE `".self::TABLE."` SET `secret` = :new, `last_used_at` = :now WHERE `id` = :id AND `secret` = :old",
							array('new' => json_encode($hashes), 'now' => gmdate('Y-m-d H:i:s'), 'id' => (int) $row->id, 'old' => (string) $row->secret)
						);
						$db->query();
						return ((int) $db->getAffectedRows() === 1);
					}
				}
			}

			return false;
		}

		if ($kind !== 'authenticator') {
			return false;
		}

		foreach ($this->getRowsOfKind($platformUserId, 'authenticator') as $row) {

			$step = ConfigboxTotp::verify(ConfigboxSecretStore::decrypt((string) $row->secret), $code, (int) $row->last_step);

			if ($step) {
				// A code counts once: only if no request took this step (or a later one) meanwhile.
				$db->setPreparedQuery(
					"UPDATE `".self::TABLE."` SET `last_step` = :step, `last_used_at` = :now WHERE `id` = :id AND `last_step` < :step2",
					array('step' => $step, 'now' => gmdate('Y-m-d H:i:s'), 'id' => (int) $row->id, 'step2' => $step)
				);
				$db->query();
				if ((int) $db->getAffectedRows() === 1) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Marks this session's sign-in as having passed the second step (or a passkey sign-in).
	 */
	public function confirmSecondSignInStep() {
		KSession::set(self::SESSION_CONFIRMED, (string) $this->platform->getUserId());
	}

	/**
	 * For the platform's own sign-in wiring: whether the user signed in in this session passed the
	 * second step through ConfigBox (see the wiring notes in the technical doc).
	 *
	 * @param int|string $platformUserId
	 * @return bool
	 */
	public static function isSecondStepConfirmed($platformUserId) {
		return KSession::get(self::SESSION_CONFIRMED) === (string) $platformUserId && (string) $platformUserId !== '';
	}

	// ---------------------------------------------------------------------------------------------
	// Passkeys
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param int|string $platformUserId
	 * @return string JSON
	 */
	public function getPasskeyRegistrationOptions($platformUserId) {

		$site = $this->getRelyingParty();
		if ($site['id'] === '') {
			return '';
		}

		$challenge = $this->newChallenge($platformUserId, 'create');
		$name = (string) $this->platform->getUserName($platformUserId);
		if ($name === '') {
			$name = 'user-'.$platformUserId;
		}
		$fullName = (string) $this->platform->getUserFullName($platformUserId);

		$options = ConfigboxWebAuthn::getCreationOptions(
			$challenge,
			$site['id'],
			$this->getStoreName(),
			$this->getUserHandle($platformUserId),
			$name,
			$fullName,
			$this->getCredentialIds($platformUserId)
		);

		return json_encode($options);
	}

	/**
	 * @param int|string $platformUserId
	 * @param string     $response
	 * @param string     $title
	 * @return array ok, factorId, message
	 */
	public function savePasskey($platformUserId, $response, $title) {

		$answer = array('ok' => false, 'factorId' => '', 'message' => '');
		$challenge = $this->takeChallenge($platformUserId, 'create');
		$site = $this->getRelyingParty();

		try {
			if ($challenge === '') {
				throw new Exception('No passkey was asked for in this session, or it took too long.');
			}

			$credential = ConfigboxWebAuthn::verifyRegistration($response, $challenge, $site['id'], $site['origin']);
			$hash = hash('sha256', $credential['credentialId']);

			if ($this->getPasskeyRowByHash($hash)) {
				throw new Exception('This passkey is already registered.');
			}

			$title = mb_substr(trim((string) $title), 0, 180);
			$id = $this->insertRow($platformUserId, 'passkey', ($title !== '') ? $title : ConfigboxAccountSecurity::getDefaultPasskeyName(), array(
				'secret' => $credential['publicKeyPem'],
				'credential_id' => ConfigboxWebAuthn::base64UrlEncode($credential['credentialId']),
				'credential_hash' => $hash,
				'sign_count' => $credential['signCount'],
			));

			$answer['ok'] = true;
			$answer['factorId'] = self::FACTOR_PREFIX.$id;
		}
		catch (Exception $e) {
			KLog::log('Passkey not added for platform user '.$platformUserId.': '.$e->getMessage(), 'custom_account_security');
			$answer['message'] = $e->getMessage();
		}

		return $answer;
	}

	/**
	 * @param int|string $platformUserId
	 * @param string     $factorId
	 * @param string     $title
	 * @return bool
	 */
	public function renamePasskey($platformUserId, $factorId, $title) {

		$row = $this->getRowByFactorId($platformUserId, $factorId);
		$title = mb_substr(trim((string) $title), 0, 180);

		if (!$row || $row->kind !== 'passkey' || $title === '') {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `".self::TABLE."` SET `title` = :title WHERE `id` = :id", array('title' => $title, 'id' => (int) $row->id));
		$db->query();

		return true;
	}

	/**
	 * @param int|string $platformUserId
	 * @return string JSON, '' without a passkey
	 */
	public function getPasskeySignInOptions($platformUserId) {

		$site = $this->getRelyingParty();
		$ids = $this->getCredentialIds($platformUserId);

		if (!$ids || $site['id'] === '') {
			return '';
		}

		return json_encode(ConfigboxWebAuthn::getRequestOptions($this->newChallenge($platformUserId, 'get'), $site['id'], $ids));
	}

	/**
	 * @param int|string $platformUserId
	 * @param string     $response
	 * @return bool
	 */
	public function checkPasskeySignIn($platformUserId, $response) {

		$challenge = $this->takeChallenge($platformUserId, 'get');
		$site = $this->getRelyingParty();

		try {
			if ($challenge === '') {
				throw new Exception('No passkey sign-in was started in this session, or it took too long.');
			}

			$credential = ConfigboxWebAuthn::decodeResponse($response);
			$rawId = ConfigboxWebAuthn::base64Decode($credential['rawId'] ?? '');
			$row = ($rawId !== '') ? $this->getPasskeyRowByHash(hash('sha256', $rawId)) : null;

			if (!$row || (string) $row->platform_user_id !== (string) $platformUserId) {
				throw new Exception('The passkey is not one of this account\'s.');
			}

			$signCount = ConfigboxWebAuthn::verifyAssertion($credential, $challenge, $site['id'], $site['origin'], (string) $row->secret, (int) $row->sign_count);

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery(
				"UPDATE `".self::TABLE."` SET `sign_count` = :count, `last_used_at` = :now WHERE `id` = :id",
				array('count' => $signCount, 'now' => gmdate('Y-m-d H:i:s'), 'id' => (int) $row->id)
			);
			$db->query();

			return true;
		}
		catch (Exception $e) {
			KLog::log('Passkey sign-in refused for platform user '.$platformUserId.': '.$e->getMessage(), 'custom_account_security');
			return false;
		}
	}

	/**
	 * The relying party: the host of the platform's site address (WordPress: siteurl, Magento: the
	 * store's base URL), and the origin the browser must report: the request's own scheme and port when
	 * the request is for that host (Magento's unsecure base URL may say http:// for a page served over
	 * https), else the site address's. A page on another host (a second domain of the same store)
	 * cannot use the passkeys - as everywhere with passkeys.
	 *
	 * @return array id (host), origin (scheme://host[:port])
	 */
	public function getRelyingParty() {

		$https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
		$request = parse_url(($https ? 'https' : 'http').'://'.($_SERVER['HTTP_HOST'] ?? ''));
		$site = parse_url((string) $this->platform->getUrlBase());

		if (empty($site['host'])) {
			$site = $request;
		}

		$host = strtolower((string) ($site['host'] ?? ''));

		if ($host === '') {
			return array('id' => '', 'origin' => '');
		}

		$parts = (strtolower((string) ($request['host'] ?? '')) === $host) ? $request : $site;
		$scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
		$port = isset($parts['port']) ? (int) $parts['port'] : 0;
		$defaultPort = ($scheme === 'https') ? 443 : 80;

		return array(
			'id' => $host,
			'origin' => $scheme.'://'.$host.(($port && $port !== $defaultPort) ? ':'.$port : ''),
		);
	}

	// ---------------------------------------------------------------------------------------------
	// Internals
	// ---------------------------------------------------------------------------------------------

	protected function newChallenge($platformUserId, $ceremony) {

		$challenge = ConfigboxWebAuthn::newChallenge();
		KSession::set(self::SESSION_CHALLENGE, array(
			'user' => (string) $platformUserId,
			'ceremony' => $ceremony,
			'challenge' => base64_encode($challenge),
			'time' => time(),
		));

		return $challenge;
	}

	/**
	 * The challenge of this session's ceremony - once: it is gone afterwards, right or wrong.
	 *
	 * @return string bytes, '' when there is none (or another user's, or too old)
	 */
	protected function takeChallenge($platformUserId, $ceremony) {

		$pending = KSession::get(self::SESSION_CHALLENGE);
		KSession::delete(self::SESSION_CHALLENGE);

		if (!is_array($pending) || ($pending['user'] ?? null) !== (string) $platformUserId || ($pending['ceremony'] ?? '') !== $ceremony) {
			return '';
		}
		if (time() - (int) ($pending['time'] ?? 0) > self::CHALLENGE_SECONDS) {
			return '';
		}

		return (string) base64_decode((string) $pending['challenge'], true);
	}

	/**
	 * Stable per account, no personal data in it (WebAuthn's user.id).
	 */
	protected function getUserHandle($platformUserId) {
		return hash_hmac('sha256', 'user:'.$platformUserId, ConfigboxSecretStore::deriveKey('signin-passkey-user-handle'), true);
	}

	protected function hashBackupCode($code) {
		return hash_hmac('sha256', (string) $code, ConfigboxSecretStore::deriveKey('signin-backup-codes'));
	}

	/**
	 * @return string[] hashes, '' for used codes
	 */
	protected function getBackupHashes($row) {
		$hashes = json_decode((string) $row->secret, true);
		return is_array($hashes) ? array_map('strval', $hashes) : array();
	}

	protected function getStoreName() {
		$name = method_exists($this->platform, 'getSiteName') ? (string) $this->platform->getSiteName() : '';
		return ($name !== '') ? $name : $this->getRelyingParty()['id'];
	}

	/**
	 * @return string[] bytes
	 */
	protected function getCredentialIds($platformUserId) {
		$ids = array();
		foreach ($this->getRowsOfKind($platformUserId, 'passkey') as $row) {
			$ids[] = ConfigboxWebAuthn::base64Decode((string) $row->credential_id);
		}
		return array_values(array_filter($ids, 'strlen'));
	}

	/**
	 * @return object[]
	 */
	protected function getRows($platformUserId) {

		if ((string) $platformUserId === '') {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `".self::TABLE."` WHERE `platform_user_id` = :user ORDER BY `id`", array('user' => (string) $platformUserId));

		return $db->loadObjectList() ?: array();
	}

	protected function getRowsOfKind($platformUserId, $kind) {
		return array_values(array_filter($this->getRows($platformUserId), function($row) use ($kind) { return $row->kind === $kind; }));
	}

	protected function getRowByFactorId($platformUserId, $factorId) {

		if (strpos((string) $factorId, self::FACTOR_PREFIX) !== 0) {
			return null;
		}

		$id = (int) substr((string) $factorId, strlen(self::FACTOR_PREFIX));

		foreach ($this->getRows($platformUserId) as $row) {
			if ((int) $row->id === $id) {
				return $row;
			}
		}

		return null;
	}

	protected function getPasskeyRowByHash($hash) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `".self::TABLE."` WHERE `credential_hash` = :hash AND `kind` = 'passkey'", array('hash' => $hash));
		return $db->loadObject() ?: null;
	}

	/**
	 * @return int The new row's id
	 */
	protected function insertRow($platformUserId, $kind, $title, $fields) {

		$row = (object) array_merge(array(
			'platform_user_id' => (string) $platformUserId,
			'kind' => $kind,
			'title' => $title,
			'created_at' => gmdate('Y-m-d H:i:s'),
		), $fields);

		$db = KenedoPlatform::getDb();
		$db->insertObject(self::TABLE, $row, 'id');

		return (int) $db->insertid();
	}

	protected function deleteRow($id) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("DELETE FROM `".self::TABLE."` WHERE `id` = :id", array('id' => (int) $id));
		$db->query();
	}

}
