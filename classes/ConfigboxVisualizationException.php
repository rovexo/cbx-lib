<?php
defined('CB_VALID_ENTRY') or die();

/**
 * There is no picture of a configuration. The message is for the store's staff (log, "Try it"); customers see a neutral
 * sentence.
 *
 * An OUTAGE is a renderer that cannot work at the moment, whatever the configuration (no connection, a time-out, a
 * server error): it is not asked again for ConfigboxVisualization::PAUSE_SECONDS, so that nobody waits for it on every
 * selection. Anything else concerns this configuration only.
 */
class ConfigboxVisualizationException extends Exception {

	/** @var bool */
	protected $isOutage;

	/**
	 * @param string $message
	 * @param bool $isOutage
	 */
	public function __construct($message, $isOutage = false) {
		parent::__construct((string) $message);
		$this->isOutage = (bool) $isOutage;
	}

	/**
	 * @return bool
	 */
	public function isOutage() {
		return $this->isOutage;
	}

}
