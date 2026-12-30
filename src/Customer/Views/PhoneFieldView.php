<?php

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxPhoneHelper;
use Rovexo\CbxCore\Customer\Views\PhoneFieldView as ConfigboxViewPhonefield;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_merge;
use function json_encode;
use function str_replace;
use function trim;

/**
 * One phone number field: the country code and the number in one frame. Rendered by
 * ConfigboxPhoneHelper::renderField(), which every form and the property type `phone` call.
 *
 * Not a page: it has no controller, and it adds no assets - the page the field stands on has them.
 * A store changes the markup with templates/phonefield/default.php in the customization folder.
 *
 * @see docs/technical/com_configbox_phone_numbers.md
 */
#[LegacyName('ConfigboxViewPhonefield')]
class PhoneFieldView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'phonefield';

	/** @var string The name the whole number is posted under */
	public $fieldName = '';

	/** @var string The number as stored */
	public $fieldValue = '';

	/** @var array The options of ConfigboxPhoneHelper::renderField() */
	public $fieldOptions = array();

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function addAssets() {
	}

	/**
	 * @param string $name
	 * @param string|null $value
	 * @param array $options
	 * @return $this
	 */
	function setField($name, $value, array $options = array()) {
		$this->fieldName = (string) $name;
		$this->fieldValue = (string) $value;
		$this->fieldOptions = $options;
		return $this;
	}

	/**
	 * The frame's attributes. configbox/phonefield finds the field by data-cb-phone and reads the rest from here.
	 *
	 * @return string[] name => value, not escaped
	 */
	function getFrameAttributes() {

		$options = $this->fieldOptions;

		$attributes = array(
			'class'               => trim('cb-phone '.(isset($options['class']) ? $options['class'] : '')),
			'data-cb-phone'       => '1',
			'data-country'        => !empty($options['country']) ? $options['country'] : ConfigboxPhoneHelper::getStoreCountryCode(),
			'data-lang'           => str_replace('_', '-', (string) KText::getLanguageTag()),
			'data-label-country'  => KText::_('PHONE_COUNTRY_CODE', 'Country code'),
			'data-text-search'    => KText::_('PHONE_COUNTRY_SEARCH', 'Country or code'),
			'data-text-no-results'=> KText::_('PHONE_COUNTRY_NONE', 'No country found'),
			'data-text-choose'    => KText::_('PHONE_COUNTRY_CHOOSE', 'Choose the country code'),
		);

		if (!empty($options['countryField'])) {
			$attributes['data-country-field'] = $options['countryField'];
			$attributes['data-country-ids'] = json_encode((object) ConfigboxPhoneHelper::getCountryIds());
		}

		return $attributes;
	}

	/**
	 * The attributes of the number's input. Without the page's script it takes the whole number.
	 *
	 * @return string[] name => value, not escaped
	 */
	function getInputAttributes() {

		$options = $this->fieldOptions;
		$section = isset($options['autocomplete']) ? trim($options['autocomplete']) : '';

		$attributes = array(
			'class'        => 'form-control cb-phone-number',
			'type'         => 'tel',
			'id'           => isset($options['id']) ? $options['id'] : $this->fieldName,
			'name'         => $this->fieldName,
			'value'        => $this->fieldValue,
			'maxlength'    => 60,
			'autocomplete' => ($section === 'off') ? 'off' : trim($section.' tel'),
		);

		if (!empty($options['required'])) {
			$attributes['required'] = 'required';
		}

		return array_merge($attributes, isset($options['attributes']) ? $options['attributes'] : array());
	}

	/**
	 * @param string[] $attributes name => value
	 * @return string ' name="value"' for each, escaped
	 */
	function renderAttributes(array $attributes) {
		$html = '';
		foreach ($attributes as $name => $value) {
			$html .= ' '.$name.'="'.hsc((string) $value).'"';
		}
		return $html;
	}

}
