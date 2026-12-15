<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxAgentSignature — who a signed AI agent request comes from.
 *
 * The card networks' agent programmes identify an agent by an HTTP Message Signature (RFC 9421) on its
 * requests:
 *
 *   - Visa Trusted Agent Protocol (TAP): `Signature-Input` / `Signature` over "@authority" "@path",
 *     with created, expires, keyid, alg (ed25519 or rsa-pss-sha256), nonce and a tag that says what the
 *     agent does (agent-browser-auth: it browses, agent-payer-auth: it pays). The key comes from the
 *     agent registry / key directory the store trusts.
 *   - Mastercard Agent Pay (tag agent-pay-auth) and Web Bot Auth (draft-ietf-webbotauth-httpsig-
 *     protocol-01, tag web-bot-auth; what ChatGPT, Cloudflare and UCP's interop mode send): the same
 *     signature, keyid the JWK thumbprint (RFC 7638), and a `Signature-Agent` header naming the
 *     agent's key directory - a dictionary (sig1="https://…/jwks.json") or, the older form, a bare
 *     string ("https://chatgpt.com").
 *
 * KEYS ARE ONLY FETCHED FROM DIRECTORIES THE STORE TRUSTS (setting `agent_key_directories`). A request
 * naming another directory is not followed - the server would otherwise fetch any address a caller
 * names - and is recorded as "unverified: claims <host>". A trusted entry may hold `{keyid}`, for a key
 * store that answers one key per address (Visa's key store: …/keys?keyID={keyid}).
 *
 * This helper verifies such a signature, rejects replays (nonce) and stale signatures (created /
 * expires), and remembers the outcome for the request, so the agent activity log, the checkout
 * session and the order record WHICH agent acted - not merely which token was presented.
 *
 * WHAT IT IS NOT: authentication of the customer. The bearer token still decides whose account an
 * agent acts for; the signature says which agent software is at the other end. Both are recorded.
 *
 * The store decides (setting `agent_signatures`):
 *   off     - nothing is checked (the default);
 *   verify  - a signature that is present is checked; a bad one is refused, a missing one is recorded
 *             as "not signed";
 *   require - the protocol endpoints (ACP, UCP) refuse a request without a valid signature.
 *
 * @see docs/technical/com_configbox_agent_commerce_protocols.md
 */
class ConfigboxAgentSignature {

	const MODE_OFF = 'off';
	const MODE_VERIFY = 'verify';
	const MODE_REQUIRE = 'require';

	/** Seconds a signature without `expires` stays valid after `created` (Visa TAP: 8 minutes). */
	const DEFAULT_VALIDITY = 480;

	/** Seconds of clock difference tolerated on `created`. */
	const CLOCK_SKEW = 60;

	/** Seconds a fetched key directory is cached. */
	const DIRECTORY_TTL = 3600;

	/** @var array|null The outcome for this request, once checked - see check(). */
	protected static $outcome = null;

	// ---------------------------------------------------------------------------------------------
	// Settings
	// ---------------------------------------------------------------------------------------------

	/** @return string off | verify | require */
	public static function getMode() {
		$mode = (string) ConfigboxCommerce2Settings::get('agent_signatures', self::MODE_OFF);
		return in_array($mode, array(self::MODE_VERIFY, self::MODE_REQUIRE), true) ? $mode : self::MODE_OFF;
	}

	/** @return string[] The choices of the setting, labelled. */
	public static function getModes() {
		return array(
			self::MODE_OFF     => KText::_('AGENTSIG_MODE_OFF', 'Do not check'),
			self::MODE_VERIFY  => KText::_('AGENTSIG_MODE_VERIFY', 'Check signed agents and record who they are'),
			self::MODE_REQUIRE => KText::_('AGENTSIG_MODE_REQUIRE', 'Require a signed agent for checkouts through a protocol'),
		);
	}

	/**
	 * The key directories the store trusts: one https address per line. Only these are ever fetched; a
	 * directory a request names in `Signature-Agent` counts when its host is on the list.
	 *
	 * @return string[]
	 */
	public static function getTrustedDirectories() {
		$lines = preg_split('/\r\n|\r|\n/', (string) ConfigboxCommerce2Settings::get('agent_key_directories', ''));
		$out = array();
		foreach ($lines as $line) {
			$line = trim($line);
			if ($line !== '' && preg_match('#^https://#i', $line)) {
				$out[] = $line;
			}
		}
		return array_values(array_unique($out));
	}

	// ---------------------------------------------------------------------------------------------
	// The request's outcome
	// ---------------------------------------------------------------------------------------------

	/**
	 * Checks the current request's signature once and remembers what came out. Never throws.
	 *
	 * @return array {
	 *     signed: bool          a Signature-Input header was present
	 *     verified: bool        the signature checked out
	 *     trusted: bool         the key came from a directory the store trusts
	 *     unknown: bool         the key is in none of the directories the store trusts (not a forgery -
	 *                           an agent the store does not recognise)
	 *     scheme: string        visa_tap | web_bot_auth | http_signature | ''
	 *     identity: string      who the agent is, readable: the directory's host and the key id
	 *     keyId: string
	 *     tag: string
	 *     error: string         why it did not verify
	 * }
	 */
	public static function check() {

		if (self::$outcome !== null) {
			return self::$outcome;
		}

		$out = array('signed' => false, 'verified' => false, 'trusted' => false, 'unknown' => false, 'scheme' => '', 'identity' => '', 'keyId' => '', 'tag' => '', 'error' => '');

		try {
			$input = self::header('Signature-Input');
			$signature = self::header('Signature');

			if ($input === '' || $signature === '') {
				return self::$outcome = $out;
			}

			$out['signed'] = true;
			$out = array_merge($out, self::verifyRequest(
				self::method(),
				self::authority(),
				self::path(),
				$input,
				$signature,
				self::collectHeaders()
			));
		}
		catch (Throwable $e) {
			$out['error'] = $e->getMessage();
		}

		return self::$outcome = $out;
	}

	/** Forget the outcome (a test, or a second request in one process). */
	public static function reset() {
		self::$outcome = null;
	}

	/**
	 * What the log and the session record about the agent: '' when the request was not signed.
	 *
	 * @return string
	 */
	public static function describe() {
		$o = self::check();
		if (!$o['signed']) {
			return '';
		}
		if (!$o['verified']) {
			return 'unverified: '.($o['identity'] !== '' ? $o['identity'] : $o['keyId']);
		}
		return $o['identity'];
	}

	/**
	 * Writes the verified agent onto an agent activity row. Called after every insert of the log; never
	 * throws.
	 *
	 * @param int    $logId
	 * @param string $protocol mcp | acp | ucp
	 */
	public static function annotateLogRow($logId, $protocol = '') {

		try {
			if (!$logId) {
				return;
			}

			$protocol = ($protocol !== '') ? $protocol : ConfigboxAgentCommerce::getCurrentProtocol();
			$o = (self::getMode() === self::MODE_OFF) ? array('signed' => false) : self::check();

			// Most rows: an MCP call, signatures not checked - nothing to write.
			if ($protocol === '' && empty($o['signed'])) {
				return;
			}

			// Once per request: the columns come with the agent commerce migration.
			static $hasColumns = null;
			if ($hasColumns === null) {
				$hasColumns = ConfigboxUpdateHelper::tableFieldExists('#__configbox_agent_log', 'agent_protocol');
			}
			if (!$hasColumns) {
				return;
			}

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__configbox_agent_log` SET `agent_protocol` = ?, `agent_identity` = ?, `agent_verified` = ? WHERE `id` = ?", array(
				($protocol !== '') ? $protocol : null,
				!empty($o['signed']) ? mb_substr(self::describe(), 0, 255) : null,
				!empty($o['signed']) ? (!empty($o['verified']) ? 1 : 0) : null,
				(int) $logId,
			));
			$db->query();
		}
		catch (Throwable $e) {
			KLog::log('Agent signature: could not annotate log row '.(int) $logId.': '.$e->getMessage(), 'warning');
		}
	}

	// ---------------------------------------------------------------------------------------------
	// Verification (RFC 9421)
	// ---------------------------------------------------------------------------------------------

	/**
	 * Verifies one signed request. Public and free of globals, so the suite can check the arithmetic
	 * against known vectors.
	 *
	 * @param string $method
	 * @param string $authority host[:port], lower case
	 * @param string $path      the path, without the query
	 * @param string $signatureInput The Signature-Input header
	 * @param string $signatureHeader The Signature header
	 * @param array  $headers   lower-case name => value, for covered header fields
	 * @param array|null $knownKey A JWK to verify with instead of the directories - for test vectors;
	 *                   the time window and the nonce are then not checked
	 * @return array verified, trusted, scheme, identity, keyId, tag, error
	 */
	public static function verifyRequest($method, $authority, $path, $signatureInput, $signatureHeader, array $headers = array(), $knownKey = null) {

		$out = array('verified' => false, 'trusted' => false, 'unknown' => false, 'scheme' => 'http_signature', 'identity' => '', 'keyId' => '', 'tag' => '', 'error' => '');

		$inputs = self::parseDictionary($signatureInput);
		$signatures = self::parseDictionary($signatureHeader);

		if (!$inputs) {
			$out['error'] = 'Signature-Input cannot be read.';
			return $out;
		}

		// The first label that is in both headers.
		$label = null;
		foreach ($inputs as $name => $unused) {
			if (isset($signatures[$name])) {
				$label = $name;
				break;
			}
		}

		if ($label === null) {
			$out['error'] = 'Signature and Signature-Input name no common label.';
			return $out;
		}

		$params = self::parseInnerList($inputs[$label]);

		if ($params === null) {
			$out['error'] = 'The signature parameters cannot be read.';
			return $out;
		}

		$keyId = isset($params['params']['keyid']) ? (string) $params['params']['keyid'] : '';
		$alg = isset($params['params']['alg']) ? strtolower((string) $params['params']['alg']) : '';
		$tag = isset($params['params']['tag']) ? strtolower((string) $params['params']['tag']) : '';
		$created = isset($params['params']['created']) ? (int) $params['params']['created'] : 0;
		$expires = isset($params['params']['expires']) ? (int) $params['params']['expires'] : 0;
		$nonce = isset($params['params']['nonce']) ? (string) $params['params']['nonce'] : '';

		$out['keyId'] = $keyId;
		$out['tag'] = $tag;
		$out['scheme'] = self::schemeOf($tag, isset($headers['signature-agent']));
		$cardScheme = in_array($out['scheme'], array('visa_tap', 'mastercard_agent_pay'), true);

		$now = time();

		if ($knownKey !== null) {
			$now = $created;
		}

		if ($created <= 0) {
			$out['error'] = 'The signature carries no creation time.';
			return $out;
		}

		if ($created > $now + self::CLOCK_SKEW) {
			$out['error'] = 'The signature was created in the future.';
			return $out;
		}

		$validUntil = ($expires > 0) ? $expires : $created + self::DEFAULT_VALIDITY;

		if ($validUntil < $now - self::CLOCK_SKEW) {
			$out['error'] = 'The signature has expired.';
			return $out;
		}

		if ($knownKey === null && $validUntil - $created > 86400) {
			$out['error'] = 'The signature is valid for longer than a day, which is not accepted.';
			return $out;
		}

		// Visa and Mastercard: at most 8 minutes, and a nonce that is used once.
		if ($cardScheme && $validUntil - $created > self::DEFAULT_VALIDITY) {
			$out['error'] = 'A card network agent signature may be valid for 8 minutes at most.';
			return $out;
		}

		if ($cardScheme && $nonce === '') {
			$out['error'] = 'A card network agent signature must carry a nonce.';
			return $out;
		}

		// The directory the request names: Signature-Agent, a dictionary or a bare string.
		$directory = isset($headers['signature-agent']) ? self::directoryFromHeader((string) $headers['signature-agent'], $label) : '';

		// The base string: each covered component, then the parameters as sent.
		$lines = array();

		foreach ($params['components'] as $index => $component) {

			$componentParams = isset($params['componentParams'][$index]) ? $params['componentParams'][$index] : '';

			switch ($component) {
				case '@method':    $value = strtoupper($method); break;
				case '@authority': $value = strtolower($authority); break;
				case '@path':      $value = ($path === '') ? '/' : $path; break;
				case '@scheme':    $value = 'https'; break;
				case '@target-uri': $value = 'https://'.strtolower($authority).(($path === '') ? '/' : $path); break;
				default:
					if ($component !== '' && $component[0] === '@') {
						$out['error'] = 'The signature covers "'.$component.'", which this store does not check.';
						return $out;
					}
					if (!isset($headers[$component])) {
						$out['error'] = 'The signature covers the header "'.$component.'", which the request does not carry.';
						return $out;
					}
					$value = trim((string) $headers[$component]);
					// One member of a dictionary header: its value as sent.
					if (preg_match('/;key="([^"]*)"/', $componentParams, $km)) {
						$members = self::parseDictionary($value);
						if (!isset($members[$km[1]])) {
							$out['error'] = 'The signature covers "'.$component.'" member "'.$km[1].'", which the request does not carry.';
							return $out;
						}
						$value = $members[$km[1]];
					}
					if ($component === 'content-digest' && !self::digestMatches($value)) {
						$out['error'] = 'The Content-Digest does not match the request body.';
						return $out;
					}
			}

			$lines[] = '"'.$component.'"'.$componentParams.': '.$value;
		}

		$lines[] = '"@signature-params": '.$params['raw'];
		$base = implode("\n", $lines);

		$sigBytes = self::byteSequence($signatures[$label]);

		if ($sigBytes === null) {
			$out['error'] = 'The signature value cannot be read.';
			return $out;
		}

		// The key: from the directories the store trusts - the one the request names when it is one of
		// them. Nothing else is fetched.
		$found = ($knownKey !== null) ? array('jwk' => $knownKey, 'url' => $directory, 'trusted' => false) : self::findKey($keyId, $directory);

		if ($found === null) {
			$out['unknown'] = true;
			$out['identity'] = ($directory !== '' ? 'claims '.self::host($directory).' ' : '').'key '.$keyId;
			$out['error'] = ($directory !== '' && !self::isTrusted($directory, self::getTrustedDirectories()))
				? 'The agent names the key directory '.self::host($directory).', which this store does not trust.'
				: 'No key "'.$keyId.'" in the key directories this store trusts.';
			return $out;
		}

		$jwk = $found['jwk'];
		$out['trusted'] = $found['trusted'];
		$label = isset($jwk['agent']) ? (string) $jwk['agent'] : (isset($jwk['name']) ? (string) $jwk['name'] : self::host($found['url']));
		$out['identity'] = trim($label.' · key '.$keyId);

		$ok = false;
		$kty = isset($jwk['kty']) ? (string) $jwk['kty'] : '';

		if ($kty === 'OKP' && (!isset($jwk['crv']) || $jwk['crv'] === 'Ed25519') && ($alg === '' || $alg === 'ed25519')) {
			$ok = self::verifyEd25519($base, $sigBytes, self::base64url((string) $jwk['x']));
		}
		elseif ($kty === 'EC' && (isset($jwk['crv']) && $jwk['crv'] === 'P-256') && ($alg === '' || $alg === 'ecdsa-p256-sha256')) {
			$ok = self::verifyEs256($base, $sigBytes, $jwk);
		}
		elseif ($kty === 'RSA' && ($alg === '' || $alg === 'rsa-pss-sha256' || $alg === 'rsa-pss-sha512' || $alg === 'rsa-v1_5-sha256')) {
			$pem = self::rsaPem(self::base64url((string) $jwk['n']), self::base64url((string) $jwk['e']));
			if ($alg === 'rsa-v1_5-sha256') {
				$ok = (openssl_verify($base, $sigBytes, $pem, OPENSSL_ALGO_SHA256) === 1);
			}
			else {
				$ok = self::verifyRsaPss($base, $sigBytes, $pem, ($alg === 'rsa-pss-sha512') ? 'sha512' : 'sha256');
			}
		}
		else {
			$out['error'] = 'The key "'.$keyId.'" does not fit the algorithm "'.$alg.'".';
			return $out;
		}

		if (!$ok) {
			$out['error'] = 'The signature does not match the request.';
			return $out;
		}

		// A nonce is used once. Visa TAP requires one; Web Bot Auth does not, and then the time window
		// is the only protection.
		if ($knownKey === null && $nonce !== '' && !self::useNonce($nonce, $keyId, $validUntil)) {
			$out['error'] = 'This signature was used before.';
			return $out;
		}

		$out['verified'] = true;

		return $out;
	}

	/**
	 * @param string $message
	 * @param string $signature raw bytes
	 * @param string $publicKey raw 32 bytes
	 * @return bool
	 */
	public static function verifyEd25519($message, $signature, $publicKey) {

		if (strlen($publicKey) !== 32 || strlen($signature) !== 64) {
			return false;
		}

		try {
			if (function_exists('sodium_crypto_sign_verify_detached')) {
				return sodium_crypto_sign_verify_detached($signature, $message, $publicKey);
			}
			// Without the sodium extension: the pure-PHP sodium_compat library every host ships
			// (Joomla libraries/vendor, WordPress wp-includes, Magento via composer). The licence
			// check depends on this - a missing extension must not turn every add-on off.
			if (self::loadSodiumCompat()) {
				return ParagonIE_Sodium_Compat::crypto_sign_verify_detached($signature, $message, $publicKey);
			}
		}
		catch (Throwable $e) {
			return false;
		}

		return false;
	}

	/**
	 * Makes ParagonIE_Sodium_Compat available where the host ships it and nothing loaded it yet.
	 *
	 * @return bool
	 */
	public static function loadSodiumCompat() {

		if (class_exists('ParagonIE_Sodium_Compat')) {
			return true;
		}

		$candidates = array();
		if (defined('JPATH_LIBRARIES')) {
			$candidates[] = JPATH_LIBRARIES.'/vendor/paragonie/sodium_compat/autoload.php';
		}
		if (defined('ABSPATH') && defined('WPINC')) {
			$candidates[] = ABSPATH.WPINC.'/sodium_compat/autoload.php';
		}
		if (defined('BP')) {
			$candidates[] = BP.'/vendor/paragonie/sodium_compat/autoload.php';
		}

		foreach ($candidates as $file) {
			if (is_file($file)) {
				require_once $file;
				if (class_exists('ParagonIE_Sodium_Compat')) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * RSASSA-PSS (RFC 8017 §8.1.2) with MGF1 over the same hash and any salt length. PHP's openssl
	 * extension verifies PKCS#1 v1.5 only, so the encoding is checked here from the raw RSA result.
	 *
	 * @param string $message
	 * @param string $signature raw bytes
	 * @param string $pem public key
	 * @param string $hash sha256 | sha512
	 * @return bool
	 */
	public static function verifyRsaPss($message, $signature, $pem, $hash = 'sha256') {

		$key = openssl_pkey_get_public($pem);

		if ($key === false) {
			return false;
		}

		$details = openssl_pkey_get_details($key);
		$modBits = isset($details['bits']) ? (int) $details['bits'] : 0;
		$k = (int) ceil($modBits / 8);

		if ($k === 0 || strlen($signature) !== $k) {
			return false;
		}

		$em = '';
		if (!openssl_public_decrypt($signature, $em, $key, OPENSSL_NO_PADDING)) {
			return false;
		}

		$emBits = $modBits - 1;
		$emLen = (int) ceil($emBits / 8);
		$em = substr($em, -$emLen);
		$hLen = strlen(hash($hash, '', true));

		if ($emLen < $hLen + 2 || substr($em, -1) !== "\xbc") {
			return false;
		}

		$maskedDb = substr($em, 0, $emLen - $hLen - 1);
		$h = substr($em, $emLen - $hLen - 1, $hLen);

		$zeroBits = 8 * $emLen - $emBits;
		if ($zeroBits > 0 && (ord($maskedDb[0]) >> (8 - $zeroBits)) !== 0) {
			return false;
		}

		$dbMask = self::mgf1($h, $emLen - $hLen - 1, $hash);
		$db = $maskedDb ^ $dbMask;

		if ($zeroBits > 0) {
			$db[0] = chr(ord($db[0]) & (0xff >> $zeroBits));
		}

		// DB = PS (zeros) || 0x01 || salt
		$one = strpos($db, "\x01");
		if ($one === false || ltrim(substr($db, 0, $one), "\x00") !== '') {
			return false;
		}

		$salt = substr($db, $one + 1);
		$mHash = hash($hash, $message, true);
		$hPrime = hash($hash, str_repeat("\x00", 8).$mHash.$salt, true);

		return hash_equals($h, $hPrime);
	}

	protected static function mgf1($seed, $length, $hash) {
		$out = '';
		for ($counter = 0; strlen($out) < $length; $counter++) {
			$out .= hash($hash, $seed.pack('N', $counter), true);
		}
		return substr($out, 0, $length);
	}

	/**
	 * A PEM public key from an RSA modulus and exponent (raw bytes).
	 */
	public static function rsaPem($n, $e) {

		$int = function ($bytes) {
			if (ord($bytes[0]) > 0x7f) {
				$bytes = "\x00".$bytes;
			}
			return "\x02".self::derLength(strlen($bytes)).$bytes;
		};

		$rsaKey = $int($n).$int($e);
		$rsaKey = "\x30".self::derLength(strlen($rsaKey)).$rsaKey;
		$bitString = "\x03".self::derLength(strlen($rsaKey) + 1)."\x00".$rsaKey;
		$algorithm = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
		$spki = "\x30".self::derLength(strlen($algorithm) + strlen($bitString)).$algorithm.$bitString;

		return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n")."-----END PUBLIC KEY-----\n";
	}

	protected static function derLength($length) {
		if ($length < 128) {
			return chr($length);
		}
		$bytes = ltrim(pack('N', $length), "\x00");
		return chr(0x80 | strlen($bytes)).$bytes;
	}

	/**
	 * The RFC 7638 thumbprint of an Ed25519 JWK - Web Bot Auth's keyid.
	 *
	 * @param array $jwk
	 * @return string base64url
	 */
	public static function thumbprint(array $jwk) {
		if (isset($jwk['kty']) && $jwk['kty'] === 'OKP') {
			$json = '{"crv":"'.$jwk['crv'].'","kty":"OKP","x":"'.$jwk['x'].'"}';
		}
		elseif (isset($jwk['kty']) && $jwk['kty'] === 'EC') {
			$json = '{"crv":"'.$jwk['crv'].'","kty":"EC","x":"'.$jwk['x'].'","y":"'.$jwk['y'].'"}';
		}
		elseif (isset($jwk['kty']) && $jwk['kty'] === 'RSA') {
			$json = '{"e":"'.$jwk['e'].'","kty":"RSA","n":"'.$jwk['n'].'"}';
		}
		else {
			return '';
		}
		return rtrim(strtr(base64_encode(hash('sha256', $json, true)), '+/', '-_'), '=');
	}

	// ---------------------------------------------------------------------------------------------
	// Keys
	// ---------------------------------------------------------------------------------------------

	/**
	 * The key with this id: in the directory the request named (when it is https), else in the
	 * directories the store trusts.
	 *
	 * @param string $keyId
	 * @param string $namedDirectory
	 * @return array|null {jwk, url, trusted}
	 */
	protected static function findKey($keyId, $namedDirectory) {

		$trusted = self::getTrustedDirectories();
		$candidates = array();

		if ($namedDirectory !== '') {
			if (!self::isTrusted($namedDirectory, $trusted)) {
				return null;
			}
			// A directory given as an origin is looked up at its well-known path.
			$candidates[] = preg_match('#^https://[^/]+/?$#i', $namedDirectory) ? rtrim($namedDirectory, '/').'/.well-known/http-message-signatures-directory' : $namedDirectory;
		}

		foreach ($trusted as $url) {
			$candidates[] = $url;
		}

		// The cached copies first; then, for a key id none of them has, fresh ones (keys are rotated).
		foreach (array(false, true) as $fresh) {

			foreach (array_unique($candidates) as $url) {

				// A key store with one address per key.
				$url = str_replace(array('{keyid}', '{keyId}'), rawurlencode($keyId), $url);

				foreach (self::getKeys($url, $fresh) as $jwk) {

					$kid = isset($jwk['kid']) ? (string) $jwk['kid'] : '';

					if ($kid === $keyId || ($keyId !== '' && self::thumbprint($jwk) === $keyId)) {
						return array('jwk' => $jwk, 'url' => $url, 'trusted' => self::isTrusted($url, $trusted));
					}
				}
			}
		}

		return null;
	}

	protected static function isTrusted($url, array $trusted) {
		if (!preg_match('#^https://#i', (string) $url)) {
			return false;
		}
		foreach ($trusted as $entry) {
			if ($url === $entry || self::host($url) === self::host($entry)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The keys (JWK arrays) of one directory, cached for an hour.
	 *
	 * @param string $url
	 * @param bool   $fresh Fetch again unless the copy is less than a minute old - for a key id the cached
	 *                      copy does not have (the agent rotated its keys). The minute keeps unknown key
	 *                      ids from making the store fetch on every request.
	 * @return array[]
	 */
	public static function getKeys($url, $fresh = false) {

		$hash = hash('sha256', $url);
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_agent_key_directory` WHERE `url_hash` = ?", array($hash));
		$row = $db->loadObject();

		$maxAge = $fresh ? 60 : self::DIRECTORY_TTL;

		if ($row && $row->fetched_at && strtotime($row->fetched_at.' UTC') > time() - $maxAge) {
			$keys = json_decode((string) $row->keys_json, true);
			return is_array($keys) ? $keys : array();
		}

		$keys = array();
		$error = null;

		try {
			$handle = curl_init();
			if (!preg_match('#^https://#i', $url)) {
				throw new Exception('Key directories must be https.');
			}
			curl_setopt_array($handle, array(
				CURLOPT_URL            => $url,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_CONNECTTIMEOUT => 3,
				CURLOPT_TIMEOUT        => 5,
				CURLOPT_FOLLOWLOCATION => false,
				CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
				CURLOPT_HTTPHEADER     => array('Accept: application/http-message-signatures-directory+json, application/json'),
			));
			$body = curl_exec($handle);
			$status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
			curl_close($handle);

			$data = ($body !== false && $status === 200) ? json_decode((string) $body, true) : null;

			if (is_array($data) && isset($data['keys']) && is_array($data['keys'])) {
				$keys = array_slice(array_values(array_filter($data['keys'], 'is_array')), 0, 50);
			}
			elseif (is_array($data) && isset($data['kty'])) {
				$keys = array($data);
			}
			else {
				$error = 'HTTP '.$status;
			}
		}
		catch (Throwable $e) {
			$error = $e->getMessage();
		}

		$db->setPreparedQuery("REPLACE INTO `#__cbx_agent_key_directory` (`url_hash`, `url`, `keys_json`, `fetched_at`, `last_error`) VALUES (?, ?, ?, ?, ?)",
			array($hash, mb_substr($url, 0, 1000), json_encode($keys, JSON_UNESCAPED_SLASHES), gmdate('Y-m-d H:i:s'), $error !== null ? mb_substr($error, 0, 500) : null));
		$db->query();

		return $keys;
	}

	/**
	 * Records a nonce; false when it was seen before (a replay).
	 */
	protected static function useNonce($nonce, $keyId, $validUntil) {

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("DELETE FROM `#__cbx_agent_signature_nonce` WHERE `valid_until` < ?", array(gmdate('Y-m-d H:i:s', time() - self::CLOCK_SKEW)));
		$db->query();

		$db->setPreparedQuery("INSERT IGNORE INTO `#__cbx_agent_signature_nonce` (`nonce_hash`, `seen_at`, `valid_until`) VALUES (?, ?, ?)",
			array(hash('sha256', $keyId.'|'.$nonce), gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s', (int) $validUntil + self::CLOCK_SKEW)));
		$db->query();

		return ((int) $db->getAffectedRows() > 0);
	}

	// ---------------------------------------------------------------------------------------------
	// Structured fields (RFC 8941), as much as these headers use
	// ---------------------------------------------------------------------------------------------

	/**
	 * A dictionary header split into its members: label => the member's text as sent.
	 *
	 * @param string $value
	 * @return array
	 */
	public static function parseDictionary($value) {

		$out = array();
		$value = (string) $value;
		$length = strlen($value);
		$i = 0;

		while ($i < $length) {

			while ($i < $length && ($value[$i] === ' ' || $value[$i] === ',' || $value[$i] === "\t")) {
				$i++;
			}

			if ($i >= $length) {
				break;
			}

			$eq = strpos($value, '=', $i);
			if ($eq === false) {
				break;
			}

			$name = trim(substr($value, $i, $eq - $i));
			$i = $eq + 1;
			$start = $i;
			$depth = 0;
			$inString = false;

			while ($i < $length) {
				$c = $value[$i];
				if ($inString) {
					if ($c === '\\') { $i += 2; continue; }
					if ($c === '"') { $inString = false; }
				}
				elseif ($c === '"') { $inString = true; }
				elseif ($c === '(') { $depth++; }
				elseif ($c === ')') { $depth--; }
				elseif ($c === ',' && $depth === 0) { break; }
				$i++;
			}

			if ($name !== '') {
				$out[$name] = trim(substr($value, $start, $i - $start));
			}
		}

		return $out;
	}

	/**
	 * An inner list with parameters: ("@authority" "@path");created=1;keyid="k".
	 *
	 * @param string $member
	 * @return array|null components (string[]), params (name => value), raw (the member as sent)
	 */
	public static function parseInnerList($member) {

		$member = trim((string) $member);

		if ($member === '' || $member[0] !== '(') {
			return null;
		}

		$close = strpos($member, ')');
		if ($close === false) {
			return null;
		}

		preg_match_all('/"([^"]*)"((?:;[a-zA-Z0-9_\-\*]+(?:=(?:"[^"]*"|[^\s;)"]*))?)*)/', substr($member, 1, $close - 1), $m);
		$components = array_map('strtolower', $m[1]);
		$componentParams = $m[2];

		$params = array();
		$rest = substr($member, $close + 1);

		if (preg_match_all('/;\s*([a-zA-Z0-9_\-\*]+)(?:=("(?:[^"\\\\]|\\\\.)*"|[^;]*))?/', $rest, $pm, PREG_SET_ORDER)) {
			foreach ($pm as $p) {
				$v = isset($p[2]) ? trim($p[2]) : '';
				if ($v !== '' && $v[0] === '"') {
					$v = stripcslashes(substr($v, 1, -1));
				}
				// Visa's sample agent writes keyId; RFC 9421 names it keyid.
				$params[strtolower($p[1])] = $v;
			}
		}

		return array('components' => $components, 'componentParams' => $componentParams, 'params' => $params, 'raw' => $member);
	}

	/** A byte sequence member (:base64:) as raw bytes; null when it is not one. */
	public static function byteSequence($member) {
		$member = trim((string) $member);
		if (strlen($member) < 2 || $member[0] !== ':' || substr($member, -1) !== ':') {
			return null;
		}
		$bytes = base64_decode(substr($member, 1, -1), true);
		return ($bytes === false) ? null : $bytes;
	}

	public static function base64url($value) {
		$value = strtr((string) $value, '-_', '+/');
		$pad = strlen($value) % 4;
		if ($pad) {
			$value .= str_repeat('=', 4 - $pad);
		}
		$bytes = base64_decode($value, true);
		return ($bytes === false) ? '' : $bytes;
	}

	protected static function host($url) {
		$host = parse_url((string) $url, PHP_URL_HOST);
		return $host ? strtolower($host) : (string) $url;
	}

	/**
	 * Which programme a tag belongs to. Compared without case (Mastercard's guide writes Agent-pay-auth).
	 *
	 * @param string $tag lower case
	 * @param bool   $hasSignatureAgent
	 * @return string visa_tap | mastercard_agent_pay | web_bot_auth | http_signature
	 */
	public static function schemeOf($tag, $hasSignatureAgent = false) {
		if ($tag === 'agent-browser-auth' || $tag === 'agent-payer-auth') {
			return 'visa_tap';
		}
		if ($tag === 'agent-pay-auth') {
			return 'mastercard_agent_pay';
		}
		if ($tag === 'web-bot-auth' || $hasSignatureAgent) {
			return 'web_bot_auth';
		}
		return 'http_signature';
	}

	/**
	 * The directory URL in a Signature-Agent header: the member of the signature's label in the
	 * dictionary form (draft -01), the first member when that label is absent, or the bare string of
	 * the older form. A member's parameters (UCP's ;type=jwks_uri) are left off.
	 *
	 * @param string $value
	 * @param string $label
	 * @return string '' when there is no https address
	 */
	public static function directoryFromHeader($value, $label = '') {

		$value = trim((string) $value);

		if ($value === '') {
			return '';
		}

		if ($value[0] === '"') {
			$member = $value;
		}
		else {
			$members = self::parseDictionary($value);
			$member = ($label !== '' && isset($members[$label])) ? $members[$label] : (string) reset($members);
		}

		if (preg_match('/^"([^"]*)"/', trim((string) $member), $m)) {
			$url = $m[1];
		}
		else {
			$url = trim((string) $member);
		}

		return preg_match('#^https://#i', $url) ? $url : '';
	}

	/** RFC 9530: sha-256 (or sha-512) of the raw body. */
	protected static function digestMatches($header) {
		$body = (string) file_get_contents('php://input');
		$members = self::parseDictionary($header);
		foreach (array('sha-256' => 'sha256', 'sha-512' => 'sha512') as $name => $algo) {
			if (isset($members[$name])) {
				$expected = self::byteSequence($members[$name]);
				return ($expected !== null && hash_equals($expected, hash($algo, $body, true)));
			}
		}
		return false;
	}

	/**
	 * ECDSA P-256 / SHA-256 with the signature as raw r||s (RFC 9421, UCP, JWS ES256).
	 *
	 * @param string $message
	 * @param string $signature 64 bytes
	 * @param array  $jwk EC P-256
	 * @return bool
	 */
	public static function verifyEs256($message, $signature, array $jwk) {

		if (strlen($signature) !== 64 || empty($jwk['x']) || empty($jwk['y'])) {
			return false;
		}

		$pem = self::ecPem(self::base64url((string) $jwk['x']), self::base64url((string) $jwk['y']));

		return (openssl_verify($message, self::rawToDer($signature), $pem, OPENSSL_ALGO_SHA256) === 1);
	}

	/** A PEM public key from P-256 coordinates (32 bytes each). */
	public static function ecPem($x, $y) {
		$spki = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200')."\x04".str_pad($x, 32, "\x00", STR_PAD_LEFT).str_pad($y, 32, "\x00", STR_PAD_LEFT);
		return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n")."-----END PUBLIC KEY-----\n";
	}

	/** ECDSA raw r||s to DER. */
	public static function rawToDer($raw) {
		$half = (int) (strlen($raw) / 2);
		$int = function ($bytes) {
			$bytes = ltrim($bytes, "\x00");
			if ($bytes === '' || ord($bytes[0]) > 0x7f) {
				$bytes = "\x00".$bytes;
			}
			return "\x02".self::derLength(strlen($bytes)).$bytes;
		};
		$seq = $int(substr($raw, 0, $half)).$int(substr($raw, $half));
		return "\x30".self::derLength(strlen($seq)).$seq;
	}

	/** ECDSA DER to raw r||s of $size bytes per number. */
	public static function derToRaw($der, $size = 32) {
		$offset = 2 + ((ord($der[1]) & 0x80) ? (ord($der[1]) & 0x7f) : 0);
		$out = '';
		for ($i = 0; $i < 2; $i++) {
			$length = ord($der[$offset + 1]);
			$bytes = ltrim(substr($der, $offset + 2, $length), "\x00");
			$out .= str_pad($bytes, $size, "\x00", STR_PAD_LEFT);
			$offset += 2 + $length;
		}
		return $out;
	}

	// ---------------------------------------------------------------------------------------------
	// The request
	// ---------------------------------------------------------------------------------------------

	protected static function header($name) {
		return KRequest::getHeader($name);
	}

	protected static function method() {
		return isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET';
	}

	protected static function authority() {
		$host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';
		$host = strtolower($host);
		// A default port is not part of @authority.
		return preg_replace('/:(443|80)$/', '', $host);
	}

	protected static function path() {
		$uri = KRequest::getServer('REQUEST_URI', '/');
		$path = parse_url($uri, PHP_URL_PATH);
		return ($path === null || $path === false || $path === '') ? '/' : $path;
	}

	/** Every request header, lower-case names. */
	protected static function collectHeaders() {
		$out = array();
		foreach (array_keys($_SERVER) as $key) {
			if (strpos($key, 'HTTP_') === 0) {
				$out[strtolower(str_replace('_', '-', substr($key, 5)))] = KRequest::getServer($key);
			}
		}
		if (isset($_SERVER['CONTENT_TYPE'])) {
			$out['content-type'] = KRequest::getServer('CONTENT_TYPE');
		}
		if (isset($_SERVER['CONTENT_LENGTH'])) {
			$out['content-length'] = (string) $_SERVER['CONTENT_LENGTH'];
		}
		return $out;
	}

}
