<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxDocumentCurrency — what currency a quote, an order or a payment is in, and who prefers which.
 *
 * A DOCUMENT'S CURRENCY. Every Commerce 2 document references its currency by id (`currency_id`, an FK to
 * #__configbox_currencies that refuses the currency's deletion) and keeps the frozen ISO code (`currency`)
 * and the exchange rate it was made at (`currency_rate`: the currency's multiplicator against the base
 * currency at the time). Its amounts are IN that currency: base price x rate, frozen when the document is
 * made. Changing a currency's rate, symbol or code later never rewrites or relabels a document.
 *
 * FROZEN FROM THE REQUEST ON. A quote's currency can be changed only while it is a draft - status `draft`
 * ("not sent yet"), nobody asked to approve it, not turned into an order. A request waiting for prices, a
 * quote sent with prices, accepted, declined, expired or converted, and every order keep their currency.
 * Where a change is allowed the lines are recalculated at the new rate from their base prices, never
 * relabelled (changeQuoteCurrency()).
 *
 * PREFERRED CURRENCY. A company (sales partner or direct customer), a sales partner's end customer (a party)
 * and a personal account (#__configbox_users) can name the currency they want to see. NULL is the store's
 * default currency; a preferred currency the store has disabled since counts as NULL (and the setup
 * checklist says so). See getPreferredForParty() / getPreferredForCbUser() and
 * ConfigboxCurrencyHelper::applyPreferredCurrency().
 */
class ConfigboxDocumentCurrency {

	/** Money columns per table - what a recalculation at another rate scales. */
	const DOC_MONEY = array('total_net', 'total_tax', 'total_gross', 'total_discount', 'commission_total', 'overage_total', 'partner_total_net',
		'list_total_net', 'list_total_tax', 'list_total_gross', 'partner_total_tax', 'partner_total_gross', 'cart_discount');
	const LINE_MONEY = array('unit_price_net', 'line_total_net', 'price_override_net', 'taxable_amount', 'tax_amount', 'commission_amount', 'partner_unit_price_net', 'overage_amount',
		'list_line_net', 'list_tax_amount', 'list_line_gross', 'approver_line_net', 'approver_tax_amount', 'approver_line_gross', 'partner_line_net', 'partner_tax_amount', 'partner_line_gross');

	// ==========================================================================================================
	// The currency of a new document
	// ==========================================================================================================

	/**
	 * The currency a new document is made in:
	 *   1. the one asked for (an enabled currency), else
	 *   2. for a document raised for somebody else (a sales partner's quote for its customer): that
	 *      customer's preferred currency, else
	 *   3. the currency the storefront shows right now - which follows the signed-in account's preferred
	 *      currency (and its switcher choice where the store allows switching), else
	 *   4. the author's preferred currency (a request without a storefront session: API, agents), else
	 *   5. the base currency.
	 *
	 * @param int             $authorPartyId
	 * @param int             $customerPartyId
	 * @param int|string|null $requested An id or ISO code; null to decide
	 * @return object id, code, symbol, multiplicator
	 * @throws KenedoValidationException when a requested currency is not an enabled one
	 */
	public static function forNewDocument($authorPartyId, $customerPartyId, $requested = null) {

		if ($requested !== null && $requested !== '' && $requested !== 0) {
			return self::requireEnabled($requested);
		}

		if ((int) $customerPartyId && (int) $customerPartyId !== (int) $authorPartyId) {
			$preferred = self::getPreferredForParty((int) $customerPartyId);
			if ($preferred) {
				return $preferred;
			}
		}

		if (ConfigboxCurrencyHelper::hasStorefrontChoice()) {
			$current = ConfigboxCurrencyHelper::getCurrency();
			if ($current && self::getEnabled($current->id)) {
				return self::getEnabled($current->id);
			}
		}

		$preferred = self::getPreferredForParty((int) $authorPartyId);
		if ($preferred) {
			return $preferred;
		}

		if (!KenedoPlatform::p()->isLoggedIn() || PHP_SAPI === 'cli') {
			return self::getEnabled(ConfigboxCurrencyHelper::getBaseCurrency()->id) ?: ConfigboxCurrencyHelper::getBaseCurrency();
		}

		$current = ConfigboxCurrencyHelper::getCurrency();
		return ($current && self::getEnabled($current->id)) ? self::getEnabled($current->id) : ConfigboxCurrencyHelper::getBaseCurrency();
	}

	/**
	 * Sets a new document's currency and converts the amounts it was frozen with (the base currency) at
	 * the currency's rate. Call right after the lines are written, before the discount is applied.
	 *
	 * @param string $docType quote | order
	 * @param int    $docId
	 * @param object $currency id, code, multiplicator
	 * @return float the rate
	 */
	public static function setForNewDocument($docType, $docId, $currency) {

		$rate = self::rateOf($currency);
		$t = self::tables($docType);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `".$t['doc']."` SET `currency` = :code, `currency_id` = :cid, `currency_rate` = :rate WHERE `id` = :id",
			array('code' => (string) $currency->code, 'cid' => (int) $currency->id, 'rate' => $rate, 'id' => (int) $docId));
		$db->query();

		if ($rate != 1.0) {
			self::scaleLines($docType, $docId, $rate, 0);
			self::scaleDocument($docType, $docId, $rate);
			self::refreshTotals($docType, $docId);
		}

		return $rate;
	}

	// ==========================================================================================================
	// Changing a quote's currency
	// ==========================================================================================================

	/**
	 * Why a quote's currency cannot be changed any more - '' while it can (see the class comment).
	 *
	 * @param object $quote The cbx_quote row, or a quote model's record (it has no approval columns: they are read here)
	 * @return string
	 */
	public static function getQuoteFrozenReason($quote) {

		if (!$quote) {
			return '';
		}

		if (property_exists($quote, 'approval_status') == false && !empty($quote->id)) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = :id", array('id' => (int) $quote->id));
			$row = $db->loadObject();
			$quote = $row ? $row : $quote;
		}

		$open = ((string) $quote->status === 'draft')
			&& empty($quote->converted_order_id)
			&& (empty($quote->approval_status) || (string) $quote->approval_status !== ConfigboxCommerce2Mandate::APPROVAL_PENDING)
			&& (empty($quote->store_approval_status) || (string) $quote->store_approval_status !== ConfigboxAgentAccess::STORE_PENDING);

		if ($open) {
			return '';
		}

		return KText::_('CURRENCY_FROZEN_QUOTE', 'The currency is fixed: this quote has been sent or requested. Only a draft can change its currency.');
	}

	/**
	 * @return string Why an order's currency cannot be changed - always.
	 */
	public static function getOrderFrozenReason() {
		return KText::_('CURRENCY_FROZEN_ORDER', 'The currency of an order is fixed when it is placed.');
	}

	/**
	 * Puts a quote that is still open (getQuoteFrozenReason() says '') into another currency: every amount
	 * is recalculated from its base price at the new currency's rate (amount / old rate x new rate), the
	 * discount, the tax per rate and what the sales partner earns follow.
	 *
	 * @param int        $quoteId
	 * @param int|string $currency id or ISO code of an enabled currency
	 * @return bool whether anything changed
	 * @throws KenedoValidationException when the quote is frozen or the currency is not an enabled one
	 */
	public static function changeQuoteCurrency($quoteId, $currency) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = :id", array('id' => (int) $quoteId));
		$quote = $db->loadObject();

		if (!$quote) {
			throw new KenedoValidationException('There is no quote with ID '.(int) $quoteId.'.');
		}

		$new = self::requireEnabled($currency);

		if ((int) $quote->currency_id === (int) $new->id) {
			return false;
		}

		$reason = self::getQuoteFrozenReason($quote);
		if ($reason !== '') {
			throw new KenedoValidationException($reason);
		}

		$oldRate = ($quote->currency_rate !== null && (float) $quote->currency_rate > 0) ? (float) $quote->currency_rate : null;
		if ($oldRate === null) {
			throw new KenedoValidationException(KText::_('CURRENCY_NO_RATE', 'This quote does not record the exchange rate it was made at, so it cannot be recalculated in another currency.'));
		}

		$newRate = self::rateOf($new);
		$factor = $newRate / $oldRate;

		$db->startTransaction();
		try {
			self::scaleLines('quote', (int) $quoteId, $factor, 0);
			self::scaleDocument('quote', (int) $quoteId, $factor);

			$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `currency` = :code, `currency_id` = :cid, `currency_rate` = :rate WHERE `id` = :id",
				array('code' => (string) $new->code, 'cid' => (int) $new->id, 'rate' => $newRate, 'id' => (int) $quoteId));
			$db->query();

			self::refreshTotals('quote', (int) $quoteId);
			Commerce2CommissionService::applyToDocument('quote', (int) $quoteId);
			ConfigboxCommerceTouch::quote((int) $quoteId);

			$db->commitTransaction();
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		return true;
	}

	/**
	 * The currency guard of a document's store() (back-office form, REST): a change of `currency_id` or of
	 * the ISO `currency` is refused on a frozen document (KenedoValidationException, a 422 over the API) and
	 * otherwise taken out of the plain write - the stored currency, code and rate are what the row keeps,
	 * and the caller recalculates the quote with changeQuoteCurrency() after storing the rest.
	 *
	 * @param string $docType quote | order
	 * @param object $data    The record about to be stored (changed in place)
	 * @return int|null The currency to change a quote to, null for no change
	 * @throws KenedoValidationException
	 */
	public static function guardStore($docType, $data) {

		$id = !empty($data->id) ? (int) $data->id : 0;
		if (!$id) {
			return null;
		}

		$t = self::tables($docType);
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `".$t['doc']."` WHERE `id` = :id", array('id' => $id));
		$row = $db->loadObject();
		if (!$row) {
			return null;
		}

		$requested = null;
		if (isset($data->currency_id) && $data->currency_id !== null && $data->currency_id !== '' && (int) $data->currency_id !== (int) $row->currency_id) {
			$requested = (int) $data->currency_id;
		}
		elseif (isset($data->currency) && $data->currency !== null && $data->currency !== '' && strcasecmp((string) $data->currency, (string) $row->currency) !== 0) {
			$requested = strtoupper(trim((string) $data->currency));
		}

		$data->currency_id = $row->currency_id;
		$data->currency = $row->currency;
		$data->currency_rate = $row->currency_rate;

		if ($requested === null) {
			return null;
		}

		$reason = ($docType === 'quote') ? self::getQuoteFrozenReason($row) : self::getOrderFrozenReason();
		if ($reason !== '') {
			throw new KenedoValidationException($reason);
		}

		return (int) self::requireEnabled($requested)->id;
	}

	// ==========================================================================================================
	// Recalculation
	// ==========================================================================================================

	/**
	 * Scales the lines (and their configuration prices and tax rows) of a document. The tax of a line is
	 * worked out again from its net and rate.
	 *
	 * @param string $docType
	 * @param int    $docId
	 * @param float  $factor
	 * @param int    $afterLineId Only lines with a higher id (lines just added to a quote); 0 = all
	 */
	public static function scaleLines($docType, $docId, $factor, $afterLineId) {

		$t = self::tables($docType);
		$db = KenedoPlatform::getDb();
		$factor = (float) $factor;

		$columns = self::LINE_MONEY;
		if ($docType === 'order' && ConfigboxUpdateHelper::tableFieldExists($t['line'], 'import_adjustment_net')) {
			$columns[] = 'import_adjustment_net';
		}

		$sets = array();
		foreach ($columns as $column) {
			if (ConfigboxUpdateHelper::tableFieldExists($t['line'], $column) == false) {
				continue;
			}
			$sets[] = "`".$column."` = IF(`".$column."` IS NULL, NULL, ROUND(`".$column."` * ".$factor.", 4))";
		}

		$where = "`".$t['fk']."` = ".(int) $docId.($afterLineId ? " AND `id` > ".(int) $afterLineId : '');

		$db->setQuery("UPDATE `".$t['line']."` SET ".implode(', ', $sets)." WHERE ".$where);
		$db->query();

		// The tax again from the scaled net - scaling the rounded tax would drift from rate x net.
		$db->setQuery("UPDATE `".$t['line']."` SET `taxable_amount` = `line_total_net`, `tax_amount` = ROUND(`line_total_net` * `tax_rate` / 100, 4) WHERE ".$where." AND `tax_amount` <> 0");
		$db->query();

		// The layers' tax likewise (ConfigboxLinePrices), and their gross from net and tax.
		foreach (array('list' => array('list_line_net', 'list_tax_amount', 'list_line_gross'), 'approver' => array('approver_line_net', 'approver_tax_amount', 'approver_line_gross'), 'partner' => array('partner_line_net', 'partner_tax_amount', 'partner_line_gross')) as $layer) {
			if (ConfigboxUpdateHelper::tableFieldExists($t['line'], $layer[0]) == false) {
				continue;
			}
			$db->setQuery("UPDATE `".$t['line']."` SET `".$layer[1]."` = IF(`".$layer[1]."` = 0, 0, ROUND(`".$layer[0]."` * `tax_rate` / 100, 4)) WHERE ".$where." AND `".$layer[0]."` IS NOT NULL");
			$db->query();
			$db->setQuery("UPDATE `".$t['line']."` SET `".$layer[2]."` = `".$layer[0]."` + `".$layer[1]."` WHERE ".$where." AND `".$layer[0]."` IS NOT NULL");
			$db->query();
		}

		// A rate of several taxes (GST + PST ...): each tax on its own, rounded to the cent (ConfigboxTaxRates::taxOn())
		self::retaxSeparately($t['line'], $where);

		$db->setQuery("UPDATE `".$t['config']."` SET `price_net` = ROUND(`price_net` * ".$factor.", 4)
			WHERE `line_id` IN (SELECT `id` FROM `".$t['line']."` WHERE ".$where.")");
		$db->query();

		$db->setQuery("UPDATE `".$t['tax']."` AS r JOIN `".$t['line']."` AS l ON l.`id` = r.`line_id`
			SET r.`taxable_amount` = l.`line_total_net`, r.`tax_amount` = l.`tax_amount`
			WHERE l.".str_replace('`id`', 'l.`id`', $where));
		$db->query();
	}

	/**
	 * The tax of the lines whose rate is made of several taxes, each tax on its own (ConfigboxTaxRates::taxOn()) - the
	 * SQL in scaleLines() took rate x net for all of them. Their price layers likewise.
	 *
	 * @param string $lineTable
	 * @param string $where     the lines' condition
	 */
	protected static function retaxSeparately($lineTable, $where) {

		if (!ConfigboxUpdateHelper::tableFieldExists($lineTable, 'tax_components')) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `".$lineTable."` WHERE ".$where." AND `tax_amount` <> 0 AND `tax_components` IS NOT NULL");

		foreach ((array) $db->loadObjectList() as $line) {

			$components = ConfigboxTaxRates::decode($line->tax_components);
			if (!ConfigboxTaxRates::roundsSeparately($line->tax_rate, $components)) {
				continue;
			}

			$sets = array('`tax_amount` = :tax');
			$params = array('id' => (int) $line->id, 'tax' => ConfigboxTaxRates::taxOn($line->line_total_net, $line->tax_rate, $components));

			foreach (array('list', 'approver', 'partner') as $layer) {
				$net = isset($line->{$layer.'_line_net'}) ? $line->{$layer.'_line_net'} : null;
				if ($net === null || $net === '' || (float) $line->{$layer.'_tax_amount'} == 0.0) {
					continue;
				}
				$tax = ConfigboxTaxRates::taxOn($net, $line->tax_rate, $components);
				$sets[] = '`'.$layer.'_tax_amount` = :'.$layer.'Tax';
				$sets[] = '`'.$layer.'_line_gross` = :'.$layer.'Gross';
				$params[$layer.'Tax'] = $tax;
				$params[$layer.'Gross'] = round((float) $net + $tax, 4);
			}

			$db->setPreparedQuery("UPDATE `".$lineTable."` SET ".implode(', ', $sets)." WHERE `id` = :id", $params);
			$db->query();
		}
	}

	/**
	 * Scales a document's own money columns (its discount among them).
	 */
	protected static function scaleDocument($docType, $docId, $factor) {

		$t = self::tables($docType);
		$sets = array();
		foreach (self::DOC_MONEY as $column) {
			if (ConfigboxUpdateHelper::tableFieldExists($t['doc'], $column)) {
				$sets[] = "`".$column."` = IF(`".$column."` IS NULL, NULL, ROUND(`".$column."` * ".(float) $factor.", 4))";
			}
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("UPDATE `".$t['doc']."` SET ".implode(', ', $sets)." WHERE `id` = ".(int) $docId);
		$db->query();
	}

	/**
	 * A document's totals and tax breakdown from its lines: through its discount where it has one
	 * (rounded to the cent again), straight from the lines otherwise.
	 */
	public static function refreshTotals($docType, $docId) {

		$t = self::tables($docType);
		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT * FROM `".$t['doc']."` WHERE `id` = :id", array('id' => (int) $docId));
		$doc = $db->loadObject();
		$discount = $doc ? ConfigboxDocumentDiscount::amountFor($docType, $doc) : 0.0;

		// Through the discount: the cart's part and the document's own percentage, over the lines as they are.
		if ($discount != 0.0 || ($doc && (float) $doc->total_discount != 0.0)) {
			ConfigboxDocumentDiscount::apply($docType, $docId, $discount);
			return;
		}

		$db->setQuery("SELECT COALESCE(SUM(`line_total_net`), 0) AS `net`, COALESCE(SUM(`tax_amount`), 0) AS `tax` FROM `".$t['line']."` WHERE `".$t['fk']."` = ".(int) $docId);
		$sums = $db->loadObject();

		$db->setPreparedQuery("SELECT `jurisdiction` FROM `".$t['tax']."` WHERE `".$t['fk']."` = :docId ORDER BY `id` LIMIT 1", array('docId' => (int) $docId));
		$jurisdiction = (string) $db->loadResult();

		$update = new stdClass();
		$update->id = (int) $docId;
		$update->total_net = round((float) $sums->net, 4);
		$update->total_tax = round((float) $sums->tax, 4);
		$update->total_gross = round((float) $sums->net + (float) $sums->tax, 4);
		$update->tax_breakdown = Commerce2FreezeService::buildTaxBreakdown($docType, $docId, $jurisdiction);
		$db->updateObject($t['doc'], $update, 'id');
	}

	/**
	 * An amount of a document in the base currency - for comparing it with what is kept in the base
	 * currency (approval limits, sums over documents in different currencies).
	 *
	 * @param float       $amount
	 * @param object|null $doc A row with `currency_rate` (and `currency`)
	 * @return float
	 */
	public static function toBase($amount, $doc) {
		$rate = (is_object($doc) && isset($doc->currency_rate) && (float) $doc->currency_rate > 0) ? (float) $doc->currency_rate : 1.0;
		return (float) $amount / $rate;
	}

	/**
	 * SQL for a document column in the base currency (for SUM()s over documents of several currencies).
	 *
	 * @param string $column e.g. `total_net` or o.`total_net`
	 * @param string $alias  The table alias with its dot, e.g. 'o.', or ''
	 * @return string
	 */
	public static function sqlToBase($column, $alias = '') {
		return "(".$column." / COALESCE(NULLIF(".$alias."`currency_rate`, 0), 1))";
	}

	// ==========================================================================================================
	// Enabled currencies, preferences
	// ==========================================================================================================

	/**
	 * An enabled currency by id or ISO code, or null.
	 *
	 * @param int|string $idOrCode
	 * @return object|null
	 */
	public static function getEnabled($idOrCode) {
		$currency = ConfigboxCurrencyHelper::getAnyCurrency($idOrCode);
		return ($currency && (int) $currency->published === 1) ? $currency : null;
	}

	/**
	 * @param int|string $idOrCode
	 * @return object
	 * @throws KenedoValidationException
	 */
	public static function requireEnabled($idOrCode) {
		$currency = self::getEnabled(is_string($idOrCode) ? strtoupper(trim($idOrCode)) : $idOrCode);
		if (!$currency) {
			throw new KenedoValidationException(sprintf(KText::_('CURRENCY_NOT_ENABLED', 'The currency %s is not one of the store\'s enabled currencies.'), is_scalar($idOrCode) ? (string) $idOrCode : ''));
		}
		return $currency;
	}

	/**
	 * The enabled currencies as choices "EUR - Euro (€)", in the store's order; a currency given in
	 * $keepId that is disabled is added with "(disabled)" - a document or preference that already has it
	 * shows it as it is.
	 *
	 * @param int|null $keepId
	 * @return string[] id => label
	 */
	public static function getChoices($keepId = null) {

		$model = KenedoModel::getModel('ConfigboxModelCurrencies');
		$choices = array();

		foreach ((array) $model->getRecords() as $currency) {
			$enabled = ((int) $currency->published === 1);
			if (!$enabled && (int) $currency->id !== (int) $keepId) {
				continue;
			}
			$choices[(int) $currency->id] = self::label($currency).($enabled ? '' : ' '.KText::_('CURRENCY_DISABLED_SUFFIX', '(disabled)'));
		}

		return $choices;
	}

	/**
	 * A currency id as a request or an e-mail shows it - "EUR - Euro (€)" - or the value itself when the
	 * store has no such currency.
	 *
	 * @param mixed $currencyId
	 * @return string
	 */
	public static function describe($currencyId) {
		$currency = is_numeric($currencyId) ? ConfigboxCurrencyHelper::getAnyCurrency((int) $currencyId) : null;
		if (!$currency) {
			return (string) $currencyId;
		}
		$choices = self::getChoices((int) $currency->id);
		return isset($choices[(int) $currency->id]) ? $choices[(int) $currency->id] : (string) $currency->code;
	}

	/**
	 * @param object $currency code, title, symbol
	 * @return string "EUR - Euro (€)"
	 */
	public static function label($currency) {
		$title = (isset($currency->title) && trim((string) $currency->title) !== '') ? trim((string) $currency->title) : '';
		return (string) $currency->code.($title !== '' ? ' - '.$title : '').(((string) $currency->symbol !== '' && (string) $currency->symbol !== (string) $currency->code) ? ' ('.$currency->symbol.')' : '');
	}

	/**
	 * The property definition of a `preferred_currency_id` (company, party, shop account): the enabled
	 * currencies, and "Store default" for none.
	 *
	 * @param int    $positionForm
	 * @param string $tooltip
	 * @param string $apiDescription
	 * @return array
	 */
	public static function getPreferenceProperty($positionForm, $tooltip, $apiDescription) {
		return array(
			'name' => 'preferred_currency_id', 'nullable' => true,
			'label' => KText::_('CURRENCY_PREFERRED_LABEL', 'Preferred currency'),
			'tooltip' => $tooltip,
			'type' => 'currencyselect',
			'emptyLabel' => sprintf(KText::_('CURRENCY_PREFERRED_DEFAULT', 'Store default (%s)'), self::getDefaultCode()),
			'required' => 0,
			'positionForm' => $positionForm,
			'apiTitle' => 'Preferred currency',
			'apiDescription' => $apiDescription,
		);
	}

	/**
	 * Whether forms offer a preferred currency at all: only where the store has more than one enabled.
	 *
	 * @return bool
	 */
	public static function storeHasChoice() {
		return count(ConfigboxCurrencyHelper::getCurrencies()) > 1;
	}

	/**
	 * A storefront `<select>` of the enabled currencies with "Store default (EUR)" first.
	 *
	 * @param string   $name     The field's name
	 * @param string   $cssId
	 * @param int|null $currentId
	 * @param string   $cssClass
	 * @return string HTML
	 */
	public static function renderPreferenceSelect($name, $cssId, $currentId, $cssClass = '') {
		$options = array('' => sprintf(KText::_('CURRENCY_PREFERRED_DEFAULT', 'Store default (%s)'), self::getDefaultCode())) + self::getChoices($currentId ? (int) $currentId : null);
		return KenedoHtml::getSelectField($name, $options, $currentId ? (int) $currentId : '', null, false, trim('cb-preferred-currency '.$cssClass), $cssId);
	}

	/**
	 * @return string The ISO code of the currency the storefront shows when nobody prefers one.
	 */
	public static function getDefaultCode() {
		$default = ConfigboxCurrencyHelper::getDefaultCurrency();
		return $default ? (string) $default->code : (string) ConfigboxCurrencyHelper::getBaseCurrency()->code;
	}

	/**
	 * What the "Currency" card of the customer and the partner area shows for a signed-in account: the
	 * company's preferred currency for somebody who buys for a company (changeable by its administrators),
	 * the account's own otherwise.
	 *
	 * @param int $cbUserId
	 * @return array target (company|account), canEdit, currentId (int|null), companyName
	 */
	public static function getPreferenceState($cbUserId) {

		$company = ConfigboxCommerce2Company::getCompanyForCbUser((int) $cbUserId);

		if ($company) {
			$partyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser((int) $cbUserId, false);
			$membership = ConfigboxCommerce2Mandate::getMembership($partyId);
			return array(
				'target'      => 'company',
				'canEdit'     => ($membership && $membership->role === ConfigboxCommerce2Mandate::ROLE_ADMIN),
				'currentId'   => !empty($company->preferred_currency_id) ? (int) $company->preferred_currency_id : null,
				'companyName' => (string) $company->company_name,
			);
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `preferred_currency_id` FROM `#__configbox_users` WHERE `id` = :id", array('id' => (int) $cbUserId));
		$own = (int) $db->loadResult();

		return array('target' => 'account', 'canEdit' => true, 'currentId' => $own ? $own : null, 'companyName' => '');
	}

	/**
	 * The preferred currency as the overview of the customer and the partner area shows it - a tile that
	 * leads to the "Currency" card, so the choice is not overlooked. Null where the store has only one
	 * currency (there is no card then).
	 *
	 * @param int $cbUserId
	 * @return array|null code (the currency in effect), name ("EUR - Euro (€)"), isDefault (nobody chose
	 *                    one: the store's default applies), canEdit, forCompany
	 */
	public static function getTileState($cbUserId) {

		if (!self::storeHasChoice()) {
			return null;
		}

		$state = self::getPreferenceState((int) $cbUserId);
		$currency = $state['currentId'] ? ConfigboxCurrencyHelper::getAnyCurrency((int) $state['currentId']) : null;
		$code = $currency ? (string) $currency->code : self::getDefaultCode();
		$shown = $currency ? $currency : ConfigboxCurrencyHelper::getAnyCurrency($code);

		return array(
			'code'       => $code,
			'name'       => $shown ? self::describe((int) $shown->id) : $code,
			'isDefault'  => ($currency === null),
			'canEdit'    => (bool) $state['canEdit'],
			'forCompany' => ($state['target'] === 'company'),
		);
	}

	/**
	 * Saves the preferred currency from the "Currency" card - the company's (administrators only) or the
	 * account's own - and shows it in the storefront from now on.
	 *
	 * @param int   $cbUserId
	 * @param mixed $value An enabled currency's id or ISO code; empty for the store's default
	 * @throws KenedoValidationException
	 */
	public static function savePreference($cbUserId, $value) {

		$state = self::getPreferenceState($cbUserId);
		$currencyId = self::normalizePreference($value);

		$db = KenedoPlatform::getDb();

		if ($state['target'] === 'company') {

			if (!$state['canEdit']) {
				throw new KenedoValidationException(KText::_('CURRENCY_PREFERRED_ADMIN_ONLY', 'Only an administrator of your company account can change its currency.'));
			}

			$company = ConfigboxCommerce2Company::getCompanyForCbUser((int) $cbUserId);
			$db->setPreparedQuery("UPDATE `#__cbx_company` SET `preferred_currency_id` = :cid WHERE `id` = :id", array('cid' => $currencyId, 'id' => (int) $company->id));
			$db->query();
			ConfigboxCommerce2Company::flushCache();
		}
		else {
			$db->setPreparedQuery("UPDATE `#__configbox_users` SET `preferred_currency_id` = :cid WHERE `id` = :id", array('cid' => $currencyId, 'id' => (int) $cbUserId));
			$db->query();
		}

		ConfigboxCurrencyHelper::applyPreferredCurrency((int) $cbUserId);
	}

	/**
	 * A party's preferred currency, if it is enabled: what the party itself says (a sales partner's end
	 * customer), else its company's, else its personal account's.
	 *
	 * @param int $partyId
	 * @return object|null
	 */
	public static function getPreferredForParty($partyId) {

		$partyId = (int) $partyId;
		if (!$partyId) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `preferred_currency_id`, `platform_user_id` FROM `#__cbx_party` WHERE `id` = :id", array('id' => $partyId));
		$party = $db->loadObject();

		if (!$party) {
			return null;
		}

		if (!empty($party->preferred_currency_id) && self::getEnabled((int) $party->preferred_currency_id)) {
			return self::getEnabled((int) $party->preferred_currency_id);
		}

		$company = ConfigboxCommerce2Company::getCompanyForParty($partyId);
		if ($company && !empty($company->preferred_currency_id) && self::getEnabled((int) $company->preferred_currency_id)) {
			return self::getEnabled((int) $company->preferred_currency_id);
		}

		if (!empty($party->platform_user_id)) {
			$db->setPreparedQuery("SELECT `preferred_currency_id` FROM `#__configbox_users` WHERE `platform_user_id` = :p AND `is_temporary` = 0 AND `preferred_currency_id` IS NOT NULL ORDER BY `id` LIMIT 1", array('p' => (int) $party->platform_user_id));
			$own = (int) $db->loadResult();
			if ($own && self::getEnabled($own)) {
				return self::getEnabled($own);
			}
		}

		return null;
	}

	/**
	 * A shop account's preferred currency, if enabled: its company's, else its own.
	 *
	 * @param int $cbUserId
	 * @return object|null
	 */
	public static function getPreferredForCbUser($cbUserId) {

		$cbUserId = (int) $cbUserId;
		if (!$cbUserId) {
			return null;
		}

		$company = ConfigboxCommerce2Company::getCompanyForCbUser($cbUserId);
		if ($company && !empty($company->preferred_currency_id) && self::getEnabled((int) $company->preferred_currency_id)) {
			return self::getEnabled((int) $company->preferred_currency_id);
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `preferred_currency_id` FROM `#__configbox_users` WHERE `id` = :id", array('id' => $cbUserId));
		$own = (int) $db->loadResult();

		return ($own && self::getEnabled($own)) ? self::getEnabled($own) : null;
	}

	/**
	 * A preferred currency from a form or an API call: an enabled currency's id, or null for the store's
	 * default. The ISO code is taken too.
	 *
	 * @param mixed $value
	 * @return int|null
	 * @throws KenedoValidationException for a currency that is not enabled
	 */
	public static function normalizePreference($value) {
		if ($value === null || $value === '' || $value === 0 || $value === '0') {
			return null;
		}
		return (int) self::requireEnabled(is_numeric($value) ? (int) $value : (string) $value)->id;
	}

	/**
	 * normalizePreference() for a form that shows a stored preference: a currency disabled since may stay
	 * what it is, it cannot be chosen anew.
	 *
	 * @param mixed  $value
	 * @param string $table #__cbx_company | #__cbx_party | #__configbox_users
	 * @param int    $id    The record's id (0 for a new one)
	 * @return int|null
	 * @throws KenedoValidationException
	 */
	public static function normalizeKeptPreference($value, $table, $id) {

		if ($id && $value !== null && $value !== '' && is_numeric($value)) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `preferred_currency_id` FROM `".$table."` WHERE `id` = :id", array('id' => (int) $id));
			if ((int) $db->loadResult() === (int) $value) {
				return (int) $value;
			}
		}

		return self::normalizePreference($value);
	}

	// ==========================================================================================================
	// Housekeeping
	// ==========================================================================================================

	/**
	 * Gives documents without a currency id the id of their ISO code (the base currency's rate, 1, where a
	 * document is in the base currency and has none). Touches rows without an id only, so it can run any
	 * number of times.
	 *
	 * @return array mapped (rows given an id), unmapped (table => [code => rows])
	 */
	public static function backfill() {

		$db = KenedoPlatform::getDb();
		$mapped = 0;
		$unmapped = array();

		foreach (array('#__cbx_quote' => true, '#__cbx_order' => true, '#__cbx_payment' => false) as $table => $withRate) {

			if (!ConfigboxUpdateHelper::tableExists($table) || !ConfigboxUpdateHelper::tableFieldExists($table, 'currency_id')) {
				continue;
			}

			$db->setQuery("UPDATE `".$table."` AS d JOIN `#__configbox_currencies` AS c ON c.`code` = d.`currency`
				SET d.`currency_id` = c.`id`".($withRate ? ", d.`currency_rate` = IF(d.`currency_rate` IS NULL AND c.`base` = '1', 1, d.`currency_rate`)" : '')."
				WHERE d.`currency_id` IS NULL");
			$db->query();
			$mapped += (int) $db->getAffectedRows();

			$db->setQuery("SELECT `currency`, COUNT(*) AS `n` FROM `".$table."` WHERE `currency_id` IS NULL GROUP BY `currency`");
			foreach ((array) $db->loadObjectList() as $row) {
				$unmapped[$table][(string) $row->currency] = (int) $row->n;
			}
		}

		return array('mapped' => $mapped, 'unmapped' => $unmapped);
	}

	/**
	 * How many quotes, orders and payments are in a currency.
	 *
	 * @param int $currencyId
	 * @return int
	 */
	public static function countDocumentsIn($currencyId) {
		$db = KenedoPlatform::getDb();
		$count = 0;
		foreach (array('#__cbx_quote', '#__cbx_order', '#__cbx_payment') as $table) {
			if (ConfigboxUpdateHelper::tableExists($table) && ConfigboxUpdateHelper::tableFieldExists($table, 'currency_id')) {
				$db->setPreparedQuery("SELECT COUNT(*) FROM `".$table."` WHERE `currency_id` = :id", array('id' => (int) $currencyId));
				$count += (int) $db->loadResult();
			}
		}
		return $count;
	}

	/**
	 * Preferences that name a currency the store has disabled since (they count as the store's default).
	 *
	 * @return array[] kind (company|customer|account), id, name, currency
	 */
	public static function getDisabledPreferences() {

		$db = KenedoPlatform::getDb();
		$out = array();

		$queries = array(
			'company'  => "SELECT x.`id`, x.`company_name` AS `name`, c.`code` FROM `#__cbx_company` AS x JOIN `#__configbox_currencies` AS c ON c.`id` = x.`preferred_currency_id` WHERE c.`published` <> 1",
			'customer' => "SELECT x.`id`, x.`display_name` AS `name`, c.`code` FROM `#__cbx_party` AS x JOIN `#__configbox_currencies` AS c ON c.`id` = x.`preferred_currency_id` WHERE c.`published` <> 1",
			'account'  => "SELECT x.`id`, TRIM(CONCAT(x.`billing_first_name`, ' ', x.`billing_last_name`)) AS `name`, c.`code` FROM `#__configbox_users` AS x JOIN `#__configbox_currencies` AS c ON c.`id` = x.`preferred_currency_id` WHERE c.`published` <> 1",
		);

		foreach ($queries as $kind => $sql) {
			try {
				$db->setQuery($sql);
				foreach ((array) $db->loadObjectList() as $row) {
					$out[] = array('kind' => $kind, 'id' => (int) $row->id, 'name' => (string) $row->name, 'currency' => (string) $row->code);
				}
			}
			catch (Exception $e) {
				KLog::log('Preferred currency check skipped '.$kind.': '.$e->getMessage(), 'warning');
			}
		}

		return $out;
	}

	// ==========================================================================================================

	/**
	 * @param object $currency
	 * @return float The currency's rate against the base currency (1 for the base currency)
	 */
	public static function rateOf($currency) {
		if (!empty($currency->base) && (string) $currency->base === '1') {
			return 1.0;
		}
		$rate = (float) $currency->multiplicator;
		return ($rate > 0) ? round($rate, 5) : 1.0;
	}

	/**
	 * @param string $docType
	 * @return string[] doc, line, config, tax, fk
	 */
	protected static function tables($docType) {
		$isQuote = ($docType === 'quote');
		return array(
			'doc'    => $isQuote ? '#__cbx_quote' : '#__cbx_order',
			'line'   => $isQuote ? '#__cbx_quote_line' : '#__cbx_order_line',
			'config' => $isQuote ? '#__cbx_quote_line_config' : '#__cbx_order_line_config',
			'tax'    => $isQuote ? '#__cbx_quote_tax_rate' : '#__cbx_order_tax_rate',
			'fk'     => $isQuote ? 'quote_id' : 'order_id',
		);
	}

}
