<?php
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyBoolean extends KenedoProperty {

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/boolean.css');
	}

	function getOutputValueFromRecordData($record) {

		if ($record->{$this->propertyName} == 1) {
			return KText::_('CBYES');
		}
		else {
			return KText::_('CBNO');
		}

	}

	protected function getPossibleFilterValues() {
		$options = array();
		$options['all'] = KenedoProperty::getFilterAllOptionLabel($this->getListLabel());
		$options['1'] = KText::_('CBYES');
		$options['0'] = KText::_('CBNO');
		return $options;
	}


	/**
	 * @return string
	 */
	public function getDefaultDataType() {
		return 'varchar(1)';
	}

}
