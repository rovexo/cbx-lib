<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\HostCommerce;

/**
 * Your business: the store's name, website, country and e-mail address - the Store information record's own
 * fields, shown and stored through its model (ConfigboxModelShopData), so a store's own properties of that record
 * can be added to the step through onConfigboxGetSetupSteps (append the property's name to `fields`).
 *
 * The address and the VAT ID are under a closed section: invoices need them, the shop does not.
 *
 * The step took over the old "Your store's e-mail address" step (key notifications, still accepted) and the first-run
 * wizard's store data.
 */
class ConfigboxSetupStepBusiness extends ConfigboxSetupStep {

	/** What the store cannot sell without (the rest is asked, not required). */
	const NEEDED = array('shopname', 'country_id', 'shopemailsales');

	public function getDefinition() {
		return array(
			'type' => 'fields',
			'phase' => 'store',
			'position' => 30,
			'required' => true,
			'features' => array(ConfigboxSetupAssistant::EVERY_STORE),
			'title' => KText::_('SETUP_STEP_BUSINESS', 'Your business'),
			'intro' => KText::_('SETUP_STEP_BUSINESS_INTRO_SHORT', 'Who sells, from where, and where store e-mails come from.'),
			'about' => KText::_('SETUP_STEP_BUSINESS_ABOUT', 'Customers see these in every e-mail, quote and invoice. The country decides which legal and tax rules the next phase shows. Your copies of new orders and quote requests go to the store’s e-mail address.'),
			'skip' => '',
			'help' => 'your-business',
			'model' => 'ConfigboxModelShopData',
			'recordId' => 1,
			'columns' => 2,
			'fields' => array('shopname', 'shopcompanyname', 'country_id', 'shopwebsite', 'shopemailsales'),
			'neededFields' => self::NEEDED,
			'fieldLabels' => array(
				'shopname' => KText::_('SETUP_BUSINESS_LABEL_NAME', 'Store name'),
				'shopcompanyname' => KText::_('SETUP_BUSINESS_LABEL_COMPANY', 'Company name'),
				'country_id' => KText::_('SETUP_BUSINESS_LABEL_COUNTRY', 'Country of your business'),
				'shopwebsite' => KText::_('SETUP_BUSINESS_LABEL_WEBSITE', 'Website'),
				'shopemailsales' => KText::_('SETUP_BUSINESS_LABEL_EMAIL', 'Your store’s e-mail address'),
				'shopemailcopies' => KText::_('SETUP_BUSINESS_LABEL_COPIES', 'Send the copies to'),
				'shopaddress1' => KText::_('SETUP_BUSINESS_LABEL_STREET', 'Street and number'),
				'shopzipcode' => KText::_('SETUP_BUSINESS_LABEL_POSTCODE', 'Postcode'),
				'shopcity' => KText::_('SETUP_BUSINESS_LABEL_CITY', 'City'),
				'shopuid' => KText::_('SETUP_BUSINESS_LABEL_VATID', 'VAT ID'),
			),
			'fieldHelps' => array(
				'shopname' => KText::_('SETUP_BUSINESS_HELP_NAME', 'Shown in e-mails, on quotes and in the browser tab.'),
				'shopcompanyname' => KText::_('SETUP_BUSINESS_HELP_COMPANY', 'The legal name, for invoices and legal texts.'),
				'country_id' => KText::_('SETUP_BUSINESS_HELP_COUNTRY', 'Decides the legal and tax questions later. Asked only here.'),
				'shopwebsite' => '',
				'shopemailsales' => KText::_('SETUP_BUSINESS_HELP_EMAIL', 'Store e-mails go out from it, and your copies of new orders and quote requests come to it.'),
				'shopemailcopies' => KText::_('SETUP_BUSINESS_HELP_COPIES', 'Your copies of new orders and quote requests go here instead.'),
				'shopaddress1' => '',
				'shopzipcode' => '',
				'shopcity' => '',
				'shopuid' => KText::_('SETUP_BUSINESS_HELP_VATID', 'Checked with the EU’s VIES service when you save.'),
			),
			'fieldWidths' => array('shopuid' => 'newrow'),
			'partsUnder' => array('shopwebsite' => 'business_website', 'shopuid' => 'business_vatid'),
			'sections' => array(
				'copies' => array(
					'title' => KText::_('SETUP_BUSINESS_COPIES_TOGGLE', 'Send the copies to another address'),
					'style' => 'link',
					'columns' => 2,
					'fields' => array('shopemailcopies'),
				),
				'address' => array(
					'title' => KText::_('SETUP_STEP_BUSINESS_ADDRESS', 'Address and VAT ID'),
					'hint' => KText::_('SETUP_STEP_BUSINESS_ADDRESS_HINT', 'needed for invoices, you can add it later'),
					'columns' => 3,
					'fields' => array('shopaddress1', 'shopzipcode', 'shopcity', 'shopuid'),
				),
			),
		);
	}

	/** @var string What the answer to the save says besides "Saved" (VIES could not be reached), see getNotice() */
	protected $notice = '';

	/** Digits after the prefix of the EU VAT IDs of a fixed length - for "VAT IDs from Austria have 8 digits after ATU". */
	const VAT_DIGITS = array('AT' => array('ATU', 8), 'DE' => array('DE', 9), 'DK' => array('DK', 8), 'EE' => array('EE', 9),
		'EL' => array('EL', 9), 'FI' => array('FI', 8), 'HU' => array('HU', 8), 'IT' => array('IT', 11), 'LU' => array('LU', 8),
		'LV' => array('LV', 11), 'MT' => array('MT', 8), 'PL' => array('PL', 10), 'PT' => array('PT', 9), 'SE' => array('SE', 12),
		'SI' => array('SI', 8), 'SK' => array('SK', 10), 'HR' => array('HR', 11));

	/**
	 * The website: proposed from the site's own address while it is empty, and "Found on your site" under it while
	 * it is that address (part business_website). The store's name: proposed from the website's name while it is empty. The VAT ID's last answer from VIES (part business_vatid).
	 *
	 * @param ConfigboxViewAdminsetupassistant $view
	 */
	public function prepareFields($view) {

		$siteUrl = rtrim((string) KenedoPlatform::p()->getUrlBase(), '/');
		$siteHost = strtolower((string) parse_url($siteUrl, PHP_URL_HOST));

		if ($view->record && trim((string) $view->record->shopwebsite) === '' && $siteHost !== '') {
			$view->record->shopwebsite = $siteUrl;
		}

		// The store's name: proposed from the website's own name (Joomla's site name, WordPress's site title, Magento's
		// store name) while it is empty - stored only when the owner saves the step
		$platform = KenedoPlatform::p();
		if ($view->record && trim((string) $view->record->shopname) === '') {
			$view->record->shopname = (string) $platform->getSiteName();
		}

		$website = $view->record ? trim((string) $view->record->shopwebsite) : '';
		$websiteHost = strtolower((string) parse_url((strpos($website, '://') === false ? 'https://' : '').$website, PHP_URL_HOST));
		$view->stepData['websiteFound'] = ($siteHost !== '' && preg_replace('/^www\./', '', $websiteHost) === preg_replace('/^www\./', '', $siteHost));

		$vatId = $view->record ? trim((string) $view->record->shopuid) : '';
		$view->stepData['vatCheck'] = ($vatId !== '') ? ConfigboxVatIdValidation::describe(ConfigboxVatIdValidation::getLatestResult($vatId)) : null;
	}

	/**
	 * The VAT ID, when one is posted: well-formed for its country, then checked with VIES. Refused when it is not
	 * well-formed or VIES does not know it - the message says what is wrong and what is right ("VAT IDs from
	 * Austria have 8 digits after ATU – this one has 7"). Saved with a note when VIES cannot be reached, and when the
	 * ID is from another country than the business ("This VAT ID is from Austria, your business is in Switzerland").
	 * A business outside the EU is not checked with VIES at all.
	 *
	 * @throws KenedoValidationException
	 */
	public function validate() {

		$this->notice = '';
		$posted = KRequest::getString('shopuid', '');
		$label = KText::_('SETUP_BUSINESS_LABEL_VATID', 'VAT ID');
		$vatId = ConfigboxTaxTreatment::normalizeVatId($posted);

		if ($vatId === '') {
			return;
		}

		$prefix = substr($vatId, 0, 2);

		// Not an EU VAT ID (a Swiss UID, a GST number): stored as it is, VIES knows none of them.
		if (!ConfigboxVatIdValidation::isViesPrefix($prefix)) {
			return;
		}

		// The business's country as posted (the step asks it beside the VAT ID), else as stored
		$countryId = KRequest::getInt('country_id', 0);
		if (!$countryId) {
			$record = KenedoModel::getModel('ConfigboxModelShopData')->getRecord(1);
			$countryId = $record ? (int) $record->country_id : 0;
		}
		$iso = $countryId ? strtoupper((string) ConfigboxCountryHelper::getCountry2Code($countryId)) : '';
		// The country the VAT ID is from: Greece's prefix is EL, Northern Ireland's XI (a business in the UK)
		$idCountry = ($prefix === 'EL') ? 'GR' : (($prefix === 'XI') ? 'GB' : $prefix);
		$otherCountry = ($iso !== '' && $idCountry !== $iso)
			? sprintf(KText::_('SETUP_BUSINESS_VATID_OTHER_COUNTRY', 'This VAT ID is from %1$s, your business is in %2$s – check that both are right.'), ConfigboxComplianceRules::getCountryName($idCountry), ConfigboxComplianceRules::getCountryName($iso))
			: '';

		// VIES checks the VAT IDs of businesses in the EU (and Northern Ireland's): a business elsewhere - a store that
		// moved to Switzerland with its Austrian ID still in the field - is not sent there.
		if ($iso !== '' && !ConfigboxComplianceRules::isEuCountry($iso) && !($iso === 'GB' && $prefix === 'XI')) {
			if ($otherCountry !== '') {
				$this->notice = KText::_('SETUP_SAVED_SENTENCE', 'Saved.').' '.$otherCountry.' '.KText::_('SETUP_BUSINESS_VATID_NOT_SENT', 'It was not checked with VIES, which checks the VAT IDs of businesses in the EU.');
			}
			return;
		}

		if (!ConfigboxTaxTreatment::isWellFormedVatId($vatId)) {
			throw $this->fieldError('shopuid', $label, trim(KText::_('SETUP_BUSINESS_VATID_FORM', 'This is not a VAT ID of that form.').' '.$this->describeLength($vatId)));
		}

		$result = ConfigboxVatIdValidation::check($vatId, 'admin', true);
		$status = $result ? (string) $result->status : ConfigboxVatIdValidation::STATUS_UNCHECKED;

		if ($status === ConfigboxVatIdValidation::STATUS_INVALID || $status === ConfigboxVatIdValidation::STATUS_BAD_INPUT) {
			throw $this->fieldError('shopuid', $label, trim(KText::_('SETUP_BUSINESS_VATID_UNKNOWN', 'VIES does not know this VAT ID.').' '.$this->describeLength($vatId)));
		}

		if ($status === ConfigboxVatIdValidation::STATUS_UNAVAILABLE) {
			$this->notice = KText::_('SETUP_BUSINESS_VATID_UNREACHABLE', 'Saved. VIES could not be reached, so your VAT ID is not confirmed yet – it is checked again the next time you save.');
		}

		// Known to VIES, but from another country than the business's: saved, and said
		if ($otherCountry !== '') {
			$this->notice = trim(($this->notice !== '' ? $this->notice : KText::_('SETUP_SAVED_SENTENCE', 'Saved.')).' '.$otherCountry);
		}
	}

	/**
	 * @return string What the answer to the save says besides "Saved"
	 */
	public function getNotice() {
		return $this->notice;
	}

	/**
	 * "VAT IDs from Austria have 8 digits after ATU – this one has 7." for the countries of a fixed length, '' else.
	 *
	 * @param string $vatId Normalized
	 * @return string
	 */
	protected function describeLength($vatId) {
		$prefix = substr($vatId, 0, 2);
		if (!isset(self::VAT_DIGITS[$prefix])) {
			return '';
		}
		list($start, $digits) = self::VAT_DIGITS[$prefix];
		$rest = (strpos($vatId, $start) === 0) ? substr($vatId, strlen($start)) : substr($vatId, 2);
		$has = strlen(preg_replace('/\D/', '', $rest));
		$countryCode = ($prefix === 'EL') ? 'GR' : $prefix;
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `country_name` FROM `#__cbx_countries` WHERE `country_2_code` = :code LIMIT 1", array('code' => $countryCode));
		$storeName = (string) $db->loadResult();
		$country = ConfigboxCountryHelper::getLocalizedName($countryCode, ($storeName !== '') ? $storeName : $countryCode);
		if ($has === $digits) {
			return sprintf(KText::_('SETUP_BUSINESS_VATID_DIGITS_OK', 'VAT IDs from %1$s have %2$d digits after %3$s.'), $country, $digits, $start);
		}
		return sprintf(KText::_('SETUP_BUSINESS_VATID_DIGITS', 'VAT IDs from %1$s have %2$d digits after %3$s – this one has %4$d.'), $country, $digits, $start, $has);
	}

	/**
	 * On Magento the store's name, address and e-mail are Magento's own settings (the first-run wizard skipped them too).
	 */
	public function isAvailable() {
		return !Cbx::get(HostCommerce::class)->hostOwnsCheckout();
	}

	public function isDoneFromData() {
		return (count($this->getMissing()) === 0);
	}

	public function getMissing() {

		$record = KenedoModel::getModel('ConfigboxModelShopData')->getRecord(1);
		$missing = array();

		if (!$record || trim((string) $record->shopname) === '') {
			$missing[] = array('title' => KText::_('SETUP_STEP_BUSINESS_MISSING_NAME', 'The store’s name'), 'problem' => '', 'field' => 'shopname');
		}
		if (!$record || (int) $record->country_id === 0) {
			$missing[] = array('title' => KText::_('SETUP_STEP_BUSINESS_MISSING_COUNTRY', 'The country of your business'), 'problem' => '', 'field' => 'country_id');
		}
		if (!$record || !filter_var(trim((string) $record->shopemailsales), FILTER_VALIDATE_EMAIL)) {
			$missing[] = array('title' => KText::_('SETUP_STEP_BUSINESS_MISSING_EMAIL', 'The store’s e-mail address'), 'problem' => KText::_('SETUP_STEP_BUSINESS_MISSING_EMAIL_PROBLEM', 'The store sends its e-mails from it, and your copies of orders go to it.'), 'field' => 'shopemailsales');
		}

		return $missing;
	}

	public function getSummary() {
		$record = KenedoModel::getModel('ConfigboxModelShopData')->getRecord(1);
		if (!$record) {
			return array();
		}
		$parts = array_filter(array(
			trim((string) $record->shopname),
			((int) $record->country_id) ? ConfigboxCountryHelper::getCountryName((int) $record->country_id) : '',
			trim((string) $record->shopemailsales),
		));
		return $parts ? array(implode(' · ', $parts)) : array();
	}

}
