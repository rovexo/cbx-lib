<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use CbSettings;
use ConfigboxApiResponse;
use ConfigboxCacheHelper;
use ConfigboxCountryHelper;
use ConfigboxCurrencyHelper;
use ConfigboxSystemVars;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Catalog\Translation\WebAddresses;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Platform\OnlyWhere;
use Rovexo\CbxCore\Framework\Properties\Types\NumberProperty as KenedoPropertyNumber;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Controllers\Admin\PostInstallController as ConfigboxControllerAdminpostinstall;
use Rovexo\CbxCore\Store\Models\PostInstallModel as ConfigboxModelPostInstall;
use Rovexo\CbxCore\Store\Views\Admin\PostInstallView as ConfigboxViewAdminpostinstall;

use function array_slice;
use function array_values;
use function count;
use function filter_var;
use function implode;
use function in_array;
use function is_array;
use function is_numeric;
use function ltrim;
use function round;
use function stripos;
use function strlen;
use function strtoupper;
use function trim;

#[LegacyName('ConfigboxControllerAdminpostinstall')]
class PostInstallController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminpostinstall';

	/**
	 * @return ConfigboxModelPostInstall
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPostInstall');
	}

	/**
	 * @return ConfigboxViewAdminpostinstall
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminpostinstall');
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * The first-run wizard is the setup assistant's phase "Your store" now (licence, business, languages, currencies
	 * and prices): its page goes there. Its store tasks stay for scripts that still post to them.
	 */
	function display() {
		return $this->getResponses()->redirect(KLink::getRoute('index.php?option=com_configbox&controller=adminsetupassistant', false));
	}

	function storeLicenseKey() {

		$licenseKey = KRequest::getString('licenseKey');

		// Start validation
		$validationIssues = array();

		// The field is never prefilled with the stored key: nothing entered keeps a stored one.
		if (trim($licenseKey) == '' && (string) CbSettings::getInstance()->get('product_key') !== '') {
			ConfigboxApiResponse::ok(array('stepDone' => true))->send();
			return;
		}

		if (trim($licenseKey) == '') {
			$validationIssues['licenseKey'] = KText::_('Please enter your license key.');
		}

		// Give feedback on validation issues
		if (count($validationIssues)) {
			$this->sendWizardValidationFailure($validationIssues);
			return;
		}

		$db = KenedoPlatform::getDb();

		$query = "UPDATE `#__cbx_config` SET `product_key` = '".$db->getEscaped($licenseKey)."' WHERE `id` = 1";
		$db->setQuery($query);
		$db->query();

		// Neither languages nor prices to ask for: this was the last step
		$onlyWhere = Cbx::get(OnlyWhere::class);
		if (!$onlyWhere->is(OnlyWhere::LANGUAGES_ARE_ASKED) && !$onlyWhere->is(OnlyWhere::CBX_SETS_PRICES)) {
			ConfigboxSystemVars::setVar('post_install_done', '1');
		}

		ConfigboxApiResponse::ok(array('stepDone' => true))->send();

	}

	function storeShopData() {

		$email = KRequest::getString('email');
		$website = KRequest::getString('shopWebsite');
		$shopName = KRequest::getString('shopName');

		// Prepend scheme to website just for validation since I can't get filter_var to ignore a missing scheme
		if (stripos($website, 'http:') !== 0 && stripos($website, 'https:') !== 0) {
			$scheme = KenedoPlatform::p()->requestUsesHttps() ? 'https' : 'http';
			$websiteNormalized = $scheme.'://'.ltrim($website,'/');
		}
		else {
			$websiteNormalized = $website;
		}

		// Start validation
		$validationIssues = array();

		// Check the supplied email address
		if (filter_var($email, FILTER_VALIDATE_EMAIL) == false) {
			$validationIssues['email'] = KText::_('Email does not appear to be valid.');
		}

		// Check the supplied website
		if (filter_var($websiteNormalized, FILTER_VALIDATE_URL) == false) {
			$validationIssues['shopWebsite'] = KText::_('Shop website URL does not appear to be valid.');
		}

		// See if shop name was supplied
		if (empty($shopName)) {
			$validationIssues['shopName'] = KText::_('Please enter a store name.');
		}

		// Give feedback on validation issues
		if (count($validationIssues)) {
			$this->sendWizardValidationFailure($validationIssues);
			return;
		}

		// Get the existing shop data record and update
		$shopModel = KenedoModel::getModel('ConfigboxModelShopData');
		$shopData = $shopModel->getRecord(1);
		$shopData->shopname = $shopName;
		$shopData->shopwebsite = $website;
		$shopData->shopemailsales = $email;
		$shopData->shopemailsupport = $email;

		$configModel = KenedoModel::getModel('ConfigboxModelConfig');
		$configData = $configModel->getRecord(1);
		$configData->review_notification_email = KRequest::getString('email');

		try {

			$shopModel->prepareForStorage($shopData);
			$shopModel->validateData($shopData);
			$shopModel->store($shopData);

			$configModel->prepareForStorage($configData);
			$configModel->validateData($configData);
			$configModel->store($configData);

		}
		catch (KenedoValidationException $e) {
			$this->sendStepFailure($e->getMessages());
			return;
		}
		catch (KenedoSystemException $e) {
			$this->sendSystemFailure($e, 'SETUP_STEP_FAILED', KText::_('This step could not be completed.'));
			return;
		}

		ConfigboxCacheHelper::purgeCache();

		ConfigboxApiResponse::ok(array('stepDone' => true))->send();

	}

	function storeTaxData() {

		$taxRate = KRequest::getString('taxRate');
		$taxRate = KText::getNormalizedNumber($taxRate);
		$countryId = KRequest::getInt('countryId');
		$taxMode = KRequest::getString('taxMode');

		$issues = array();

		if (!is_numeric($taxRate)) {
			$issues['taxRate'] = KText::_('The tax rate does not appear like a valid number.');
		}

		if ($taxRate > 100) {
			$issues['taxRate'] = KText::_('The tax rate does not appear right, it is above 100. Do you use the right decimal symbol?');
		}

		if (empty($countryId)) {
			$issues['countryId'] = KText::_('Please pick a country.');
		}
		if (empty($taxMode)) {
			$issues['taxMode'] = KText::_('Please pick tax mode.');
		}

		if (count($issues)) {
			$this->sendWizardValidationFailure($issues);
			return;
		}

		$db = KenedoPlatform::getDb();

		try {

			$db->startTransaction();

			// Store the requested default tax rate to all tax classes
			$taxClassModel = KenedoModel::getModel('ConfigboxModelTaxClasses');
			$taxClasses = $taxClassModel->getRecords();
			// Plain numbers: the rate and the records from the database. Read in the admin's notation, a German admin's
			// 19.000 became nineteen thousand ("Out of range value for column 'default_tax_rate'").
			$plainBefore = KenedoPropertyNumber::$readPlainNumbers;
			KenedoPropertyNumber::$readPlainNumbers = true;
			try {
				foreach ((array) $taxClasses as $taxClass) {
					$taxClass->default_tax_rate = round((float) $taxRate, 3);
					$taxClassModel->prepareForStorage($taxClass);
					$taxClassModel->store($taxClass);
				}
			}
			finally {
				KenedoPropertyNumber::$readPlainNumbers = $plainBefore;
			}

			// Store the requested country ID (and make sure state ID makes sense)
			$shopModel = KenedoModel::getModel('ConfigboxModelShopData');
			$shopData = $shopModel->getRecord(1);
			$shopData->country_id = $countryId;

			// Just in case there is a state_id set already (and it does not match the country or that state doesn't
			// exist), then set it to NULL
			if ($shopData->state_id != NULL) {
				$state = ConfigboxCountryHelper::getState($shopData->state_id);
				if (!$state || $state->country_id != $countryId) {
					$shopData->state_id = NULL;
				}
			}

			$shopModel->store($shopData);

			// Go set any customer group to the requested tax mode
			$groupsModel = KenedoModel::getModel('ConfigboxModelCustomerGroups');
			$groups = $groupsModel->getRecords();

			foreach ($groups as $group) {

				$group->b2b_mode = ($taxMode == 'b2b') ? '1':'0';

				$groupsModel->prepareForStorage($group);
				$groupsModel->store($group);

			}

			$db->commitTransaction();

		}
		catch (KenedoValidationException $e) {
			// A refused value in the wizard is the operator's to correct, so they get the reason rather
			// than being told to contact CBCRV LLC about a system error.
			$db->rollbackTransaction();
			$this->sendStepFailure($e->getMessages());
			return;
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			$msg = KText::_('A system error occured during storing tax data. Please contact CBCRV LLC to resolve this issue.');
			$this->sendStepFailure(array($msg));
			return;
		}

		ConfigboxCacheHelper::purgeCache();

		ConfigboxApiResponse::ok(array('stepDone' => true))->send();

	}

	function storeLanguageTags() {

		$languageTags = KRequest::getArray('languageTags');

		$issues = array();

		if (!is_array($languageTags) || count($languageTags) == 0) {
			$issues['languageTags'] = KText::_('Please select at least one language.');
		}

		if (count($issues)) {
			$this->sendWizardValidationFailure($issues);
			return;
		}

		$db = KenedoPlatform::getDb();

		try {

			$db->startTransaction();

			// Set the default language tag to NULL to avoid inconsistencies (will be set later below)
			$query = "UPDATE `#__cbx_config` SET `language_tag` = NULL";
			$db->setQuery($query);
			$db->query();

			// Delete any existing languages
			$query = "DELETE FROM `#__cbx_active_languages`";
			$db->setQuery($query);
			$db->query();

			// Prepare the language tags for inserting
			$tags = array();
			foreach ($languageTags as $tag) {
				$tags[] = "('".$db->getEscaped($tag)."')";
			}

			// Insert the requested tags
			$query = "INSERT INTO `#__cbx_active_languages` (`tag`) VALUES ".implode(',', $tags);
			$db->setQuery($query);
			$db->query();

			// Figure out what to use as default language tag
			$platformLanguage = KenedoPlatform::p()->getLanguageTag();
			// See if the current platform's language tag is in the mix, then use it, otherwise take the first one we got
			if (in_array($platformLanguage, $languageTags)) {
				$defaultTag = $platformLanguage;
			}
			else {
				$defaultTag = $languageTags[0];
			}

			// Finally set the default language tag
			$query = "UPDATE `#__cbx_config` SET `language_tag` = '".$db->getEscaped($defaultTag)."'";
			$db->setQuery($query);
			$db->query();

			$db->commitTransaction();

		}
		catch (KenedoValidationException $e) {
			$db->rollbackTransaction();
			$this->sendStepFailure($e->getMessages());
			return;
		}
		catch (Exception $e) {
			KLog::logException($e);
			$db->rollbackTransaction();
			$msg = KText::_('A system error occurred during storing language data. Please contact CBCRV LLC to resolve this issue.');
			$this->sendStepFailure(array($msg));
			return;
		}

		// Products that are there already can be opened in the new languages
		Cbx::get(WebAddresses::class)->complete($languageTags);

		ConfigboxCacheHelper::purgeCache();

		// The steps about prices do not come where the host has the prices: this was the last one
		if (!Cbx::get(OnlyWhere::class)->is(OnlyWhere::CBX_SETS_PRICES)) {
			ConfigboxSystemVars::setVar('post_install_done', '1');
		}

		ConfigboxApiResponse::ok(array('stepDone' => true))->send();

	}

	function storeCurrencies() {

		$currentBaseCurrency = ConfigboxCurrencyHelper::getBaseCurrency();

		$baseCurrency = array(
			'id' => ($currentBaseCurrency) ? $currentBaseCurrency->id : NULL,
			'title' => KRequest::getString('baseCurrencyTitle'),
			'symbol' => KRequest::getString('baseCurrencySymbol'),
			'code' => KRequest::getString('baseCurrencyCode'),
			'multiplicator' => 1,
			'base' => '1',
			'default' => '1',
			'published' => '1',
			'ordering' => 0,
		);

		$reqCurrencies = KRequest::getArray('currencies');

		$currencies = array($baseCurrency);

		foreach ($reqCurrencies as $reqCurrency) {
			$currencies[] = array(
				'id' => $reqCurrency['id'],
				'title' => $reqCurrency['title'],
				'symbol' => $reqCurrency['symbol'],
				'code' => strtoupper($reqCurrency['code']),
				'multiplicator' => KText::getNormalizedNumber($reqCurrency['multiplier']),
				'base' => '0',
				'default' => '0',
				'published' => '1',
				'ordering' => 0,
			);
		}

		$usedCodes = array();
		$errors = array();

		foreach ($currencies as $currency) {

			if (empty($currency['title']) && empty($currency['symbol']) && empty($currency['code']) && empty($currency['multiplicator'])) {
				$errors[] = KText::_('Make sure all fields are filled out.');
			}

			if (strlen($currency['code']) != 3) {
				$errors[] = KText::_('Currency codes must adhere to the ISO 4217 standard. Use the typical 3 letter codes.');
			}

			if ($currency['multiplicator'] <= 0) {
				$errors[] = KText::_('One of the exchange rates seems wrong. Make sure to enter only numbers higher than zero.');
			}

			if (isset($usedCodes[$currency['code']])) {
				$errors[] = KText::_('You have a duplicate currency code in the list.');
			}
			$usedCodes[$currency['code']] = true;

		}

		if (count($errors)) {
			$this->sendStepFailure($errors);
			return;
		}

		$usedCodes = array();
		foreach ($currencies as $currency) {
			$usedCodes[] = "'".$currency['code']."'";
		}

		$db = KenedoPlatform::getDb();

		try {

			$db->startTransaction();

			$query = "DELETE FROM `#__cbx_currencies` WHERE `code` NOT IN (".implode(',', $usedCodes).")";
			$db->setQuery($query);
			$db->query();

			$model = KenedoModel::getModel('ConfigboxModelCurrencies');

			$languageTags = KenedoLanguageHelper::getActiveLanguageTags();

			foreach ($currencies as $currency) {
				$record = (object) $currency;

				foreach ($languageTags as $languageTag) {
					// The per-language key the translatable property reads (title_en_GB) - 'title-en-GB' left
					// every title empty, and the step refused with 'Field Title cannot be empty'.
					$key = KenedoLanguageHelper::getTranslationKey('title', $languageTag);
					$record->{$key} = $record->title;
				}


				$model->prepareForStorage($record);
				$model->validateData($record);
				$model->store($record);

			}

			$db->commitTransaction();

		}
		catch (KenedoValidationException $e) {
			$db->rollbackTransaction();
			$this->sendStepFailure($e->getMessages());
			return;
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			$msg = KText::_('A system error occured during storing currency data. Please contact CBCRV LLC to resolve this issue.');
			$this->sendStepFailure(array($msg));
			return;
		}

		ConfigboxCacheHelper::purgeCache();

		ConfigboxSystemVars::setVar('post_install_done', '1');

		ConfigboxApiResponse::ok(array('stepDone' => true))->send();

	}


	/**
	 * Reports a wizard step's field-level validation failure.
	 *
	 * The wizard collects issues as a map of form-field id => message, which is what its JS highlights
	 * with. The contract's shape is a list of {field, code, message}, so the map is converted here
	 * rather than in five places.
	 *
	 * @param array $issues field id => message
	 * @return void
	 */
	protected function sendWizardValidationFailure($issues) {

		$response = ConfigboxApiResponse::validationFailed('VALIDATION_FAILED', KText::_('Please check the highlighted fields.'));

		foreach ((array) $issues as $field => $message) {
			$response->addIssue($field, 'INVALID', $message);
		}

		$response->send();

	}

	/**
	 * Reports a wizard step that could not be completed for a reason other than field validation.
	 *
	 * @param array $errors
	 * @return void
	 */
	protected function sendStepFailure($errors) {

		$errors = array_values((array) $errors);

		ConfigboxApiResponse::conflict('SETUP_STEP_FAILED', (count($errors)) ? $errors[0] : KText::_('This step could not be completed.'))
			->addErrorsFromMessages('SETUP_STEP_FAILED', array_slice($errors, 1))
			->send();

	}

}
