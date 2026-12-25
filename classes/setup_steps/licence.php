<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Your licence: the key, checked with the licence server on saving. A store with a working key sees it as done
 * ("Stored – ends in …") and may replace it.
 *
 * The key goes where the licence screen puts it (config.product_key), and the entitlement is pulled at once - the
 * licence screen's own way (ConfigboxLicense::checkNow('key_changed')). A key the server refuses is reported under the
 * field and the step stays open; the key stays stored, as on the licence screen, so the dashboard shows the same.
 *
 * The step is required, yet never a dead end: "Try again later" (or "Enter the key later" without a key) goes to the next
 * step without storing anything (laterLabel) - the step stays open and counts against "ready to sell".
 */
class ConfigboxSetupStepLicence extends ConfigboxSetupStep {

	/** The states of ConfigboxLicense::getState() a store can sell with. */
	const WORKING_STATES = array('not_live', 'active', 'expiring', 'expired_grace');

	public function getDefinition() {
		return array(
			'phase' => 'store',
			'position' => 20,
			'required' => true,
			'features' => array(ConfigboxSetupAssistant::EVERY_STORE),
			'title' => KText::_('SETUP_STEP_LICENCE_TITLE', 'Licence'),
			'intro' => KText::_('SETUP_STEP_LICENCE_INTRO_SHORT', 'Your licence decides which add-ons you can use.'),
			'about' => KText::_('SETUP_STEP_LICENCE_ABOUT', 'The key is checked with the CBX licence server for this website’s address. A demo licence works like a full one for its time; add-ons you have not ordered say that they are not in your licence, with a free trial where there is one.'),
			'skip' => '',
			'help' => 'your-licence',
			// Required, so no "Set up later" - but no dead end either when the licence server does not answer or the key
			// is not at hand: a link to the next step. Nothing is stored; the step stays open and the store cannot sell.
			'laterLabel' => self::serverDidNotAnswer() ? KText::_('SETUP_STEP_LICENCE_TRY_LATER', 'Try again later') : KText::_('SETUP_STEP_LICENCE_ENTER_LATER', 'Enter the key later'),
			// A key refused on the page (the server did not answer, or said no): the way on is to try again later
			'laterLabelRefused' => KText::_('SETUP_STEP_LICENCE_TRY_LATER', 'Try again later'),
		);
	}

	/**
	 * @return bool Whether a stored key could not be checked because the licence server did not answer
	 */
	protected static function serverDidNotAnswer() {
		return (self::getKey() !== '' && in_array(ConfigboxLicense::getState(), array('unchecked', 'check_failing'), true));
	}

	public function isDoneFromData() {
		return (self::getKey() !== '' && in_array(ConfigboxLicense::getState(), self::WORKING_STATES, true));
	}

	public function getMissing() {
		if (self::getKey() === '') {
			return array(array('title' => KText::_('SETUP_STEP_LICENCE_MISSING_KEY', 'The licence key'), 'problem' => '', 'field' => 'license_key'));
		}
		if (!$this->isDoneFromData()) {
			return array(array('title' => KText::_('SETUP_STEP_LICENCE_MISSING_WORKING', 'A key that works for this website'), 'problem' => self::getStateText(), 'field' => 'license_key'));
		}
		return array();
	}

	public function getSummary() {
		if (self::getKey() === '') {
			return array();
		}
		$line = str_replace('{ending}', ConfigboxLicense::getKeyEnding(), KText::_('SETUP_STEP_LICENCE_STORED', 'Stored – ends in …{ending}'));
		$end = self::getTermEnd();
		if ($end !== '') {
			$line .= ' · '.str_replace('{date}', ConfigboxLicense::formatDate($end), KText::_('SETUP_STEP_LICENCE_VALID_UNTIL', 'valid until {date}'));
		}
		return array($line);
	}

	public function prepare($view) {
		$view->stepData = array(
			'hasKey' => (self::getKey() !== ''),
			'keyEnding' => ConfigboxLicense::getKeyEnding(),
			'works' => (bool) $this->isDoneFromData(),
			'isDemo' => self::isDemo(),
			'termEnd' => (self::getTermEnd() !== '') ? ConfigboxLicense::formatDate(self::getTermEnd()) : '',
			'stateText' => self::getStateText(),
			'orderUrl' => (string) ConfigboxLicense::getOrderUrl('', 'portal'),
			'termEndLong' => (self::getTermEnd() !== '') ? KenedoTimeHelper::getFormatted(strtotime(self::getTermEnd().' 12:00:00 UTC'), 'date') : '',
			'addons' => self::getAddonNames(),
			// "Start a 30-day demo instead" only where the licence server can start one (asked once, then kept)
		);
	}

	public function store() {

		$key = strtoupper(str_replace(' ', '', trim(KRequest::getString('license_key', ''))));

		// Nothing typed with a working key stored: the key is kept (Continue on a done step).
		if ($key === '' && $this->isDoneFromData()) {
			return;
		}

		if ($key === '') {
			throw $this->fieldError('license_key', KText::_('SETUP_STEP_LICENCE_KEY', 'Licence key'), KText::_('SETUP_STEP_LICENCE_ENTER_KEY', 'Enter the licence key from your CBX account.'));
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__configbox_config` LIMIT 1");
		if (!$db->loadResult()) {
			$db->setQuery("INSERT INTO `#__configbox_config` (`id`) VALUES (1)");
			$db->query();
		}
		$db->setPreparedQuery("UPDATE `#__configbox_config` SET `product_key` = :key WHERE `id` = 1", array('key' => $key));
		$db->query();

		ConfigboxLicense::flushCache();
		if (ConfigboxLicense::getServerUrl() !== '') {
			ConfigboxLicense::checkNow('key_changed');
			ConfigboxLicense::flushCache();
		}

		if (!$this->isDoneFromData()) {
			throw $this->fieldError('license_key', KText::_('SETUP_STEP_LICENCE_KEY', 'Licence key'), self::getStateText());
		}
	}

	/**
	 * @return string[] The names of the add-ons the licence includes, in the order of the price list
	 */
	protected static function getAddonNames() {
		$names = array();
		foreach (array(ConfigboxLicense::ADDON_PORTAL, ConfigboxLicense::ADDON_AI, ConfigboxLicense::ADDON_BOM) as $addon) {
			if (ConfigboxLicense::has($addon)) {
				$names[] = ConfigboxLicense::getAddonName($addon);
			}
		}
		return $names;
	}

	/**
	 * @return string The stored key ('' for none)
	 */
	protected static function getKey() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `product_key` FROM `#__configbox_config` LIMIT 1");
		return trim((string) $db->loadResult());
	}

	/**
	 * @return string Y-m-d of the licence's end, '' where it renews or is unknown
	 */
	protected static function getTermEnd() {
		$entitlement = ConfigboxLicense::getEntitlement();
		return isset($entitlement['licence']['termEnd']) ? (string) $entitlement['licence']['termEnd'] : '';
	}

	/**
	 * @return bool Whether the licence is a demo (it does not renew and has an end)
	 */
	protected static function isDemo() {
		$entitlement = ConfigboxLicense::getEntitlement();
		if (isset($entitlement['licence']['kind'])) {
			return ((string) $entitlement['licence']['kind'] === 'demo');
		}
		return (self::getTermEnd() !== '' && isset($entitlement['licence']['renews']) && empty($entitlement['licence']['renews']));
	}

	/**
	 * @return string What is wrong with the stored key, in the owner's words
	 */
	protected static function getStateText() {
		switch (ConfigboxLicense::getState()) {
			case 'domain_not_licensed':
				return str_replace('{host}', ConfigboxLicense::getSiteHost(), KText::_('SETUP_STEP_LICENCE_WRONG_SITE', 'This key is for another website. Add {host} to it in your CBX account, or enter the key for this website.'));
			case 'key_unknown':
				return KText::_('SETUP_STEP_LICENCE_UNKNOWN', 'The licence server does not know this key. Check it for typing errors.');
			case 'suspended':
				return KText::_('SETUP_STEP_LICENCE_SUSPENDED', 'This licence is suspended. Your CBX account says why.');
			case 'expired':
				return KText::_('SETUP_STEP_LICENCE_EXPIRED', 'This licence has ended. Renew it in your CBX account.');
			case 'key_not_for_cb4':
				return KText::_('SETUP_STEP_LICENCE_OLD_KEY', 'This is a key for an older CBX. Your CBX account has the key for this version.');
			case 'unchecked':
			case 'check_failing':
				return KText::_('SETUP_STEP_LICENCE_NOT_CHECKED', 'The key could not be checked yet – the licence server did not answer. Try again in a minute.');
		}
		return KText::_('SETUP_STEP_LICENCE_REFUSED', 'The licence server refused this key.');
	}

}
