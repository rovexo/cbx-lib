<?php

namespace Rovexo\CbxCore\Customer\Views;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Access\AccessCheck;
use CbSettings;
use ConfigboxCountryHelper;
use ConfigboxPhoneHelper;
use ConfigboxTimeZoneHelper;
use ConfigboxUserData;
use ConfigboxUserHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use Locale;
use Rovexo\CbxCore\Customer\Models\CustomerFormModel as ConfigboxModelCustomerForm;
use Rovexo\CbxCore\Customer\Models\CustomersModel as ConfigboxModelCustomers;
use Rovexo\CbxCore\Customer\Views\CustomerFormView as ConfigboxViewCustomerform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Html\Html as KenedoHtml;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_keys;
use function class_exists;
use function explode;
use function implode;
use function in_array;
use function json_encode;
use function preg_match;
use function strpos;

#[LegacyName('ConfigboxViewCustomerform')]
class CustomerFormView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'customerform';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var ConfigboxUserData $customerData
	 * @see ConfigboxUserHelper::getUser
	 */
	public $customerData;

	/**
	 * @var object[] $customerFields Info about which fields should be visible
	 * @see ConfigboxUserHelper::getUserFields
	 */
	public $customerFields;

	/**
	 * @var string $customerFields in JSON
	 * @see customerFields
	 */
	public $customerFieldsJson;

	/**
	 * @var string[] $fieldCssClasses Array of strings containing CSS classes for each form field. Keys of array are field names
	 */
	public $fieldCssClasses;

	/**
	 * @var string $formType (quotation|checkout|profile)
	 */
	public $formType = '';

	/**
	 * @var bool $useCityLists If dropdowns for cities shall be used (depends on if there are cities defined)
	 */
	public $useCityLists;

	/**
	 * @var boolean $allowDeliveryAddress If the delivery address toggle should be shown. Depends on if shipping_same_as_billing is active in customer fields
	 */
	public $allowDeliveryAddress;

	/**
	 * @var boolean $useLoginForm If the login form shall be shown
	 */
	public $useLoginForm;

	/**
	 * @var string $viewDataAttributes HTML-data attributes for the wrapping view div
	 */
	public $viewDataAttributes;

	/**
	 * Depends on registrationOptional and if the customer is logged in already
	 * @var boolean $useOptionalRegistration Indictes if the optional register checkbox shall be shown.
	 */
	public $useOptionalRegistration;

	/**
	 * @var boolean $userIsAdmin Indicates if an admin uses the form (adds fields for custom fields, platform user id)
	 */
	public $userIsAdmin;

	/**
	 * @var string $groupDropDownHtml HTML for the select to choose the customer group.
	 */
	public $groupDropDownHtml;

	/**
	 * @var string $languageDropDownHtmlHTML for the select to choose the preferred language.
	 */
	public $languageDropDownHtml;

	/**
	 * @var bool $isStorefront If the form shows in the storefront's look (storefront.css). The back office keeps its
	 *                         own: plain Bootstrap fields, billing and delivery side by side
	 */
	public $isStorefront = true;

	/**
	 * @var string $addressSection billing or shipping - the address address_rows.php writes
	 * @see ConfigboxViewCustomerform::renderAddressRows()
	 */
	public $addressSection = 'billing';

	/**
	 * @var KenedoProperty[] $storeFields The fields the store has added to the customer and wants in this form, for
	 *                                    tmpl/store_fields.php. Keys are the fields' names
	 * @see ConfigboxModelCustomers::getStorePropertiesForForm()
	 */
	public $storeFields = array();

	/**
	 * The browser's auto-fill tokens by field, without the billing_/shipping_ part. They get the section in front
	 * ("billing postal-code"), so a browser keeps the two addresses apart.
	 * @var string[]
	 */
	const AUTOCOMPLETE = array(
		'company_name'		=> 'organization',
		'salutation_id'		=> 'honorific-prefix',
		'first_name'		=> 'given-name',
		'last_name'			=> 'family-name',
		'address_line_1'	=> 'address-line1',
		'address_line_2'	=> 'address-line2',
		'postal_code'		=> 'postal-code',
		'city'				=> 'address-level2',
		'city_id'			=> 'address-level2',
		'state_id'			=> 'address-level1',
		'country_id'		=> 'country-name',
		'email'				=> 'email',
	);

	/**
	 * @return ConfigboxModelCustomerForm
	 */
	public function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCustomerForm');
	}

	/**
	 * @return ConfigboxModelCustomers
	 */
	protected function getCustomersModel() {
		return KenedoModel::getModel('ConfigboxModelCustomers');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/kenedo/external/tom-select-2.6.2/css/tom-select.bootstrap5.css';
		if (KenedoPlatform::p()->isAdminArea() == false) {
			$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		}
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/customerform.css';
		return $urls;
	}

	function getJsInitCallsOnce() {
		return array(
			'configbox/customerform::initCustomerForm',
		);
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/customerform::initCustomerFormEach';
		return $calls;
	}

	function prepareTemplateVars() {

		$this->isStorefront = (KenedoPlatform::p()->isAdminArea() == false);

		if (empty($this->formType)) {
			$this->setFormType(KRequest::getKeyword('form_type', 'profile'));
		}

		if (empty($this->customerData)) {
			$this->customerData = ConfigboxUserHelper::getUser(NULL, NULL, true);
		}

		if (empty($this->customerFields)) {
			$this->customerFields = ConfigboxUserHelper::getUserFields();
		}

		$this->storeFields = $this->getCustomersModel()->getStorePropertiesForForm($this->formType);
		$this->getCustomersModel()->addStorePropertyValues($this->customerData);

		if (empty($this->fieldCssClasses)) {
			$this->fieldCssClasses = $this->getFieldCssClasses($this->formType, $this->customerData);
		}

		if (empty($this->useCityLists)) {
			$this->useCityLists = ConfigboxCountryHelper::systemUsesCities();
		}

		if ($this->useLoginForm === NULL) {
			$this->useLoginForm = CbSettings::getInstance()->get('show_recurring_login_cart') ? true : false;
		}

		$isLoggedIn = KenedoPlatform::p()->isLoggedIn();
		if ($isLoggedIn) {
			$this->useLoginForm = false;
		}

		// Find the default value for optional registration
		if ($this->useOptionalRegistration === NULL) {

			// In case the customer is logged in, no registration obviously
			if ($isLoggedIn) {
				$this->useOptionalRegistration = false;
			}
			// For RFQ, registration is optional..
			elseif (in_array($this->formType, array('quotation'))) {
				$this->useOptionalRegistration = true;
			}
			// ..otherwise registration is mandatory
			else {
				$this->useOptionalRegistration = false;
			}

		}

		$languages = KenedoLanguageHelper::getActiveLanguages();

		$options = array();
		foreach ($languages as $language) {
			$options[$language->tag] = $this->getLanguageName($language, $languages);
		}

		$this->languageDropDownHtml = KenedoHtml::getSelectField('language_tag', $options, $this->customerData->language_tag, KText::getLanguageCode(), false, $this->getSelectCssClasses(), NULL, $this->getFieldAttributes('language_tag'));

		$this->userIsAdmin = KenedoPlatform::p()->isAdminArea() && Cbx::get(AccessCheck::class)->may('customers:manage');

		$groupModel = KenedoModel::getModel('ConfigboxModelCustomerGroups');
		$groups = $groupModel->getRecords();
		$data = array();
		foreach ($groups as $group) {
			$data[$group->id] = $group->title;
		}
		$this->groupDropDownHtml = KenedoHtml::getSelectField('group_id', $data, $this->customerData->group_id, null, false, $this->getSelectCssClasses(), NULL, $this->getFieldAttributes('group_id'));

		$this->allowDeliveryAddress = ($this->customerFields['shipping_same_as_billing']->{'show_'.$this->formType} == '1');

		$this->customerFieldsJson = json_encode($this->customerFields);

		$viewData = array(
			'customer-fields' => json_encode($this->customerFields),
			'view-url' => KLink::getRoute('index.php?option=com_configbox&view=customerform&formType='.$this->formType.'&output_mode=view_only', false),
		);
		$this->viewDataAttributes = '';
		foreach ($viewData as $key=>$value) {
			$this->viewDataAttributes .= ' data-'.$key.'="'.hsc($value).'"';
		}

		return $this;

	}

	/**
	 * @param string $type Valid form type
	 * @return ConfigboxViewCustomerform
	 * @throws Exception If form type is not valid
	 */
	public function setFormType($type) {

		$formTypes = array('quotation', 'checkout', 'profile', 'saveorder');

		if (!in_array($type, $formTypes)) {
			throw new Exception('Tried to set form type "'.$type.'", but only these types are possible: '.implode(', ', $formTypes));
		}

		$this->formType = $type;
		return $this;
	}

	/**
	 * @param bool $bool
	 * @return ConfigboxViewCustomerform
	 */
	public function setUseLoginForm($bool) {
		$this->useLoginForm = $bool;
		return $this;
	}

	/**
	 * @return string CSS classes of the form's selects. chosen-dropdown makes them searchable (configbox/tomselect)
	 */
	public function getSelectCssClasses() {
		return 'chosen-dropdown '.($this->isStorefront ? 'cb-field' : 'form-select');
	}

	/**
	 * What a field says about itself, for the visitor's browser, for screen readers and for configbox/fielderrors:
	 * the auto-fill token, whether it has to be filled in, and what to say when it is empty or wrong.
	 *
	 * @param string $fieldName
	 * @return string[] HTML attributes
	 */
	public function getFieldAttributes($fieldName) {

		$attributes = array('aria-describedby' => $fieldName.'_error');

		$parts = explode('_', $fieldName, 2);
		if (in_array($parts[0], array('billing', 'shipping')) && isset(self::AUTOCOMPLETE[$parts[1]])) {
			$attributes['autocomplete'] = $parts[0].' '.self::AUTOCOMPLETE[$parts[1]];
		}

		// In the back office the browser would fill in the address of the member of staff
		if ($this->isStorefront == false) {
			$attributes['autocomplete'] = 'off';
		}

		if ($this->isRequired($fieldName)) {
			$attributes['data-required'] = '1';
			$attributes['aria-required'] = 'true';
			$attributes['data-message-missing'] = isset($this->storeFields[$fieldName])
				? $this->getCustomersModel()->getStorePropertyMissingMessage($this->storeFields[$fieldName])
				: ConfigboxUserHelper::getUserFieldMessage($fieldName, 'empty_field');
		}

		// State, county and city get their entries once the level above is chosen: built with a search field, the
		// list need not be built anew when it grows (configbox/tomselect)
		if (preg_match('/_(state|county|city)_id$/', $fieldName)) {
			$attributes['data-always-search'] = '1';
		}

		return $attributes;

	}

	/**
	 * @param string $fieldName
	 * @return bool If the store asks for the field in this form (Settings, Customer Fields; a field of the store's
	 *              own says so in its definition)
	 */
	public function isRequired($fieldName) {

		if (isset($this->storeFields[$fieldName])) {
			$property = $this->storeFields[$fieldName];
			// With appliesWhen it depends on the other values: the server tells
			return $property->isRequired() && !$property->getPropertyDefinition('appliesWhen') && $this->getCustomersModel()->isStorePropertyInForm($property, $this->formType);
		}

		return isset($this->customerFields[$fieldName]) && $this->customerFields[$fieldName]->{'require_'.$this->formType} == '1';
	}

	/**
	 * Whether the form asks for an address, or only for who somebody is (Save Order: a name and an e-mail). Without one
	 * the form is headed "Your details" and starts with the e-mail address.
	 *
	 * @return bool
	 */
	public function asksForAddress() {

		if (!$this->isStorefront) {
			return true;
		}

		foreach (array('address_line_1', 'address_line_2', 'postal_code', 'city', 'country_id') as $fieldName) {
			$fieldName = 'billing_'.$fieldName;
			if (isset($this->fieldCssClasses[$fieldName]) && strpos($this->fieldCssClasses[$fieldName], 'unused-field') === false) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Writes the fields both addresses have (tmpl/address_rows.php).
	 *
	 * @param string $section billing or shipping
	 */
	public function renderAddressRows($section) {
		$this->addressSection = $section;
		$this->renderView('address_rows');
	}

	/**
	 * Editing an account that exists (in the back office, or a signed-in customer's profile) keeps "Automatic"
	 * until somebody picks a zone; a guest or a new account gets the zone preselected.
	 *
	 * @return string HTML of the time zone select
	 */
	public function getTimeZoneSelectHtml() {

		$zone = (string) $this->customerData->timezone;
		$isAccount = !empty($this->customerData->id) && empty($this->customerData->is_temporary);

		if (!$this->isStorefront || $isAccount) {
			return ConfigboxTimeZoneHelper::getRecordSelectHtml($zone, 'timezone', 'timezone', $this->getSelectCssClasses(), $this->getFieldAttributes('timezone'));
		}

		return ConfigboxTimeZoneHelper::getAccountSelectHtml($zone, 'timezone', 'timezone', $this->getSelectCssClasses(), $this->getFieldAttributes('timezone'));

	}

	/**
	 * A text field with its label and its message line.
	 *
	 * @param string $fieldName
	 * @param string $label
	 * @param string $type text or email
	 * @param string|int|null $value NULL for what the customer's record says
	 * @param string[] $extraAttributes More HTML attributes, name => value
	 * @param string $unit Shown beside the field
	 * @return string HTML
	 */
	public function getTextFieldHtml($fieldName, $label, $type = 'text', $value = NULL, $extraAttributes = array(), $unit = '') {

		$attributes = $extraAttributes + array(
			'class' => $this->isStorefront ? 'cb-field' : 'form-control',
			'type' => $type,
			'id' => $fieldName,
			'name' => $fieldName,
			'value' => (string) ($value === NULL ? $this->customerData->$fieldName : $value),
		) + $this->getFieldAttributes($fieldName);

		if ($type == 'email') {
			$attributes['inputmode'] = 'email';
			$attributes['autocapitalize'] = 'off';
			$attributes['spellcheck'] = 'false';
			$attributes['data-validate'] = 'email';
			$attributes['data-message-invalid'] = ConfigboxUserHelper::getUserFieldMessage($fieldName, 'invalid_value');
		}

		$html = '<input'.$this->renderAttributes($attributes).' />';

		if ($unit !== '') {
			$html = $this->isStorefront
				? '<div class="cb-field-row">'.$html.'<span class="cb-field-unit">'.hsc($unit).'</span></div>'
				: '<div class="input-group">'.$html.'<span class="input-group-text">'.hsc($unit).'</span></div>';
		}

		return $this->getFieldHtml($fieldName, $label, $html);

	}

	/**
	 * A field the store has added to the customer (tmpl/store_fields.php), in the form's own look: a text, a longer
	 * text, a number, a choice, a yes/no or a phone number. Any other type, the store's own included, writes its
	 * control itself (KenedoProperty::getBodyAdmin()); label, mark and message line are the form's.
	 *
	 * @param KenedoProperty $property
	 * @return string HTML
	 */
	public function getStoreFieldHtml($property) {

		$fieldName = $property->propertyName;
		$label = $property->getPropertyDefinition('label', $fieldName);
		$value = $this->customerData->$fieldName;
		$property->setData($this->customerData);

		$unit = (string) $property->getPropertyDefinition('unit', '');

		// The older kinds of text (price, time) are the type's own to write
		$type = ($property->getPropertyDefinition('stringType', 'string') == 'string') ? $property->getType() : '';

		switch ($type) {

			case 'boolean':
				return $this->getYesNoHtml($fieldName, $label, $value === null ? (bool) $property->getPropertyDefinition('default') : $value == 1);

			case 'dropdown':
			case 'radio':
				$value = (string) ($value === null ? $property->getPropertyDefinition('default', '') : $value);
				$options = array('' => KText::_('Please choose')) + $property->getPropertyDefinition('choices', array());
				// A stored value that is no choice any more is shown, not replaced
				$options += array($value => $value);
				return $this->getFieldHtml($fieldName, $label, KenedoHtml::getSelectField($fieldName, $options, $value, null, false, $this->getSelectCssClasses(), null, $this->getFieldAttributes($fieldName)));

			case 'phone':
				return $this->getFieldHtml($fieldName, $label, ConfigboxPhoneHelper::renderField($fieldName, (string) $value, array(
					'countryField' => 'billing_country_id',
					'class'        => $this->isStorefront ? '' : 'cb-phone-admin',
					'attributes'   => $this->getFieldAttributes($fieldName),
				)));

			case 'number':
				return $this->getTextFieldHtml($fieldName, $label, 'text', $property->getFormValue(), array('inputmode' => 'decimal'), $unit);

			case 'string':
				$value = (string) ($value === null ? $property->getPropertyDefinition('default', '') : $value);
				$attributes = $property->getPropertyDefinition('maxLength') ? array('maxlength' => (int) $property->getPropertyDefinition('maxLength')) : array();
				$optionTags = $property->getPropertyDefinition('optionTags', array());
				if (isset($optionTags['USE_TEXTAREA'])) {
					$attributes += array(
						'class' => $this->isStorefront ? 'cb-field' : 'form-control',
						'id' => $fieldName,
						'name' => $fieldName,
						'rows' => (int) $property->getPropertyDefinition('rows', 3),
					) + $this->getFieldAttributes($fieldName);
					return $this->getFieldHtml($fieldName, $label, '<textarea'.$this->renderAttributes($attributes).'>'.hsc($value).'</textarea>');
				}
				return $this->getTextFieldHtml($fieldName, $label, 'text', $value, $attributes, $unit);

		}

		return $this->getFieldHtml($fieldName, $label, $property->getBodyAdmin());

	}

	/**
	 * @param string[] $attributes name => value
	 * @return string ' name="value"' for each, escaped
	 */
	protected function renderAttributes(array $attributes) {
		$html = '';
		foreach ($attributes as $name => $value) {
			$html .= ' '.$name.'="'.hsc((string) $value).'"';
		}
		return $html;
	}

	/**
	 * The phone number of an address: the country code, which follows the address's country, and the number.
	 *
	 * @param string $section billing or shipping
	 * @return string HTML
	 */
	public function getPhoneFieldHtml($section) {

		$fieldName = $section.'_phone';

		return $this->getFieldHtml($fieldName, KText::_('Phone'), ConfigboxPhoneHelper::renderField($fieldName, $this->customerData->$fieldName, array(
			'countryField' => $section.'_country_id',
			'autocomplete' => $section,
			'class'        => $this->isStorefront ? '' : 'cb-phone-admin',
			'attributes'   => $this->getFieldAttributes($fieldName),
		)));

	}

	/**
	 * A field: the label above it, the control, and under it the line that says what is wrong. The line keeps its
	 * height (customerform.css), so nothing moves when a message shows.
	 *
	 * @param string $fieldName
	 * @param string $label
	 * @param string $controlHtml
	 * @return string HTML
	 */
	public function getFieldHtml($fieldName, $label, $controlHtml) {

		$cssClasses = isset($this->fieldCssClasses[$fieldName]) ? $this->fieldCssClasses[$fieldName] : 'customer-field customer-field-'.$fieldName;

		$html = '<div class="'.hsc($cssClasses).'"><div class="form-field">';
		$html .= '<label class="'.($this->isStorefront ? 'cb-label' : 'form-label').'" for="'.hsc($fieldName).'">'.hsc($label).$this->getOptionalMarkHtml($fieldName).'</label>';
		$html .= $controlHtml;
		$html .= '<p class="cb-error-text invalid-feedback" id="'.hsc($fieldName).'_error"></p>';
		$html .= '</div></div>';

		return $html;

	}

	/**
	 * @param string $fieldName
	 * @return string HTML of the word "optional" after the label, as in the Commerce checkout. Empty for a field the
	 *                store asks for (it gets a star, customerform.css) and in the back office.
	 */
	protected function getOptionalMarkHtml($fieldName) {

		if ($this->isStorefront == false || $this->isRequired($fieldName) || in_array($fieldName, array('language_tag', 'timezone'))) {
			return '';
		}

		return ' <span class="cb-optional">'.KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional').'</span>';

	}

	/**
	 * A language's name in the language of the page ("Deutsch"). With its region only where the store has the same
	 * language twice ("Französisch (Kanada)"). Without PHP's intl it is the name the host has for it.
	 *
	 * @param object $language
	 * @param object[] $languages All active ones
	 * @return string
	 */
	protected function getLanguageName($language, $languages) {

		if (!class_exists('Locale')) {
			return $language->label;
		}

		$sameLanguage = 0;
		foreach ($languages as $other) {
			if (Locale::getPrimaryLanguage($other->tag) == Locale::getPrimaryLanguage($language->tag)) {
				$sameLanguage++;
			}
		}

		$name = ($sameLanguage > 1) ? Locale::getDisplayName($language->tag, KText::getLanguageTag()) : Locale::getDisplayLanguage($language->tag, KText::getLanguageTag());

		return $name ? $name : $language->label;

	}

	/**
	 * A Yes/No choice as two radio buttons.
	 *
	 * @param string $fieldName
	 * @param string $label
	 * @param bool $isYes
	 * @param string $extraHtml Goes after the label (the button with more information)
	 * @return string HTML
	 */
	public function getYesNoHtml($fieldName, $label, $isYes, $extraHtml = '') {

		$cssClasses = isset($this->fieldCssClasses[$fieldName]) ? $this->fieldCssClasses[$fieldName] : 'customer-field customer-field-'.$fieldName;

		$html = '<div class="'.hsc($cssClasses).'">';
		$html .= '<div class="form-field customer-form-choice" role="radiogroup" aria-labelledby="'.hsc($fieldName).'-label">';
		$html .= '<div class="group-label"><span class="'.($this->isStorefront ? 'cb-label' : 'form-label').'" id="'.hsc($fieldName).'-label">'.hsc($label).'</span>'.$extraHtml.'</div>';

		foreach (array('yes' => KText::_('CBYES'), 'no' => KText::_('CBNO')) as $choice => $choiceLabel) {
			$id = $fieldName.'-'.$choice;
			$input = '<input type="radio" id="'.hsc($id).'" name="'.hsc($fieldName).'" value="'.($choice == 'yes' ? '1' : '0').'"'.(($choice == 'yes') == $isYes ? ' checked="checked"' : '').' />';
			$html .= '<label class="cb-check" for="'.hsc($id).'">'.$input.'<span>'.hsc($choiceLabel).'</span></label>';
		}

		$html .= '<p class="cb-error-text invalid-feedback" id="'.hsc($fieldName).'_error"></p>';
		$html .= '</div></div>';

		return $html;

	}

	/**
	 * @param string $formType
	 * @param ConfigboxUserData $customerData
	 * @return string[] Array with strings having CSS classes
	 */
	protected function getFieldCssClasses($formType, $customerData) {

		$model = $this->getDefaultModel();

		$customerFields = ConfigboxUserHelper::getUserFields();

		$cssClasses = array();

		foreach ($customerFields as $customerField) {
			// For convenience
			$fieldName = $customerField->field_name;

			// Add general CSS classes
			$classes = array();
			$classes[] = 'customer-field';
			$classes[] = 'customer-field-'.$fieldName;

			// Mark required fields
			if ($customerField->{'require_'.$formType}) {
				$classes[] = 'required-field';
			}

			// Make unused fields (fields that are not shown as configured in customer field settings)
			if (($customerField->{'show_'.$formType}) == false) {
				$classes[] = 'unused-field';
			}

			// Mark if the shipping state dropdown got no states
			if ($fieldName == 'shipping_state_id' && $customerData->shipping_country_id) {
				$counties = $model->getStates($customerData->shipping_country_id);
				if (!$counties) {
					$classes[] = 'has-no-data';
				}
			}

			// Mark if the billing state dropdown got no states
			if ($fieldName == 'billing_state_id' && $customerData->billing_country_id) {
				$counties = $model->getStates($customerData->billing_country_id);
				if (!$counties) {
					$classes[] = 'has-no-data';
				}
			}

			// Mark if the shipping county dropdown got no counties
			if ($fieldName == 'shipping_county_id') {

				// No state means we can't have any counties
				if (!$customerData->shipping_state_id) {
					$classes[] = 'has-no-data';
				}
				// Check if the state got counties. If not, add the has-no-data flag
				else {
					$counties = $model->getCounties($customerData->shipping_state_id);

					if (!$counties) {
						$classes[] = 'has-no-data';
					}
				}

			}

			// Mark if the billing county dropdown got no counties
			if ($fieldName == 'billing_county_id') {

				// No state means we can't have any counties
				if (!$customerData->billing_state_id) {
					$classes[] = 'has-no-data';
				}
				// Check if the state got counties. If not, add the has-no-data flag
				else {
					$counties = $model->getCounties($customerData->billing_state_id);

					if (!$counties) {
						$classes[] = 'has-no-data';
					}
				}

			}

			// Mark if the shipping city dropdown got no cities
			if ($fieldName == 'shipping_city_id') {

				if ($customerData->shipping_county_id) {
					$cities = $model->getCities($customerData->shipping_county_id);
					if (!$cities) {
						$classes[] = 'has-no-data';
					}
				}
				else {
					$classes[] = 'uses-textfield-instead';
				}

			}

			// Mark if the billing city dropdown got no cities
			if ($fieldName == 'billing_city_id') {

				if ($customerData->billing_county_id) {
					$cities = $model->getCities($customerData->billing_county_id);
					if (!$cities) {
						$classes[] = 'has-no-data';
					}
				}
				else {
					$classes[] = 'uses-textfield-instead';
				}

			}

			if ($fieldName == 'shipping_city' && $customerData->shipping_county_id) {
				$cities = $model->getCities($customerData->shipping_county_id);
				if ($cities) {
					$classes[] = 'uses-dropdown-instead';
				}
			}

			if ($fieldName == 'billing_city' && $customerData->billing_county_id) {
				$cities = $model->getCities($customerData->billing_county_id);
				if ($cities) {
					$classes[] = 'uses-dropdown-instead';
				}
			}

			// Finally add imploded array to cssClasses
			$cssClasses[$fieldName] = implode(' ', $classes);
		}

		foreach (array_keys($this->storeFields) as $fieldName) {
			$cssClasses[$fieldName] = 'customer-field customer-field-'.$fieldName.' store-field'.($this->isRequired($fieldName) ? ' required-field' : '');
		}

		return $cssClasses;

	}
	
}