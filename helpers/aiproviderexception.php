<?php
defined('CB_VALID_ENTRY') or die();

/**
 * An AI request that failed at the provider (ConfigboxAiGateway). The message is safe for visitors, like every message of
 * the gateway; what the error log has in full is here in short.
 *
 * WHAT WENT WRONG IS THE KIND, NOT THE REASON. The reason is a short text for people ("Anthropic, HTTP 529"); a caller
 * that decides something - the back-office panel's "key refused" card against its "not answering" card - reads getKind().
 * Reading the reason for that once took an unreachable provider (reason: the bare provider name) for a refused key.
 */
class ConfigboxAiProviderException extends Exception {

	/** The provider refused the key (HTTP 401/403, Google's 400 for a bad key). */
	const KIND_AUTH = 'auth';

	/** There is no key for the provider. */
	const KIND_NO_KEY = 'no_key';

	/** The provider could not be reached: no connection, no answer to the connection, a name that does not resolve. */
	const KIND_UNREACHABLE = 'unreachable';

	/** Sent, but no answer in time: the provider may have worked on it. */
	const KIND_TIMEOUT = 'timeout';

	/** Too many requests (HTTP 429). */
	const KIND_RATE_LIMITED = 'rate_limited';

	/** The provider has a fault or is overloaded (HTTP 500 and above). */
	const KIND_BUSY = 'busy';

	/** Anything else: an error answer, an answer that is no JSON, a model this version does not know. */
	const KIND_OTHER = 'other';

	/** @var bool The store or the provider is the reason, not this request: an outage, a rate limit, a key that is rejected or not paid for. */
	protected $isOutage = false;

	/** @var string e.g. "Anthropic, HTTP 529" */
	protected $reason = '';

	/** @var string One of the KIND_ constants */
	protected $kind = self::KIND_OTHER;

	/**
	 * @param string $message
	 * @param string $reason
	 * @param bool   $isOutage
	 * @param string $kind One of the KIND_ constants
	 */
	public function __construct($message, $reason = '', $isOutage = false, $kind = self::KIND_OTHER) {
		parent::__construct($message);
		$this->reason = (string) $reason;
		$this->isOutage = (bool) $isOutage;
		$this->kind = ((string) $kind !== '') ? (string) $kind : self::KIND_OTHER;
	}

	/**
	 * @return bool
	 */
	public function isOutage() {
		return $this->isOutage;
	}

	/**
	 * @return string
	 */
	public function getReason() {
		return $this->reason;
	}

	/**
	 * What went wrong, one of the KIND_ constants.
	 *
	 * @return string
	 */
	public function getKind() {
		return $this->kind;
	}

	/**
	 * Whether the key is the problem - refused, or missing.
	 *
	 * @return bool
	 */
	public function isKeyProblem() {
		return in_array($this->kind, array(self::KIND_AUTH, self::KIND_NO_KEY), true);
	}

}
