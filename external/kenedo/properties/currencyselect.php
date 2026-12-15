<?php
defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyCurrencyselect — one of the store's currencies, by id (an `int unsigned` FK to
 * #__configbox_currencies).
 *
 * Offers the ENABLED currencies as "EUR - Euro (€)". A record that already has a currency the store has
 * disabled since keeps showing it, marked "(disabled)" (ConfigboxDocumentCurrency::getChoices()).
 *
 * Definition keys of its own:
 *   - `emptyLabel`     a first choice for "none" - a preference that leaves it to the store's default
 *                      ("Store default (EUR)"); without it, a currency must be chosen.
 *   - `lockedReason`   callable($record): why the record's currency cannot be changed any more ('' when it
 *                      can). Locked, the select is shown disabled with the reason under it, and the stored
 *                      value is posted back unchanged. The model refuses a change regardless - the lock
 *                      here is what a person sees, not the guard.
 */
class KenedoPropertyCurrencyselect extends KenedoPropertyDropdown {

	/**
	 * The enabled currencies, plus every disabled one (a record may still have it - getChoices() of the
	 * template narrows it down to the record's own).
	 *
	 * @return string[]
	 */
	protected function getChoices() {

		static $all = null;

		if ($all === null) {
			$all = array();
			foreach (ConfigboxDocumentCurrency::getChoices() as $id => $label) {
				$all[$id] = $label;
			}
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `id` FROM `#__configbox_currencies` WHERE `published` <> 1");
			foreach ((array) $db->loadResultList() as $id) {
				$all += ConfigboxDocumentCurrency::getChoices((int) $id);
			}
		}

		return $all;
	}

	/**
	 * The choices a form offers for a record: enabled currencies, and the record's own if it is disabled.
	 *
	 * @param int|null $currentId
	 * @return string[]
	 */
	public function getFormChoices($currentId) {
		return ConfigboxDocumentCurrency::getChoices($currentId ? (int) $currentId : null);
	}

	/**
	 * @param object $record
	 * @return string Why the record's currency cannot be changed, '' when it can
	 */
	public function getLockedReason($record) {
		$callback = $this->getPropertyDefinition('lockedReason');
		if ($callback && is_callable($callback) && !empty($record->id)) {
			return (string) call_user_func($callback, $record);
		}
		return '';
	}

	/**
	 * An enabled currency, or the one the record already has (a currency disabled since stays, it cannot
	 * be chosen anew), or none.
	 */
	function check($data) {

		if (!KenedoProperty::check($data)) {
			return false;
		}

		$value = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : null;
		if ($value === null || $value === '' || (int) $value === 0) {
			return true;
		}

		if (ConfigboxDocumentCurrency::getEnabled((int) $value)) {
			return true;
		}

		if (!empty($data->id)) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `".$this->propertyName."` FROM `".$this->model->getTableName()."` WHERE `id` = :id", array('id' => (int) $data->id));
			if ((int) $db->loadResult() === (int) $value) {
				return true;
			}
		}

		throw KenedoValidationException::forProperty($this, sprintf(KText::_('CURRENCY_NOT_ENABLED', 'The currency %s is not one of the store\'s enabled currencies.'), (string) $value));
	}

	function getDataFromRequest(&$data) {
		$value = KRequest::getInt($this->propertyName, 0);
		$data->{$this->propertyName} = $value ? $value : null;
	}

	/**
	 * No currency is NULL, never '' or 0 (an int FK column): a record made in code (an empty record filled
	 * in by a service) brings '' for a field nobody set.
	 */
	function prepareForStorage(&$data) {
		if (property_exists($data, $this->propertyName)) {
			$value = $data->{$this->propertyName};
			$data->{$this->propertyName} = ($value === null || $value === '' || (int) $value === 0) ? null : (int) $value;
		}
		return true;
	}

	public function getDefaultNullable() {
		return true;
	}

	public function getDefaultDataType() {
		return 'int unsigned';
	}

}
