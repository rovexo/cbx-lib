<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\OnlyWhere;

/**
 * Languages, currencies and prices: the languages the store speaks, its main currency and the ones customers may
 * switch to, whether prices are shown with VAT or without, and the standard VAT rate. What the first-run wizard
 * (adminpostinstall) asked in three steps, now one.
 *
 * The VAT rate goes into every tax class (their default rate) - the wizard's way, so a fresh store charges the right
 * rate before anybody opened the tax classes. "With VAT / without VAT" is asked per customer group and goes into that
 * group's b2b_mode (the group form's "Tax display mode": B2C with VAT, B2B without) - a trade group keeps its net prices
 * while the default group shows gross ones. A store with only its default group reads it as one question.
 *
 * Done from the shop's data once the first-run wizard was finished (post_install_done) - an upgrader set all of this
 * long ago. On a fresh install the defaults CBX put in are not an answer: the step stays required until it is saved.
 */
class ConfigboxSetupStepPrices extends ConfigboxSetupStep {

	/** The ISO 4217 codes in use - the main currency's list. */
	const ISO_CODES = array(
		'AED', 'AFN', 'ALL', 'AMD', 'ANG', 'AOA', 'ARS', 'AUD', 'AWG', 'AZN', 'BAM', 'BBD', 'BDT', 'BGN', 'BHD', 'BIF',
		'BMD', 'BND', 'BOB', 'BRL', 'BSD', 'BTN', 'BWP', 'BYN', 'BZD', 'CAD', 'CDF', 'CHF', 'CLP', 'CNY', 'COP', 'CRC',
		'CUP', 'CVE', 'CZK', 'DJF', 'DKK', 'DOP', 'DZD', 'EGP', 'ERN', 'ETB', 'EUR', 'FJD', 'FKP', 'GBP', 'GEL', 'GHS',
		'GIP', 'GMD', 'GNF', 'GTQ', 'GYD', 'HKD', 'HNL', 'HTG', 'HUF', 'IDR', 'ILS', 'INR', 'IQD', 'IRR', 'ISK', 'JMD',
		'JOD', 'JPY', 'KES', 'KGS', 'KHR', 'KMF', 'KPW', 'KRW', 'KWD', 'KYD', 'KZT', 'LAK', 'LBP', 'LKR', 'LRD', 'LSL',
		'LYD', 'MAD', 'MDL', 'MGA', 'MKD', 'MMK', 'MNT', 'MOP', 'MRU', 'MUR', 'MVR', 'MWK', 'MXN', 'MYR', 'MZN', 'NAD',
		'NGN', 'NIO', 'NOK', 'NPR', 'NZD', 'OMR', 'PAB', 'PEN', 'PGK', 'PHP', 'PKR', 'PLN', 'PYG', 'QAR', 'RON', 'RSD',
		'RUB', 'RWF', 'SAR', 'SBD', 'SCR', 'SDG', 'SEK', 'SGD', 'SHP', 'SLE', 'SOS', 'SRD', 'SSP', 'STN', 'SYP', 'SZL',
		'THB', 'TJS', 'TMT', 'TND', 'TOP', 'TRY', 'TTD', 'TWD', 'TZS', 'UAH', 'UGX', 'USD', 'UYU', 'UZS', 'VES', 'VND',
		'VUV', 'WST', 'XAF', 'XCD', 'XOF', 'XPF', 'YER', 'ZAR', 'ZMW', 'ZWG',
	);

	public function getDefinition() {
		return array(
			'phase' => 'store',
			'position' => 40,
			'required' => true,
			'features' => array(ConfigboxSetupAssistant::EVERY_STORE),
			'title' => KText::_('SETUP_STEP_PRICES', 'Languages, currencies and prices'),
			'intro' => KText::_('SETUP_STEP_PRICES_PURPOSE', 'The languages and currencies of your store, and whether prices show with VAT.'),
			'about' => KText::_('SETUP_STEP_PRICES_ABOUT', 'Every text you write later gets one field per language chosen here. Prices are entered in the main currency; customers may switch to the others, converted with your rate. The VAT rate goes into your tax classes – change it there for goods taxed differently.'),
			'skip' => '',
			'help' => 'languages-currencies-and-prices',
		);
	}

	public function isDoneFromData() {
		return (ConfigboxSystemVars::getVar('post_install_done') == '1') ? true : null;
	}

	/**
	 * A host may keep the languages itself (WordPress), or the currencies, taxes and prices (Magento; the first-run wizard
	 * skipped the same parts there): the step asks only what CBX keeps on the platform, and is not shown where that is nothing.
	 */
	public function isAvailable() {
		return (static::asksLanguages() || static::asksPrices());
	}

	/**
	 * @return bool Whether this step asks for the languages (not on WordPress)
	 */
	public static function asksLanguages() {
		return Cbx::get(OnlyWhere::class)->is(OnlyWhere::LANGUAGES_ARE_ASKED);
	}

	/**
	 * @return bool Whether this step asks for the currencies, the VAT rate and how prices are shown (not on Magento)
	 */
	public static function asksPrices() {
		return Cbx::get(OnlyWhere::class)->is(OnlyWhere::CBX_SETS_PRICES);
	}

	public function getSummary() {

		$languages = array();
		foreach (KenedoLanguageHelper::getActiveLanguageTags() as $tag) {
			$languages[] = KenedoLanguageHelper::getLabel($tag);
		}

		$base = ConfigboxCurrencyHelper::getBaseCurrency();
		$lines = array();
		if ($languages) {
			$lines[] = implode(', ', $languages);
		}
		if ($base) {
			$lines[] = $base->code;
		}
		if (static::asksPrices()) {
			$lines = array_merge($lines, self::getDisplaySummary(self::getGroups()));
		}
		return $lines;
	}

	/**
	 * "With VAT" where every group shows prices the same way, else the groups per way: "With VAT: Default Group",
	 * "Without VAT: Trade, Key account, Partners +2".
	 *
	 * @param array[] $groups self::getGroups()
	 * @return string[]
	 */
	protected static function getDisplaySummary(array $groups) {

		$titles = array('b2c' => array(), 'b2b' => array());
		foreach ($groups as $group) {
			$titles[$group['b2b'] ? 'b2b' : 'b2c'][] = $group['title'];
		}

		if (!$titles['b2b'] || !$titles['b2c']) {
			return array($titles['b2b'] ? KText::_('SETUP_STEP_PRICES_WITHOUT_VAT', 'Without VAT') : KText::_('SETUP_STEP_PRICES_WITH_VAT', 'With VAT'));
		}

		$name = function (array $list) {
			$shown = implode(', ', array_slice($list, 0, 3));
			return (count($list) > 3) ? $shown.' '.sprintf(KText::_('SETUP_STEP_PRICES_SUMMARY_MORE', '+%d more'), count($list) - 3) : $shown;
		};

		return array(
			sprintf(KText::_('SETUP_STEP_PRICES_SUMMARY_WITH', 'With VAT: %s'), $name($titles['b2c'])),
			sprintf(KText::_('SETUP_STEP_PRICES_SUMMARY_WITHOUT', 'Without VAT: %s'), $name($titles['b2b'])),
		);
	}

	public function prepare($view) {

		$active = KenedoLanguageHelper::getActiveLanguageTags();

		$languages = array();
		foreach (KenedoPlatform::p()->getLanguages() as $language) {
			$languages[(string) $language->tag] = array(
				'label' => KenedoLanguageHelper::getLabel($language),
				'checked' => in_array((string) $language->tag, $active, true),
			);
		}

		$base = ConfigboxCurrencyHelper::getBaseCurrency();
		$baseCode = $base ? (string) $base->code : 'EUR';

		$others = array();
		foreach (ConfigboxCurrencyHelper::getCurrencies() as $currency) {
			if ((string) $currency->code !== $baseCode) {
				$others[] = array('code' => (string) $currency->code, 'rate' => KText::getLocalizedNumber($currency->multiplicator));
			}
		}

		$taxClasses = KenedoModel::getModel('ConfigboxModelTaxClasses')->getRecords();
		$rate = count($taxClasses) ? (float) $taxClasses[0]->default_tax_rate : 0.0;

		// A fresh store gets its country's standard rate offered (EU member states, from the shipped rate table) until
		// the owner saved this step once: the tax classes of a new install carry the package's rate (19), not the one of
		// the country chosen in the step before. Once saved (or on a store set up before the assistant) the tax
		// classes' rate is the owner's and is shown as it is.
		$countryRate = null;
		$shop = KenedoModel::getModel('ConfigboxModelShopData')->getRecord(1);
		if ($shop && !empty($shop->country_id)) {
			$countryRate = ConfigboxEuVatRates::rateFor(ConfigboxCountryHelper::getCountry2Code((int) $shop->country_id), 'standard');
		}
		$ownersRate = (ConfigboxSystemVars::getVar('post_install_done') == '1' || ConfigboxSetupAssistant::isDone('prices'));
		if ($countryRate !== null && !$ownersRate) {
			$rate = $countryRate;
		}

		$view->stepData = array(
			'languages' => $languages,
			'baseCode' => $baseCode,
			'currencyChoices' => self::getCurrencyChoices(),
			'others' => $others,
			'groups' => self::getGroups(),
			'groupsShowGrossToo' => (bool) CbSettings::getInstance()->get('b2b_show_gross'),
			'vatRate' => KText::getLocalizedNumber($rate),
			'rateFromCountry' => ($countryRate !== null),
			'isUpgrade' => (ConfigboxSystemVars::getVar('post_install_done') == '1'),
			'asksLanguages' => static::asksLanguages(),
			'asksPrices' => static::asksPrices(),
		);
	}

	public function store() {

		$tags = array_values(array_filter(array_map('strval', (array) KRequest::getArray('languages')), function ($tag) {
			return preg_match('/^[a-z]{2,3}-[A-Z]{2}$/', $tag) === 1;
		}));
		$known = array_keys(KenedoPlatform::p()->getLanguages());
		$tags = array_values(array_intersect($tags, $known));

		if (!$tags && static::asksLanguages()) {
			throw $this->fieldError('languages', KText::_('SETUP_STEP_PRICES_LANGUAGES', 'Languages'), KText::_('SETUP_STEP_PRICES_NO_LANGUAGE', 'Choose at least one language.'));
		}

		if (!static::asksPrices()) {
			self::storeLanguages($tags);
			ConfigboxCacheHelper::purgeCache();
			return;
		}

		$baseCode = strtoupper(trim(KRequest::getString('base_currency', '')));
		if (!preg_match('/^[A-Z]{3}$/', $baseCode)) {
			throw $this->fieldError('base_currency', KText::_('SETUP_STEP_PRICES_MAIN_CURRENCY', 'Main currency'), KText::_('SETUP_STEP_PRICES_NO_CURRENCY', 'Choose the currency your prices are in.'));
		}

		$codes = (array) KRequest::getArray('currency_code');
		$rates = (array) KRequest::getArray('currency_rate');
		$others = array();
		foreach ($codes as $index => $code) {
			$code = strtoupper(trim((string) $code));
			if ($code === '') {
				continue;
			}
			$rate = self::readNumber(isset($rates[$index]) ? (string) $rates[$index] : '');
			if (!preg_match('/^[A-Z]{3}$/', $code) || $code === $baseCode || isset($others[$code])) {
				throw $this->fieldError('currency_code['.$index.']', KText::_('SETUP_STEP_PRICES_MORE_CURRENCIES', 'More currencies for customers'), KText::_('SETUP_STEP_PRICES_CURRENCY_TWICE', 'Each currency once, and not the main currency again.'));
			}
			if ($rate === null || $rate <= 0) {
				throw $this->fieldError('currency_rate['.$index.']', KText::_('SETUP_STEP_PRICES_RATE', 'Rate'), KText::_('SETUP_STEP_PRICES_RATE_WRONG', 'Enter how much of this currency one unit of your main currency is – a number above 0.'));
			}
			$others[$code] = (float) $rate;
		}

		$vatRate = self::readNumber(KRequest::getString('vat_rate', ''));
		if ($vatRate === null || $vatRate < 0 || $vatRate >= 100) {
			throw $this->fieldError('vat_rate', KText::_('SETUP_STEP_PRICES_VAT_RATE', 'Standard VAT rate'), KText::_('SETUP_STEP_PRICES_VAT_RATE_WRONG', 'Enter the rate in percent, from 0 to 99.'));
		}

		// price_display[<group id>] = b2c | b2b. A group not posted (made in another tab meanwhile) keeps its setting.
		$displays = array();
		foreach ((array) KRequest::getArray('price_display') as $groupId => $display) {
			if (!in_array($display, array('b2c', 'b2b'), true)) {
				throw $this->fieldError('price_display_'.(int) $groupId, KText::_('SETUP_STEP_PRICES_SHOWN', 'How prices are shown'), KText::_('SETUP_STEP_PRICES_GROUP_WRONG', 'Choose with or without VAT for this customer group.'));
			}
			$displays[(int) $groupId] = ($display === 'b2b');
		}

		$db = KenedoPlatform::getDb();
		$db->startTransaction();

		// What is stored from here on is plain numbers - the rates read above, and the records read from the database
		// (a tax class's second rate 5.000): read in the admin's notation, a German admin's 5.000 became five thousand
		// ("Out of range value for column 'default_tax_rate'" for the VAT rate itself).
		$plainBefore = KenedoPropertyNumber::$readPlainNumbers;
		KenedoPropertyNumber::$readPlainNumbers = true;

		try {
			if (static::asksLanguages()) {
				self::storeLanguages($tags);
			}
			else {
				$tags = array_keys(KenedoPlatform::p()->getLanguages());
			}
			self::storeCurrencies($baseCode, $others, $tags);
			self::storeTax($vatRate, $displays);
			$db->commitTransaction();
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}
		finally {
			KenedoPropertyNumber::$readPlainNumbers = $plainBefore;
		}

		ConfigboxCacheHelper::purgeCache();
	}

	/**
	 * A number as the admin typed it, in either notation (KenedoPropertyNumber::readLocalizedNumber(): a German 7,7 and
	 * an English 7.7 alike).
	 *
	 * @param string $text
	 * @return float|null null when there is no figure in it
	 */
	protected static function readNumber($text) {
		if (!preg_match('/\d/', (string) $text) || preg_match('/[^0-9.,\s\'%+-]/u', (string) $text)) {
			return null;
		}
		return KenedoPropertyNumber::readLocalizedNumber((string) $text, KText::getDecimalSymbol());
	}

	/**
	 * @return string[] code => "EUR – Euro", for the main currency's searchable list
	 */
	public static function getCurrencyChoices() {

		$names = array();
		if (class_exists('ResourceBundle')) {
			// The language's own names, then its parent's (en_GB names only what differs from en), then root.
			$tag = str_replace('-', '_', KText::getLanguageTag());
			$locales = array_unique(array($tag, substr($tag, 0, 2), 'root'));
			foreach ($locales as $locale) {
				$bundle = @ResourceBundle::create($locale, 'ICUDATA-curr', false);
				$currencies = $bundle ? $bundle->get('Currencies') : null;
				if (!$currencies instanceof ResourceBundle) {
					continue;
				}
				foreach (self::ISO_CODES as $code) {
					if (isset($names[$code])) {
						continue;
					}
					$entry = $currencies->get($code);
					$name = ($entry instanceof ResourceBundle) ? $entry->get(1) : null;
					if (is_string($name) && $name !== '' && $name !== $code) {
						$names[$code] = $name;
					}
				}
			}
		}

		$choices = array();
		foreach (self::ISO_CODES as $code) {
			$choices[$code] = isset($names[$code]) ? $code.' – '.$names[$code] : $code;
		}
		return $choices;
	}

	/**
	 * @param string $code
	 * @return string The currency's symbol in the back office's language (€ for EUR), the code where intl is missing
	 */
	protected static function getSymbol($code) {
		if (class_exists('NumberFormatter')) {
			$formatter = new NumberFormatter(str_replace('-', '_', KText::getLanguageTag()).'@currency='.$code, NumberFormatter::CURRENCY);
			$symbol = (string) $formatter->getSymbol(NumberFormatter::CURRENCY_SYMBOL);
			if ($symbol !== '') {
				return $symbol;
			}
		}
		return $code;
	}

	/**
	 * The store's customer groups for the question "how prices are shown": the default group (the one guests and new
	 * customers are in) first, then the others in the order of the customer groups list.
	 *
	 * @return array[] each id, title, b2b (bool: the group's b2b_mode - without VAT), isDefault
	 */
	public static function getGroups() {

		// Where the setting has its place (ConfigModel): elsewhere the host decides, and no group is marked
		$defaultId = Cbx::get(OnlyWhere::class)->is(OnlyWhere::CBX_HAS_CHECKOUT) ? (int) CbSettings::getInstance()->get('default_customer_group_id') : 0;

		$groups = array();
		foreach ((array) KenedoModel::getModel('ConfigboxModelCustomerGroups')->getRecords() as $record) {
			$groups[] = array(
				'id' => (int) $record->id,
				'title' => (string) $record->title,
				'b2b' => ((string) $record->b2b_mode === '1'),
				'isDefault' => ((int) $record->id === $defaultId),
			);
		}

		usort($groups, function ($a, $b) {
			if ($a['isDefault'] !== $b['isDefault']) {
				return $a['isDefault'] ? -1 : 1;
			}
			return $a['id'] - $b['id'];
		});

		return $groups;
	}

	/**
	 * @param string[] $tags
	 */
	protected static function storeLanguages(array $tags) {

		$db = KenedoPlatform::getDb();

		$db->setQuery("DELETE FROM `#__cbx_active_languages`");
		$db->query();

		foreach ($tags as $tag) {
			$db->setPreparedQuery("INSERT INTO `#__cbx_active_languages` (`tag`) VALUES (:tag)", array('tag' => $tag));
			$db->query();
		}

		$platformTag = KenedoPlatform::p()->getLanguageTag();
		$defaultTag = in_array($platformTag, $tags, true) ? $platformTag : $tags[0];

		$db->setPreparedQuery("UPDATE `#__cbx_config` SET `language_tag` = :tag", array('tag' => $defaultTag));
		$db->query();

		// Products that are there already can be opened in the new languages
		Cbx::get(\Rovexo\CbxCore\Catalog\Translation\WebAddresses::class)->complete($tags);
	}

	/**
	 * The main currency and the others; a currency no longer named is removed. A record of a code that stays keeps
	 * its title and symbol.
	 *
	 * @param string   $baseCode
	 * @param float[]  $others code => rate
	 * @param string[] $tags   The store's languages
	 * @throws Exception
	 */
	protected static function storeCurrencies($baseCode, array $others, array $tags) {

		$db = KenedoPlatform::getDb();
		$model = KenedoModel::getModel('ConfigboxModelCurrencies');

		$existing = array();
		foreach ((array) $model->getRecords() as $record) {
			$existing[(string) $record->code] = $record;
		}

		$wanted = array($baseCode => 1.0) + $others;

		$db->setPreparedQuery("DELETE FROM `#__cbx_currencies` WHERE `code` NOT IN (:codes)", array('codes' => array_keys($wanted)));
		$db->query();

		$choices = self::getCurrencyChoices();
		$ordering = 0;

		foreach ($wanted as $code => $rate) {

			$isBase = ($code === $baseCode);
			$old = isset($existing[$code]) ? $existing[$code] : null;
			$title = ($old && !empty($old->title)) ? (string) $old->title : trim((string) preg_replace('/^[A-Z]{3}( – )?/', '', isset($choices[$code]) ? $choices[$code] : $code));

			$record = (object) array(
				'id' => $old ? (int) $old->id : null,
				'title' => ($title !== '') ? $title : $code,
				'symbol' => ($old && !empty($old->symbol)) ? (string) $old->symbol : self::getSymbol($code),
				'code' => $code,
				'multiplicator' => $isBase ? 1 : $rate,
				'base' => $isBase ? '1' : '0',
				'default' => $isBase ? '1' : '0',
				'published' => '1',
				'ordering' => $ordering++,
			);

			foreach ($tags as $tag) {
				$record->{KenedoLanguageHelper::getTranslationKey('title', $tag)} = $record->title;
			}

			$model->prepareForStorage($record);
			$model->validateData($record);
			$model->store($record);
		}
	}

	/**
	 * Called with KenedoPropertyNumber::$readPlainNumbers on (store()): the records come from the database.
	 *
	 * @param float  $rate
	 * @param bool[] $displays group id => true for without VAT (b2b_mode 1); a group not in it is left as it is
	 * @throws Exception
	 */
	protected static function storeTax($rate, array $displays) {

		$taxClassModel = KenedoModel::getModel('ConfigboxModelTaxClasses');
		foreach ((array) $taxClassModel->getRecords() as $taxClass) {
			$taxClass->default_tax_rate = round((float) $rate, 3);
			$taxClassModel->prepareForStorage($taxClass);
			$taxClassModel->store($taxClass);
		}

		$groupsModel = KenedoModel::getModel('ConfigboxModelCustomerGroups');
		foreach ((array) $groupsModel->getRecords() as $group) {
			if (!isset($displays[(int) $group->id])) {
				continue;
			}
			$mode = $displays[(int) $group->id] ? '1' : '0';
			if ((string) $group->b2b_mode === $mode) {
				continue;
			}
			$group->b2b_mode = $mode;
			$groupsModel->prepareForStorage($group);
			$groupsModel->store($group);
		}
	}

}
