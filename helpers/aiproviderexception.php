<?php
defined('CB_VALID_ENTRY') or die();

/**
 * An AI request that failed at the provider (ConfigboxAiGateway). The message is safe for visitors, like every message of
 * the gateway; what the error log has in full is here in short.
 */
class ConfigboxAiProviderException extends Exception {

	/** @var bool The store or the provider is the reason, not this request: an outage, a rate limit, a key that is rejected or not paid for. */
	protected $isOutage = false;

	/** @var string e.g. "Anthropic, HTTP 529" */
	protected $reason = '';

	/**
	 * @param string $message
	 * @param string $reason
	 * @param bool   $isOutage
	 */
	public function __construct($message, $reason = '', $isOutage = false) {
		parent::__construct($message);
		$this->reason = (string) $reason;
		$this->isOutage = (bool) $isOutage;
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

}
