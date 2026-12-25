<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxOss - EU distance sales of goods to consumers: whose VAT rate they pay, the EUR 10,000 threshold and the
 * One-Stop Shop (OSS).
 *
 * A seller in an EU member state that delivers goods to a CONSUMER in another member state (treatment `standard` with
 * a delivery country in the EU that is not the seller's) charges
 *   - the rate of the DESTINATION country when it is registered for the One-Stop Shop, or when its cross-border sales
 *     to consumers in the EU exceeded EUR 10,000 (net, all member states together) in the current or the previous
 *     calendar year (Art. 33(a), Art. 59c Directive 2006/112/EC);
 *   - its own country's rate otherwise.
 *
 * The store setting `oss_mode` (Settings - EU One-Stop Shop) says which applies:
 *   off         Not set up: the rate entered for the delivery country applies, as it always did (a country without
 *               a rate of its own gets the class's default rate). The threshold is still counted and the dashboard
 *               warns as it comes near. Default - nothing changes for a store until it chooses.
 *   threshold   Not registered: the store's own country's rate until the threshold is exceeded, the destination's
 *               from then on (for the rest of that year and the whole next one).
 *   registered  Registered for the One-Stop Shop: always the destination country's rate.
 *
 * Where a document is taxed is recorded with it: `taxation_country` on the document, its lines and tax rows, and
 * `oss_scheme` = 1 where that is another member state than the seller's (the sales the OSS return declares,
 * ConfigboxTaxReport). `delivery_country` and `eur_rate` (EUR per unit of the document's currency on its day) let the
 * threshold be counted (thresholdStatus()).
 *
 * Gross prices kept the same (`oss_keep_gross`, default off): a consumer abroad pays the gross price a consumer at home
 * pays; the net is worked back from it with the destination rate (grossKeepFactor()), so the store's margin moves with
 * the destination's rate - lower where the rate is higher.
 *
 * @see docs/technical/com_configbox_tax_treatment.md §5, docs/admin-guide/commerce/set-up-taxes.md
 */
class ConfigboxOss {

	const MODE_OFF = 'off';
	const MODE_THRESHOLD = 'threshold';
	const MODE_REGISTERED = 'registered';

	/** EUR, Art. 59c(1)(c) Directive 2006/112/EC */
	const THRESHOLD_EUR = 10000;

	/**
	 * Whether this platform offers the One-Stop Shop at all - not where the host shop works out the tax of its own
	 * orders (Magento: its own tax rules charge the destination's rate). One source of truth with the tax reports:
	 * the event onConfigboxTaxReportIsOffered decides both.
	 *
	 * @return bool
	 */
	public static function isOffered() {
		return ConfigboxTaxReport::isOffered();
	}

	/**
	 * The threshold as the store writes amounts (its currency format, the euro sign): the one way texts show it.
	 *
	 * @return string
	 */
	public static function getThresholdLabel() {
		return self::formatEuro(self::THRESHOLD_EUR);
	}

	/**
	 * A euro amount in a text the way the store writes amounts, whole euros, kept on one line (no-break spaces).
	 *
	 * @param float|int $amount
	 * @return string
	 */
	public static function formatEuro($amount) {
		return str_replace(' ', "\u{00A0}", ConfigboxCurrencyHelper::getFormattedWithSymbol($amount, '€', 0));
	}

	/** The dashboard warns from this share of the threshold on */
	const WARN_SHARE = 0.8;

	const CACHE_VAR = 'oss_threshold_status';

	/** @var object|null */
	protected static $status = null;

	/**
	 * @return string off | threshold | registered
	 */
	public static function getMode() {
		// Switched off (Settings, Legal and tax: "EU One-Stop Shop"): the mode is kept for switching back on
		if (!ConfigboxComplianceRules::isFeatureOn('oss')) {
			return self::MODE_OFF;
		}
		return self::getStoredMode();
	}

	/**
	 * The stored oss_mode, whether or not the One-Stop Shop switch is on: what the settings form shows and keeps.
	 *
	 * @return string off | threshold | registered
	 */
	public static function getStoredMode() {
		$mode = (string) CbSettings::getInstance()->get('oss_mode');
		return in_array($mode, array(self::MODE_THRESHOLD, self::MODE_REGISTERED), true) ? $mode : self::MODE_OFF;
	}

	/**
	 * Settings property oss_registered, read: the Yes/No of the settings form (registered or not).
	 *
	 * @param KenedoProperty $property
	 * @param object $record
	 * @return int
	 */
	public static function loadRegisteredSetting($property, $record) {
		$mode = isset($record->oss_mode) ? (string) $record->oss_mode : self::getStoredMode();
		return ($mode === self::MODE_REGISTERED) ? 1 : 0;
	}

	/**
	 * Settings property oss_registered, written: Yes = registered, No = by the threshold. A store on MODE_OFF stays there
	 * on No (it has not chosen yet; its form shows the three-way oss_mode instead).
	 *
	 * @param mixed $value
	 * @param KenedoProperty $property
	 * @param object $data
	 */
	public static function storeRegisteredSetting($value, $property, $data) {
		// Hidden on the form of a store still on MODE_OFF, where the three-way oss_mode decides: only a Yes (over the
		// API) changes something there
		if ($property instanceof KenedoProperty && !$property->isVisible() && (string) $value !== '1') {
			return;
		}
		$current = self::getStoredMode();
		if ((string) $value === '1') {
			$mode = self::MODE_REGISTERED;
		}
		elseif ($current === self::MODE_OFF) {
			return;
		}
		else {
			$mode = self::MODE_THRESHOLD;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__configbox_config` SET `oss_mode` = :mode WHERE `id` = 1", array('mode' => $mode));
		$db->query();
		ConfigboxCacheHelper::purgeCache();
	}

	/**
	 * The day the store's One-Stop Shop registration took effect (setting oss_registered_since).
	 *
	 * @return string Y-m-d, '' when not said
	 */
	public static function getRegisteredSince() {
		$since = substr((string) CbSettings::getInstance()->get('oss_registered_since'), 0, 10);
		return (preg_match('/^\d{4}-\d{2}-\d{2}$/', $since) && $since !== '0000-00-00') ? $since : '';
	}

	/**
	 * Whether the registration takes effect only after today.
	 *
	 * @return bool
	 */
	public static function registeredLater() {
		$since = self::getRegisteredSince();
		return ($since !== '' && $since > gmdate('Y-m-d'));
	}

	/**
	 * @return string[]
	 */
	public static function getModeChoices() {
		return array(
			self::MODE_OFF        => KText::_('OSS_MODE_OFF', 'Not set up – the rate entered for the delivery country applies'),
			self::MODE_THRESHOLD  => sprintf(KText::_('OSS_MODE_THRESHOLD_AMOUNT', 'Not registered – my country\'s rate until EU sales to consumers exceed %s'), self::getThresholdLabel()),
			self::MODE_REGISTERED => KText::_('OSS_MODE_REGISTERED', 'Registered for the One-Stop Shop – the rate of the customer\'s country'),
		);
	}

	/**
	 * Whether a sale to a consumer in another member state is taxed at the destination country's rate.
	 *
	 * @return bool|null null for mode off (the delivery country's rate as entered - no decision made here)
	 */
	public static function chargesDestination() {
		$mode = self::getMode();
		if ($mode === self::MODE_REGISTERED && !self::registeredLater()) {
			return true;
		}
		if ($mode === self::MODE_REGISTERED) {
			// Registered from a day still to come: the threshold decides until then
			return self::thresholdStatus()->exceeded;
		}
		if ($mode === self::MODE_THRESHOLD) {
			return self::thresholdStatus()->exceeded;
		}
		return null;
	}

	/**
	 * The country whose rate a delivery is taxed at.
	 *
	 * @param string $kind         ConfigboxTaxTreatment kind
	 * @param string $storeCode    the seller's country (ISO)
	 * @param string $deliveryCode the delivery country (ISO, XI for Northern Ireland)
	 * @param bool   $euRules      whether the EU rules applied
	 * @return string ISO code; '' where no tax is due
	 */
	public static function taxationCountry($kind, $storeCode, $deliveryCode, $euRules) {

		if (in_array($kind, array(ConfigboxTaxTreatment::INTRA_EU_EXEMPT, ConfigboxTaxTreatment::EXPORT_EXEMPT, ConfigboxTaxTreatment::EXEMPT, ConfigboxTaxTreatment::CUSTOMER_EXEMPT), true)) {
			return '';
		}

		if (!$euRules) {
			return (string) $deliveryCode;
		}

		if ($kind === ConfigboxTaxTreatment::DOMESTIC) {
			return (string) $storeCode;
		}

		if ($kind === ConfigboxTaxTreatment::STANDARD && self::isDistanceSale($storeCode, $deliveryCode)) {
			$destination = self::chargesDestination();
			if ($destination === false) {
				return (string) $storeCode;
			}
		}

		return (string) $deliveryCode;
	}

	/**
	 * Goods delivered to another member state than the seller's (a distance sale when the buyer is a consumer).
	 *
	 * @param string $storeCode
	 * @param string $deliveryCode
	 * @return bool
	 */
	public static function isDistanceSale($storeCode, $deliveryCode) {
		return ConfigboxTaxTreatment::isEuCountry($storeCode) && ConfigboxTaxTreatment::isEuCountry($deliveryCode) && $storeCode !== $deliveryCode;
	}

	/**
	 * The EUR 10,000 threshold: the net cross-border sales to consumers in the EU, this calendar year and the last one.
	 * Kept for an hour (system variable), counted again after an order is placed (forgetThreshold()).
	 *
	 * @param bool $fresh count now
	 * @return object {year, current, previous (EUR), threshold, exceeded (bool), share (0..n of the threshold, the
	 *                larger year), warn (bool: from 80 % on), countedAt, passedOn / previousPassedOn (Y-m-d of the sale
	 *                that crossed the threshold that year, '' if none)}
	 */
	public static function thresholdStatus($fresh = false) {

		if (self::$status !== null && !$fresh) {
			return self::$status;
		}

		$year = (int) gmdate('Y');
		$cached = $fresh ? null : json_decode((string) ConfigboxSystemVars::getVar(self::CACHE_VAR));

		if ($cached && isset($cached->year) && (int) $cached->year === $year && isset($cached->countedAt) && strtotime($cached->countedAt.' UTC') > time() - 3600) {
			$totals = array('current' => (float) $cached->current, 'previous' => (float) $cached->previous,
				'passedOn' => isset($cached->passedOn) ? (string) $cached->passedOn : '', 'previousPassedOn' => isset($cached->previousPassedOn) ? (string) $cached->previousPassedOn : '');
			$countedAt = (string) $cached->countedAt;
		}
		else {
			$current = self::countYearDetailed($year);
			$previous = self::countYearDetailed($year - 1);
			$totals = array('current' => $current->total, 'previous' => $previous->total, 'passedOn' => $current->passedOn, 'previousPassedOn' => $previous->passedOn);
			$countedAt = gmdate('Y-m-d H:i:s');
			if (ConfigboxUpdateHelper::tableExists('#__configbox_system_vars')) {
				ConfigboxSystemVars::setVar(self::CACHE_VAR, json_encode(array('year' => $year, 'current' => $totals['current'], 'previous' => $totals['previous'],
					'passedOn' => $totals['passedOn'], 'previousPassedOn' => $totals['previousPassedOn'], 'countedAt' => $countedAt)));
			}
		}

		$threshold = self::getThreshold();
		$status = new stdClass();
		$status->year = $year;
		$status->current = round($totals['current'], 2);
		$status->previous = round($totals['previous'], 2);
		$status->threshold = $threshold;
		$status->exceeded = ($status->current > $threshold || $status->previous > $threshold);
		$status->share = ($threshold > 0) ? max($status->current, $status->previous) / $threshold : 0.0;
		$status->warn = ($status->share >= self::WARN_SHARE);
		$status->countedAt = $countedAt;
		// The day of the sale that took this year's (or last year's) sales past the threshold, Y-m-d or ''
		$status->passedOn = $totals['passedOn'];
		$status->previousPassedOn = $totals['previousPassedOn'];

		KenedoObserver::triggerEvent('onConfigboxOssThresholdStatus', array(&$status));

		return self::$status = $status;
	}

	/**
	 * After an order: the next price counts the threshold again.
	 */
	public static function forgetThreshold() {
		self::$status = null;
		// The rate a consumer abroad pays may follow the threshold: getTaxRate() asks again
		ConfigboxPrices::forgetTaxRates();
		if (ConfigboxUpdateHelper::tableExists('#__configbox_system_vars')) {
			ConfigboxSystemVars::setVar(self::CACHE_VAR, '');
		}
	}

	/**
	 * @return float EUR
	 */
	public static function getThreshold() {
		return (float) self::THRESHOLD_EUR;
	}

	/**
	 * The net cross-border sales to consumers in other member states in a calendar year, in EUR: Commerce orders and
	 * classic orders that recorded their delivery country (3.8.406 on), not cancelled, not reversed.
	 *
	 * @param int $year
	 * @return float
	 */
	public static function countYear($year) {
		return self::countYearDetailed($year)->total;
	}

	/**
	 * As countYear(), with the day the running total passed the threshold.
	 *
	 * @param int $year
	 * @return object {total: float EUR, passedOn: string Y-m-d ('' when not passed that year)}
	 */
	public static function countYearDetailed($year) {

		$store = ConfigboxStoreHelper::getStoreRecord(null);
		// A store without a country (an update from CBX 3 that never had one set) is no EU seller yet.
		$country = $store ? ConfigboxCountryHelper::getCountry((int) $store->country_id) : null;
		$storeCode = $country ? strtoupper((string) $country->country_2_code) : '';

		if (!ConfigboxTaxTreatment::isEuCountry($storeCode)) {
			return (object) array('total' => 0.0, 'passedOn' => '');
		}

		$countries = array_values(array_diff(ConfigboxTaxTreatment::EU_COUNTRIES, array($storeCode)));
		// Each sale's day and EUR amount, to find the sale that crossed the threshold
		$sales = array();
		$from = sprintf('%04d-01-01 00:00:00', (int) $year);
		$to = sprintf('%04d-01-01 00:00:00', (int) $year + 1);
		$total = 0.0;
		$db = KenedoPlatform::getDb();

		if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_order', 'delivery_country')) {
			$db->setPreparedQuery("SELECT `total_net`, `currency`, `eur_rate`, `created_at` FROM `#__cbx_order`
				WHERE `tax_treatment` = :standard AND `delivery_country` IN (:countries) AND `status` <> 'cancelled' AND `awaiting_payment` = 0
				AND `tax_reversed_at` IS NULL AND `created_at` >= :from AND `created_at` < :to",
				array('standard' => ConfigboxTaxTreatment::STANDARD, 'countries' => $countries, 'from' => $from, 'to' => $to));
			foreach ((array) $db->loadObjectList() as $order) {
				$eur = self::inEur((float) $order->total_net, (string) $order->currency, $order->eur_rate, (string) $order->created_at);
				$total += $eur;
				$sales[] = array((string) $order->created_at, $eur);
			}
		}

		if (ConfigboxUpdateHelper::tableFieldExists('#__cbcheckout_order_records', 'delivery_country')) {
			// Before the query: getBaseCurrency() may query itself, which would replace the prepared one
			$base = ConfigboxCurrencyHelper::getBaseCurrency()->code;
			$db->setPreparedQuery("SELECT o.`id`, o.`created_on`, o.`eur_rate`, SUM(op.`price_net` * op.`quantity`) AS `net`
				FROM `#__cbcheckout_order_records` AS o
				JOIN `#__cbcheckout_order_positions` AS op ON op.`order_id` = o.`id`
				WHERE o.`tax_treatment` = :standard AND o.`delivery_country` IN (:countries) AND o.`status` IN (:statuses)
				AND o.`tax_reversed_at` IS NULL AND o.`created_on` >= :from AND o.`created_on` < :to
				GROUP BY o.`id`, o.`created_on`, o.`eur_rate`",
				array('standard' => ConfigboxTaxTreatment::STANDARD, 'countries' => $countries, 'statuses' => self::classicPlacedStatuses(), 'from' => $from, 'to' => $to));
			foreach ((array) $db->loadObjectList() as $order) {
				$eur = self::inEur((float) $order->net, (string) $base, $order->eur_rate, (string) $order->created_on);
				$total += $eur;
				$sales[] = array((string) $order->created_on, $eur);
			}
		}

		$passedOn = '';
		if ($total > self::getThreshold()) {
			usort($sales, function ($a, $b) { return strcmp($a[0], $b[0]); });
			$running = 0.0;
			foreach ($sales as $sale) {
				$running += $sale[1];
				if ($running > self::getThreshold()) {
					$passedOn = substr($sale[0], 0, 10);
					break;
				}
			}
		}

		return (object) array('total' => round($total, 2), 'passedOn' => $passedOn);
	}

	/**
	 * The classic order statuses of a placed order (ordered, paid, shipped, confirmed).
	 * @return int[]
	 */
	public static function classicPlacedStatuses() {
		$statuses = array();
		foreach (array('ordered', 'paid', 'shipped', 'confirmed') as $type) {
			$code = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodeForType', array($type), true);
			if ($code !== null) {
				$statuses[] = (int) $code;
			}
		}
		return $statuses ?: array(2, 3, 5);
	}

	/**
	 * An amount of a document in EUR: at the rate frozen with it, else the ECB's of its day, else the store's own
	 * currency rates.
	 *
	 * @param float       $amount
	 * @param string      $currency
	 * @param float|null  $eurRate EUR per unit, as frozen
	 * @param string      $date
	 * @return float
	 */
	public static function inEur($amount, $currency, $eurRate, $date) {
		if ($eurRate !== null && $eurRate !== '' && (float) $eurRate > 0) {
			return round((float) $amount * (float) $eurRate, 2);
		}
		return round((float) $amount * self::eurPerUnit($currency, $date), 2);
	}

	/**
	 * EUR per unit of a currency on a day (what a document freezes as eur_rate): the ECB's reference rate, else the
	 * store's currency rates (base currency to EUR).
	 *
	 * @param string $currency
	 * @param string $date
	 * @return float
	 */
	public static function eurPerUnit($currency, $date) {

		$currency = strtoupper((string) $currency);
		if ($currency === 'EUR' || $currency === '') {
			return 1.0;
		}

		$ecb = ConfigboxEcbRates::rateOn($currency, substr((string) $date, 0, 10));
		if ($ecb) {
			return round(1 / $ecb, 10);
		}

		// The store's own rates: multiplicators against the base currency
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `code`, `multiplicator` FROM `#__configbox_currencies`");
		$multiplicators = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$multiplicators[strtoupper((string) $row->code)] = (float) $row->multiplicator;
		}
		if (!empty($multiplicators['EUR']) && !empty($multiplicators[$currency])) {
			return round($multiplicators['EUR'] / $multiplicators[$currency], 10);
		}

		return 1.0;
	}

	/**
	 * Gross prices kept the same across the EU: the factor a consumer's net is multiplied with so that net plus the
	 * destination's tax is the gross a consumer at home pays. 1 where it does not apply (setting off, not a consumer
	 * abroad taxed at their country's rate, or the same rate).
	 *
	 * @param int         $taxClassId
	 * @param object|null $treatment ConfigboxTaxTreatment's answer
	 * @return float
	 */
	public static function grossKeepFactor($taxClassId, $treatment) {

		if (!$treatment || empty($treatment->oss) || !CbSettings::getInstance()->get('oss_keep_gross')) {
			return 1.0;
		}

		$storeCountryId = (int) ConfigboxCountryHelper::getCountryIdByCountry2Code((string) $treatment->storeCountryCode);
		$taxationCountryId = (int) ConfigboxCountryHelper::getCountryIdByCountry2Code((string) $treatment->taxationCountryCode);
		$home = ConfigboxTaxRates::resolve((int) $taxClassId, $storeCountryId);
		$there = ConfigboxTaxRates::resolve((int) $taxClassId, $taxationCountryId);

		if (!$home || !$there || abs($home->rate - $there->rate) < 0.00001) {
			return 1.0;
		}

		$factor = (1 + $home->rate / 100) / (1 + $there->rate / 100);
		KenedoObserver::triggerEvent('onConfigboxOssGrossKeepFactor', array(&$factor, (int) $taxClassId, $treatment));
		return (float) $factor;
	}

}
