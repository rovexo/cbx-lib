<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The server half of passkeys (WebAuthn Level 2) - the subset ConfigBox's own factor store needs, and
 * nothing more: registration with attestation "none", sign-in assertions, ES256 and RS256 keys.
 *
 * What it does:
 *   - decodes the CBOR of the attestation object and of the COSE public key (no indefinite lengths,
 *     no floats - WebAuthn uses neither there);
 *   - turns the COSE key into a PEM public key (EC P-256 or RSA) for openssl_verify();
 *   - checks client data (type, challenge, origin, not cross-origin), the RP ID hash, the
 *     user-present flag, the signature over authenticatorData || SHA-256(clientDataJSON), and the
 *     signature counter (a counter that does not grow means a cloned authenticator).
 *
 * What it does NOT do: verify attestation statements (the options ask for attestation "none", so the
 * browser sends format "none"; any other format is accepted WITHOUT checking its statement - the
 * store does not care which make of authenticator it is), metadata services, token binding, EdDSA.
 *
 * Joomla does not use this: its passkeys are plg_system_webauthn's (web-auth/webauthn-lib).
 *
 * Wire format: the JSON the page's configbox/passkeys module makes, base64-encoded, with the binary
 * values in it base64 (or base64url). Options go out as JSON with binary values base64url.
 *
 * @see docs/technical/com_configbox_account_security.md ("ConfigBox's own factor store")
 */
class ConfigboxWebAuthn {

	const ALG_ES256 = -7;
	const ALG_RS256 = -257;

	/** DER prefix of a P-256 SubjectPublicKeyInfo up to the uncompressed point */
	const P256_SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

	/** DER of the rsaEncryption AlgorithmIdentifier (OID 1.2.840.113549.1.1.1, NULL) */
	const RSA_ALGORITHM_IDENTIFIER = '300d06092a864886f70d0101010500';

	const FLAG_USER_PRESENT = 0x01;
	const FLAG_USER_VERIFIED = 0x04;
	const FLAG_ATTESTED_DATA = 0x40;

	// ---------------------------------------------------------------------------------------------
	// Options
	// ---------------------------------------------------------------------------------------------

	/**
	 * @return string 32 random bytes
	 */
	public static function newChallenge() {
		return random_bytes(32);
	}

	/**
	 * @param string   $challenge          bytes
	 * @param string   $rpId               the host name
	 * @param string   $rpName             the store's name
	 * @param string   $userHandle         bytes, stable per account, no personal data
	 * @param string   $userName           what the authenticator lists (the e-mail address)
	 * @param string   $displayName
	 * @param string[] $excludeCredentialIds bytes - the account's passkeys, so the same authenticator is not added twice
	 * @return array PublicKeyCredentialCreationOptions, binary values base64url
	 */
	public static function getCreationOptions($challenge, $rpId, $rpName, $userHandle, $userName, $displayName, $excludeCredentialIds) {

		return array(
			'challenge' => self::base64UrlEncode($challenge),
			'rp' => array('name' => ($rpName !== '') ? $rpName : $rpId, 'id' => $rpId),
			'user' => array(
				'id' => self::base64UrlEncode($userHandle),
				'name' => $userName,
				'displayName' => ($displayName !== '') ? $displayName : $userName,
			),
			'pubKeyCredParams' => array(
				array('type' => 'public-key', 'alg' => self::ALG_ES256),
				array('type' => 'public-key', 'alg' => self::ALG_RS256),
			),
			'timeout' => 120000,
			'attestation' => 'none',
			'authenticatorSelection' => array(
				'residentKey' => 'preferred',
				'requireResidentKey' => false,
				'userVerification' => 'preferred',
			),
			'excludeCredentials' => array_map(function($id) {
				return array('type' => 'public-key', 'id' => self::base64UrlEncode($id));
			}, array_values($excludeCredentialIds)),
		);
	}

	/**
	 * @param string   $challenge     bytes
	 * @param string   $rpId
	 * @param string[] $credentialIds bytes - the account's passkeys
	 * @return array PublicKeyCredentialRequestOptions, binary values base64url
	 */
	public static function getRequestOptions($challenge, $rpId, $credentialIds) {

		return array(
			'challenge' => self::base64UrlEncode($challenge),
			'rpId' => $rpId,
			'timeout' => 120000,
			'userVerification' => 'preferred',
			'allowCredentials' => array_map(function($id) {
				return array('type' => 'public-key', 'id' => self::base64UrlEncode($id));
			}, array_values($credentialIds)),
		);
	}

	// ---------------------------------------------------------------------------------------------
	// Verification
	// ---------------------------------------------------------------------------------------------

	/**
	 * Checks what navigator.credentials.create() answered.
	 *
	 * @param string $response  base64 of the page's JSON (see the class docblock)
	 * @param string $challenge bytes - the one the options carried
	 * @param string $rpId
	 * @param string $origin    scheme://host[:port] the page must have been on
	 * @return array credentialId (bytes), publicKeyPem, algorithm (int), signCount (int)
	 * @throws Exception with the reason (for the log - never shown with secrets, there are none)
	 */
	public static function verifyRegistration($response, $challenge, $rpId, $origin) {

		$credential = self::decodeResponse($response);
		$clientDataJson = self::base64Decode($credential['response']['clientDataJSON'] ?? '');
		$attestationObject = self::base64Decode($credential['response']['attestationObject'] ?? '');

		self::checkClientData($clientDataJson, 'webauthn.create', $challenge, $origin);

		$offset = 0;
		$attestation = self::cborDecode($attestationObject, $offset);

		if (!is_array($attestation) || !isset($attestation['authData']) || !is_string($attestation['authData'])) {
			throw new Exception('The attestation object has no authenticator data.');
		}

		$authData = self::parseAuthenticatorData($attestation['authData'], $rpId);

		if (($authData['flags'] & self::FLAG_ATTESTED_DATA) === 0 || $authData['credentialId'] === '') {
			throw new Exception('The authenticator data carries no credential.');
		}

		$rawId = self::base64Decode($credential['rawId'] ?? '');
		if ($rawId !== '' && !hash_equals($authData['credentialId'], $rawId)) {
			throw new Exception('rawId and the credential id of the authenticator data differ.');
		}

		$key = self::coseKeyToPem($authData['credentialPublicKey']);

		return array(
			'credentialId' => $authData['credentialId'],
			'publicKeyPem' => $key['pem'],
			'algorithm' => $key['algorithm'],
			'signCount' => $authData['signCount'],
		);
	}

	/**
	 * Checks what navigator.credentials.get() answered, against a stored passkey.
	 *
	 * @param array  $credential      decodeResponse() of the answer (the caller looked up the passkey by its rawId)
	 * @param string $challenge       bytes
	 * @param string $rpId
	 * @param string $origin
	 * @param string $publicKeyPem    the stored key
	 * @param int    $storedSignCount the stored counter
	 * @return int The new signature counter to store
	 * @throws Exception with the reason
	 */
	public static function verifyAssertion($credential, $challenge, $rpId, $origin, $publicKeyPem, $storedSignCount) {

		$clientDataJson = self::base64Decode($credential['response']['clientDataJSON'] ?? '');
		$authenticatorData = self::base64Decode($credential['response']['authenticatorData'] ?? '');
		$signature = self::base64Decode($credential['response']['signature'] ?? '');

		self::checkClientData($clientDataJson, 'webauthn.get', $challenge, $origin);
		$authData = self::parseAuthenticatorData($authenticatorData, $rpId);

		$key = openssl_pkey_get_public($publicKeyPem);
		if ($key === false || $signature === '') {
			throw new Exception('The stored key or the signature cannot be read.');
		}

		if (openssl_verify($authenticatorData.hash('sha256', $clientDataJson, true), $signature, $key, OPENSSL_ALGO_SHA256) !== 1) {
			throw new Exception('The signature is wrong.');
		}

		// A counter of 0 on both sides: the authenticator keeps none (most synced passkeys).
		// Otherwise it must grow - if it does not, there are two copies of the key.
		$signCount = $authData['signCount'];
		if (($signCount !== 0 || (int) $storedSignCount !== 0) && $signCount <= (int) $storedSignCount) {
			throw new Exception('The signature counter did not grow ('.$signCount.' after '.(int) $storedSignCount.') - the passkey may have been copied.');
		}

		return $signCount;
	}

	/**
	 * @param string $response base64 of the page's JSON
	 * @return array id, type, rawId, response[] - binary values still base64
	 * @throws Exception
	 */
	public static function decodeResponse($response) {

		$json = base64_decode((string) $response, true);
		$credential = ($json !== false) ? json_decode($json, true) : null;

		if (!is_array($credential) || !isset($credential['response']) || !is_array($credential['response']) || ($credential['type'] ?? '') !== 'public-key') {
			throw new Exception('The browser\'s answer cannot be read.');
		}

		return $credential;
	}

	/**
	 * @param string $clientDataJson
	 * @param string $type      webauthn.create | webauthn.get
	 * @param string $challenge bytes
	 * @param string $origin
	 * @throws Exception
	 */
	protected static function checkClientData($clientDataJson, $type, $challenge, $origin) {

		$clientData = json_decode($clientDataJson, true);

		if (!is_array($clientData)) {
			throw new Exception('The client data cannot be read.');
		}
		if (($clientData['type'] ?? '') !== $type) {
			throw new Exception('The client data is of type "'.($clientData['type'] ?? '').'", not '.$type.'.');
		}
		if ($challenge === '' || !hash_equals(self::base64UrlEncode($challenge), (string) ($clientData['challenge'] ?? ''))) {
			throw new Exception('The challenge does not match.');
		}
		if (($clientData['origin'] ?? '') !== $origin) {
			throw new Exception('The origin "'.($clientData['origin'] ?? '').'" is not '.$origin.'.');
		}
		if (!empty($clientData['crossOrigin'])) {
			throw new Exception('The ceremony ran in a cross-origin frame.');
		}
	}

	/**
	 * @param string $data authenticator data
	 * @param string $rpId
	 * @return array flags, signCount, credentialId ('' without attested data), credentialPublicKey (array|null)
	 * @throws Exception
	 */
	protected static function parseAuthenticatorData($data, $rpId) {

		if (strlen($data) < 37) {
			throw new Exception('The authenticator data is too short.');
		}
		if (!hash_equals(hash('sha256', $rpId, true), substr($data, 0, 32))) {
			throw new Exception('The authenticator data is for another site (RP ID hash).');
		}

		$flags = ord($data[32]);
		if (($flags & self::FLAG_USER_PRESENT) === 0) {
			throw new Exception('The user was not present.');
		}

		$result = array(
			'flags' => $flags,
			'signCount' => unpack('N', substr($data, 33, 4))[1],
			'credentialId' => '',
			'credentialPublicKey' => null,
		);

		if ($flags & self::FLAG_ATTESTED_DATA) {
			if (strlen($data) < 55) {
				throw new Exception('The attested credential data is too short.');
			}
			$length = unpack('n', substr($data, 53, 2))[1];
			$result['credentialId'] = substr($data, 55, $length);
			if (strlen($result['credentialId']) !== $length) {
				throw new Exception('The credential id is cut off.');
			}
			$offset = 55 + $length;
			$result['credentialPublicKey'] = self::cborDecode($data, $offset);
		}

		return $result;
	}

	// ---------------------------------------------------------------------------------------------
	// COSE key to PEM
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param mixed $cose The decoded COSE_Key map (integer labels)
	 * @return array pem, algorithm
	 * @throws Exception for keys other than EC2/P-256/ES256 and RSA/RS256
	 */
	public static function coseKeyToPem($cose) {

		if (!is_array($cose) || !isset($cose[1], $cose[3])) {
			throw new Exception('The public key cannot be read.');
		}

		$kty = $cose[1];
		$alg = $cose[3];

		if ($kty === 2 && $alg === self::ALG_ES256) {
			$x = $cose[-2] ?? '';
			$y = $cose[-3] ?? '';
			if (($cose[-1] ?? 0) !== 1 || !is_string($x) || !is_string($y) || strlen($x) !== 32 || strlen($y) !== 32) {
				throw new Exception('The EC key is not a P-256 key.');
			}
			$der = hex2bin(self::P256_SPKI_PREFIX)."\x04".$x.$y;
		}
		elseif ($kty === 3 && $alg === self::ALG_RS256) {
			$n = $cose[-1] ?? '';
			$e = $cose[-2] ?? '';
			if (!is_string($n) || !is_string($e) || strlen($n) < 256 || $e === '') {
				throw new Exception('The RSA key cannot be read or is shorter than 2048 bits.');
			}
			$rsaPublicKey = self::derSequence(self::derInteger($n).self::derInteger($e));
			$der = self::derSequence(hex2bin(self::RSA_ALGORITHM_IDENTIFIER).self::derBitString($rsaPublicKey));
		}
		else {
			throw new Exception('Key type '.json_encode($kty).' with algorithm '.json_encode($alg).' is not supported (ES256 and RS256 are).');
		}

		$pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";

		if (openssl_pkey_get_public($pem) === false) {
			throw new Exception('OpenSSL does not accept the public key.');
		}

		return array('pem' => $pem, 'algorithm' => $alg);
	}

	protected static function derLength($length) {
		if ($length < 128) {
			return chr($length);
		}
		$bytes = ltrim(pack('N', $length), "\x00");
		return chr(0x80 | strlen($bytes)).$bytes;
	}

	protected static function derSequence($content) {
		return "\x30".self::derLength(strlen($content)).$content;
	}

	protected static function derInteger($bytes) {
		$bytes = ltrim($bytes, "\x00");
		if ($bytes === '' || (ord($bytes[0]) & 0x80)) {
			$bytes = "\x00".$bytes;
		}
		return "\x02".self::derLength(strlen($bytes)).$bytes;
	}

	protected static function derBitString($content) {
		return "\x03".self::derLength(strlen($content) + 1)."\x00".$content;
	}

	// ---------------------------------------------------------------------------------------------
	// CBOR (RFC 8949) - definite lengths only
	// ---------------------------------------------------------------------------------------------

	/**
	 * Decodes one CBOR item. Byte strings and text strings both come back as PHP strings, maps as
	 * arrays (integer or string keys), tags as their content.
	 *
	 * @param string $data
	 * @param int    $offset Where the item starts; moved past it
	 * @param int    $depth
	 * @return mixed
	 * @throws Exception for malformed or unsupported input
	 */
	public static function cborDecode($data, &$offset, $depth = 0) {

		if ($depth > 16) {
			throw new Exception('CBOR nested too deeply.');
		}

		$initial = ord(self::cborTake($data, $offset, 1));
		$major = $initial >> 5;
		$info = $initial & 0x1F;

		if ($major === 7) {
			switch ($info) {
				case 20: return false;
				case 21: return true;
				case 22: return null;
				case 23: return null;
				default: throw new Exception('CBOR simple value or float '.$info.' is not supported.');
			}
		}

		$value = self::cborArgument($data, $offset, $info);

		switch ($major) {
			case 0:
				return $value;
			case 1:
				return -1 - $value;
			case 2:
			case 3:
				return self::cborTake($data, $offset, $value);
			case 4:
				$items = array();
				for ($i = 0; $i < $value; $i++) {
					$items[] = self::cborDecode($data, $offset, $depth + 1);
				}
				return $items;
			case 5:
				$map = array();
				for ($i = 0; $i < $value; $i++) {
					$key = self::cborDecode($data, $offset, $depth + 1);
					if (!is_int($key) && !is_string($key)) {
						throw new Exception('CBOR map key of an unsupported type.');
					}
					$map[$key] = self::cborDecode($data, $offset, $depth + 1);
				}
				return $map;
			default: // 6: a tag - its content counts
				return self::cborDecode($data, $offset, $depth + 1);
		}
	}

	protected static function cborArgument($data, &$offset, $info) {

		if ($info < 24) {
			return $info;
		}

		switch ($info) {
			case 24: return ord(self::cborTake($data, $offset, 1));
			case 25: return unpack('n', self::cborTake($data, $offset, 2))[1];
			case 26: return unpack('N', self::cborTake($data, $offset, 4))[1];
			case 27:
				$value = unpack('J', self::cborTake($data, $offset, 8))[1];
				if ($value < 0) {
					throw new Exception('CBOR integer too large.');
				}
				return $value;
			default:
				throw new Exception('CBOR indefinite lengths are not supported.');
		}
	}

	protected static function cborTake($data, &$offset, $length) {

		if ($length < 0 || $offset + $length > strlen($data)) {
			throw new Exception('CBOR data ends early.');
		}

		$bytes = substr($data, $offset, $length);
		$offset += $length;

		return $bytes;
	}

	// ---------------------------------------------------------------------------------------------
	// base64
	// ---------------------------------------------------------------------------------------------

	public static function base64UrlEncode($bytes) {
		return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
	}

	/**
	 * @param string $text base64 or base64url, padded or not
	 * @return string bytes, '' when it is not base64
	 */
	public static function base64Decode($text) {
		$text = strtr((string) $text, '-_', '+/');
		$decoded = base64_decode(str_pad($text, (int) (ceil(strlen($text) / 4) * 4), '='), true);
		return ($decoded === false) ? '' : $decoded;
	}

}
