<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use CbSettings;
use ConfigboxCountryData;
use ConfigboxCountryHelper;
use ConfigboxCurrencyData;
use ConfigboxCurrencyHelper;
use ConfigboxPlatformLanguageData;
use ConfigboxShopData;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Assistant\Views\Admin\SetupAssistantView as ConfigboxViewAdminsetupassistant;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Platform\OnlyWhere;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Store\Controllers\Admin\PostInstallController as ConfigboxControllerAdminpostinstall;
use Rovexo\CbxCore\Store\Models\PostInstallModel as ConfigboxModelPostInstall;
use Rovexo\CbxCore\Store\Views\Admin\PostInstallView as ConfigboxViewAdminpostinstall;

use function count;

#[LegacyName('ConfigboxViewAdminpostinstall')]
class PostInstallView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminpostinstall';

	public $component = 'com_configbox';
	public $controllerName = 'adminpostinstall';

	/**
	 * @var string Licence key
	 */
	public $licenseKey;

	/**
	 * @var ConfigboxShopData
	 */
	public $shopData;

	/**
	 * @var ConfigboxPlatformLanguageData[]
	 */
	public $languages;

	/**
	 * @var string[] Language tags the user has selected
	 */
	public $selectedLanguageTags;

	/**
	 * @var ConfigboxCurrencyData
	 */
	public $baseCurrency;

	/**
	 * @var ConfigboxCurrencyData[]
	 */
	public $currencies;

	/**
	 * @var ConfigboxCountryData[]
	 */
	public $countries;

	/**
	 * @var string[]
	 */
	public $countryOptions;

	/**
	 * @var float
	 */
	public $defaultTaxRate = 21;

	/**
	 * @var string
	 */
	public $urlDashboard;

	/**
	 * @var string Where the first steps go on: the setup assistant's first step
	 */
	public $urlAssistant;

	/**
	 * @var int Since shop data stores country name only we store previosly selected ID in KSession
	 * @see ConfigboxControllerAdminpostinstall::storeTaxData
	 */
	public $selectedCountryId;

	/**
	 * @var int
	 */
	public $currentStep;

	/**
	 * @var string
	 */
	public $platformName;

	/** @var int The step that follows the licence key: the languages, unless the host has the choice of them */
	public $stepAfterLicence = 2;

	/** @var int The step that follows the languages: the currencies, unless the host has them */
	public $stepAfterLanguages = 3;

	/**
	 * @return ConfigboxModelPostInstall
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPostInstall');
	}

	function getJsInitCallsEach() {
		return array(
			'configbox/postinstall::initPostInstall'
		);
	}

	function prepareTemplateVars() {

		$this->currentStep = KRequest::getInt('step', 1);

		$this->selectedLanguageTags = KenedoLanguageHelper::getActiveLanguageTags();
		$this->languages = KenedoPlatform::p()->getLanguages();

		// Hotfix to add a possibly failed initial adding of active language
		if (count($this->selectedLanguageTags) == 0) {
			$languageTag = KenedoPlatform::p()->getLanguageTag();
			$db = KenedoPlatform::getDb();
			$query = "INSERT INTO #__cbx_active_languages VALUES ('".$db->getEscaped($languageTag)."')";
			$db->setQuery($query);
			$db->query();
			$this->selectedLanguageTags = KenedoLanguageHelper::getActiveLanguageTags();
		}

		$this->licenseKey = (string) CbSettings::getInstance()->get('product_key');

		// For a store's own template of the steps
		$this->platformName = KenedoPlatform::getName();

		$onlyWhere = Cbx::get(OnlyWhere::class);
		$this->stepAfterLanguages = $onlyWhere->is(OnlyWhere::CBX_SETS_PRICES) ? 3 : 6;
		$this->stepAfterLicence = $onlyWhere->is(OnlyWhere::LANGUAGES_ARE_ASKED) ? 2 : $this->stepAfterLanguages;

		$this->urlDashboard = KLink::getRoute('index.php?option=com_configbox&controller=admindashboard', false);
		$this->urlAssistant = ConfigboxViewAdminsetupassistant::getStepUrl('features');

		$this->shopData = KenedoModel::getModel('ConfigboxModelShopData')->getRecord(1);

		$this->countries = ConfigboxCountryHelper::getCountries();

		$this->countryOptions = array(''=>'');
		foreach ($this->countries as $country) {
			$this->countryOptions[$country->id] = $country->country_name;
		}

		$taxRates = KenedoModel::getModel('ConfigboxModelTaxClasses')->getRecords();
		if (count($taxRates)) {
			$this->defaultTaxRate = $taxRates[0]->default_tax_rate;
		}

		$this->baseCurrency = ConfigboxCurrencyHelper::getBaseCurrency();

		$this->currencies = ConfigboxCurrencyHelper::getCurrencies();
		foreach ($this->currencies as $key=>$currency) {
			if ($currency->code == $this->baseCurrency->code) {
				unset($this->currencies[$key]);
			}
		}

	}
	
}
