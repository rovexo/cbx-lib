<?php
defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyPhone - a phone or fax number, stored as one text with its country code first:
 * "+43 1 555 0116" (ConfigboxPhoneHelper).
 *
 * The form shows the country code to choose and the number in one frame (ConfigboxPhoneHelper::renderField(),
 * the storefront's forms use the same one). A number saved without its country code gets the one of
 * `countryField`; where the record has no country, `countryFinder` is asked. Text that is no number is stored as
 * it was typed. Only `required` (an empty field) and `maxLength` (a text longer than the column) refuse.
 *
 * Definition settings on top of the shared ones:
 *
 * | Setting | |
 * |---|---|
 * | `countryField` | the model's field with the country the number belongs to (an ISO code or a country id). 'store': the number is the store's own. |
 * | `countryFinder` | callable($record): ISO code or '' - asked when a number has no code and `countryField` says no country. |
 * | `maxLength` | how many characters the column takes, where it has fewer than 255. A longer text is refused; a country code that would not fit is left out. |
 *
 * @see docs/technical/property-types/phone.md
 */
class KenedoPropertyPhone extends KenedoProperty {

	/** What the list filter sends (or its text in the page's language) for "Without country code". */
	const FILTER_WITHOUT_CODE = 'without-code';

	function getJsInitCallsEach() {
		return array('configbox/phonefield::initEach');
	}

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/kenedo/external/tom-select-2.6.2/css/tom-select.bootstrap5.css');
	}

	function prepareForStorage(&$data) {

		// Not sent, or no value: nothing to write differently
		if (!isset($data->{$this->propertyName}) || $data->{$this->propertyName} === '') {
			return true;
		}

		$value = $data->{$this->propertyName};
		$country = $this->getCountryCode($data);

		if ($country === '' && ConfigboxPhoneHelper::needsCountryCode($value)) {
			$finder = $this->getPropertyDefinition('countryFinder');
			$country = ($finder && is_callable($finder)) ? (string) call_user_func($finder, $data) : '';
		}

		$number = ConfigboxPhoneHelper::normalize($value, $country);
		$maxLength = (int) $this->getPropertyDefinition('maxLength', 0);

		// No room for the country code: the text stays as it is, as in the upgrade of stored numbers
		if ($maxLength === 0 || mb_strlen($number) <= $maxLength) {
			$data->{$this->propertyName} = $number;
		}

		return true;
	}

	function check($data) {

		$maxLength = (int) $this->getPropertyDefinition('maxLength', 0);

		if ($maxLength > 0 && isset($data->{$this->propertyName}) && mb_strlen((string) $data->{$this->propertyName}) > $maxLength) {
			throw KenedoValidationException::forProperty($this, sprintf(KText::_('PHONE_TOO_LONG', '%1$s: please enter no more than %2$s characters.'), $this->getPropertyDefinition('label', $this->propertyName), $maxLength));
		}

		return parent::check($data);
	}

	/**
	 * The country the record itself says.
	 *
	 * @param object|null $data The record
	 * @return string ISO code, '' when it says none
	 */
	public function getCountryCode($data) {

		$field = (string) $this->getPropertyDefinition('countryField', '');

		if ($field === '') {
			return '';
		}

		if ($field === 'store') {
			return ConfigboxPhoneHelper::getStoreCountryCode();
		}

		// A name nothing has would leave numbers without their code and nobody the wiser
		if (!isset($this->model->getProperties()[$field])) {
			KLog::log('Property "'.$this->propertyName.'" of model "'.get_class($this->model).'": countryField names "'.$field.'", which the model does not have. Use the name of the country property, or \'store\'.', 'error');
			return '';
		}

		$country = isset($data->{$field}) ? (string) $data->{$field} : '';

		if (ctype_digit($country)) {
			$country = ((int) $country) ? (string) ConfigboxCountryHelper::getCountry2Code((int) $country) : '';
		}

		return strtoupper($country);
	}

	/**
	 * The stored text, escaped (see KenedoProperty::getTextCellContent()).
	 *
	 * @inheritDoc
	 */
	function getCellContentInListingTable($record) {
		return $this->getTextCellContent($record);
	}

	function getOutputValueFromRecordData($record) {
		return isset($record->{$this->propertyName}) ? (string) $record->{$this->propertyName} : '';
	}

	/** What an API client has to know about the value, after what the field itself says. */
	function getApiDescription() {
		$description = rtrim(parent::getApiDescription());
		return ltrim($description.' A phone number with its country code first, e.g. `+43 1 555 0116`. A number sent without one gets the code of the record\'s country, where that is known.');
	}

	/**
	 * Finds a number however it is typed: "0664 123", "+43664123" and "664123" all find "+43 664 123 45 67".
	 * A text with letters is looked for as it is (a note behind a number). An array finds exact values.
	 *
	 * @inheritDoc
	 */
	public function getWheres($filters) {

		$db = KenedoPlatform::getDb();
		$col = '`'.$this->getTableAlias().'`.`'.$this->getTableColumnName().'`';

		// The stored digits alone. REPLACE, because MySQL 5.7 has no REGEXP_REPLACE
		$digitsOf = $col;
		foreach (array(' ', '+', '-', '/', '.', '(', ')') as $character) {
			$digitsOf = "REPLACE(".$digitsOf.", '".$character."', '')";
		}

		$wheres = array();

		foreach ($filters as $filterName => $value) {

			if (!$this->filterNameApplies($filterName)) {
				continue;
			}

			if (is_array($value)) {
				$values = array_map(function($one) use ($db) { return "'".$db->getEscaped((string) $one)."'"; }, $value);
				$wheres[] = $col." IN (".($values ? implode(',', $values) : 'NULL').")";
				continue;
			}

			$value = trim((string) $value);

			if ($value === static::FILTER_WITHOUT_CODE || $value === static::getWithoutCodeLabel()) {
				$wheres[] = "(".$col." REGEXP '[0-9]{3}' AND ".$col." NOT LIKE '+%')";
				continue;
			}

			$digits = (string) preg_replace('/\D/', '', $value);

			if ($digits === '' || !preg_match('~^[0-9 ()+\-./]+$~', $value)) {
				$wheres[] = $col." LIKE '%".$db->getEscaped($value)."%'";
				continue;
			}

			$parts = ConfigboxPhoneHelper::parse($value, ConfigboxPhoneHelper::getStoreCountryCode());
			$national = $parts ? (string) preg_replace('/\D/', '', $parts['national']) : '';
			$isInternational = preg_match('/^\s*\(?(\+|00)/', $value);
			$alternatives = array();

			if ($isInternational) {
				// From the country code on; a number stored without one is found by the rest
				$alternatives[] = "(".$col." LIKE '+%' AND ".$digitsOf." LIKE '".($parts ? $parts['dial'].$national : ltrim($digits, '0'))."%')";
				if ($national !== '') {
					$alternatives[] = "(".$col." NOT LIKE '+%' AND ".$digitsOf." LIKE '%".$national."%')";
				}
			}
			else {
				$alternatives[] = $digitsOf." LIKE '%".$digits."%'";
				// Without the 0 (or 06, 8) dialled within a country, which no stored number has
				foreach (array_unique(array_filter(array(ltrim($digits, '0'), $national))) as $number) {
					$alternatives[] = $digitsOf." LIKE '%".$number."%'";
				}
			}

			$wheres[] = '('.implode(' OR ', array_unique($alternatives)).')';
		}

		return $wheres;
	}

	/** @return string */
	protected static function getWithoutCodeLabel() {
		return KText::_('PHONE_FILTER_WITHOUT_CODE', 'Without country code');
	}

	/** The search box offers "Without country code" as a suggestion: the numbers somebody has to look at. */
	public function getFilterInput(KenedoView $view, $filters) {

		$html = parent::getFilterInput($view, $filters);

		if ($html === '' || $this->getPropertyDefinition('addSearchBox') != true) {
			return $html;
		}

		$listId = uniqid('cb-phone-filter-');
		$html = preg_replace('/<input\b/', '<input list="'.$listId.'"', $html, 1);

		return $html.'<datalist id="'.$listId.'"><option value="'.hsc(static::getWithoutCodeLabel()).'"></option></datalist>';
	}

	protected function getPossibleFilterValues() {
		return array(
			'all' => static::getFilterAllOptionLabel($this->getListLabel()),
			static::FILTER_WITHOUT_CODE => static::getWithoutCodeLabel(),
		);
	}

}
