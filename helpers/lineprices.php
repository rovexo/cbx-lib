<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxLinePrices — the three prices a quote line can carry, who may set which, and which one a
 * reader sees (3.8.205).
 *
 * THE LAYERS, per line (cbx_quote_line, copied verbatim onto cbx_order_line):
 *   list      what the product's pricing calculated when the line was frozen - never overwritten.
 *             unit_price_net, list_line_net, list_tax_amount, list_line_gross
 *   approver  the store's own price, set by a pricer, an approver or an administrator - on a quote
 *             that waits for prices (with the release) or on any open quote.
 *             price_override_net (unit), approver_line_net, approver_tax_amount, approver_line_gross,
 *             approver_price_by_user_id, approver_price_at
 *   partner   what a sales partner charges ITS customer (Commerce2CommissionService::setCustomerPrices).
 *             partner_unit_price_net, partner_line_net, partner_tax_amount, partner_line_gross,
 *             partner_price_by_party_id, partner_price_at
 *
 * WHAT THE STORE CHARGES - the "buy price" of a partner, the price of a direct customer - is the
 * approver price, else the list price. It stays in line_total_net / taxable_amount / tax_amount, which
 * every total, the tax per rate, the discount, the order and the invoice read; the layers next to it are
 * what each reader is shown and the record of who changed what.
 *
 * WHO SEES WHICH (displayLayer()):
 *   staff (back office, pricing page, store API, webhooks)  all three
 *   the sales partner that raised the quote                 the store's price (its buy price) and its own
 *   the partner's customer                                  the partner's price, else the store's, with the
 *                                                           store's discount to the partner passed through
 *   a direct customer                                       the store's price - never the list price next
 *                                                           to an approver price
 *
 * TAX OF A LAYER: its net times the line's frozen rate, none on a line that is not taxed - the same rule
 * the line's own tax follows. The partner layer uses the store's rate as well; where the partner
 * invoices its customer under other rules (another country) its own invoice decides, not this figure.
 *
 * THE SETTINGS:
 *   quote_own_line_prices  (store, Settings > Quotes) Approvers and staff may set their own line prices.
 *   partner_line_prices    (store, Settings > Sales partners; customer group; sales partner company)
 *                          Sales partners may change prices for their customers - inherit | allow |
 *                          deny below the store, the most specific level that says something counts.
 * Both default to allow, which is what the store did before they existed.
 *
 * @see docs/technical/com_configbox_quote_line_prices.md
 */
class ConfigboxLinePrices {

	/** Commerce setting: may staff set their own line prices - '1' | '0' */
	const SETTING_STAFF = 'quote_own_line_prices';

	/** Commerce setting / column on #__configbox_groups and #__cbx_company: may partners change prices */
	const SETTING_PARTNER = 'partner_line_prices';

	const INHERIT = 'inherit';
	const ALLOW = 'allow';
	const DENY = 'deny';

	/** Who reads a document, for displayLayer() */
	const VIEWER_STAFF = 'staff';
	const VIEWER_PARTNER = 'partner';
	const VIEWER_PARTNER_CUSTOMER = 'partner_customer';
	const VIEWER_DIRECT = 'direct';

	/** The largest unit price anybody can enter (the columns hold 16 digits before the point) */
	const PRICE_MAX = 999999999999;

	/** Quote states whose line prices can still change */
	const OPEN_STATUSES = array('requested', 'draft', 'sent');

	/**
	 * Open quote states in which the buyer already has the prices (automatic pricing: draft; manual: sent
	 * after the release) - they hold until the quote expires: lower only (setStorePrices()).
	 */
	const QUOTED_STATUSES = array('draft', 'sent');

	/**
	 * @return string Why a price of a quote the buyer already has cannot go up - on the page, in the API.
	 */
	public static function getQuotedPricesHoldText() {
		return KText::_('LINE_PRICES_QUOTED_PRICES_HOLD', 'The customer has these prices, and they hold until the quote expires: a price can be lowered, not raised, and the discount raised, not lowered. To price it again, copy it into a new quote.');
	}

	// ================================================================================================
	// Settings
	// ================================================================================================

	/**
	 * @return bool Whether approvers, pricers and administrators may give a line a price of their own.
	 */
	public static function staffMaySetPrices() {
		return ((string) ConfigboxCommerce2Settings::get(self::SETTING_STAFF, '1') !== '0');
	}

	/**
	 * @return bool The store's word on sales partners changing prices.
	 */
	public static function storeLetsPartnersChangePrices() {
		return ((string) ConfigboxCommerce2Settings::get(self::SETTING_PARTNER, '1') !== '0');
	}

	/**
	 * @param mixed $value
	 * @return string inherit | allow | deny
	 */
	public static function normalise($value) {
		$value = strtolower(trim((string) $value));
		return in_array($value, array(self::ALLOW, self::DENY), true) ? $value : self::INHERIT;
	}

	/**
	 * The choices of the field on a customer group or a company. "As the level above" names what that
	 * level says, so nobody has to look it up.
	 *
	 * @param string|null $above allow | deny - what applies while the field leaves it to the level above;
	 *                           null: the store's setting
	 * @return string[]
	 */
	public static function getChoices($above = null) {

		if ($above === null) {
			$above = self::storeLetsPartnersChangePrices() ? self::ALLOW : self::DENY;
		}

		$labels = self::getRuleLabels();

		return array(
			self::INHERIT => sprintf(KText::_('LINE_PRICES_INHERIT_WITH', 'As the level above (%s)'), mb_strtolower($labels[$above])),
			self::ALLOW   => $labels[self::ALLOW],
			self::DENY    => $labels[self::DENY],
		);
	}

	/**
	 * @return string[] allow, deny => in words
	 */
	public static function getRuleLabels() {
		return array(
			self::ALLOW => KText::_('LINE_PRICES_ALLOWED', 'Allowed'),
			self::DENY  => KText::_('LINE_PRICES_NOT_ALLOWED', 'Not allowed'),
		);
	}

	/**
	 * Whether a sales partner may change the prices for its customers: the store, then the partner's
	 * customer group, then the partner itself - the most specific level that says allow or deny counts.
	 *
	 * @param object|null $partner A #__cbx_company row (a sales partner)
	 * @return array allowed (bool), level (store | group | partner), steps (level => inherit|allow|deny)
	 */
	public static function resolvePartnerRule($partner) {

		$steps = array('store' => self::storeLetsPartnersChangePrices() ? self::ALLOW : self::DENY);
		$steps['group'] = self::INHERIT;
		$steps['partner'] = self::INHERIT;

		if ($partner && !empty($partner->customer_group_id)) {
			$steps['group'] = self::normalise(self::getGroupRule((int) $partner->customer_group_id));
		}

		if ($partner && isset($partner->partner_line_prices)) {
			$steps['partner'] = self::normalise($partner->partner_line_prices);
		}

		$level = 'store';
		$value = $steps['store'];

		foreach (array('group', 'partner') as $candidate) {
			if ($steps[$candidate] !== self::INHERIT) {
				$level = $candidate;
				$value = $steps[$candidate];
			}
		}

		return array('allowed' => ($value === self::ALLOW), 'level' => $level, 'steps' => $steps);
	}

	/**
	 * @param object|null $partner
	 * @return bool
	 */
	public static function partnerMayChangePrices($partner) {
		$rule = self::resolvePartnerRule($partner);
		return $rule['allowed'];
	}

	/** @var string[] group id => rule, for this request */
	protected static $groupRules = array();

	/**
	 * @param int $groupId
	 * @return string The customer group's rule (inherit when it has none, or no such column yet)
	 */
	protected static function getGroupRule($groupId) {

		if (!isset(self::$groupRules[$groupId])) {
			$rule = self::INHERIT;
			if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_groups', 'partner_line_prices')) {
				$db = KenedoPlatform::getDb();
				$db->setPreparedQuery("SELECT `partner_line_prices` FROM `#__configbox_groups` WHERE `id` = :id", array('id' => (int) $groupId));
				$rule = self::normalise($db->loadResult());
			}
			self::$groupRules[$groupId] = $rule;
		}

		return self::$groupRules[$groupId];
	}

	/** Forget what this request read. */
	public static function flushCache() {
		self::$groupRules = array();
	}

	/**
	 * The refusal a partner gets when it may not change prices - the same sentence on the page, in the
	 * API and to an assistant.
	 *
	 * @return string
	 */
	public static function getPartnerRefusal() {
		return KText::_('LINE_PRICES_PARTNER_NOT_ALLOWED', 'Prices for your customers cannot be changed here. The store sets them - please contact your sales manager.');
	}

	// ================================================================================================
	// Who may set the store's own price
	// ================================================================================================

	/**
	 * Why the person in this request may NOT set the store's own line prices on a quote - '' when they may.
	 *
	 * @param object $quote      A #__cbx_quote row
	 * @param bool   $backOffice true: the back office (anybody who may open the quote there; a regional
	 *                           sales manager only for their own partners and while the store lets them
	 *                           release prices); false: the storefront pricing page (the permission
	 *                           "Price quotes", ConfigboxQuotePricing::mayPriceQuote())
	 * @return string
	 */
	public static function getStaffBlocker($quote, $backOffice) {

		if (!$quote) {
			return KText::_('QUOTE_NOT_FOUND', 'There is no such quote.');
		}

		if (self::staffMaySetPrices() == false) {
			return KText::_('LINE_PRICES_STAFF_OFF', 'Your store does not let anybody set their own line prices: quotes keep the calculated prices (Settings > Quotes).');
		}

		if (!in_array((string) $quote->status, self::OPEN_STATUSES, true) || !empty($quote->converted_order_id)) {
			return KText::_('LINE_PRICES_QUOTE_CLOSED', 'This quote is closed - its prices can no longer be changed.');
		}

		if ($backOffice) {
			if (ConfigboxCommerce2ManagerScope::isRestricted()) {
				if (ConfigboxCommerce2ManagerScope::may('release_prices') == false) {
					return ConfigboxCommerce2ManagerScope::getLockedHint();
				}
				if (!in_array((int) $quote->sales_partner_id, ConfigboxCommerce2ManagerScope::getVisiblePartnerIds(), true)) {
					return KText::_('QUOTE_PRICING_NOT_YOUR_PARTNER', 'This quote is not one of your sales partners\' - it is priced by the administration of your store.');
				}
			}
			return '';
		}

		if (ConfigboxQuotePricing::mayPriceQuote($quote) == false) {
			return KText::_('QUOTE_PRICING_NOT_YOURS', 'This quote is not there, or not yours to price.');
		}

		return '';
	}

	// ================================================================================================
	// Setting the store's own price
	// ================================================================================================

	/**
	 * What is wrong with a unit price entered for a line - '' when nothing is.
	 *
	 * @param mixed $value
	 * @return string
	 */
	public static function getPriceProblem($value) {

		$normalised = str_replace(',', '.', trim((string) $value));

		if (preg_match('/^-?(\d+\.?\d*|\.\d+)$/', $normalised) !== 1) {
			return sprintf(KText::_('COMMERCE2_PARTNER_PRICE_INVALID', '%s is not a price.'), trim((string) $value));
		}

		if ((float) $normalised < 0) {
			return KText::_('COMMERCE2_PARTNER_PRICE_NEGATIVE', 'A price cannot be below zero.');
		}

		if ((float) $normalised > self::PRICE_MAX) {
			return KText::_('COMMERCE2_PARTNER_PRICE_TOO_HIGH', 'That price is too high. Please check it.');
		}

		return '';
	}

	/**
	 * The name of a line's unit price field on the pricing page and the back-office quote - and the field a
	 * refusal names.
	 *
	 * @param int $lineId
	 * @return string
	 */
	public static function fieldName($lineId) {
		return 'unit_price['.(int) $lineId.']';
	}

	/**
	 * Sets the store's own unit price of lines of an open quote (or takes it off: the line is at its list
	 * price again), and the quote's discount in percent. Everything that follows from the prices follows:
	 * the line's tax, the quote's totals and tax per rate, the discount, what a sales partner earns.
	 *
	 * The caller has asked getStaffBlocker() - this checks the store's setting and the quote's state again,
	 * so no way in (page, back office, API, CLI) can skip them.
	 *
	 * @param int        $quoteId
	 * @param array      $unitNetByLineId line id => unit net price; '', null or the list price itself =
	 *                                    back to the list price; a line not named keeps what it has
	 * @param int        $byUserId        The host user acting (0 from the CLI or an API key)
	 * @param float|string|null|false $discountPct false: unchanged; null or '': no quote discount; a number 0-100
	 * @param string     $reason          Why, stored on the lines given a price
	 * @return array figures() of the quote afterwards
	 * @throws KenedoNotFoundException|KenedoValidationException
	 */
	public static function setStorePrices($quoteId, array $unitNetByLineId, $byUserId = 0, $discountPct = false, $reason = '') {

		$quoteId = (int) $quoteId;
		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = :id", array('id' => $quoteId));
		$quote = $db->loadObject();

		if (!$quote) {
			throw new KenedoNotFoundException('There is no quote with ID '.$quoteId.'.');
		}

		if (self::staffMaySetPrices() == false) {
			throw new KenedoValidationException(KText::_('LINE_PRICES_STAFF_OFF', 'Your store does not let anybody set their own line prices: quotes keep the calculated prices (Settings > Quotes).'));
		}

		if (!in_array((string) $quote->status, self::OPEN_STATUSES, true) || !empty($quote->converted_order_id)) {
			throw new KenedoValidationException(KText::_('LINE_PRICES_QUOTE_CLOSED', 'This quote is closed - its prices can no longer be changed.'));
		}

		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = :id ORDER BY `ordering`, `id`", array('id' => $quoteId));
		$lines = $db->loadObjectList('id');
		$lines = $lines ? $lines : array();

		$changes = array();
		$issues = array();
		$label = KText::_('COMMERCE2_QUOTE_UNIT_PRICE_NET', 'Unit price, net');

		foreach ($unitNetByLineId as $lineId => $value) {

			$lineId = (int) $lineId;

			if (!isset($lines[$lineId])) {
				$issues[] = array('field' => self::fieldName($lineId), 'label' => $label, 'message' => 'Line '.$lineId.' is not a line of quote '.$quote->quote_number.'.');
				continue;
			}

			if ($value === null || trim((string) $value) === '') {
				$changes[$lineId] = null;
				continue;
			}

			$problem = self::getPriceProblem($value);

			if ($problem !== '') {
				$issues[] = array('field' => self::fieldName($lineId), 'label' => $label, 'message' => $problem);
				continue;
			}

			$unit = round((float) str_replace(',', '.', trim((string) $value)), 4);

			// The list price sent back is no price of the store's own - the line is at its list price.
			$changes[$lineId] = ($unit == round((float) $lines[$lineId]->unit_price_net, 4)) ? null : $unit;
		}

		if ($discountPct !== false && $discountPct !== null && trim((string) $discountPct) !== '') {
			$pct = str_replace(',', '.', trim((string) $discountPct));
			if (!is_numeric($pct) || (float) $pct < 0 || (float) $pct > 100) {
				$text = KText::_('LINE_PRICES_DISCOUNT_INVALID', 'The discount is a percentage between 0 and 100.');
				$issues[] = array('field' => 'discount_pct', 'label' => KText::_('LINE_PRICES_DISCOUNT', 'Discount on the quote'), 'message' => $text);
			}
		}

		// QUOTED PRICES HOLD until the quote expires (Martin: "the quoted prices are honored until then"):
		// once the buyer has them - a quote that is not waiting for prices - the store can still lower a
		// price or raise its discount, never the other way. Pricing it again is a copy (a new quote).
		if (in_array((string) $quote->status, self::QUOTED_STATUSES, true)) {

			$noRaise = self::getQuotedPricesHoldText();

			foreach ($changes as $lineId => $unit) {
				$line = $lines[$lineId];
				$newUnit = ($unit === null) ? round((float) $line->unit_price_net, 4) : $unit;
				if ($newUnit > round(Commerce2QuoteService::effectiveUnitNet($line), 4)) {
					$issues[] = array('field' => self::fieldName($lineId), 'label' => $label, 'message' => $noRaise);
				}
			}

			if ($discountPct !== false) {
				$newPct = ($discountPct === null || trim((string) $discountPct) === '') ? 0.0 : round((float) str_replace(',', '.', trim((string) $discountPct)), 2);
				$oldPct = ($quote->discount_pct === null) ? 0.0 : round((float) $quote->discount_pct, 2);
				if ($newPct < $oldPct) {
					$issues[] = array('field' => 'discount_pct', 'label' => KText::_('LINE_PRICES_DISCOUNT', 'Discount on the quote'), 'message' => $noRaise);
				}
			}
		}

		if ($issues) {
			throw new KenedoValidationException('', $issues);
		}

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$changed = array();
		$before = ConfigboxApiRepresentation::get('quote', $quoteId);

		$db->startTransaction();

		try {

			foreach ($changes as $lineId => $unit) {
				if (self::applyStorePrice($lines[$lineId], $unit, $byUserId, $now, $reason)) {
					$changed[] = $lineId;
				}
			}

			$discountChanged = false;

			if ($discountPct !== false) {
				$newPct = ($discountPct === null || trim((string) $discountPct) === '') ? null : round((float) str_replace(',', '.', trim((string) $discountPct)), 2);
				$oldPct = ($quote->discount_pct === null) ? null : round((float) $quote->discount_pct, 2);
				if ($newPct === 0.0) {
					$newPct = null;
				}
				if ($newPct !== $oldPct) {
					$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `discount_pct` = :pct WHERE `id` = :id", array('pct' => $newPct, 'id' => $quoteId));
					$db->query();
					$discountChanged = true;
				}
			}

			if ($changed || $discountChanged) {
				self::afterPricesChanged('quote', $quoteId);
				ConfigboxCommerceTouch::quote($quoteId);
				if ($changed) {
					ConfigboxCommerceTouch::quoteLine($changed);
				}
			}

			$db->commitTransaction();
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		if ($changed || $discountChanged) {
			KLog::log('Quote '.$quote->quote_number.': store prices set by user '.(int) $byUserId.' on line(s) '.implode(', ', $changed).($discountChanged ? ', discount changed' : '').'.', 'debug');
			$diff = ConfigboxWebhookEvents::diff($before, ConfigboxApiRepresentation::get('quote', $quoteId));
			if ($diff) {
				ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::QUOTE_UPDATED, $quoteId, $diff);
			}
			Commerce2QuoteService::tellObservers('onConfigboxCommerceQuotePricesSaved', array((int) $quoteId, array_map('intval', $changed), (int) $byUserId));
		}

		return self::figures($quoteId);
	}

	/**
	 * Writes the store's own unit price onto one line, or takes it off - the line's totals, its tax, its
	 * frozen tax-rate row and the approver layer. The quote's totals are the caller's (afterPricesChanged()).
	 *
	 * @param object     $line     A #__cbx_quote_line row
	 * @param float|null $unit     null: back to the list price
	 * @param int        $byUserId
	 * @param string     $now
	 * @param string     $reason
	 * @return bool Whether the line changed
	 */
	public static function applyStorePrice($line, $unit, $byUserId, $now, $reason = '') {

		$db = KenedoPlatform::getDb();
		$lineId = (int) $line->id;
		$qty = max(1, (int) $line->quantity);
		$hadOwn = ($line->price_override_net !== null && $line->price_override_net !== '');

		if ($unit === null) {

			if (!$hadOwn) {
				return false;
			}

			// Back to the list price: the frozen list layer (a line from before 3.8.205 without one: unit x qty).
			$net = ($line->list_line_net !== null) ? round((float) $line->list_line_net, 4) : round((float) $line->unit_price_net * $qty, 4);
			$tax = ($line->list_tax_amount !== null) ? round((float) $line->list_tax_amount, 4) : self::taxOf($line, $net);

			// updateObject() skips NULLs - written by hand so the approver price really goes.
			$db->setPreparedQuery("UPDATE `#__cbx_quote_line` SET `price_override_net` = NULL, `override_reason` = NULL, `overridden_by_party_id` = NULL,
					`approver_line_net` = NULL, `approver_tax_amount` = NULL, `approver_line_gross` = NULL, `approver_price_by_user_id` = NULL, `approver_price_at` = NULL,
					`line_total_net` = :net, `taxable_amount` = :net2, `tax_amount` = :tax
				WHERE `id` = :id", array('net' => $net, 'net2' => $net, 'tax' => $tax, 'id' => $lineId));
			$db->query();
		}
		else {

			$unit = round((float) $unit, 4);

			if ($hadOwn && round((float) $line->price_override_net, 4) == $unit) {
				return false;
			}

			$net = round($unit * $qty, 4);
			$tax = self::taxOf($line, $net);

			$db->setPreparedQuery("UPDATE `#__cbx_quote_line` SET `price_override_net` = :unit, `override_reason` = :reason,
					`approver_line_net` = :net, `approver_tax_amount` = :tax, `approver_line_gross` = :gross, `approver_price_by_user_id` = :by, `approver_price_at` = :now,
					`line_total_net` = :net2, `taxable_amount` = :net3, `tax_amount` = :tax2
				WHERE `id` = :id", array(
				'unit'   => $unit,
				'reason' => (trim((string) $reason) !== '') ? mb_substr(trim((string) $reason), 0, 255) : null,
				'net'    => $net,
				'tax'    => $tax,
				'gross'  => round($net + $tax, 4),
				'by'     => $byUserId ? (int) $byUserId : null,
				'now'    => $now,
				'net2'   => $net,
				'net3'   => $net,
				'tax2'   => $tax,
				'id'     => $lineId,
			));
			$db->query();
		}

		// The frozen tax-rate row of the line follows its line; a line that has no tax has none.
		$db->setPreparedQuery("UPDATE `#__cbx_quote_tax_rate` SET `taxable_amount` = :net, `tax_amount` = :tax WHERE `quote_id` = :quote AND `line_id` = :line",
			array('net' => $net, 'tax' => $tax, 'quote' => (int) $line->quote_id, 'line' => $lineId));
		$db->query();

		return true;
	}

	/**
	 * The tax of a net amount on a line: at the line's frozen rate, none on a line that is not taxed.
	 *
	 * @param object $line
	 * @param float  $net
	 * @return float
	 */
	public static function taxOf($line, $net) {

		if ((string) $line->tax_status === 'exempt' || (float) $line->tax_rate == 0.0) {
			return 0.0;
		}

		// A line whose calculated price carried no tax (a tax-free store) stays without.
		if ($line->list_tax_amount !== null && (float) $line->list_tax_amount == 0.0 && $line->list_line_net !== null && (float) $line->list_line_net != 0.0) {
			return 0.0;
		}

		// A rate of several taxes (GST + PST): each on its own, rounded to the cent (ConfigboxTaxRates::taxOn())
		$components = isset($line->tax_components) ? ConfigboxTaxRates::decode($line->tax_components) : null;
		return ConfigboxTaxRates::taxOn($net, $line->tax_rate, $components, 4);
	}

	/**
	 * After lines of a document changed price: its totals, tax per rate and discount from the lines, its
	 * list totals, and what a sales partner earns (and the partner's layer).
	 *
	 * @param string $docType quote | order
	 * @param int    $docId
	 */
	public static function afterPricesChanged($docType, $docId) {
		self::refreshListTotals($docType, $docId);
		ConfigboxDocumentCurrency::refreshTotals($docType, $docId);
		Commerce2CommissionService::applyToDocument($docType, $docId);
	}

	/**
	 * A document's totals at list prices, from its lines (before any discount).
	 *
	 * @param string $docType quote | order
	 * @param int    $docId
	 */
	public static function refreshListTotals($docType, $docId) {

		$isQuote = ($docType === 'quote');
		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT COALESCE(SUM(`list_line_net`), 0) AS `net`, COALESCE(SUM(`list_tax_amount`), 0) AS `tax` FROM `".($isQuote ? '#__cbx_quote_line' : '#__cbx_order_line')."` WHERE `".($isQuote ? 'quote_id' : 'order_id')."` = :id",
			array('id' => (int) $docId));
		$sums = $db->loadObject();

		$db->setPreparedQuery("UPDATE `".($isQuote ? '#__cbx_quote' : '#__cbx_order')."` SET `list_total_net` = :net, `list_total_tax` = :tax, `list_total_gross` = :gross WHERE `id` = :id", array(
			'net'   => round((float) $sums->net, 4),
			'tax'   => round((float) $sums->tax, 4),
			'gross' => round((float) $sums->net + (float) $sums->tax, 4),
			'id'    => (int) $docId,
		));
		$db->query();
	}

	// ================================================================================================
	// Reading
	// ================================================================================================

	/**
	 * Who reads a document, for picking the prices they see.
	 *
	 * @param object   $doc     A #__cbx_quote or #__cbx_order row
	 * @param int|null $partyId The reader's party; null: the store (staff)
	 * @return string VIEWER_STAFF | VIEWER_PARTNER | VIEWER_PARTNER_CUSTOMER | VIEWER_DIRECT
	 */
	public static function viewerOf($doc, $partyId) {

		if ($partyId === null) {
			return self::VIEWER_STAFF;
		}

		if (empty($doc->sales_partner_id)) {
			return self::VIEWER_DIRECT;
		}

		$partner = ConfigboxCommerce2Partner::getPartnerForParty((int) $partyId);

		if ($partner && (int) $partner->id === (int) $doc->sales_partner_id) {
			return self::VIEWER_PARTNER;
		}

		return self::VIEWER_PARTNER_CUSTOMER;
	}

	/**
	 * The figures of one line in one layer.
	 *
	 * @param object $line A line row
	 * @param string $layer list | approver | partner | store (what the store charges)
	 * @return array|null unitNet, net, tax, gross (floats); null where the line has no such layer
	 */
	public static function lineLayer($line, $layer) {

		$qty = max(1, (int) $line->quantity);

		switch ($layer) {

			case 'list':
				$net = ($line->list_line_net !== null) ? (float) $line->list_line_net : round((float) $line->unit_price_net * $qty, 4);
				$tax = ($line->list_tax_amount !== null) ? (float) $line->list_tax_amount : self::taxOf($line, $net);
				return array('unitNet' => (float) $line->unit_price_net, 'net' => $net, 'tax' => $tax, 'gross' => $net + $tax);

			case 'approver':
				if ($line->price_override_net === null || $line->price_override_net === '') {
					return null;
				}
				return array('unitNet' => (float) $line->price_override_net, 'net' => (float) $line->line_total_net, 'tax' => (float) $line->tax_amount, 'gross' => (float) $line->line_total_net + (float) $line->tax_amount);

			case 'partner':
				if ($line->partner_unit_price_net === null || $line->partner_unit_price_net === '' || $line->partner_line_net === null) {
					return null;
				}
				return array('unitNet' => round((float) $line->partner_line_net / $qty, 4), 'net' => (float) $line->partner_line_net, 'tax' => (float) $line->partner_tax_amount, 'gross' => (float) $line->partner_line_gross);

			default:
				return array('unitNet' => Commerce2QuoteService::effectiveUnitNet($line), 'net' => (float) $line->line_total_net, 'tax' => (float) $line->tax_amount, 'gross' => (float) $line->line_total_net + (float) $line->tax_amount);
		}
	}

	/**
	 * What the customer of a sales partner pays for a line: the partner's price, else the store's.
	 *
	 * @param object $line
	 * @return array unitNet, net, tax, gross
	 */
	public static function customerLayer($line) {
		$partner = self::lineLayer($line, 'partner');
		return $partner ? $partner : self::lineLayer($line, 'store');
	}

	/**
	 * The three layers of a line for the store's readers (back office, store API, webhooks): decimal
	 * strings, who set a price and when.
	 *
	 * @param object $line
	 * @return array list, approver (null), partner (null)
	 */
	public static function projectLayers($line) {

		$format = function($figures) {
			if ($figures === null) {
				return null;
			}
			return array(
				'unitNet' => Commerce2QuoteService::decimal($figures['unitNet'], 4),
				'net'     => Commerce2QuoteService::decimal($figures['net']),
				'tax'     => Commerce2QuoteService::decimal($figures['tax']),
				'gross'   => Commerce2QuoteService::decimal($figures['gross']),
			);
		};

		$approver = $format(self::lineLayer($line, 'approver'));
		if ($approver) {
			$approver['setById'] = !empty($line->approver_price_by_user_id) ? (int) $line->approver_price_by_user_id : null;
			$approver['setBy'] = !empty($line->approver_price_by_user_id) ? ConfigboxQuotePricing::getUserName($line->approver_price_by_user_id) : null;
			$approver['setAt'] = !empty($line->approver_price_at) ? (string) $line->approver_price_at : null;
			// Below the list price is allowed for the store, and flagged: by how much per piece.
			$gap = round((float) $line->unit_price_net - (float) $line->price_override_net, 4);
			$approver['belowList'] = ($gap > 0);
			$approver['belowListBy'] = ($gap > 0) ? Commerce2QuoteService::decimal($gap, 4) : null;
		}

		$partner = $format(self::lineLayer($line, 'partner'));
		if ($partner) {
			$partner['enteredUnitNet'] = Commerce2QuoteService::decimal($line->partner_unit_price_net, 4);
			$partner['setByPartyId'] = !empty($line->partner_price_by_party_id) ? (int) $line->partner_price_by_party_id : null;
			$partner['setAt'] = !empty($line->partner_price_at) ? (string) $line->partner_price_at : null;
		}

		return array(
			'list'     => $format(self::lineLayer($line, 'list')),
			'approver' => $approver,
			'partner'  => $partner,
		);
	}

	/**
	 * A quote's figures after a change, for the page that changed it: per line the list and the store's
	 * price, the totals per tax rate, the discount and what a partner earns. Staff only.
	 *
	 * @param int $quoteId
	 * @return array
	 */
	public static function figures($quoteId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = :id", array('id' => (int) $quoteId));
		$quote = $db->loadObject();

		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = :id ORDER BY `ordering`, `id`", array('id' => (int) $quoteId));

		$lines = array();
		foreach ((array) $db->loadObjectList() as $line) {
			$store = self::lineLayer($line, 'store');
			$list = self::lineLayer($line, 'list');
			$lines[(int) $line->id] = array(
				'unitNet'     => Commerce2QuoteService::decimal($store['unitNet']),
				'listUnitNet' => Commerce2QuoteService::decimal($list['unitNet']),
				'net'         => Commerce2QuoteService::decimal($store['net']),
				'tax'         => Commerce2QuoteService::decimal($store['tax']),
				'own'         => ($line->price_override_net !== null),
				'belowList'   => ($line->price_override_net !== null && round((float) $line->price_override_net, 4) < round((float) $line->unit_price_net, 4)),
			);
		}

		return array(
			'quoteId'     => (int) $quoteId,
			'currency'    => (string) $quote->currency,
			'lines'       => $lines,
			'listNet'     => Commerce2QuoteService::decimal($quote->list_total_net),
			'discountPct' => ($quote->discount_pct !== null) ? Commerce2QuoteService::decimal($quote->discount_pct) : null,
			'discount'    => Commerce2QuoteService::decimal($quote->total_discount),
			'net'         => Commerce2QuoteService::decimal($quote->total_net),
			'taxes'       => Commerce2QuoteService::getTaxesByRate('quote', (int) $quoteId),
			'tax'         => Commerce2QuoteService::decimal($quote->total_tax),
			'gross'       => Commerce2QuoteService::decimal($quote->total_gross),
			'earnings'    => Commerce2CommissionService::getEarnings('quote', (int) $quoteId),
			// The store's own prices below the list price: allowed, and said (getBelowListWarning()).
			'belowList'   => self::getBelowListLines((int) $quoteId),
		);
	}

	/**
	 * The lines of a quote the store priced below their list price - allowed for approvers and staff
	 * (Martin: "allowed to approvers, but not sales partners. Issue a warning on save."), and said each time
	 * the prices are saved or the quote is shown to the store.
	 *
	 * @param int $quoteId
	 * @return array[] lineId, title, quantity, listUnit, unit, perUnit (how much less per piece), total (on the line) - floats
	 */
	public static function getBelowListLines($quoteId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = :id ORDER BY `ordering`, `id`", array('id' => (int) $quoteId));

		$out = array();

		foreach ((array) $db->loadObjectList() as $line) {

			if ($line->price_override_net === null || $line->price_override_net === '') {
				continue;
			}

			$list = round((float) $line->unit_price_net, 4);
			$own = round((float) $line->price_override_net, 4);

			if ($own >= $list) {
				continue;
			}

			$snapshot = json_decode((string) $line->product_snapshot, true);
			$qty = max(1, (int) $line->quantity);

			$out[] = array(
				'lineId'   => (int) $line->id,
				'title'    => (is_array($snapshot) && isset($snapshot['title'])) ? (string) $snapshot['title'] : '#'.(int) $line->product_id,
				'quantity' => $qty,
				'listUnit' => $list,
				'unit'     => $own,
				'perUnit'  => round($list - $own, 4),
				'total'    => round(($list - $own) * $qty, 4),
			);
		}

		return $out;
	}

	/**
	 * @param array[] $lines    getBelowListLines()
	 * @param string  $currency The document's currency (ISO code)
	 * @return string[] One sentence per line: "Product: € 900.00 instead of € 1,000.00 - € 100.00 less per piece, € 200.00 less on the line"
	 */
	public static function describeBelowList(array $lines, $currency) {

		$out = array();

		foreach ($lines as $line) {
			$out[] = sprintf(
				KText::_('LINE_PRICES_BELOW_LIST_ITEM', '%s: %s instead of %s - %s less per piece, %s less on the line'),
				$line['title'],
				ConfigboxCurrencyHelper::getFormattedIn($line['unit'], $currency),
				ConfigboxCurrencyHelper::getFormattedIn($line['listUnit'], $currency),
				ConfigboxCurrencyHelper::getFormattedIn($line['perUnit'], $currency),
				ConfigboxCurrencyHelper::getFormattedIn($line['total'], $currency)
			);
		}

		return $out;
	}

	/**
	 * What the store is told when it saved prices below the list price - '' when none is.
	 *
	 * @param int $quoteId
	 * @return string
	 */
	public static function getBelowListWarning($quoteId) {

		$lines = self::getBelowListLines($quoteId);

		if (!$lines) {
			return '';
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `currency` FROM `#__cbx_quote` WHERE `id` = :id", array('id' => (int) $quoteId));
		$currency = (string) $db->loadResult();

		return KText::_('LINE_PRICES_BELOW_LIST_WARNING', 'Saved - note that these prices are below the list price:').' '.implode('; ', self::describeBelowList($lines, $currency)).'.';
	}

	/**
	 * THE customer copy of a sales partner's document - what the partner's customer pays, worked out in
	 * one place for the pages, the PDFs, the storefront MCP, /v1/my and REST.
	 *
	 * Lines: the partner's price, else the store's (customerLayer()). The document discount the store gives
	 * the partner is PASSED THROUGH (Martin: "The discounts on partners are passed through to their
	 * customers. They see the discount and all."): the customer group's discount the cart carried
	 * (cart_discount) as the same share of the customer's lines that it was of the lines at list prices,
	 * plus the quote's own percentage (discount_pct) of the customer's lines - capped at their worth, split over the tax rates by net share (ConfigboxDocumentDiscount::shares()). What the
	 * partner earns is not changed by it (Commerce2CommissionService - commission on the buy price, overage
	 * on the difference of the unit prices, both before any discount).
	 *
	 * @param object   $doc     The quote or order row
	 * @param object[] $lines   Its line rows
	 * @return array lines (line id => unitNet, net, tax), subtotal (lines' net), discount, discountPct (or
	 *               null), net, tax, gross, taxes (rate key => rate, taxable, amount - after the discount),
	 *               discountByRate (list of rate, net (the share), tax (what it takes off)) - floats
	 */
	public static function customerCopy($doc, array $lines) {

		$byLine = array();
		$netByRate = array();
		$taxByRate = array();
		$rates = array();
		$sumNet = 0.0;
		$sumTax = 0.0;

		foreach ($lines as $line) {

			$figures = self::customerLayer($line);
			$byLine[(int) $line->id] = $figures;

			$key = ConfigboxDiscountSplit::rateKey(((float) $figures['tax'] != 0.0) ? $line->tax_rate : 0);
			$netByRate[$key] = (isset($netByRate[$key]) ? $netByRate[$key] : 0.0) + (float) $figures['net'];
			$taxByRate[$key] = (isset($taxByRate[$key]) ? $taxByRate[$key] : 0.0) + (float) $figures['tax'];
			$rates[$key] = ((float) $figures['tax'] != 0.0) ? (float) $line->tax_rate : 0.0;
			$sumNet += (float) $figures['net'];
			$sumTax += (float) $figures['tax'];
		}

		$pct = (isset($doc->discount_pct) && $doc->discount_pct !== null) ? (float) $doc->discount_pct : 0.0;
		$decimals = ConfigboxDiscountSplit::MINOR_UNIT_DECIMALS;

		if (isset($doc->cart_discount) && $doc->cart_discount !== null) {
			// The customer-group discount the cart gave the partner, frozen as an amount on the lines at list
			// prices: passed on as the same SHARE of the customer's lines - a 10 % group discount is 10 % off
			// for the customer too (Martin: "They see the discount and all"). Without the list total (a
			// document from before 3.8.205) the amount itself.
			$cart = (float) $doc->cart_discount;
			$listNet = (isset($doc->list_total_net) && $doc->list_total_net !== null) ? (float) $doc->list_total_net : 0.0;
			$cartPart = ($cart != 0.0 && $listNet > 0.0) ? round($sumNet * $cart / $listNet, $decimals) : round($cart, $decimals);
			// The store's own discount on the quote: the same percentage of the customer's lines.
			$wanted = round($cartPart + round($sumNet * $pct / 100, $decimals), $decimals);
		}
		else {
			// From before 3.8.205: total_discount already holds the percentage's share of the store's net -
			// passed on as that amount, not counted twice.
			$wanted = round((float) $doc->total_discount, $decimals);
		}

		$shares = ConfigboxDocumentDiscount::shares($wanted, $netByRate, $taxByRate);

		ksort($rates, SORT_NUMERIC);
		$taxes = array();
		$discountByRate = array();

		foreach ($rates as $key => $rate) {
			$share = isset($shares->rows[$key]) ? $shares->rows[$key] : array('discount' => 0.0, 'taxOff' => 0.0);
			if ($rate != 0.0) {
				$taxes[$key] = array(
					'rate'    => $rate,
					'taxable' => round($netByRate[$key] - $share['discount'], 4),
					'amount'  => round($taxByRate[$key] + $share['taxOff'], 4),
				);
			}
			if ($share['discount'] != 0.0) {
				$discountByRate[] = array('rate' => round($rate, 2), 'net' => round($share['discount'], 2), 'tax' => round(-$share['taxOff'], 2));
			}
		}

		$net = round($sumNet - $shares->discount, 4);
		$tax = round($sumTax + $shares->discountTax, 4);

		return array(
			'lines'          => $byLine,
			'subtotal'       => round($sumNet, 4),
			'discount'       => $shares->discount,
			'discountPct'    => ($pct != 0.0) ? $pct : null,
			'net'            => $net,
			'tax'            => $tax,
			'gross'          => round($net + $tax, 4),
			'taxes'          => $taxes,
			'discountByRate' => $discountByRate,
		);
	}

	/**
	 * A document's rows as the customer of a sales partner sees them, for the storefront pages that print
	 * rows (the quote page, the order page): copies of the lines with the customer's unit price, net and tax, a copy of
	 * the document with its totals and the store's discount passed through (customerCopy()), the tax per
	 * rate, and the configurations without per-selection prices. The rows themselves are untouched.
	 *
	 * @param object  $doc           The quote or order row
	 * @param object[] $lines         Its line rows
	 * @param array   $configsByLine line id => config rows
	 * @return array doc, lines, taxesByRate, configsByLine
	 */
	public static function customerPricedRows($doc, array $lines, array $configsByLine) {

		$copy = self::customerCopy($doc, $lines);
		$copies = array();

		foreach ($lines as $key => $line) {
			$figures = $copy['lines'][(int) $line->id];
			$lineCopy = clone $line;
			// The unit price too: what the store charges the partner must not reach its customer
			$lineCopy->unit_price_net = $figures['unitNet'];
			$lineCopy->price_override_net = null;
			$lineCopy->line_total_net = $figures['net'];
			$lineCopy->tax_amount = $figures['tax'];
			$copies[$key] = $lineCopy;
		}

		$taxes = array();
		foreach ($copy['taxes'] as $tax) {
			$taxes[] = array('name' => KText::_('COMMERCE2_TAXNAME_DEFAULT'), 'rate' => Commerce2QuoteService::rateDecimal($tax['rate']), 'taxable' => Commerce2QuoteService::decimal($tax['taxable']), 'amount' => Commerce2QuoteService::decimal($tax['amount']));
		}

		$docCopy = clone $doc;
		$docCopy->total_net = $copy['net'];
		$docCopy->total_tax = $copy['tax'];
		$docCopy->total_gross = $copy['gross'];
		$docCopy->total_discount = $copy['discount'];

		$configs = array();
		foreach ($configsByLine as $lineId => $rows) {
			foreach ($rows as $index => $config) {
				$configCopy = clone $config;
				$configCopy->price_net = 0;
				$configs[$lineId][$index] = $configCopy;
			}
		}

		return array('doc' => $docCopy, 'lines' => $copies, 'taxesByRate' => $taxes, 'configsByLine' => $configs);
	}

	/**
	 * A projection (Commerce2QuoteService::projectQuote() / the storefront order) as the customer of a sales
	 * partner sees it: the partner's prices, else the store's; the store's discount to the partner passed
	 * through (customerCopy()); tax per rate at those prices after the discount.
	 *
	 * @param array  $projection Commerce2QuoteService::projectQuote() shape, with prices
	 * @param string $docType    quote | order
	 * @return array
	 */
	public static function atCustomerPrices(array $projection, $docType = 'quote') {

		if (!isset($projection['totals'])) {
			return $projection;
		}

		$isQuote = ($docType === 'quote');
		$docId = $isQuote ? (int) $projection['quoteId'] : (int) (isset($projection['orderId']) ? $projection['orderId'] : $projection['quoteId']);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `".($isQuote ? '#__cbx_quote' : '#__cbx_order')."` WHERE `id` = :id", array('id' => $docId));
		$doc = $db->loadObject();

		$db->setPreparedQuery("SELECT * FROM `".($isQuote ? '#__cbx_quote_line' : '#__cbx_order_line')."` WHERE `".($isQuote ? 'quote_id' : 'order_id')."` = :id", array('id' => $docId));
		$rows = $db->loadObjectList('id');
		$rows = $rows ? $rows : array();

		if (!$doc) {
			return $projection;
		}

		$copy = self::customerCopy($doc, array_values($rows));

		foreach ($projection['lines'] as $index => $line) {

			if (!isset($copy['lines'][(int) $line['lineId']])) {
				continue;
			}

			$figures = $copy['lines'][(int) $line['lineId']];

			$projection['lines'][$index]['unitPriceNet'] = Commerce2QuoteService::decimal($figures['unitNet']);
			$projection['lines'][$index]['lineTotalNet'] = Commerce2QuoteService::decimal($figures['net']);
			$projection['lines'][$index]['taxAmount'] = Commerce2QuoteService::decimal($figures['tax']);

			// What a single choice costs is the store's figure - it does not add up to the partner's price.
			foreach ($projection['lines'][$index]['selections'] as $selectionIndex => $selection) {
				unset($projection['lines'][$index]['selections'][$selectionIndex]['priceNet']);
			}
		}

		$taxes = array();
		foreach ($copy['taxes'] as $tax) {
			$taxes[] = array('name' => KText::_('COMMERCE2_TAXNAME_DEFAULT'), 'rate' => Commerce2QuoteService::rateDecimal($tax['rate']), 'taxable' => Commerce2QuoteService::decimal($tax['taxable']), 'amount' => Commerce2QuoteService::decimal($tax['amount']));
		}

		$projection['totals'] = array(
			'net'            => Commerce2QuoteService::decimal($copy['net']),
			'tax'            => Commerce2QuoteService::decimal($copy['tax']),
			'taxes'          => $taxes,
			'gross'          => Commerce2QuoteService::decimal($copy['gross']),
			'discount'       => Commerce2QuoteService::decimal($copy['discount']),
			'discountByRate' => $copy['discountByRate'],
		);

		return $projection;
	}

}
