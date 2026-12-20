<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The e-mails of Commerce orders (ConfigboxCommerce2OrderMail): per kind a switch, and a subject and a text per
 * active language.
 *
 * No column - kept in the Commerce 2 settings under `order_mail_<kind>` ('0' = off; a kind never set is on),
 * `order_mail_<kind>_subject_<tag>` and `order_mail_<kind>_text_<tag>`. An empty text means "send the built-in
 * one", so the built-in text shows as the input's placeholder.
 *
 * On a record: `array(<kind> => array('enabled' => '1'|'0', 'texts' => array(<tag> => array('subject' => ...,
 * 'text' => ...))))`. A write takes the same shape; what is left out stays as it is.
 *
 * @see ConfigboxCommerce2OrderMail
 */
class KenedoPropertyOrdermails extends KenedoProperty {

	function getJsInitCallsOnce() {
		return array('configbox/properties/orderMails::initOnce');
	}

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/partnersettings.css');
	}

	/**
	 * @return array
	 */
	public function getApiValueSchema() {
		return array(
			'type' => 'object',
			'description' => 'Kind of e-mail => its switch and texts.',
			'additionalProperties' => array(
				'type' => 'object',
				'properties' => array(
					'enabled' => array('type' => 'string', 'enum' => array('0', '1'), 'description' => '1: the e-mail is sent, 0: it is not.'),
					'texts' => array(
						'type' => 'object',
						'description' => 'Language tag (e.g. en-GB) => subject and text. Empty sends the built-in one.',
						'additionalProperties' => array(
							'type' => 'object',
							'properties' => array(
								'subject' => array('type' => 'string', 'description' => 'The subject line. Empty sends the built-in subject.'),
								'text' => array('type' => 'string', 'description' => 'What the mail says under its heading. Empty sends the built-in text.'),
							),
						),
					),
				),
			),
		);
	}

	/**
	 * The form posts `<name>[<kind>][enabled]` (a hidden 0 before the checkbox) and
	 * `<name>[<kind>][texts][<tag>][subject|text]`. Nothing posted leaves everything alone.
	 *
	 * @param object $data
	 */
	function getDataFromRequest(&$data) {

		if (KRequest::getVar($this->propertyName, NULL) === NULL) {
			$data->{$this->propertyName} = NULL;
			return;
		}

		$data->{$this->propertyName} = $this->clean(KRequest::getArray($this->propertyName, array()));
	}

	function getDataKeysForBaseTable($data) {
		return array();
	}

	/**
	 * Writes what differs from what is stored - saving a form untouched writes nothing.
	 *
	 * @param object $data
	 * @return bool
	 */
	function store(&$data) {

		$value = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : NULL;
		unset($data->{$this->propertyName});

		if ($value === NULL) {
			return true;
		}

		$value = $this->clean($value);
		$tags = array_keys(KenedoLanguageHelper::getActiveLanguages());

		foreach ($value as $kind => $entry) {

			if (isset($entry['enabled'])) {
				$key = 'order_mail_'.$kind;
				$now = ConfigboxCommerce2OrderMail::isEnabled($kind) ? '1' : '0';
				if ($entry['enabled'] !== $now) {
					ConfigboxCommerce2Settings::set($key, $entry['enabled']);
				}
			}

			foreach ($tags as $tag) {
				foreach (array('subject', 'text') as $part) {
					if (!isset($entry['texts'][$tag][$part])) {
						continue;
					}
					$key = 'order_mail_'.$kind.'_'.$part.'_'.$tag;
					if ($entry['texts'][$tag][$part] !== $this->normalise(ConfigboxCommerce2Settings::get($key, ''))) {
						ConfigboxCommerce2Settings::set($key, $entry['texts'][$tag][$part]);
					}
				}
			}
		}

		return true;
	}

	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {
		return array();
	}

	public function getWheres($filters) {
		return array();
	}

	public function appendDataForGetRecord(&$data) {

		$value = array();
		$tags = array_keys(KenedoLanguageHelper::getActiveLanguages());

		foreach (array_keys(ConfigboxCommerce2OrderMail::getKinds()) as $kind) {
			$texts = array();
			foreach ($tags as $tag) {
				$texts[$tag] = array(
					'subject' => ConfigboxCommerce2OrderMail::getStoreText($kind, 'subject', $tag),
					'text'    => ConfigboxCommerce2OrderMail::getStoreText($kind, 'text', $tag),
				);
			}
			$value[$kind] = array('enabled' => ConfigboxCommerce2OrderMail::isEnabled($kind) ? '1' : '0', 'texts' => $texts);
		}

		$data->{$this->propertyName} = $value;
	}

	public function appendDataForPostCaching(&$data) {
		$this->appendDataForGetRecord($data);
	}

	/**
	 * @param mixed $value
	 * @return array[] Known kinds only; enabled as '0'/'1'; texts trimmed
	 */
	protected function clean($value) {

		$value = json_decode(json_encode($value), true);
		$clean = array();

		if (!is_array($value)) {
			return $clean;
		}

		$kinds = ConfigboxCommerce2OrderMail::getKinds();

		foreach ($value as $kind => $entry) {

			if (!isset($kinds[$kind]) || !is_array($entry)) {
				continue;
			}

			$clean[$kind] = array();

			if (isset($entry['enabled']) && is_scalar($entry['enabled'])) {
				$clean[$kind]['enabled'] = in_array((string) $entry['enabled'], array('1', 'true', 'on'), true) ? '1' : '0';
			}

			if (isset($entry['texts']) && is_array($entry['texts'])) {
				foreach ($entry['texts'] as $tag => $texts) {
					if (!is_array($texts)) {
						continue;
					}
					foreach (array('subject', 'text') as $part) {
						if (isset($texts[$part]) && is_scalar($texts[$part])) {
							$clean[$kind]['texts'][(string) $tag][$part] = $this->normalise($texts[$part]);
						}
					}
				}
			}
		}

		return $clean;
	}

	/**
	 * @param mixed $text
	 * @return string One spelling of line breaks, trimmed
	 */
	protected function normalise($text) {
		return trim(str_replace(array("\r\n", "\r"), "\n", (string) $text));
	}

	/**
	 * On records, not a column of the model's table.
	 * @return string
	 */
	public function getStorageKind() {
		return 'derived';
	}

}
