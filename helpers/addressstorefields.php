<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A STORE'S OWN ADDRESS FIELDS IN COMMERCE. A field a store adds to the address in
 * model_property_customization/address.php and marks with the key `addressForms` is asked for in the Commerce
 * checkout's new address, in the customer area's address form and in the partner area's customer form, is stored
 * with the address, and is copied into the quote's or order's address snapshot - so a later change of the address
 * does not change the document - and printed on it.
 *
 * What the definition says:
 *   addressForms    true, or a list of checkout, customer_area, partner_area (ConfigboxModelAddress::getStorePropertiesForForm())
 *   required        asked for, with the star
 *   messageMissing  what the form says under the empty field
 *   onDocuments     whether it is printed on the document; without the key a field with addressForms is, one without
 *                   (the staff's own) is not. It is kept with the document either way
 *   autocomplete    the field's auto-fill token (the HTML autocomplete attribute: tel-extension, address-line3 ...),
 *                   so the visitor's browser fills it with the rest of the address. The stock fields name theirs the
 *                   same way (ConfigboxModelAddress), and a store can change one. The storefront puts the address's
 *                   group in front ("shipping", "billing" - getAutocomplete()). Without the key the browser guesses
 * Types: string (with USE_TEXTAREA a longer text), number, dropdown, radio, boolean and phone. Others stay the back
 * office's.
 *
 * The HTML is the part commerce2customer/address_store_fields.php, which a store can override.
 */
class ConfigboxAddressStoreFields {

	const FORM_CHECKOUT      = 'checkout';
	const FORM_CUSTOMER_AREA = 'customer_area';
	const FORM_PARTNER_AREA  = 'partner_area';

	/** The types the storefront's forms can show */
	const TYPES = array('string', 'number', 'dropdown', 'radio', 'boolean', 'phone');

	/**
	 * @return ConfigboxModelAddress
	 */
	protected static function getModel() {
		return KenedoModel::getModel('ConfigboxModelAddress');
	}

	/**
	 * @param string $form One of the FORM_ constants
	 * @return KenedoProperty[] Keys are the fields' names
	 */
	public static function getFields($form) {
		return array_filter(static::getModel()->getStorePropertiesForForm($form), function($property) {
			return in_array($property->getType(), static::TYPES, true) && $property->getPropertyDefinition('stringType', 'string') === 'string';
		});
	}

	/**
	 * The fields' values as a form posts them, read by their types' own request handling (a number in the reader's
	 * notation, a checkbox that is off).
	 *
	 * @param string $form
	 * @param string $prefix What the names of the form's fields start with (address_, ship_, bill_)
	 * @return array Field name => value, only for the fields the form has (a checkbox sends 0 from a hidden field)
	 */
	public static function getFromRequest($form, $prefix) {

		$values = array();

		foreach (static::getFields($form) as $name => $property) {

			// The types read their own name from the request; the form's fields carry the prefix
			$ownValue = KRequest::getVar($name, null);
			$posted = KRequest::getVar($prefix.$name, null);

			// Not in the form that was sent (a template of the store's own without it): not emptied, not asked for
			if ($posted === null) {
				continue;
			}

			KRequest::setVar($name, $posted);
			$data = new stdClass();
			$property->getDataFromRequest($data);
			KRequest::setVar($name, $ownValue);

			$values[$name] = isset($data->$name) ? $data->$name : null;
		}

		return $values;
	}

	/**
	 * What is wrong with the fields of a form, each checked by its type (required, length, number).
	 *
	 * @param string $form
	 * @param array  $values As getFromRequest() answers
	 * @return array[] field, label, message, isStoreField - empty when all are fine
	 */
	public static function getIssues($form, array $values) {

		$issues = array();
		$data = (object) $values;

		foreach (array_intersect_key(static::getFields($form), $values) as $name => $property) {
			try {
				$property->check($data);
			}
			catch (KenedoValidationException $e) {
				$isEmpty = in_array($data->$name, array(null, '', array()), true);
				$issues[] = array(
					'field'        => $name,
					'label'        => (string) $property->getPropertyDefinition('label', $name),
					'message'      => $isEmpty ? static::getMissingMessage($property) : $e->getMessage(),
					'isStoreField' => true,
				);
			}
		}

		return $issues;
	}

	/**
	 * @param KenedoProperty $property
	 * @return string
	 */
	protected static function getMissingMessage($property) {
		$message = (string) $property->getPropertyDefinition('messageMissing', '');
		return ($message !== '') ? $message : KText::_('COMMERCE2_FIELD_ISSUE_REQUIRED', 'Fill in this field.');
	}

	/**
	 * The names the fields have in a form, for a form's map of problems to its fields.
	 *
	 * @param string $form
	 * @param string $prefix
	 * @return string[] Field name => name in the form
	 */
	public static function getFieldMap($form, $prefix) {
		$map = array();
		foreach (array_keys(static::getFields($form)) as $name) {
			$map[$name] = $prefix.$name;
		}
		return $map;
	}

	/**
	 * The values an address has in the store's own fields.
	 *
	 * @param int $addressId
	 * @return array Field name => value
	 */
	public static function getValues($addressId) {

		$model = static::getModel();
		$names = array_keys($model->getStoreProperties());

		if (!$names || !(int) $addressId) {
			return array();
		}

		$record = $model->getRecord((int) $addressId);
		$values = array();

		foreach ($names as $name) {
			$values[$name] = ($record && isset($record->$name)) ? $record->$name : null;
		}

		return $values;
	}

	/**
	 * The required fields of a form that a saved address has no value for: it was saved before the store added them, or
	 * came in a way that cannot fill them. A checkbox that is off is an answer.
	 *
	 * @param string $form
	 * @param int    $addressId
	 * @return string[] The fields' names
	 */
	public static function getMissingFieldNames($form, $addressId) {

		$required = array_filter(static::getFields($form), function($property) {
			return $property->isRequired() && $property->getType() !== 'boolean';
		});

		if (!$required || !(int) $addressId) {
			return array();
		}

		$values = static::getValues($addressId);

		return array_values(array_filter(array_keys($required), function($name) use ($values) {
			return !isset($values[$name]) || trim((string) $values[$name]) === '';
		}));
	}

	/**
	 * @param string $group     ship or bill
	 * @param int    $addressId
	 * @return string What the names of the fields start with that complete a saved address in the checkout
	 */
	public static function getMissingPrefix($group, $addressId) {
		return $group.'_saved'.(int) $addressId.'_';
	}

	/**
	 * The fields getMissingFieldNames() names, as HTML.
	 *
	 * @param string $form
	 * @param string $prefix
	 * @param int    $addressId
	 * @return string Empty where nothing is missing
	 */
	public static function renderMissingFields($form, $prefix, $addressId) {
		$names = static::getMissingFieldNames($form, $addressId);
		return $names ? static::renderFields($form, $prefix, array(), true, $names) : '';
	}

	/**
	 * What the checkout's form gives for the fields a chosen saved address lacks. An address chosen for delivery and
	 * billing has them in both places of the form: the first one filled in counts.
	 *
	 * @param int $addressId
	 * @return array Field name => value, only for missing fields the form has (a store's own template may have none:
	 *               then nothing is asked for)
	 */
	public static function getMissingFromRequest($addressId) {

		$names = array_flip(static::getMissingFieldNames(self::FORM_CHECKOUT, $addressId));
		$values = array();

		if ($names) {
			foreach (array('ship', 'bill') as $group) {
				$posted = array_intersect_key(static::getFromRequest(self::FORM_CHECKOUT, static::getMissingPrefix($group, $addressId)), $names);
				foreach ($posted as $name => $value) {
					if (!isset($values[$name]) || trim((string) $values[$name]) === '') {
						$values[$name] = $value;
					}
				}
			}
		}

		return $values;
	}

	/**
	 * Keeps values for fields a saved address lacks. Only empty fields are filled: a value that is there stays. So
	 * somebody who may use an address (a company's, a customer's) completes it without being able to change it.
	 *
	 * @param int   $addressId An address the person may use (the caller checked it)
	 * @param array $values    Field name => value, checked with getIssues()
	 * @throws KenedoValidationException
	 */
	public static function fillMissing($addressId, array $values) {

		$values = array_intersect_key($values, array_flip(static::getMissingFieldNames(self::FORM_CHECKOUT, $addressId)));

		if (!$values) {
			return;
		}

		$model = static::getModel();
		$record = $model->getRecord((int) $addressId);

		foreach ($values as $name => $value) {
			$record->$name = $value;
		}

		$model->prepareForStorage($record);
		$model->store($record);
	}

	/**
	 * What an address field's autocomplete attribute says: the token its definition names (the setting `autocomplete`,
	 * of a stock field or a store's own), in the address's auto-fill group. The browser fills the fields of one group
	 * together, so a page with a delivery and a billing address keeps the two apart.
	 *
	 * @param string $name  The field: line1, postal_code, country_code ... or a store's own
	 * @param string $group shipping, billing, a "section-..." name, or '' for a page with one address
	 * @return string e.g. "shipping address-line1"; '' for a field that names no token
	 */
	public static function getAutocomplete($name, $group = '') {
		$properties = static::getModel()->getProperties();
		$token = isset($properties[$name]) ? trim((string) $properties[$name]->getPropertyDefinition('autocomplete', '')) : '';
		return ($token === '' || $token === 'off' || $token === 'on') ? $token : trim($group.' '.$token);
	}

	/**
	 * @param string $prefix What the names of a form's address fields start with (ship_, bill_, address_)
	 * @return string The auto-fill group of that address: shipping, billing or ''
	 */
	public static function getAutofillGroup($prefix) {
		$groups = array('ship_' => 'shipping', 'bill_' => 'billing');
		return isset($groups[$prefix]) ? $groups[$prefix] : '';
	}

	/**
	 * The fields of a form as HTML, below the stock ones. Nothing where the store added none.
	 *
	 * @param string $form
	 * @param string $prefix   For the fields' names and ids
	 * @param array  $values   Field name => value, e.g. what was posted before
	 * @param bool   $marksRequired false: no field is marked required in the browser (the whole address is optional)
	 * @param string[]|null $only   Only the fields with these names; null for all of the form
	 * @return string HTML
	 */
	public static function renderFields($form, $prefix, array $values = array(), $marksRequired = true, ?array $only = null) {

		$fields = static::getFields($form);

		if ($only !== null) {
			$fields = array_intersect_key($fields, array_flip($only));
		}

		if (!$fields) {
			return '';
		}

		$storeFields = array();

		foreach ($fields as $name => $property) {

			$definition = $property->getPropertyDefinition();
			$value = array_key_exists($name, $values) ? $values[$name] : $property->getPropertyDefinition('default');
			$record = (object) array($name => $value);
			$property->setData($record);

			$storeFields[$name] = array(
				'property'  => $property,
				'type'      => ($property->getType() === 'string' && isset($definition['optionTags']['USE_TEXTAREA'])) ? 'textarea' : $property->getType(),
				'name'      => $prefix.$name,
				'label'     => (string) $property->getPropertyDefinition('label', $name),
				'value'     => ($property->getType() === 'number') ? $property->getFormValue() : (string) $value,
				'choices'   => $property->getPropertyDefinition('choices', array()),
				// A checkbox that is off is an answer
				'required'  => $marksRequired && $property->isRequired() && $property->getType() !== 'boolean',
				'missing'   => static::getMissingMessage($property),
				'maxLength' => (int) $property->getPropertyDefinition('maxLength', 0),
				'unit'      => (string) $property->getPropertyDefinition('unit', ''),
				'tooltip'   => (string) $property->getPropertyDefinition('tooltip', ''),
				'autocomplete' => static::getAutocomplete($name, static::getAutofillGroup($prefix)),
			);
		}

		$isCheckout = ($form === self::FORM_CHECKOUT);

		ob_start();
		// A store's override of the part is looked at first; the part reads the locals above
		include KenedoView::findPartPath('com_configbox', 'commerce2customer', 'address_store_fields');
		return (string) ob_get_clean();
	}

	/**
	 * What a document keeps of the store's own fields: the value, and the label and the text as they read when the
	 * document was made, so the document stands on its own.
	 *
	 * @param int $addressId
	 * @return array[] name, label, value, text, print - empty values left out
	 */
	public static function getSnapshotFields($addressId) {

		$model = static::getModel();
		$properties = $model->getStoreProperties();

		if (!$properties || !(int) $addressId) {
			return array();
		}

		$record = $model->getRecord((int) $addressId);
		$fields = array();

		foreach ($properties as $name => $property) {

			$value = ($record && isset($record->$name)) ? $record->$name : null;
			if ($value === null || $value === '' || $property->getType() === 'secret') {
				continue;
			}

			$property->setData($record);
			$choices = (array) $property->getPropertyDefinition('choices', array());

			if ($property->getType() === 'boolean') {
				if (!(int) $value) {
					continue;
				}
				$text = KText::_('CBYES');
			}
			elseif (is_scalar($value) && isset($choices[$value])) {
				$text = (string) $choices[$value];
			}
			elseif (in_array($property->getType(), array('string', 'phone'), true) && is_scalar($value)) {
				// Plain text as it was typed: who prints it escapes it
				$text = (string) $value;
			}
			else {
				$text = strip_tags((string) $property->getOutputValueFromRecordData($record));
			}

			$fields[] = array(
				'name'  => $name,
				'label' => (string) $property->getPropertyDefinition('label', $name),
				'value' => is_scalar($value) ? $value : json_encode($value),
				'text'  => $text,
				// A field customers are not asked for is the staff's: printed only when the definition says so
				'print' => (bool) $property->getPropertyDefinition('onDocuments', (bool) $property->getPropertyDefinition('addressForms', false)),
			);
		}

		return $fields;
	}

	/**
	 * A frozen address for a reader outside the store's staff: without the fields that are not for documents (the
	 * staff's own, and those with onDocuments false). Whatever hands a decoded snapshot out - a customer's or
	 * partner's programs, a payment provider - takes it from here; what the document keeps does not change.
	 *
	 * @param string|array|null $snapshot An address snapshot (Commerce2FreezeService::addressSnapshot()), JSON or decoded
	 * @return array|null null without an address; no key store_fields when no field is left
	 */
	public static function getPublicSnapshot($snapshot) {

		$address = is_array($snapshot) ? $snapshot : json_decode((string) $snapshot, true);

		if (!is_array($address)) {
			return null;
		}

		if (array_key_exists('store_fields', $address)) {

			$address['store_fields'] = array_values(array_filter((array) $address['store_fields'], function($field) {
				return is_array($field) && !empty($field['print']);
			}));

			if (!$address['store_fields']) {
				unset($address['store_fields']);
			}
		}

		return $address;
	}

	/**
	 * The store's own fields of a frozen address, as lines to print below it ("PO number: 4711").
	 *
	 * @param array|null $snapshot A decoded address snapshot (Commerce2FreezeService::addressSnapshot())
	 * @return string[] Plain text; empty without any
	 */
	public static function getSnapshotLines($snapshot) {

		$lines = array();

		if (!is_array($snapshot) || empty($snapshot['store_fields']) || !is_array($snapshot['store_fields'])) {
			return $lines;
		}

		foreach ($snapshot['store_fields'] as $field) {
			if (!empty($field['print']) && isset($field['text']) && trim((string) $field['text']) !== '') {
				$lines[] = $field['label'].': '.$field['text'];
			}
		}

		return $lines;
	}

}
