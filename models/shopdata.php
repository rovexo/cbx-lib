<?php
defined('CB_VALID_ENTRY') or die();

/**
 * @method ConfigboxWriteStore getDataFromRequest()
 */
class ConfigboxModelShopData extends KenedoModel {

	/**
	 * The store's identity record - a SINGLETON: one row (id 1), seeded at install. Its records are
	 * the property-driven ones (the getRecord() override only adds the legacy `shopcountry` key), so
	 * the property definitions do describe them and type generation applies. Create and delete are
	 * withheld - see getApiOperations().
	 *
	 * @return string
	 */
	function getEntityName() {
		return 'store';
	}

	/**
	 * A singleton: reading and updating the one row makes sense, a second row or none does not.
	 *
	 * @return string[]
	 */
	function getApiOperations() {
		return array('list', 'read', 'update');
	}

	/**
	 * getRecord() adds `shopcountry` imperatively (legacy support - it used to be a stored string
	 * input); declaring it keeps the generated artifacts honest about the record.
	 *
	 * @return array<string, string>
	 */
	function getAugmentedRecordKeys() {
		return array(
			'shopcountry' => 'Legacy: the display name of the country `country_id` points at, kept for old templates and invoice placeholders. Write `country_id`, never this.',
		);
	}

	/**
	 * The one store record is not deletable - by anything, not just the API. The store cannot run
	 * without it.
	 *
	 * @param int $id
	 * @return bool
	 * @throws KenedoValidationException always
	 */
	function canDelete($id) {
		throw new KenedoValidationException(KText::_('The store record cannot be deleted.'));
	}

	/**
	 * @return string Table used for storage
	 */
	function getTableName() {
		return '#__configbox_shopdata';
	}

	/**
	 * @return string Name of the table's primary key
	 */
	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array(
			'name'=>'id',
			'type'=>'id',
			'default'=>1,
			'positionForm'=>100,
		);

		$propDefs['shopname'] = array(
			'name'=>'shopname',
			'label'=>KText::_('Shop Name'),
			'tooltip'=>KText::_('TOOLTIP_SHOPDATA_SHOPNAME'),
			'type'=>'string',
			'required'=>1,
			'positionForm'=>200,
		);

		$propDefs['shopwebsite'] = array(
			'name'=>'shopwebsite',
			'label'=>KText::_('Shop Website'),
			'tooltip'=>KText::_('TOOLTIP_SHOPDATA_SHOPWEBSITE'),
			'type'=>'string',
			'required'=>0,
			'nullable'=>true,
			'positionForm'=>300,
		);

		$propDefs['shoplogo'] = array (
			'name'=>'shoplogo',
			'label'=>KText::_('Logo'),
			'apiDescription'=>'The store\'s logo image, used on documents and e-mails. The file name; `shoplogo_href` is its URL.',
			'type'=>'image',
			'appendSerial'=>1,
			'allowedExtensions'=>array('jpg','jpeg','gif','tif','bmp','png'),
			'allowedMimeTypes'=>array('image/pjpeg','image/jpg','image/jpeg','image/gif','image/tif','image/bmp','image/png'),
			'maxFileSizeKb'=>'3000',
			'dirBase'=>KenedoPlatform::p()->getDirDataStore().'/public/shoplogos',
			'urlBase'=>KenedoPlatform::p()->getUrlDataStore().'/public/shoplogos',
			'required'=>0,
			'options'=>'FILENAME_TO_RECORD_ID',
			'positionForm'=>400,
		);

		$propDefs['shopaddress1'] = array(
			'name'=>'shopaddress1',
			'label'=>KText::_('Address 1'),
			'apiDescription'=>'Street and number of the store\'s address, printed on quotes, invoices and e-mails.',
			'type'=>'string',
			'required'=>0,
			'positionForm'=>500,
		);

		$propDefs['shopaddress2'] = array(
			'name'=>'shopaddress2',
			'label'=>KText::_('Address 2'),
			'apiDescription'=>'Additional line of the store\'s address.',
			'type'=>'string',
			'required'=>0,
			'positionForm'=>600,
		);

		$propDefs['shopzipcode'] = array(
			'name'=>'shopzipcode',
			'label'=>KText::_('ZIP Code'),
			'apiDescription'=>'Postal code of the store\'s address.',
			'type'=>'string',
			'required'=>0,
			'positionForm'=>700,
		);

		$propDefs['shopcity'] = array(
			'name'=>'shopcity',
			'label'=>KText::_('City'),
			'apiDescription'=>'City of the store\'s address.',
			'type'=>'string',
			'required'=>0,
			'positionForm'=>800,
		);

//		$propDefs['shopcountry'] = array(
//			'name'=>'shopcountry',
//			'label'=>KText::_('Country'),
//			'type'=>'string',
//			'required'=>0,
//			'positionForm'=>900,
//		);

		$propDefs['country_id'] = array(
			'name'=>'country_id',
			'label'=>KText::_('LABEL_SHOPDATA_COUNTRY_ID'),
			'tooltip'=>KText::_('TOOLTIP_SHOPDATA_COUNTRY_ID'),
			'type'=>'countryselect',
			'stateFieldName'=>'state_id',
			'defaultlabel'=>KText::_('Choose Country'),
			'required'=>1,
			'positionForm'=>950,
		);

		$propDefs['state_id'] = array(
			'name'=>'state_id',
			'label'=>KText::_('LABEL_SHOPDATA_STATE_ID'),
			'tooltip'=>KText::_('TOOLTIP_SHOPDATA_STATE_ID'),
			'type'=>'stateselect',
			'countryFieldName'=>'country_id',
			'positionForm'=>960,
		);

		$propDefs['shopphonesales'] = array(
			'name'=>'shopphonesales',
			'label'=>KText::_('Phone Sales'),
			'apiDescription'=>'The sales phone number shown to customers.',
			'type'=>'phone', 'countryField' => 'country_id', 'maxLength' => 100,
			'required'=>0,
			'positionForm'=>1000,
		);

		$propDefs['shopphonesupport'] = array(
			'name'=>'shopphonesupport',
			'label'=>KText::_('Phone Support'),
			'apiDescription'=>'The support phone number shown to customers.',
			'type'=>'phone', 'countryField' => 'country_id', 'maxLength' => 100,
			'required'=>0,
			'positionForm'=>1100,
		);

		$propDefs['shopemailsales'] = array(
			'name'=>'shopemailsales',
			'label'=>KText::_('Email Sales'),
			'apiDescription'=>'The sales e-mail address: shown to customers and used as the sender of the store\'s e-mails.',
			'type'=>'string',
			'required'=>0,
			'positionForm'=>1200,
		);

		$propDefs['shopemailsupport'] = array(
			'name'=>'shopemailsupport',
			'label'=>KText::_('Email Support'),
			'apiDescription'=>'The support e-mail address shown to customers.',
			'type'=>'string',
			'required'=>0,
			'positionForm'=>1300,
		);

		$propDefs['shopfax'] = array(
			'name'=>'shopfax',
			'label'=>KText::_('Fax'),
			'apiDescription'=>'The fax number, printed on documents when set.',
			'type'=>'phone', 'countryField' => 'country_id', 'maxLength' => 100,
			'required'=>0,
			'positionForm'=>1400,
		);

		$propDefs['shopbankname'] = array(
			'name'=>'shopbankname',
			'label'=>KText::_('Bank name'),
			'apiDescription'=>'The name of the store\'s bank, printed on invoices for bank transfer.',
			'type'=>'string',
			'required'=>0,
			'positionForm'=>1500,
		);

		$propDefs['shopbankaccountholder'] = array(
			'name'=>'shopbankaccountholder',
			'label'=>KText::_('Bank Account Holder'),
			'apiDescription'=>'The holder of the store\'s bank account, printed on invoices.',
			'type'=>'string',
			'required'=>0,
			'positionForm'=>1600,
		);

		$propDefs['shopbankaccount'] = array(
			'name'=>'shopbankaccount',
			'label'=>KText::_('Bank account number'),
			'apiDescription'=>'The national bank account number, printed on invoices where IBAN is not used.',
			'type'=>'string',
			'required'=>0,
			'positionForm'=>1700,
		);

		$propDefs['shopbankcode'] = array(
			'name'=>'shopbankcode',
			'label'=>KText::_('Bank code'),
			'apiDescription'=>'The national bank code (sort code, routing number), printed on invoices where BIC is not used.',
			'type'=>'string',
			'required'=>0,
			'positionForm'=>1800,
		);

		$propDefs['shopbic'] = array(
			'name'=>'shopbic',
			'label'=>KText::_('BIC'),
			'apiDescription'=>'The BIC (SWIFT code) of the store\'s bank, printed on invoices.',
			'type'=>'string',
			'required'=>0,
			'positionForm'=>1900,
		);

		$propDefs['shopiban'] = array(
			'name'=>'shopiban',
			'label'=>KText::_('IBAN'),
			'apiDescription'=>'The IBAN of the store\'s bank account, printed on invoices.',
			'type'=>'string',
			'required'=>0,
			'positionForm'=>2000,
		);

		$propDefs['shopuid'] = array(
			'name'=>'shopuid',
			'label'=>KText::_('VAT IN'),
			'apiDescription'=>'The store\'s VAT identification number, printed on invoices.',
			'type'=>'string',
			'required'=>0,
			'positionForm'=>2100,
		);

		$propDefs['shopcomreg'] = array(
			'name'=>'shopcomreg',
			'label'=>KText::_('Commercial Register ID'),
			'apiDescription'=>'The commercial register number, printed in the legal notice of documents.',
			'type'=>'string',
			'required'=>0,
			'positionForm'=>2200,
		);

		$propDefs['shopowner'] = array(
			'name'=>'shopowner',
			'label'=>KText::_('Company Owner'),
			'apiDescription'=>'The name of the person who owns or represents the company, as printed in the legal notice of documents.',
			'type'=>'string',
			'required'=>0,
			'nullable'=>true,
			'positionForm'=>2300,
		);

		$propDefs['shoplegalvenue'] = array(
			'name'=>'shoplegalvenue',
			'label'=>KText::_('Legal Venue'),
			'apiDescription'=>'The place of jurisdiction, printed in the legal notice of documents.',
			'type'=>'string',
			'required'=>0,
			'nullable'=>true,
			'positionForm'=>2400,
		);

		$propDefs['shopdesc'] = array(
			'name'=>'shopdesc',
			'label'=>KText::_('Shop Description'),
			'apiDescription'=>'A short description of the store, per language. ConfigBox shows it nowhere itself; templates and integrations can read it.',
			'type'=>'translatable',
			'langType'=>38,
			'options'=>'USE_HTMLEDITOR ALLOW_HTML',
			'required'=>0,
			'positionForm'=>2900,
		);

		$propDefs['tac'] = array(
			'name'=>'tac',
			'label'=>KText::_('Terms and Conditions'),
			'apiDescription'=>'The terms and conditions, per language - their own page in the shop, which the checkout links to for the customer to accept.',
			'type'=>'translatable',
			'langType'=>33,
			'options'=>'USE_HTMLEDITOR ALLOW_HTML',
			'required'=>0,
			'positionForm'=>3000,
		);

		$propDefs['refundpolicy'] = array(
			'name'=>'refundpolicy',
			'label'=>KText::_('Refund policy'),
			'apiDescription'=>'The refund policy, per language - its own page in the shop, which the checkout links to.',
			'type'=>'translatable',
			'langType'=>35,
			'options'=>'USE_HTMLEDITOR ALLOW_HTML',
			'required'=>0,
			'positionForm'=>3100,
		);

		return $propDefs;
	}

	/**
	 * @param int $id
	 * @param string $languageTag
	 * @return ConfigboxRecordStore|ConfigboxShopData|null Hydrated ConfigboxRecordStore, plus the legacy `shopcountry` key
	 * @throws Exception
	 */
	function getRecord($id, $languageTag = '') {
		$record = parent::getRecord($id, $languageTag);

		// Just for legacy support (shopcountry used to be a string input, now stored as country_id)
		if ($record->country_id) {
			$country = ConfigboxCountryHelper::getCountry($record->country_id);
			$record->shopcountry = $country->country_name;
		}
		else {
			$record->shopcountry = '';
		}

		return $record;
	}

	/**
	 * Stores the record and makes ConfigboxStoreHelper read it again - it keeps the store record for
	 * the rest of the request.
	 *
	 * @param object $data
	 * @return mixed What KenedoModel::store() returns
	 * @throws Exception
	 */
	function store($data) {
		$response = parent::store($data);
		ConfigboxStoreHelper::forgetStoreRecords();
		return $response;
	}

	/**
	 * @param array $filters
	 * @param array $pagination
	 * @param array $sortSpecs
	 * @param string $languageTag
	 * @param bool $countOnly
	 * @return int|ConfigboxRecordStore[]
	 * @throws Exception
	 */
	function getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false) {
		return parent::getRecords($filters, $pagination, $sortSpecs, $languageTag, $countOnly);
	}

}