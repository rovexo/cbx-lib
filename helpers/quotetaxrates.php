<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Open quotes follow a tax rate that changes (Martin, 2026-12-20: "open quotes should get the latest tax rate").
 *
 * A quote carries its tax frozen on its lines. When the store changes the rate of a tax class, or of a country,
 * state, county or city, every quote that is not an order yet is taxed at the new rate: its lines, its totals, its
 * documents and the order made from it. The net prices and the discount stay. Orders never change.
 *
 * The models that hold rates (tax classes, countries, states, counties, cities) store and delete through follow(),
 * which compares the rates before and after. Only a line that carried exactly the old rate of its place gets the new
 * one: a line without tax (export, intra-Community supply) and a line taxed some other way stay as they are. A line
 * with the rate of its state or country counts too, where its county or city has another: quotes were taxed so until
 * 4.0.2. The next change of a rate that concerns its place gives it the right one.
 *
 * An approval given for the quote stays: what was approved is the net amount (ConfigboxCommerce2Mandate::getExcess()).
 */
class ConfigboxQuoteTaxRates {

	/** Statuses of a quote that can still become an order - an expired one is left out by isExpired() as well */
	const OPEN_STATUSES = array('draft', 'requested', 'sent', 'returned', 'accepted');

	/**
	 * Runs a change of the store's tax rates, and has the open quotes follow it.
	 *
	 * @param callable $change Stores or deletes the record
	 * @return mixed what $change returns
	 * @throws Exception what $change throws
	 */
	public static function follow(callable $change) {

		if (static::isActive() == false) {
			return $change();
		}

		$before = static::readRates();
		$result = $change();
		$after = static::readRates();

		if ($before != $after) {
			try {
				static::retaxOpenQuotes($before, $after);
			}
			catch (Throwable $e) {
				// The rate is stored; a quote that could not follow must not undo that
				KLog::log('Taxing the open quotes at the changed tax rate failed: '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine(), 'error');
			}
		}

		return $result;
	}

	/**
	 * On every platform. On Magento too: its orders are taxed by Magento's own rules, but a ConfigBox quote is taxed by
	 * the rates stored here (Commerce2FreezeService::lineTax()), so it follows them (Martin, 2026-12-25: quotes on
	 * Magento keep ConfigBox's rates, and follow a change of them as on Joomla and WordPress).
	 *
	 * @return bool
	 */
	protected static function isActive() {
		return true;
	}

	/**
	 * Every rate the store has, straight from the database (the rates of ConfigboxCacheHelper are cached).
	 *
	 * @return array[] by tax class: default (float), and city, county, state, country (rate by the place's id)
	 */
	protected static function readRates() {

		$rates = array();

		// While ConfigBox is being installed neither the tables nor any quote are there
		if (ConfigboxUpdateHelper::tableExists('#__cbx_quote') == false || ConfigboxUpdateHelper::tableExists('#__configbox_tax_class_rates') == false) {
			return $rates;
		}

		$db = KenedoPlatform::getDb();

		// A rate with a second tax (3.8.404) is charged as both together (ConfigboxTaxRates::combine())
		$combined = function ($row) {
			return ConfigboxTaxRates::combine(ConfigboxTaxRates::componentsOf((array) $row));
		};

		$db->setQuery("SELECT * FROM `#__configbox_tax_classes` ORDER BY `id`");
		foreach ((array) $db->loadAssocList() as $row) {
			$row['tax_rate'] = $row['default_tax_rate'];
			$rates[(int) $row['id']] = array('default' => (float) $combined($row), 'city' => array(), 'county' => array(), 'state' => array(), 'country' => array());
		}

		$db->setQuery("SELECT * FROM `#__configbox_tax_class_rates` WHERE `tax_rate` IS NOT NULL ORDER BY `tax_class_id`, `country_id`, `state_id`, `county_id`, `city_id`");
		foreach ((array) $db->loadAssocList() as $row) {
			foreach (array('city', 'county', 'state', 'country') as $level) {
				if (!empty($row[$level.'_id']) && isset($rates[(int) $row['tax_class_id']])) {
					$rates[(int) $row['tax_class_id']][$level][(int) $row[$level.'_id']] = (float) $combined($row);
				}
			}
		}

		return $rates;
	}

	/**
	 * The rate of a class at a place, the most specific place first (as ConfigboxPrices::findRateForPlace()).
	 *
	 * @param array[] $rates readRates()
	 * @param int     $taxClassId
	 * @param int[]   $place city, county, state, country (ids, 0 where not known)
	 * @return float|null null when there is no such class
	 */
	protected static function rateFor(array $rates, $taxClassId, array $place) {

		if (!isset($rates[$taxClassId])) {
			return null;
		}

		foreach ($place as $level => $id) {
			if ($id && isset($rates[$taxClassId][$level][$id])) {
				return $rates[$taxClassId][$level][$id];
			}
		}

		return $rates[$taxClassId]['default'];
	}

	/**
	 * @param array[] $before readRates() before the change
	 * @param array[] $after  readRates() after it
	 * @return int[] the ids of the quotes that changed
	 */
	protected static function retaxOpenQuotes(array $before, array $after) {

		$db = KenedoPlatform::getDb();
		$changed = array();

		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_quote` WHERE `converted_order_id` IS NULL AND `status` IN (:statuses) ORDER BY `id`", array('statuses' => self::OPEN_STATUSES));
		$quoteIds = array_map('intval', (array) $db->loadResultList());

		if ($quoteIds) {
			@set_time_limit(0);
		}

		foreach ($quoteIds as $quoteId) {
			try {
				if (static::retaxQuote($quoteId, $before, $after)) {
					$changed[] = $quoteId;
				}
			}
			catch (Throwable $e) {
				KLog::log('Quote '.$quoteId.' could not be taxed at the changed tax rate: '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine(), 'error');
			}
		}

		if ($changed) {
			KLog::log('A tax rate changed: '.count($changed).' open quotes are taxed at the new rate (quote ids '.implode(', ', $changed).').', 'debug');
		}

		return $changed;
	}

	/**
	 * One open quote, taxed at the rates after the change.
	 *
	 * @param int     $quoteId
	 * @param array[] $before
	 * @param array[] $after
	 * @return bool whether a line changed
	 * @throws Exception
	 */
	protected static function retaxQuote($quoteId, array $before, array $after) {

		$db = KenedoPlatform::getDb();
		$db->startTransaction();

		try {

			// Locked: an acceptance going on at this moment makes its order first, and is then left alone
			$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = :id FOR UPDATE", array('id' => (int) $quoteId));
			$quote = $db->loadObject();
			$targets = array();

			if ($quote && empty($quote->converted_order_id) && Commerce2QuoteService::isExpired($quote) == false) {

				$place = static::placeOf($quote);
				$around = array('city' => 0, 'county' => 0) + $place;

				foreach (Commerce2FreezeService::linesOf('quote', $quoteId) as $line) {

					$taxClassId = Commerce2FreezeService::taxClassOfLine($line);
					$old = static::rateFor($before, $taxClassId, $place);
					$new = static::rateFor($after, $taxClassId, $place);

					if ($old === null || $new === null || (string) $line->tax_status === 'exempt') {
						continue;
					}

					$oldAround = static::rateFor($before, $taxClassId, $around);
					$newAround = static::rateFor($after, $taxClassId, $around);
					$isSame = function($a, $b) { return abs((float) $a - (float) $b) < 0.0001; };

					if (($isSame($old, $new) && $isSame($oldAround, $newAround)) || $isSame($line->tax_rate, $new)
						|| ($isSame($line->tax_rate, $old) == false && $isSame($line->tax_rate, $oldAround) == false)) {
						continue;
					}

					$targets[(int) $line->id] = $new;
				}
			}

			if (!$targets) {
				$db->rollbackTransaction();
				return false;
			}

			Commerce2FreezeService::changeLineRates('quote', $quoteId, $targets, (string) $place['country']);
			ConfigboxLinePrices::afterPricesChanged('quote', $quoteId);
			ConfigboxCommerceTouch::quoteLine(array_keys($targets));

			$db->commitTransaction();
		}
		catch (Throwable $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		Commerce2QuoteService::tellObservers('onConfigboxCommerceQuoteTaxRateChanged', array((int) $quoteId, $targets));

		return true;
	}

	/**
	 * Where a quote is taxed: its own delivery address - else, for a quote that names none, the country its tax
	 * rows were written for.
	 *
	 * @param object $quote
	 * @return int[] city, county, state, country
	 */
	protected static function placeOf($quote) {

		$place = array('city' => 0, 'county' => 0, 'state' => 0, 'country' => 0);

		if (Commerce2QuoteService::namesAddress($quote)) {

			$treatment = Commerce2FreezeService::documentTreatment(new stdClass(), $quote);
			$place['country'] = (int) $treatment->deliveryCountryId;
			$place['state'] = (int) $treatment->deliveryStateId;
			$place['county'] = (int) $treatment->deliveryCountyId;
			$place['city'] = (int) $treatment->deliveryCityId;

			// Northern Ireland has no country of its own here: the class's default rate (Commerce2FreezeService::placeRateFor())
			if (!empty($treatment->euRules) && (string) $treatment->deliveryCountryCode === 'XI') {
				$place = array('city' => 0, 'county' => 0, 'state' => 0, 'country' => 0);
			}

			return $place;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `jurisdiction` FROM `#__cbx_quote_tax_rate` WHERE `quote_id` = :id AND `line_id` IS NOT NULL ORDER BY `id` LIMIT 1", array('id' => (int) $quote->id));
		$place['country'] = (int) $db->loadResult();

		return $place;
	}

}
