<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxTaxReport - the figures for the store's VAT returns.
 *
 * ONE-STOP SHOP (OSS) RETURN, quarterly (ossReport()): the sales taxed at another member state's rate (documents with
 * oss_scheme = 1, ConfigboxOss), per member state of consumption and per rate - the taxable amount and the VAT, in
 * EUR. Amounts in another currency are converted at the ECB's rate published on the last day of the quarter (the rule
 * of Art. 366 of the VAT Directive), else the next publication; ConfigboxEcbRates fetches it, the store can enter one
 * by hand.
 *
 * CORRECTIONS: an order cancelled or refunded after its quarter was reported reduces the return of the quarter in
 * which that happened, as a correction for its original quarter (Art. 61 of Regulation 282/2011 as amended). The
 * moment is the order's tax_reversed_at; markReversed() sets it. A refund of some lines (ConfigboxOrderRefund) is a
 * partial reversal with its own amounts per rate and its own date (#__cbx_tax_reversal), reported the same way. Today a Commerce order is reversed when it is
 * cancelled, a classic order when its status turns cancelled or refunded (reversalStatuses()). A refund recorded
 * another way (a store's own payments flow) calls markReversed() itself - it is public for that.
 *
 * EC SALES LIST (ecSalesList()): the VAT-free supplies to businesses in other member states (treatment intra_eu_exempt)
 * per customer VAT ID and period, in EUR at the document's own rate.
 *
 * Classic orders count from the moment they recorded a delivery country (migration 3.8.406); Commerce documents made
 * earlier were given theirs by that migration.
 *
 * Events:
 *   onConfigboxTaxReportReversalStatuses(&$statuses)   the classic status codes that reverse an order (int[])
 *   onConfigboxTaxReportReversed($docType, $orderId, $when)   after an order was marked reversed
 *   onConfigboxBuildOssReport(&$report, $year, $quarter)      the report before it is shown or exported
 *   onConfigboxBuildEcSalesList(&$list, $year, $period)       the list before it is shown or exported
 *   onConfigboxTaxReportIsOffered(&$offered)                  whether the reports and the exemptions are offered (isOffered())
 */
class ConfigboxTaxReport {

	/**
	 * Whether ConfigBox offers its tax figures here: the VAT reports (OSS return, EC Sales List), tax exemptions, the
	 * One-Stop Shop settings and their dashboard warnings and setup checks. Not on Magento 2, where Magento computes the
	 * tax of the orders with its own rules and ConfigBox keeps only mirrors of them - the figures would not be the
	 * store's. A customization can answer otherwise with the event onConfigboxTaxReportIsOffered(&$offered).
	 *
	 * @return bool
	 */
	public static function isOffered() {
		$offered = (KenedoPlatform::getName() != 'magento2');
		KenedoObserver::triggerEvent('onConfigboxTaxReportIsOffered', array(&$offered));
		return (bool) $offered;
	}

	/**
	 * @param int $year
	 * @param int $quarter 1-4
	 * @return string[] [first day, last day] (Y-m-d)
	 */
	public static function quarterBounds($year, $quarter) {
		$quarter = max(1, min(4, (int) $quarter));
		$startMonth = ($quarter - 1) * 3 + 1;
		$start = sprintf('%04d-%02d-01', (int) $year, $startMonth);
		return array($start, self::lastDayOf((int) $year, $startMonth + 2));
	}

	/**
	 * The period of an EC Sales List: a quarter (Q1-Q4) or a month (1-12).
	 *
	 * @param int        $year
	 * @param string|int $period 'Q1'..'Q4' or 1..12
	 * @return string[] [first day, last day]
	 */
	public static function periodBounds($year, $period) {
		if (is_string($period) && preg_match('/^Q([1-4])$/i', $period, $match)) {
			return self::quarterBounds($year, (int) $match[1]);
		}
		$month = max(1, min(12, (int) $period));
		return array(sprintf('%04d-%02d-01', (int) $year, $month), self::lastDayOf((int) $year, $month));
	}

	/**
	 * The quarter a day is in.
	 *
	 * @param string $date
	 * @return string e.g. 2026-Q3
	 */
	public static function quarterOf($date) {
		$date = (string) $date;
		return substr($date, 0, 4).'-Q'.(int) ceil((int) substr($date, 5, 2) / 3);
	}

	/**
	 * The last day of a month (calendar arithmetic, free of the server's time zone).
	 *
	 * @param int $year
	 * @param int $month
	 * @return string Y-m-d
	 */
	protected static function lastDayOf($year, $month) {
		$day = new DateTime(sprintf('%04d-%02d-01', $year, $month), new DateTimeZone('UTC'));
		return $day->format('Y-m-t');
	}

	/**
	 * The One-Stop Shop return of a quarter.
	 *
	 * @param int $year
	 * @param int $quarter
	 * @return object {year, quarter, from, until, rows[], corrections[], refunds[], totals{taxable, vat}, rates[],
	 *                missingRates[], provisional, provisionalRates[], documents}
	 *   rows:        {country, rate, taxable, vat, converted[], provisional} - EUR, sorted by country and rate; converted:
	 *                what of the row was in another currency, {currency, taxable (in that currency), rate (units per
	 *                EUR), provisional}; provisional: converted at a rate that is not the period's own yet
	 *   corrections: {country, rate, period ('2026-Q1'), taxable, vat} - negative amounts
	 *   refunds:     the same corrections per order, as the screen lists them: {country, rate, period, taxable, vat,
	 *                type (order|classic), id, number, at (the day of the refund or cancellation)}
	 *   rates:       {currency, rate (units per EUR), date, source, provisional} the conversion rates used
	 *   missingRates: currencies without any rate - their documents are left out until one is entered
	 *   provisional: TRUE while a currency of the period is converted at the latest published rate because the ECB has
	 *                not published the rate of the period's last day yet (or the period has not ended): the figures are
	 *                provisional and the return must not be filed. Nothing is stored - every read converts again, so
	 *                the return turns final by itself once the rate is there (fetched or entered by hand).
	 *   provisionalRates: {currency, rate, date (of the rate used), dueDate (the period's last day)} per such currency
	 */
	public static function ossReport($year, $quarter) {

		list($from, $until) = self::quarterBounds($year, $quarter);

		$report = (object) array(
			'year' => (int) $year, 'quarter' => (int) $quarter, 'from' => $from, 'until' => $until,
			'rows' => array(), 'corrections' => array(), 'refunds' => array(), 'totals' => (object) array('taxable' => 0.0, 'vat' => 0.0),
			'rates' => array(), 'missingRates' => array(), 'provisional' => false, 'provisionalRates' => array(), 'documents' => 0,
		);

		$rows = array();
		$corrections = array();
		$refunds = array();
		$conversion = array();

		$convert = function ($amount, $currency) use ($until, &$conversion, $report) {
			$currency = strtoupper((string) $currency);
			if ($currency === '' || $currency === 'EUR') {
				return round((float) $amount, 2);
			}
			if (!array_key_exists($currency, $conversion)) {
				$conversion[$currency] = ConfigboxEcbRates::rateForPeriodEnd($currency, $until);
				if ($conversion[$currency]) {
					$conversion[$currency]->provisional = false;
				}
				else {
					// Not published yet: the latest rate for now, marked provisional (Martin, 21 Dec 2026)
					$conversion[$currency] = self::provisionalRate($currency, $until);
					if ($conversion[$currency]) {
						$conversion[$currency]->provisional = true;
						$report->provisional = true;
						$report->provisionalRates[] = (object) array('currency' => $currency, 'rate' => $conversion[$currency]->rate,
							'date' => $conversion[$currency]->date, 'dueDate' => $until);
					}
				}
				if ($conversion[$currency]) {
					$report->rates[] = (object) array('currency' => $currency, 'rate' => $conversion[$currency]->rate,
						'date' => $conversion[$currency]->date, 'source' => $conversion[$currency]->source, 'provisional' => $conversion[$currency]->provisional);
				}
				else {
					$report->missingRates[] = $currency;
				}
			}
			return $conversion[$currency] ? ConfigboxEcbRates::toEur($amount, $currency, $conversion[$currency]->rate) : null;
		};

		$add = function (&$target, $key, $values) {
			if (!isset($target[$key])) {
				$target[$key] = $values;
				return;
			}
			$target[$key]['taxable'] += $values['taxable'];
			$target[$key]['vat'] += $values['vat'];
			$target[$key]['provisional'] = !empty($target[$key]['provisional']) || !empty($values['provisional']);
			foreach ((isset($values['converted']) ? $values['converted'] : array()) as $currency => $amount) {
				$target[$key]['converted'][$currency] = (isset($target[$key]['converted'][$currency]) ? $target[$key]['converted'][$currency] : 0.0) + $amount;
			}
		};

		foreach (self::ossDocuments($from.' 00:00:00', $until.' 23:59:59') as $doc) {

			$inPeriod = ($doc->placed >= $from.' 00:00:00' && $doc->placed <= $until.' 23:59:59');
			$reversedInPeriod = ($doc->reversed !== null && $doc->reversed >= $from.' 00:00:00' && $doc->reversed <= $until.' 23:59:59');

			// Placed and reversed in the same quarter: nothing to declare (refunds of some lines in between included -
			// they and the reversal of the rest add up to the whole order)
			if ($inPeriod && $reversedInPeriod) {
				continue;
			}

			// A reversal in this quarter takes back what the order still had: its taxes less the refunds of some lines
			// before it (ConfigboxOrderRefund), which are taken back on their own dates
			$taken = array();
			$contributions = array();

			foreach ((isset($doc->partial) ? (array) $doc->partial : array()) as $part) {
				$rateKey = number_format((float) $part['rate'], 2, '.', '');
				if ($doc->reversed !== null && $part['at'] > $doc->reversed) {
					continue;
				}
				if (!isset($taken[$rateKey])) {
					$taken[$rateKey] = array('taxable' => 0.0, 'tax' => 0.0);
				}
				$taken[$rateKey]['taxable'] += $part['taxable'];
				$taken[$rateKey]['tax'] += $part['tax'];
				if ($part['at'] >= $from.' 00:00:00' && $part['at'] <= $until.' 23:59:59') {
					$contributions[] = array('rate' => $rateKey, 'taxable' => -$part['taxable'], 'tax' => -$part['tax'], 'at' => $part['at']);
				}
			}

			foreach ($doc->taxes as $tax) {
				$rateKey = number_format((float) $tax['rate'], 2, '.', '');
				if ($inPeriod) {
					$contributions[] = array('rate' => $rateKey, 'taxable' => $tax['taxable'], 'tax' => $tax['tax']);
				}
				if ($reversedInPeriod) {
					$left = isset($taken[$rateKey]) ? $taken[$rateKey] : array('taxable' => 0.0, 'tax' => 0.0);
					$contributions[] = array('rate' => $rateKey, 'taxable' => -($tax['taxable'] - $left['taxable']), 'tax' => -($tax['tax'] - $left['tax']), 'at' => $doc->reversed);
				}
			}

			foreach ($contributions as $contribution) {
				$taxable = $convert($contribution['taxable'], $doc->currency);
				$vat = $convert($contribution['tax'], $doc->currency);
				if ($taxable === null) {
					continue;
				}
				$rateKey = $contribution['rate'];
				$currency = strtoupper((string) $doc->currency);
				$converted = ($currency !== '' && $currency !== 'EUR') ? array($currency => (float) $contribution['taxable']) : array();
				$provisional = ($converted && !empty($conversion[$currency]->provisional));
				if ($inPeriod) {
					$add($rows, $doc->country.'|'.$rateKey, array('country' => $doc->country, 'rate' => (float) $rateKey, 'taxable' => $taxable, 'vat' => $vat, 'converted' => $converted, 'provisional' => $provisional));
				}
				else {
					$period = self::quarterOf($doc->placed);
					$add($corrections, $doc->country.'|'.$rateKey.'|'.$period, array('country' => $doc->country, 'rate' => (float) $rateKey,
						'period' => $period, 'taxable' => $taxable, 'vat' => $vat, 'provisional' => $provisional));
					$add($refunds, $doc->type.'|'.$doc->id.'|'.$rateKey.'|'.substr((string) $contribution['at'], 0, 10), array('country' => $doc->country, 'rate' => (float) $rateKey,
						'period' => $period, 'taxable' => $taxable, 'vat' => $vat, 'type' => $doc->type, 'id' => $doc->id, 'number' => $doc->number,
						'at' => substr((string) $contribution['at'], 0, 10), 'provisional' => $provisional));
				}
			}

			$report->documents++;
		}

		ksort($rows);
		ksort($corrections);

		foreach ($rows as $row) {
			$row['taxable'] = round($row['taxable'], 2);
			$row['vat'] = round($row['vat'], 2);
			$sources = array();
			foreach ((isset($row['converted']) ? $row['converted'] : array()) as $currency => $amount) {
				$sources[] = (object) array('currency' => $currency, 'taxable' => round($amount, 2),
					'rate' => !empty($conversion[$currency]) ? (float) $conversion[$currency]->rate : null,
					'provisional' => !empty($conversion[$currency]->provisional));
			}
			$row['converted'] = $sources;
			$report->rows[] = (object) $row;
			$report->totals->taxable += $row['taxable'];
			$report->totals->vat += $row['vat'];
		}

		foreach ($corrections as $row) {
			$row['taxable'] = round($row['taxable'], 2);
			$row['vat'] = round($row['vat'], 2);
			$report->corrections[] = (object) $row;
			$report->totals->taxable += $row['taxable'];
			$report->totals->vat += $row['vat'];
		}

		uasort($refunds, function ($a, $b) { return strcmp($a['at'].$a['country'], $b['at'].$b['country']); });
		foreach ($refunds as $row) {
			$row['taxable'] = round($row['taxable'], 2);
			$row['vat'] = round($row['vat'], 2);
			$report->refunds[] = (object) $row;
		}

		$report->totals->taxable = round($report->totals->taxable, 2);
		$report->totals->vat = round($report->totals->vat, 2);
		$report->missingRates = array_values(array_unique($report->missingRates));

		KenedoObserver::triggerEvent('onConfigboxBuildOssReport', array(&$report, (int) $year, (int) $quarter));

		return $report;
	}

	/**
	 * The rate a return converts a currency with while the rate of its period's last day is not published: the latest
	 * one stored (ConfigboxEcbRates::latestRate()). A store with a better source answers the event
	 * onConfigboxOssProvisionalRate (&$rate {rate, date, source} or NULL, $currency, $periodEnd) or overrides this.
	 * The figures stay marked provisional either way.
	 *
	 * @param string $currency
	 * @param string $periodEnd Y-m-d
	 * @return object|null {rate, date, source}
	 */
	protected static function provisionalRate($currency, $periodEnd) {
		$rate = ConfigboxEcbRates::latestRate($currency);
		KenedoObserver::triggerEvent('onConfigboxOssProvisionalRate', array(&$rate, (string) $currency, (string) $periodEnd));
		return $rate ? (object) array('rate' => (float) $rate->rate, 'date' => (string) $rate->date, 'source' => (string) $rate->source) : null;
	}

	/**
	 * What a provisional return says about itself (screen, files for people): the currencies converted at a rate that is
	 * not the period's own yet, with the rate used and its day in the admin's date format - "USD at 1.0812 of Dec 18,
	 * 2026". Not for a machine format: those write the rate's day as the format requires.
	 *
	 * @param object $report ossReport()
	 * @return string '' for a final return
	 */
	public static function provisionalCurrencies($report) {
		$parts = array();
		foreach ((isset($report->provisionalRates) ? (array) $report->provisionalRates : array()) as $rate) {
			$parts[] = sprintf(KText::_('OSS_PROVISIONAL_CURRENCY', '%1$s at %2$s of %3$s'), $rate->currency, rtrim(rtrim(number_format((float) $rate->rate, 6, '.', ''), '0'), '.'), KenedoTimeHelper::getFormattedOnly($rate->date, 'date'));
		}
		return implode(', ', $parts);
	}

	/**
	 * The documents of the One-Stop Shop placed or reversed in a period, each with its tax per rate in its own
	 * currency.
	 *
	 * @param string $from  datetime
	 * @param string $until datetime
	 * @return object[] {type (order|classic), id, number, country, currency, placed, reversed, taxes[{rate, taxable, tax}]}
	 */
	protected static function ossDocuments($from, $until) {

		$docs = array();
		$db = KenedoPlatform::getDb();

		// Commerce orders: their tax rows (lines and the discount's), with the rows of the fees
		if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_order', 'oss_scheme')) {

			$db->setPreparedQuery("SELECT `id`, `order_number`, `taxation_country`, `currency`, `created_at`, `tax_reversed_at`, `status`
				FROM `#__cbx_order`
				WHERE `oss_scheme` = 1 AND `awaiting_payment` = 0
				AND ((`created_at` >= :from1 AND `created_at` <= :until1) OR (`tax_reversed_at` >= :from2 AND `tax_reversed_at` <= :until2)
					OR `id` IN (".self::partialReversalSubquery('order').")
				)
				ORDER BY `id`",
				array('from1' => $from, 'until1' => $until, 'from2' => $from, 'until2' => $until, 'from3' => $from, 'until3' => $until));

			foreach ((array) $db->loadObjectList() as $order) {

				// Cancelled without a recorded moment (before this was tracked): never declared
				if ((string) $order->status === 'cancelled' && $order->tax_reversed_at === null) {
					continue;
				}

				$db->setPreparedQuery("SELECT `rate`, SUM(`taxable_amount`) AS `taxable`, SUM(`tax_amount`) AS `tax` FROM `#__cbx_order_tax_rate`
					WHERE `order_id` = :id GROUP BY `rate`", array('id' => (int) $order->id));
				$taxes = array();
				foreach ((array) $db->loadObjectList() as $row) {
					$taxes[] = array('rate' => (float) $row->rate, 'taxable' => (float) $row->taxable, 'tax' => (float) $row->tax);
				}

				$docs[] = (object) array('type' => 'order', 'id' => (int) $order->id, 'number' => (string) $order->order_number,
					'country' => (string) $order->taxation_country, 'currency' => (string) $order->currency, 'placed' => (string) $order->created_at,
					'reversed' => $order->tax_reversed_at, 'taxes' => $taxes, 'partial' => array());
			}

			// Refunds of some lines (ConfigboxOrderRefund): their own amounts, each in its own quarter
			$partials = self::partialReversals('order', array_map(function ($doc) { return $doc->id; }, array_filter($docs, function ($doc) { return $doc->type === 'order'; })));
			foreach ($docs as $doc) {
				if ($doc->type === 'order' && isset($partials[$doc->id])) {
					$doc->partial = $partials[$doc->id];
				}
			}
		}

		// Classic orders: worked out from their frozen rates, in the base currency
		if (ConfigboxUpdateHelper::tableFieldExists('#__cbcheckout_order_records', 'oss_scheme')) {

			// Before the query: both may query themselves, which would replace the prepared one
			$model = KenedoModel::getModel('ConfigboxModelOrderrecord');
			$base = (string) ConfigboxCurrencyHelper::getBaseCurrency()->code;

			$db->setPreparedQuery("SELECT `id`, `taxation_country`, `created_on`, `tax_reversed_at`, `status` FROM `#__cbcheckout_order_records`
				WHERE `oss_scheme` = 1
				AND ((`created_on` >= :from1 AND `created_on` <= :until1 AND `status` IN (:placed)) OR (`tax_reversed_at` >= :from2 AND `tax_reversed_at` <= :until2))
				ORDER BY `id`",
				array('from1' => $from, 'until1' => $until, 'from2' => $from, 'until2' => $until,
					'placed' => array_merge(ConfigboxOss::classicPlacedStatuses(), self::reversalStatuses())));

			$rows = (array) $db->loadObjectList();
			foreach ($rows as $row) {
				$order = $model->getOrderRecord((int) $row->id);
				if (!$order) {
					continue;
				}
				$docs[] = (object) array('type' => 'classic', 'id' => (int) $row->id, 'number' => (string) $row->id,
					'country' => (string) $row->taxation_country, 'currency' => $base, 'placed' => (string) $row->created_on,
					'reversed' => $row->tax_reversed_at, 'taxes' => self::classicTaxes($order), 'partial' => array());
			}
		}

		return $docs;
	}

	/**
	 * A classic order's taxable amount and tax per rate, in the base currency: positions after discounts, delivery and
	 * payment.
	 *
	 * @param object $order ConfigboxModelOrderrecord::getOrderRecord()
	 * @return array[] {rate, taxable, tax}
	 */
	protected static function classicTaxes($order) {

		$byRate = array();
		$add = function ($rate, $net, $tax) use (&$byRate) {
			if ((float) $tax == 0.0 && (float) $rate == 0.0) {
				return;
			}
			$key = number_format((float) $rate, 4, '.', '');
			if (!isset($byRate[$key])) {
				$byRate[$key] = array('rate' => (float) $rate, 'taxable' => 0.0, 'tax' => 0.0);
			}
			$byRate[$key]['taxable'] += (float) $net;
			$byRate[$key]['tax'] += (float) $tax;
		};

		foreach ((array) $order->positions as $position) {
			$add($position->taxRate, $position->baseTotalReducedNet, $position->baseTotalReducedTax);
		}

		foreach (array('delivery', 'payment') as $fee) {
			if (!empty($order->$fee) && isset($order->$fee->basePriceNet)) {
				$add(isset($order->$fee->taxRate) ? $order->$fee->taxRate : 0, $order->$fee->basePriceNet, isset($order->$fee->basePriceTax) ? $order->$fee->basePriceTax : 0);
			}
		}

		return array_values($byRate);
	}

	/**
	 * The EC Sales List (recapitulative statement) of a period: the VAT-free supplies to businesses in other member
	 * states per customer VAT ID.
	 *
	 * ONLY CONFIRMED VAT IDS: an order whose VAT ID VIES did not confirm when it was placed (vat_id_check_status set and
	 * not `valid` - accepted unverified under the store's policy) is left out and listed in `unconfirmed`; with
	 * $withUnconfirmed it counts like the others and is flagged. Orders from before VAT IDs were checked (no status)
	 * count as before.
	 *
	 * TYPE: `goods` for every row (CBX sells goods); a store that sells services changes it in the event
	 * onConfigboxBuildEcSalesList.
	 *
	 * @param int        $year
	 * @param string|int $period 'Q1'..'Q4' or a month 1..12
	 * @param bool       $withUnconfirmed
	 * @return object {year, period, from, until, rows[{vatId, country, customer, type, amount, documents, unconfirmed}],
	 *                total, unconfirmed[{type (order|classic), id, number, vatId, customer, amount}]}
	 */
	public static function ecSalesList($year, $period, $withUnconfirmed = false) {

		list($from, $until) = self::periodBounds($year, $period);
		$byVatId = array();
		$unconfirmed = array();
		$db = KenedoPlatform::getDb();

		$add = function ($vatId, $country, $amount, $customer, $status, $doc) use (&$byVatId, &$unconfirmed, $withUnconfirmed) {
			$vatId = strtoupper(preg_replace('/[\s.\-]/', '', (string) $vatId));
			if ($vatId === '') {
				$vatId = '?';
			}
			$isUnconfirmed = ($status !== null && (string) $status !== '' && (string) $status !== 'valid');
			if ($isUnconfirmed) {
				$unconfirmed[] = (object) ($doc + array('vatId' => $vatId, 'customer' => (string) $customer, 'amount' => round((float) $amount, 2)));
				if (!$withUnconfirmed) {
					return;
				}
			}
			if (!isset($byVatId[$vatId])) {
				$byVatId[$vatId] = array('vatId' => $vatId, 'country' => (string) $country, 'customer' => '', 'type' => 'goods', 'amount' => 0.0, 'documents' => 0, 'unconfirmed' => false);
			}
			if ($byVatId[$vatId]['customer'] === '' && trim((string) $customer) !== '') {
				$byVatId[$vatId]['customer'] = trim((string) $customer);
			}
			$byVatId[$vatId]['amount'] += (float) $amount;
			$byVatId[$vatId]['documents']++;
			$byVatId[$vatId]['unconfirmed'] = $byVatId[$vatId]['unconfirmed'] || $isUnconfirmed;
		};

		$statusSelect = ConfigboxUpdateHelper::tableFieldExists('#__cbx_order', 'vat_id_check_status') ? '`vat_id_check_status`' : 'NULL';
		$classicStatusSelect = ConfigboxUpdateHelper::tableFieldExists('#__cbcheckout_order_records', 'vat_id_check_status') ? 'o.`vat_id_check_status`' : 'NULL';

		// Commerce orders: the buyer's VAT ID from the billing address the order was made with
		$db->setPreparedQuery("SELECT `id`, `order_number`, `total_net`, `currency`, `eur_rate`, `created_at`, `billing_address_snapshot`, `shipping_address_snapshot`,
				".$statusSelect." AS `vat_status`
			FROM `#__cbx_order`
			WHERE `tax_treatment` = :kind AND `status` <> 'cancelled' AND `awaiting_payment` = 0 AND `created_at` >= :from AND `created_at` <= :until
			ORDER BY `id`",
			array('kind' => ConfigboxTaxTreatment::INTRA_EU_EXEMPT, 'from' => $from.' 00:00:00', 'until' => $until.' 23:59:59'));
		foreach ((array) $db->loadObjectList() as $order) {
			$billing = json_decode((string) $order->billing_address_snapshot, true);
			$shipping = json_decode((string) $order->shipping_address_snapshot, true);
			$vatId = !empty($billing['tax_id']) ? $billing['tax_id'] : (!empty($shipping['tax_id']) ? $shipping['tax_id'] : '');
			$country = !empty($billing['country_code']) ? $billing['country_code'] : (!empty($shipping['country_code']) ? $shipping['country_code'] : '');
			$address = !empty($billing['tax_id']) ? $billing : (is_array($shipping) ? $shipping : array());
			$customer = !empty($address['organization']) ? $address['organization'] : (!empty($address['recipient_name']) ? $address['recipient_name'] : '');
			$add($vatId, $country, ConfigboxOss::inEur((float) $order->total_net, (string) $order->currency, isset($order->eur_rate) ? $order->eur_rate : null, (string) $order->created_at),
				$customer, $order->vat_status, array('type' => 'order', 'id' => (int) $order->id, 'number' => (string) $order->order_number));
		}

		// Classic orders
		$base = (string) ConfigboxCurrencyHelper::getBaseCurrency()->code;
		$db->setPreparedQuery("SELECT o.`id`, o.`created_on`, u.`vat_number`, u.`billing_country_id`, SUM(op.`price_net` * op.`quantity`) AS `net`,
				TRIM(IF(u.`billing_company_name` <> '', u.`billing_company_name`, CONCAT(u.`billing_first_name`, ' ', u.`billing_last_name`))) AS `customer`, ".$classicStatusSelect." AS `vat_status`
			FROM `#__cbcheckout_order_records` AS o
			JOIN `#__cbcheckout_order_positions` AS op ON op.`order_id` = o.`id`
			LEFT JOIN `#__cbcheckout_order_users` AS u ON u.`order_id` = o.`id`
			WHERE o.`tax_treatment` = :kind AND o.`status` IN (:placed) AND o.`created_on` >= :from AND o.`created_on` <= :until
			GROUP BY o.`id`, o.`created_on`, u.`vat_number`, u.`billing_country_id`, `customer`, `vat_status`",
			array('kind' => ConfigboxTaxTreatment::INTRA_EU_EXEMPT, 'placed' => ConfigboxOss::classicPlacedStatuses(),
				'from' => $from.' 00:00:00', 'until' => $until.' 23:59:59'));
		foreach ((array) $db->loadObjectList() as $order) {
			$add($order->vat_number, ConfigboxCountryHelper::getCountry2Code((int) $order->billing_country_id), ConfigboxOss::inEur((float) $order->net, $base, null, (string) $order->created_on),
				$order->customer, $order->vat_status, array('type' => 'classic', 'id' => (int) $order->id, 'number' => (string) $order->id));
		}

		ksort($byVatId);
		$list = (object) array('year' => (int) $year, 'period' => (string) $period, 'from' => $from, 'until' => $until, 'rows' => array(), 'total' => 0.0,
			'unconfirmed' => $unconfirmed, 'withUnconfirmed' => (bool) $withUnconfirmed);
		foreach ($byVatId as $row) {
			$row['amount'] = round($row['amount'], 2);
			$list->rows[] = (object) $row;
			$list->total += $row['amount'];
		}
		$list->total = round($list->total, 2);

		KenedoObserver::triggerEvent('onConfigboxBuildEcSalesList', array(&$list, (int) $year, $period));

		return $list;
	}

	/**
	 * Marks an order as reversed for the tax returns - cancelled or refunded - at a moment (now if empty). An order
	 * already marked keeps its first moment.
	 *
	 * PART OF AN ORDER: with $taxes (a refund of some lines, ConfigboxOrderRefund) only those amounts are reversed, per
	 * rate, recorded in #__cbx_tax_reversal under $source / $sourceId (forgetReversal() takes them back). Several partial
	 * reversals of one order are fine; each counts in the quarter of its own moment.
	 *
	 * @param string     $docType  order (Commerce) | classic
	 * @param int        $orderId
	 * @param string     $when     datetime (UTC)
	 * @param array|null $taxes    null: the whole order; else array of {rate, taxable, tax} (positive amounts taken back)
	 * @param string     $source   what reversed it (refund), for a partial reversal
	 * @param int        $sourceId its id
	 * @return bool whether it was marked now
	 */
	public static function markReversed($docType, $orderId, $when = '', $taxes = null, $source = '', $sourceId = 0) {

		if ($taxes !== null) {
			return self::markPartlyReversed($docType, $orderId, $when, (array) $taxes, (string) $source, (int) $sourceId);
		}

		$table = ($docType === 'classic') ? '#__cbcheckout_order_records' : '#__cbx_order';
		if (!ConfigboxUpdateHelper::tableFieldExists($table, 'tax_reversed_at')) {
			return false;
		}

		$when = ($when !== '') ? $when : KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `".$table."` SET `tax_reversed_at` = :when WHERE `id` = :id AND `tax_reversed_at` IS NULL",
			array('when' => $when, 'id' => (int) $orderId));
		$db->query();
		$marked = ($db->getAffectedRows() > 0);

		if ($marked) {
			ConfigboxOss::forgetThreshold();
			KenedoObserver::triggerEvent('onConfigboxTaxReportReversed', array($docType, (int) $orderId, $when));
		}

		return $marked;
	}

	/**
	 * @see markReversed() with taxes
	 */
	protected static function markPartlyReversed($docType, $orderId, $when, array $taxes, $source, $sourceId) {

		if (!ConfigboxUpdateHelper::tableExists('#__cbx_tax_reversal')) {
			return false;
		}

		$when = ($when !== '') ? $when : KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$db = KenedoPlatform::getDb();
		$marked = false;

		foreach ($taxes as $tax) {
			$tax = (array) $tax;
			if ((float) $tax['taxable'] == 0.0 && (float) $tax['tax'] == 0.0) {
				continue;
			}
			$row = (object) array('doc_type' => ($docType === 'classic') ? 'classic' : 'order', 'order_id' => (int) $orderId, 'reversed_at' => $when,
				'rate' => round((float) $tax['rate'], 4), 'taxable' => round((float) $tax['taxable'], 2), 'tax' => round((float) $tax['tax'], 2),
				'source' => $source, 'source_id' => $sourceId);
			$db->insertObject('#__cbx_tax_reversal', $row, 'id');
			$marked = true;
		}

		if ($marked) {
			ConfigboxOss::forgetThreshold();
			KenedoObserver::triggerEvent('onConfigboxTaxReportReversed', array($docType, (int) $orderId, $when, $taxes));
		}

		return $marked;
	}

	/**
	 * The SQL that selects the ids of documents with a partial reversal between :from3 and :until3 (a query that
	 * selects nothing before 3.8.411).
	 */
	protected static function partialReversalSubquery($docType) {
		if (!ConfigboxUpdateHelper::tableExists('#__cbx_tax_reversal')) {
			return "SELECT 0 FROM DUAL WHERE :from3 IS NULL AND :until3 IS NULL";
		}
		return "SELECT `order_id` FROM `#__cbx_tax_reversal` WHERE `doc_type` = '".(($docType === 'classic') ? 'classic' : 'order')."' AND `reversed_at` >= :from3 AND `reversed_at` <= :until3";
	}

	/**
	 * Takes back the partial reversals of a source (a refund removed).
	 *
	 * @param string $source
	 * @param int    $sourceId
	 */
	public static function forgetReversal($source, $sourceId) {
		if (!ConfigboxUpdateHelper::tableExists('#__cbx_tax_reversal')) {
			return;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("DELETE FROM `#__cbx_tax_reversal` WHERE `source` = :source AND `source_id` = :id", array('source' => (string) $source, 'id' => (int) $sourceId));
		$db->query();
		ConfigboxOss::forgetThreshold();
	}

	/**
	 * The partial reversals of documents, by document.
	 *
	 * @param string $docType order | classic
	 * @param int[]  $ids
	 * @return array[] id => [{at, rate, taxable, tax}]
	 */
	protected static function partialReversals($docType, array $ids) {
		if (!$ids || !ConfigboxUpdateHelper::tableExists('#__cbx_tax_reversal')) {
			return array();
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `order_id`, `reversed_at`, `rate`, `taxable`, `tax` FROM `#__cbx_tax_reversal` WHERE `doc_type` = :type AND `order_id` IN (:ids) ORDER BY `id`",
			array('type' => $docType, 'ids' => array_map('intval', $ids)));
		$out = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$out[(int) $row->order_id][] = array('at' => (string) $row->reversed_at, 'rate' => (float) $row->rate, 'taxable' => (float) $row->taxable, 'tax' => (float) $row->tax);
		}
		return $out;
	}

	/**
	 * The classic order status codes that reverse an order: cancelled and refunded.
	 *
	 * @return int[]
	 */
	public static function reversalStatuses() {
		$statuses = array();
		foreach (array('cancelled', 'refunded') as $type) {
			$code = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodeForType', array($type), true);
			if ($code !== null && $code !== false) {
				$statuses[] = (int) $code;
			}
		}
		if (!$statuses) {
			$statuses = array(6, 7);
		}
		KenedoObserver::triggerEvent('onConfigboxTaxReportReversalStatuses', array(&$statuses));
		return array_values(array_unique(array_map('intval', $statuses)));
	}

	/**
	 * A report's rows as CSV (semicolon-separated, as spreadsheet programs in the EU open it), with a header row.
	 *
	 * @param string[] $header
	 * @param array[]  $rows
	 * @return string
	 */
	public static function toCsv(array $header, array $rows) {
		$handle = fopen('php://temp', 'r+');
		fputcsv($handle, $header, ';', '"', '');
		foreach ($rows as $row) {
			fputcsv($handle, array_map(function ($value) {
				return is_float($value) ? number_format($value, 2, '.', '') : (string) $value;
			}, array_values((array) $row)), ';', '"', '');
		}
		rewind($handle);
		$csv = stream_get_contents($handle);
		fclose($handle);
		return $csv;
	}

	/**
	 * The One-Stop Shop return as CSV: the quarter's rows, then the corrections. A provisional return (see ossReport())
	 * starts with a warning row right under the header: "PROVISIONAL – do not file" in the first column, the currencies
	 * and rates in the last.
	 *
	 * @param object $report ossReport()
	 * @return string
	 */
	public static function ossReportCsv($report) {
		$rows = array();
		if (!empty($report->provisional)) {
			$rows[] = array(KText::_('OSS_PROVISIONAL_CSV_MARK', 'PROVISIONAL – do not file'), '', '', '', '',
				sprintf(KText::_('OSS_PROVISIONAL_CSV_NOTE', 'Converted at the latest ECB rate, not the rate of %1$s yet: %2$s'), KenedoTimeHelper::getFormattedOnly($report->until, 'date'), self::provisionalCurrencies($report)));
		}
		foreach ($report->rows as $row) {
			$rows[] = array($report->year.'-Q'.$report->quarter, $row->country, (float) $row->rate, (float) $row->taxable, (float) $row->vat, '');
		}
		foreach ($report->corrections as $row) {
			$rows[] = array($report->year.'-Q'.$report->quarter, $row->country, (float) $row->rate, (float) $row->taxable, (float) $row->vat, $row->period);
		}
		return self::toCsv(array(
			KText::_('OSS_REPORT_CSV_PERIOD', 'Period'),
			KText::_('OSS_REPORT_CSV_COUNTRY', 'Member state of consumption'),
			KText::_('OSS_REPORT_CSV_RATE', 'VAT rate'),
			KText::_('OSS_REPORT_CSV_TAXABLE', 'Taxable amount (EUR)'),
			KText::_('OSS_REPORT_CSV_VAT', 'VAT (EUR)'),
			KText::_('OSS_REPORT_CSV_CORRECTION_OF', 'Correction of period'),
		), $rows);
	}

	/**
	 * The EC Sales List as CSV.
	 *
	 * @param object $list ecSalesList()
	 * @return string
	 */
	public static function ecSalesListCsv($list) {
		$rows = array();
		foreach ($list->rows as $row) {
			$rows[] = array($row->country, $row->vatId, (float) $row->amount, (int) $row->documents, (string) $row->customer, self::ecSalesTypeLabel($row->type));
		}
		return self::toCsv(array(
			KText::_('EC_SALES_LIST_CSV_COUNTRY', 'Country'),
			KText::_('EC_SALES_LIST_CSV_VAT_ID', 'Customer VAT ID'),
			KText::_('EC_SALES_LIST_CSV_AMOUNT', 'Amount (EUR)'),
			KText::_('EC_SALES_LIST_CSV_DOCUMENTS', 'Orders'),
			KText::_('EC_SALES_LIST_CUSTOMER', 'Customer'),
			KText::_('EC_SALES_LIST_TYPE', 'Type'),
		), $rows);
	}

	/**
	 * What an EC Sales List row's type reads as.
	 *
	 * @param string $type goods | services | triangular
	 * @return string
	 */
	public static function ecSalesTypeLabel($type) {
		switch ((string) $type) {
			case 'services':
				return KText::_('EC_SALES_LIST_TYPE_SERVICES', 'Services');
			case 'triangular':
				return KText::_('EC_SALES_LIST_TYPE_TRIANGULAR', 'Triangular trade');
			default:
				return KText::_('EC_SALES_LIST_TYPE_GOODS', 'Goods');
		}
	}

}
