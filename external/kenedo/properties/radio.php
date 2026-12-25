<?php
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyRadio extends KenedoProperty {

	protected $choices;

	/** The chosen label: escaped text, as the form prints it. */
	function getCellContentInListingTable($record) {
		return $this->getTextCellContent($record);
	}

	function getOutputValueFromRecordData($record) {

		$choices = $this->getPropertyDefinition('choices', array());
		// Legacy - old name was items
		if (count($choices) == 0) {
			$choices = $this->getPropertyDefinition('radios', array());
		}

		$value = $record->{$this->propertyName};

		return (isset($choices[$value])) ? $choices[$value] : '';
	}

	protected function getPossibleFilterValues() {
		$options = array();
		$options['all'] = KenedoProperty::getFilterAllOptionLabel($this->getListLabel());

		$choices = $this->getPropertyDefinition('choices', array());
		// Legacy - old name was items
		if (count($choices) == 0) {
			$choices = $this->getPropertyDefinition('radios', array());
		}

		foreach ($choices as $key=>$value) {
			$options[$key] = $value;
		}

		return $options;
	}



	/**
	 * The fixed value set comes from the definition's 'choices' map.
	 * @return array
	 */
	/**
	 * The closed set of values this property accepts.
	 *
	 * THREE KEYS, NOT ONE. `choices` is the current spelling, but `items` (dropdown) and `radios`
	 * (radio) are long-standing legacy spellings that the property types still render from - so
	 * reading only `choices` reports "no closed set" for a field that plainly has one.
	 *
	 * That was not cosmetic. The type generator publishes this as the `enum` of both JSON schemas
	 * and as the value list in the record stubs, so a dropdown declared with `items` documented
	 * itself as an unconstrained string: product.visualization_type shipped with no enum at all, and
	 * its `composite` option was invisible to every consumer of the API description.
	 *
	 * @return array Value => label, or empty when the set is dynamic (modelClass-driven)
	 */
	public function getValueSet() {

		foreach (array('choices', 'items', 'radios') as $key) {
			$set = $this->getPropertyDefinition($key, array());
			if (is_array($set) && count($set)) {
				return $set;
			}
		}

		return array();
	}


	/**
	 * A dropdown stores one of its own choice keys, which are short tokens ('textbox', 'exclusive',
	 * a two-letter code). varchar(50) fits every key in use with room to spare while staying narrow
	 * enough to index. A picker whose keys are genuinely longer carries an explicit 'dataType'.
	 *
	 * @return string
	 */
	public function getDefaultDataType() {
		return 'varchar(50)';
	}

}
