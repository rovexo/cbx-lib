<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The welcome e-mail a sales partner gets: a subject and a text per active language.
 *
 * No column and no table of its own - the texts are kept in the Commerce 2 settings under
 * `partner_welcome_subject_<language tag>` and `partner_welcome_body_<language tag>`, which is
 * where ConfigboxCommerce2PartnerMail::getWelcomeText() reads them. An empty text means "send the
 * built-in one", so the built-in text shows as the input's placeholder.
 *
 * On a record the value is `array(<language tag> => array('subject' => ..., 'body' => ...))` for
 * every active language, '' where the store wrote nothing. A write takes the same shape; a
 * language (or one of its two texts) that is left out stays as it is.
 *
 * @see ConfigboxCommerce2PartnerMail
 */
class KenedoPropertyPartnerwelcometexts extends KenedoProperty {

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/partnersettings.css');
	}

	/**
	 * @return array
	 */
	public function getApiValueSchema() {
		return array(
			'type' => 'object',
			'description' => 'Language tag (e.g. en-GB) => the welcome e-mail in that language. An empty subject or body sends the built-in text.',
			'additionalProperties' => array(
				'type' => 'object',
				'properties' => array(
					'subject' => array('type' => 'string', 'description' => 'The e-mail\'s subject line. Empty sends the built-in subject.'),
					'body' => array('type' => 'string', 'description' => 'The e-mail\'s text. Empty sends the built-in text.'),
				),
			),
		);
	}

	/**
	 * The inputs post `<name>[<language tag>][subject|body]`. Nothing posted at all means "not part
	 * of this request" and leaves the texts alone.
	 *
	 * @param object $data
	 */
	function getDataFromRequest(&$data) {

		if (KRequest::getVar($this->propertyName, NULL) === NULL) {
			$data->{$this->propertyName} = NULL;
			return;
		}

		$data->{$this->propertyName} = $this->cleanTexts(KRequest::getArray($this->propertyName, array()));

	}

	function getDataKeysForBaseTable($data) {
		return array();
	}

	/**
	 * Writes the texts that differ from what is stored - saving a form untouched writes nothing.
	 *
	 * @param object $data
	 * @return bool
	 */
	function store(&$data) {

		$texts = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : NULL;
		unset($data->{$this->propertyName});

		// Not sent - or sent while the store does not work with sales partners, when the form hides
		// the field and what it posts is not a choice anybody made.
		if ($texts === NULL || ConfigboxCommerce2SettingsFields::isDormantPartnerSetting($this->propertyName)) {
			return true;
		}

		$texts = $this->cleanTexts($texts);

		foreach (array_keys(KenedoLanguageHelper::getActiveLanguages()) as $tag) {

			foreach (array('subject', 'body') as $part) {

				if (!isset($texts[$tag][$part])) {
					continue;
				}

				$key = 'partner_welcome_'.$part.'_'.$tag;

				if ($texts[$tag][$part] !== $this->normalise(ConfigboxCommerce2Settings::get($key, ''))) {
					ConfigboxCommerce2Settings::set($key, $texts[$tag][$part]);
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

		$texts = array();

		foreach (array_keys(KenedoLanguageHelper::getActiveLanguages()) as $tag) {
			$texts[$tag] = array(
				'subject' => $this->normalise(ConfigboxCommerce2Settings::get('partner_welcome_subject_'.$tag, '')),
				'body'    => $this->normalise(ConfigboxCommerce2Settings::get('partner_welcome_body_'.$tag, '')),
			);
		}

		$data->{$this->propertyName} = $texts;

	}

	public function appendDataForPostCaching(&$data) {
		$this->appendDataForGetRecord($data);
	}

	/**
	 * @param mixed $texts
	 * @return array[] language tag => array of 'subject' and/or 'body', each trimmed
	 */
	protected function cleanTexts($texts) {

		$clean = array();

		if (is_object($texts)) {
			$texts = get_object_vars($texts);
		}

		if (!is_array($texts)) {
			return $clean;
		}

		foreach ($texts as $tag => $text) {

			if (is_object($text)) {
				$text = get_object_vars($text);
			}

			if (!is_array($text)) {
				continue;
			}

			foreach (array('subject', 'body') as $part) {
				if (isset($text[$part]) && is_scalar($text[$part])) {
					$clean[(string) $tag][$part] = $this->normalise($text[$part]);
				}
			}

		}

		return $clean;

	}

	/**
	 * A browser posts a textarea's line breaks as CRLF whatever they were; one spelling, or an
	 * untouched text would count as changed.
	 *
	 * @param mixed $text
	 * @return string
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
