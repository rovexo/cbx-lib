<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxModelAddress — a stored address in a party's address book (1:n off cbx_party).
 *
 * ISO-coded and built for interoperability: `country_code` is ISO 3166-1 alpha-2, `subdivision_code` is
 * ISO 3166-2 — the field set Stripe Tax / address validators / shipping APIs all key on. The ship-to
 * address is the authoritative source for tax determination (not the party's own tax_id).
 *
 * Kenedo-fit (see the spec §0): `country_code`/`subdivision_code` are app-validated (no FK to the legacy geo
 * cascade — the new model is ISO-first); `custom_fields` is engine-owned JSON (no property); the party join
 * is a real single-target join (only one FK to cbx_party, so no alias collision — a plain join is fine here).
  * @method ConfigboxRecordAddress|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordAddress[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteAddress getDataFromRequest()
 */
class ConfigboxModelAddress extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'address';
	}

	function getTableName() {
		return '#__cbx_address';
	}

	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array(
			'name' => 'id',
			'type' => 'id',
			'default' => 0,
			'label' => KText::_('ID'),
			'positionList' => 10,
			'canSortBy' => true,
			'positionForm' => 10000,
		);

		// Single FK to cbx_party -> a normal join is safe (no duplicate-target alias problem).
		$propDefs['party_id'] = array(
			'name' => 'party_id',
			'label' => KText::_('COMMERCE2_ADDRESS_LABEL_PARTY'),
			'type' => 'join',
			'propNameKey' => 'id',
			'propNameDisplay' => 'display_name',
			'modelClass' => 'ConfigboxModelParty',
			'modelMethod' => 'getRecords',
			'required' => 1,
			'positionList' => 20,
			'positionForm' => 20000,
			'apiTitle'=>'Party',
			'apiDescription'=>'The party this address belongs to.',
		);

		$propDefs['label'] = array(
			'name' => 'label', 'nullable' => false,
			'label' => KText::_('COMMERCE2_ADDRESS_LABEL_LABEL'),
			'tooltip' => KText::_('COMMERCE2_TOOLTIP_ADDRESS_LABEL'),
			'type' => 'string',
			'required' => 0,
			'positionList' => 30,
			'positionForm' => 30000,
			'apiTitle'=>'Label',
			'apiDescription'=>'Short name distinguishing this address from the party\'s others, e.g. `HQ`.',
		);

		$propDefs['recipient_name'] = array(
			'name' => 'recipient_name', 'nullable' => false,
			'label' => KText::_('COMMERCE2_ADDRESS_LABEL_RECIPIENT'),
			'type' => 'string',
			'required' => 0,
			'positionForm' => 40000,
			'apiTitle'=>'Recipient',
			'apiDescription'=>'Name the delivery is addressed to.',
		);

		$propDefs['organization'] = array(
			'name' => 'organization', 'nullable' => false,
			'label' => KText::_('Company'),
			'type' => 'string',
			'required' => 0,
			'positionForm' => 40100,
			'apiTitle'=>'Company',
			'apiDescription'=>'Company name on the address, when delivering to a business.',
		);

		$propDefs['line1'] = array(
			'name' => 'line1', 'nullable' => false,
			'label' => KText::_('COMMERCE2_ADDRESS_LABEL_LINE1'),
			'type' => 'string',
			'required' => 0,
			'makeEditLink' => true,
			'component' => 'com_configbox',
			'controller' => 'addresses',
			'canSortBy' => true,
			'positionList' => 15,
			'positionForm' => 50000,
			'apiTitle'=>'Address line 1',
			'apiDescription'=>'Street and number.',
		);

		$propDefs['line2'] = array(
			'name' => 'line2', 'nullable' => false,
			'label' => KText::_('COMMERCE2_ADDRESS_LABEL_LINE2'),
			'type' => 'string',
			'required' => 0,
			'positionForm' => 50100,
			'apiTitle'=>'Address line 2',
			'apiDescription'=>'Additional address line.',
		);

		$propDefs['postal_code'] = array(
			'name' => 'postal_code', 'nullable' => false,
			'label' => KText::_('ZIP Code'),
			'type' => 'string',
			'required' => 0,
			'positionList' => 16,
			'positionForm' => 50200,
			'apiTitle'=>'Postal code',
			'apiDescription'=>'Postal or ZIP code.',
		);

		$propDefs['city'] = array(
			'name' => 'city', 'nullable' => false,
			'label' => KText::_('City'),
			'type' => 'string',
			'required' => 0,
			'positionList' => 17,
			'positionForm' => 50300,
			'apiTitle'=>'City',
			'apiDescription'=>'City or town name.',
		);

		$propDefs['country_code'] = array(
			'name' => 'country_code', 'nullable' => false, 'dataType' => 'char(2)',
			'label' => KText::_('Country'),
			'tooltip' => KText::_('COMMERCE2_TOOLTIP_ADDRESS_COUNTRY_CODE'),
			'type' => 'string',
			'required' => 0,
			'addSearchBox' => true,
			'positionList' => 40,
			'positionForm' => 50400,
		);

		$propDefs['subdivision_code'] = array(
			'name' => 'subdivision_code', 'nullable' => false,
			'label' => KText::_('COMMERCE2_ADDRESS_LABEL_SUBDIVISION'),
			'tooltip' => KText::_('COMMERCE2_TOOLTIP_ADDRESS_SUBDIVISION'),
			'type' => 'string',
			'required' => 0,
			'positionForm' => 50500,
		);

		$propDefs['phone'] = array(
			'name' => 'phone', 'nullable' => false,
			'label' => KText::_('Phone'),
			'type' => 'string',
			'required' => 0,
			'positionForm' => 60000,
			'apiTitle'=>'Phone',
			'apiDescription'=>'Contact number for this delivery.',
		);

		$propDefs['email'] = array(
			'name' => 'email', 'nullable' => false,
			'label' => KText::_('Email'),
			'type' => 'string',
			'required' => 0,
			'positionForm' => 60100,
			'apiTitle'=>'Email',
			'apiDescription'=>'Contact address for this delivery.',
		);

		$propDefs['tax_id'] = array(
			'name' => 'tax_id', 'nullable' => false,
			'label' => KText::_('COMMERCE2_LABEL_TAX_ID'),
			'tooltip' => KText::_('COMMERCE2_TOOLTIP_ADDRESS_TAX_ID'),
			'type' => 'string',
			'required' => 0,
			'positionForm' => 70000,
		);

		$propDefs['tax_id_type'] = array(
			'name' => 'tax_id_type', 'nullable' => false,
			'label' => KText::_('COMMERCE2_LABEL_TAX_ID_TYPE'),
			'type' => 'dropdown',
			'choices' => ConfigboxCommerceEnums::taxIdType(),
			'defaultlabel' => KText::_('COMMERCE2_SELECT_TAX_ID_TYPE'),
			'required' => 0,
			'positionForm' => 70100,
			'apiTitle'=>'Tax ID type',
			'apiDescription'=>'Which scheme `tax_id` belongs to.',
		);

		// Timestamps: invisible properties so store()'s base-data loop persists them (filled in prepareForStorage).
		$propDefs['created_at'] = array(
			'name' => 'created_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
			'positionForm' => 900000,
			'label' => KText::_('COMMERCE2_LABEL_CREATED_AT', 'Created'),
			'tooltip' => KText::_('COMMERCE2_TOOLTIP_CREATED_AT', 'When this record was first written. Set once, on insert, and maintained automatically - never send it.'),
		);
		$propDefs['updated_at'] = array(
			'name' => 'updated_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
			'positionForm' => 900100,
			'label' => KText::_('COMMERCE2_LABEL_UPDATED_AT', 'Last changed'),
			'tooltip' => KText::_('COMMERCE2_TOOLTIP_UPDATED_AT', 'When this record was last written. Maintained automatically - never send it.'),
		);

		// tax_id_validation_* : written by the (later) validation provider, not user-editable.
		// custom_fields : engine-owned JSON, no property.

		return $propDefs;
	}

	/**
	 * @param object $data
	 * @return bool
	 */
	function prepareForStorage($data) {

		// Normalise ISO codes to upper case (Stripe/validators expect 'DE', 'US-CA').
		if (!empty($data->country_code)) {
			$data->country_code = strtoupper(trim($data->country_code));
		}
		if (!empty($data->subdivision_code)) {
			$data->subdivision_code = strtoupper(trim($data->subdivision_code));
		}

		ConfigboxCommerceHelper::stampTimestamps($data);

		return parent::prepareForStorage($data);
	}

	/**
	 * The addresses belonging to a party — the storefront address book. Ownership-scoped by design; the
	 * storefront must never list addresses across parties.
	 *
	 * @param int $partyId
	 * @return object[]
	 */
	function getAddressesForParty($partyId) {

		$partyId = (int) $partyId;
		if ($partyId === 0) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_address` WHERE `party_id` = ".$partyId." ORDER BY `label`, `id`");
		$rows = $db->loadObjectList();

		return $rows ? $rows : array();
	}

	/**
	 * Authorization guard: whether an address id belongs to a given party. The storefront calls this before
	 * passing a request-supplied address id to Commerce2FreezeService (which snapshots addresses by id with
	 * no party scoping of its own — see commerce2freeze.php addressSnapshot()). Prevents snapshotting another
	 * party's address onto a frozen document.
	 *
	 * @param int $addressId
	 * @param int $partyId
	 * @return bool
	 */
	function addressBelongsToParty($addressId, $partyId) {

		$addressId = (int) $addressId;
		$partyId = (int) $partyId;
		if ($addressId === 0 || $partyId === 0) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_address` WHERE `id` = ".$addressId." AND `party_id` = ".$partyId);

		return ((int) $db->loadResult()) > 0;
	}

}
