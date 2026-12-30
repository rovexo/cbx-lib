<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The canonical representation of every commerce resource - what `GET /cbx-api/v1/commerce/...`
 * returns, what a webhook carries under `resource`, and (filtered for the viewer) what an agent is
 * handed. ONE serializer per resource; nothing else builds these shapes.
 *
 * The rules every representation follows (docs/technical/com_configbox_commerce_api.md §3):
 *
 *   - camelCase keys; `id` is the resource's own id; references are `<thing>Id` or a party reference.
 *   - Money is {net, gross, tax, currency} with decimal strings in the document's frozen currency -
 *     no `formatted`, because that would depend on who looks.
 *   - Times are ISO 8601 UTC (`2026-12-13T09:41:00Z`), calendar dates `YYYY-MM-DD`.
 *   - Enums are codes, never labels; no URL, no translated sentence; nulls are present.
 *
 * CONTEXT-FREE ON PURPOSE. A webhook is built on a cron, in a request of another user, or in the
 * back office; a GET is made by a token. Both must produce the same bytes for the same state, so
 * nothing here reads the session, the current user, the request's language or the base URL.
 *
 * @see ConfigboxApiResources
 * @see ConfigboxApiResourceSchemas
 */
class ConfigboxApiRepresentation {

	// =============================================================================================
	// What a party viewer does not get - ONE declaration, read by filterDocument() and by the
	// developer reference of customer webhooks (ConfigboxCustomerWebhookDocs), so the documented
	// shape and the delivered one cannot part.
	// =============================================================================================

	/** Fields of a quote or order for the store's readers only (back-office tokens, the store's webhooks). */
	const PARTY_HIDDEN_FIELDS = array(
		'quote' => array('internalNote', 'internalNoteUpdatedAt', 'internalNoteUpdatedById', 'releasedById', 'listTotal'),
		'order' => array('releasedById', 'listTotal'),
	);

	/** Fields of a document line for the store's readers only: the price layers and who changed them. */
	const PARTY_HIDDEN_LINE_FIELDS = array('prices', 'priceOverridden', 'overrideReason');

	/** Fields of a quote or order only the sales partner that raised it gets (its earnings, its deal). */
	const PARTNER_ONLY_FIELDS = array('partner', 'deal');

	/** Fields of a document line only the sales partner that raised the document gets. */
	const PARTNER_ONLY_LINE_FIELDS = array('partner');

	/** Fields of a quote left out while its prices are not released. */
	const UNRELEASED_HIDDEN_FIELDS = array('total', 'discount', 'taxes');

	/** Fields of a quote's line left out while its prices are not released (and `price` of each selection). */
	const UNRELEASED_HIDDEN_LINE_FIELDS = array('unitPrice', 'lineTotal', 'taxRate');

	// =============================================================================================
	// Entry points
	// =============================================================================================

	/**
	 * The representation of one resource.
	 *
	 * @param string $type A type from ConfigboxApiResources
	 * @param int    $id
	 * @return array|null null when there is no such record
	 * @throws KenedoNotFoundException for an unknown type
	 */
	public static function get($type, $id) {

		$resource = ConfigboxApiResources::getResource($type);

		if (!$resource) {
			throw new KenedoNotFoundException('There is no commerce resource "'.$type.'".');
		}

		if (!empty($resource['serializer'])) {
			return call_user_func(array(__CLASS__, $resource['serializer']), (int) $id);
		}

		return self::mapped($resource, (int) $id);

	}

	/**
	 * The representation as a viewer may see it: the canonical shape with what the viewer may not
	 * see taken out - never reshaped. null when the viewer may not see the resource at all.
	 *
	 * The store viewer (REST tokens, webhooks, the back office) sees everything. A party viewer (an
	 * agent acting for a customer, Stage 2) sees the documents it is part of, priced only when the
	 * prices are released, and a partner's own figures only on its own documents.
	 *
	 * @param string             $type
	 * @param array|null         $data The canonical representation
	 * @param ConfigboxApiViewer $viewer
	 * @return array|null
	 */
	public static function filter($type, $data, ConfigboxApiViewer $viewer) {

		if ($data === null || $viewer->isStore()) {
			return $data;
		}

		$partyId = $viewer->getPartyId();

		switch ($type) {

			case 'quote':
				return self::filterDocument($type, $data, $viewer);

			case 'order':
				return self::filterDocument($type, $data, $viewer);

			case 'party':
				return in_array((int) $data['id'], $viewer->getVisiblePartyIds(), true) ? $data : null;

			case 'address':
				return in_array((int) $data['partyId'], $viewer->getVisiblePartyIds(), true) ? $data : null;

			case 'company':
				$company = ConfigboxCommerce2Company::getCompanyForParty($partyId);
				if (!$company || (int) $company->id !== (int) $data['id']) {
					return null;
				}
				// The store's terms with a partner are the partner's business; a direct customer's
				// people see the company without them.
				if ($data['type'] !== 'sales_partner') {
					unset($data['commission'], $data['overage']);
				}
				unset($data['decisionNote'], $data['regionalManagerId']);
				return $data;

			case 'member':
				$company = ConfigboxCommerce2Company::getCompanyForParty($partyId);
				if (!$company || (int) $company->party_id !== (int) $data['companyPartyId']) {
					return null;
				}
				$membership = ConfigboxCommerce2Mandate::getMembership($partyId);
				$isAdmin = ($membership && $membership->role === ConfigboxCommerce2Mandate::ROLE_ADMIN);
				if (!$isAdmin && (int) $data['partyId'] !== (int) $partyId) {
					unset($data['orderLimitNet'], $data['orderLimitMonthNet']);
				}
				return $data;

			default:
				// Requests, invitations, territories, rates, managers, settings, connections:
				// the store's business.
				return null;
		}

	}

	/**
	 * @param string             $type quote|order
	 * @param array              $data
	 * @param ConfigboxApiViewer $viewer
	 * @return array|null
	 */
	protected static function filterDocument($type, array $data, ConfigboxApiViewer $viewer) {

		$table = ($type === 'quote') ? '#__cbx_quote' : '#__cbx_order';
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `".$table."` WHERE `id` = ".(int) $data['id']." AND ".Commerce2QuoteService::visibilityCondition($viewer->getPartyId(), '', ($type === 'quote') ? 'quote' : 'order'));

		if (!(int) $db->loadResult()) {
			return null;
		}

		$ownPartner = false;
		$partner = ConfigboxCommerce2Partner::getPartnerForParty($viewer->getPartyId());

		if ($partner && (int) $data['salesPartnerId'] === (int) $partner->id) {
			$ownPartner = true;
		}

		if (!$ownPartner) {
			// The partner's sales tracking is its own business - never its customer's.
			$data = array_diff_key($data, array_flip(self::PARTNER_ONLY_FIELDS));
			foreach ($data['lines'] as $index => $line) {
				$data['lines'][$index] = array_diff_key($line, array_flip(self::PARTNER_ONLY_LINE_FIELDS));
			}
		}

		// The store's own: its internal note, who released the prices, and its working figures - the list
		// price beside its own, who changed which line. A buyer sees the price it pays; the list price next
		// to the store's own is the store's business.
		$data = array_diff_key($data, array_flip(self::PARTY_HIDDEN_FIELDS[$type]));
		foreach ($data['lines'] as $index => $line) {
			// What a single choice costs is the list price's composition: beside the store's own price it
			// would show the difference between the two.
			if (!empty($line['priceOverridden'])) {
				foreach ($line['selections'] as $selectionIndex => $selection) {
					$data['lines'][$index]['selections'][$selectionIndex]['price'] = null;
				}
			}
			$data['lines'][$index] = array_diff_key($data['lines'][$index], array_flip(self::PARTY_HIDDEN_LINE_FIELDS));
		}

		// The customer of a sales partner pays the partner's prices: those are its figures, not the store's
		// price to the partner (ConfigboxLinePrices).
		if (!$ownPartner && !empty($data['salesPartnerId'])) {
			$data = self::atPartnerCustomerPrices($type, $data);
		}

		// A buyer sees prices once they are released - an order always has them.
		if ($type === 'quote' && !$data['pricesReleased']) {
			$data = array_diff_key($data, array_flip(self::UNRELEASED_HIDDEN_FIELDS));
			// The deal's value is the quote's money too.
			if (!empty($data['deal'])) {
				$data['deal']['value'] = null;
			}
			foreach ($data['lines'] as $index => $line) {
				$data['lines'][$index] = array_diff_key($line, array_flip(self::UNRELEASED_HIDDEN_LINE_FIELDS));
				foreach ($line['selections'] as $selectionIndex => $selection) {
					unset($data['lines'][$index]['selections'][$selectionIndex]['price']);
				}
			}
		}

		// What the configuration shows a customer - the rest is the store's working data.
		foreach ($data['lines'] as $index => $line) {
			$data['lines'][$index]['selections'] = array_values(array_filter($line['selections'], function ($selection) {
				return !empty($selection['shown']);
			}));
		}

		return $data;

	}

	/**
	 * A document's representation with the partner's prices to its customer in place of the store's
	 * (ConfigboxLinePrices::customerCopy): line prices, totals, tax per rate; the store's discount to the
	 * partner passed through on the partner's prices; no price per selection, which is the store's.
	 *
	 * @param string $type quote|order
	 * @param array  $data
	 * @return array
	 */
	protected static function atPartnerCustomerPrices($type, array $data) {

		$isQuote = ($type === 'quote');
		$currency = (string) $data['currency'];

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `".($isQuote ? '#__cbx_quote' : '#__cbx_order')."` WHERE `id` = :id", array('id' => (int) $data['id']));
		$doc = $db->loadObject();
		$db->setPreparedQuery("SELECT * FROM `".($isQuote ? '#__cbx_quote_line' : '#__cbx_order_line')."` WHERE `".($isQuote ? 'quote_id' : 'order_id')."` = :id", array('id' => (int) $data['id']));
		$rows = $db->loadObjectList('id');
		$rows = $rows ? $rows : array();

		if (!$doc) {
			return $data;
		}

		$copy = ConfigboxLinePrices::customerCopy($doc, array_values($rows));

		foreach ($data['lines'] as $index => $line) {

			if (!isset($rows[(int) $line['id']]) || !array_key_exists('unitPrice', $line)) {
				continue;
			}

			$row = $rows[(int) $line['id']];
			$figures = $copy['lines'][(int) $line['id']];
			$rate = (float) $row->tax_rate;

			$data['lines'][$index]['unitPrice'] = self::money($figures['unitNet'], ($figures['tax'] != 0.0) ? round($figures['unitNet'] * (1 + $rate / 100), 4) : $figures['unitNet'], $currency);
			$data['lines'][$index]['lineTotal'] = self::money($figures['net'], $figures['net'] + $figures['tax'], $currency);
			unset($data['lines'][$index]['partner']);

			foreach ($data['lines'][$index]['selections'] as $selectionIndex => $selection) {
				$data['lines'][$index]['selections'][$selectionIndex]['price'] = null;
			}
		}

		if (!array_key_exists('total', $data)) {
			return $data;
		}

		$taxes = array();
		foreach ($copy['taxes'] as $row) {
			$taxes[] = array('name' => KText::_('COMMERCE2_TAXNAME_DEFAULT'), 'rate' => self::rateDecimal($row['rate']), 'taxable' => self::decimal($row['taxable']), 'amount' => self::decimal($row['amount']), 'kind' => (string) ($row['kind'] ?? 'primary'));
		}
		// A rate made of several taxes (GST + PST ...): one entry per tax with its own name and kind, as the store's
		// own copy has them (taxes())
		$taxes = self::expandTaxEntries($taxes, $type, (int) $data['id']);

		$discountByRate = array();
		foreach ($copy['discountByRate'] as $row) {
			$discountByRate[] = array('rate' => self::decimal($row['rate']), 'discount' => self::decimal($row['net']), 'tax' => self::decimal($row['tax']));
		}

		$data['total'] = self::money($copy['net'], $copy['gross'], $currency);
		$data['discount'] = self::money($copy['discount'], null, $currency);
		$data['discountByRate'] = $discountByRate;
		if (array_key_exists('discountPercent', $data)) {
			$data['discountPercent'] = ($copy['discountPct'] !== null) ? self::decimal($copy['discountPct']) : null;
		}
		$data['taxes'] = $taxes;

		return $data;
	}

	// =============================================================================================
	// Value helpers - the one place each format is decided
	// =============================================================================================

	/**
	 * @param mixed $value
	 * @param int   $decimals
	 * @return string|null
	 */
	/**
	 * A tax rate as a decimal string: two decimals, more only where the rate has them (Quebec's QST is 9.975).
	 *
	 * @param float|string|null $value
	 * @return string|null
	 */
	public static function rateDecimal($value) {
		if ($value === null || $value === '') {
			return null;
		}
		return Commerce2QuoteService::rateDecimal($value);
	}

	public static function decimal($value, $decimals = 2) {
		if ($value === null || $value === '') {
			return null;
		}
		return number_format((float) $value, $decimals, '.', '');
	}

	/**
	 * A money object in a document's currency.
	 *
	 * @param mixed  $net
	 * @param mixed  $gross    null when only the net is known
	 * @param string $currency ISO 4217
	 * @return array{net: ?string, gross: ?string, tax: ?string, currency: string}|null null when there is no amount at all
	 */
	public static function money($net, $gross, $currency) {

		$hasNet = ($net !== null && $net !== '');
		$hasGross = ($gross !== null && $gross !== '');

		if (!$hasNet && !$hasGross) {
			return null;
		}

		return array(
			'net'      => $hasNet ? self::decimal($net) : null,
			'gross'    => $hasGross ? self::decimal($gross) : null,
			'tax'      => ($hasNet && $hasGross) ? self::decimal((float) $gross - (float) $net) : null,
			'currency' => (string) $currency,
		);

	}

	/**
	 * @param mixed $value A stored UTC datetime (Y-m-d H:i:s)
	 * @return string|null ISO 8601, Z
	 */
	public static function dateTime($value) {
		if ($value === null || $value === '' || strpos((string) $value, '0000-00-00') === 0) {
			return null;
		}
		$time = strtotime((string) $value.' UTC');
		return ($time === false) ? null : gmdate('Y-m-d\TH:i:s\Z', $time);
	}

	/**
	 * @param mixed $value
	 * @return string|null YYYY-MM-DD
	 */
	public static function date($value) {
		if ($value === null || $value === '' || strpos((string) $value, '0000-00-00') === 0) {
			return null;
		}
		return substr((string) $value, 0, 10);
	}

	/**
	 * @param mixed $value
	 * @return int|null
	 */
	public static function intOrNull($value) {
		return ($value === null || $value === '' || (int) $value === 0) ? null : (int) $value;
	}

	/**
	 * @param int|null $currencyId
	 * @return string|null The currency's ISO code (a disabled currency's too), null for none
	 */
	public static function currencyCode($currencyId) {
		$currency = $currencyId ? ConfigboxCurrencyHelper::getAnyCurrency((int) $currencyId) : null;
		return $currency ? (string) $currency->code : null;
	}

	/**
	 * @param mixed $value
	 * @return string|null
	 */
	public static function stringOrNull($value) {
		return ($value === null) ? null : (string) $value;
	}

	/**
	 * @param mixed $json
	 * @return array|null
	 */
	protected static function decode($json) {
		if ($json === null || $json === '') {
			return null;
		}
		$decoded = json_decode((string) $json, true);
		return is_array($decoded) ? $decoded : null;
	}

	/**
	 * A frozen address snapshot (snake_case as the freeze wrote it) in the representation's keys.
	 *
	 * @param mixed $json
	 * @return array|null
	 */
	public static function addressSnapshot($json) {

		$address = self::decode($json);

		if (!$address) {
			return null;
		}

		$value = function ($key) use ($address) {
			return isset($address[$key]) && $address[$key] !== '' ? (string) $address[$key] : null;
		};

		return array(
			'addressId'       => isset($address['address_id']) ? self::intOrNull($address['address_id']) : null,
			'recipientName'   => $value('recipient_name'),
			'organization'    => $value('organization'),
			'phone'           => $value('phone'),
			'email'           => $value('email'),
			'line1'           => $value('line1'),
			'line2'           => $value('line2'),
			'postalCode'      => $value('postal_code'),
			'city'            => $value('city'),
			'countryCode'     => $value('country_code'),
			'subdivisionCode' => $value('subdivision_code'),
			'taxId'           => $value('tax_id'),
			'taxIdType'       => $value('tax_id_type'),
		);

	}

	/**
	 * A party as documents and other resources name it.
	 *
	 * @param int $partyId
	 * @return array{id: int, kind: string, name: string, email: ?string, phone: ?string, taxId: ?string, companyId: ?int}|null
	 */
	public static function partyRef($partyId) {

		$partyId = (int) $partyId;

		if (!$partyId) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `kind`, `display_name`, `email`, `phone`, `tax_id`, `platform_user_id` FROM `#__cbx_party` WHERE `id` = ".$partyId);
		$party = $db->loadObject();

		if (!$party) {
			return null;
		}

		return array(
			'id'        => (int) $party->id,
			'kind'      => (string) $party->kind,
			'name'      => (string) $party->display_name,
			'email'     => self::partyEmail($party),
			'phone'     => ($party->phone !== null && $party->phone !== '') ? (string) $party->phone : null,
			'taxId'     => ($party->tax_id !== null && $party->tax_id !== '') ? (string) $party->tax_id : null,
			'companyId' => self::companyIdOfParty((int) $party->id),
		);

	}

	/**
	 * The party's e-mail - its own, or for somebody with a login the account's.
	 *
	 * @param object $party
	 * @return string|null
	 */
	protected static function partyEmail($party) {

		if ($party->email !== null && $party->email !== '') {
			return (string) $party->email;
		}

		if (empty($party->platform_user_id)) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `billing_email` FROM `#__cbx_users` WHERE `platform_user_id` = ".(int) $party->platform_user_id." AND `is_temporary` = 0 ORDER BY `id` LIMIT 1");
		$email = (string) $db->loadResult();

		return ($email !== '') ? $email : null;

	}

	/**
	 * The company a party belongs to (a person who works at one), or the company that IS the party
	 * (an organization party of a company).
	 *
	 * @param int $partyId
	 * @return int|null
	 */
	protected static function companyIdOfParty($partyId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__cbx_company` WHERE `party_id` = ".(int) $partyId." LIMIT 1");
		$own = (int) $db->loadResult();

		if ($own) {
			return $own;
		}

		$db->setQuery("SELECT c.`id`
			FROM `#__cbx_party_relationship` AS r
			JOIN `#__cbx_company` AS c ON c.`party_id` = r.`to_party_id`
			WHERE r.`from_party_id` = ".(int) $partyId." AND r.`relation` = 'works_at'
				AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
			ORDER BY r.`is_primary` DESC, r.`id` LIMIT 1");

		return self::intOrNull($db->loadResult());

	}

	// =============================================================================================
	// Mapped resources: the representation follows the `fields` declaration
	// =============================================================================================

	/**
	 * @param array $resource
	 * @param int   $id
	 * @return array|null
	 */
	protected static function mapped(array $resource, $id) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `".$resource['table']."` WHERE `id` = :id", array('id' => (int) $id));
		$row = $db->loadAssoc();

		return $row ? self::mapRow($resource['fields'], $row) : null;

	}

	/**
	 * @param array $fields key => [column, type, description, ...]
	 * @param array $row
	 * @return array
	 */
	public static function mapRow(array $fields, array $row) {

		$out = array();

		foreach ($fields as $key => $field) {
			$out[$key] = self::castField($field[1], array_key_exists($field[0], $row) ? $row[$field[0]] : null, !empty($field['nn']));
		}

		return $out;

	}

	/**
	 * @param string $type int|string|decimal|percent|bool|datetime|date|enum
	 * @param mixed  $value
	 * @param bool   $notNull
	 * @return mixed
	 */
	protected static function castField($type, $value, $notNull = false) {

		switch ($type) {
			case 'int':
				return $notNull ? (int) $value : (($value === null || $value === '') ? null : (int) $value);
			case 'decimal':
			case 'percent':
				return self::decimal($value);
			case 'bool':
				return ((string) $value === '1');
			case 'datetime':
				return self::dateTime($value);
			case 'date':
				return self::date($value);
			default:
				if ($value === null || $value === '') {
					return $notNull ? '' : null;
				}
				return (string) $value;
		}

	}

	// =============================================================================================
	// Quotes and orders
	// =============================================================================================

	/**
	 * @param int $id
	 * @return array|null
	 */
	protected static function quote($id) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = ".(int) $id);
		$quote = $db->loadObject();

		if (!$quote) {
			return null;
		}

		$currency = (string) $quote->currency;

		$out = array(
			'id'                  => (int) $quote->id,
			'number'              => (string) $quote->quote_number,
			'status'              => (string) $quote->status,
			'pricingMode'         => (string) $quote->pricing_mode,
			'pricesReleased'      => Commerce2QuoteService::pricesAreReleased($quote),
			'validUntil'          => self::date($quote->valid_until),
			'expired'             => Commerce2QuoteService::isExpired($quote),
			'acceptable'          => (Commerce2QuoteService::getAcceptBlocker($quote) === ''),
			'currency'            => $currency,
			'currencyId'          => isset($quote->currency_id) ? self::intOrNull($quote->currency_id) : null,
			'currencyRate'        => isset($quote->currency_rate) ? self::decimal($quote->currency_rate, 5) : null,
			'customerReference'   => self::stringOrNull($quote->customer_reference),
			'costCenter'          => isset($quote->cost_center) ? self::stringOrNull($quote->cost_center) : null,
			'buyerNote'           => self::stringOrNull($quote->buyer_note),
			'author'              => self::partyRef($quote->author_party_id),
			'customer'            => self::partyRef($quote->customer_party_id),
			'createdById'         => self::intOrNull($quote->created_by_party_id),
			'handedOverFromId'    => isset($quote->handed_over_from_party_id) ? self::intOrNull($quote->handed_over_from_party_id) : null,
			'handedOverAt'        => isset($quote->handed_over_at) ? self::dateTime($quote->handed_over_at) : null,
			'customerUndisclosed' => !empty($quote->customer_undisclosed),
			'salesPartnerId'      => self::intOrNull($quote->sales_partner_id),
			'billingAddress'      => self::addressSnapshot($quote->billing_address_snapshot),
			'shippingAddress'     => self::addressSnapshot($quote->shipping_address_snapshot),
			'lines'               => self::lines('#__cbx_quote_line', 'quote_id', '#__cbx_quote_line_config', (int) $quote->id, $currency),
			'total'               => self::money($quote->total_net, $quote->total_gross, $currency),
			'listTotal'           => self::money(isset($quote->list_total_net) ? $quote->list_total_net : null, isset($quote->list_total_gross) ? $quote->list_total_gross : null, $currency),
			'discount'            => self::money($quote->total_discount, null, $currency),
			'discountByRate'      => self::discountByRate('quote', (int) $quote->id),
			'discountPercent'     => self::decimal($quote->discount_pct),
			'discountReason'      => self::stringOrNull($quote->discount_reason),
			'taxes'               => self::taxes('quote', (int) $quote->id),
			'taxPlace'            => self::taxPlace($quote),
			'partner'             => self::partnerFigures($quote, $currency),
			// The sales partner's deal (Commerce2DealService) - for the partner and the store only (filter()).
			'deal'                => Commerce2DealService::project($quote),
			'approval'            => self::approval($quote, $currency),
			'storeApproval'       => self::storeApproval($quote),
			'placedByAgent'       => self::agentLabel($quote),
			'orderId'             => self::intOrNull($quote->converted_order_id),
			'source'              => (string) $quote->source,
			'releasedAt'          => self::dateTime($quote->released_at),
			'releasedById'        => self::intOrNull($quote->released_by_user_id),
			'releasedBy'          => ((int) $quote->released_by_user_id) ? ConfigboxQuotePricing::getReleaserName($quote) : null,
			'requestedAt'         => isset($quote->requested_at) ? self::dateTime($quote->requested_at) : null,
			'revision'            => isset($quote->revision) ? (int) $quote->revision : 1,
			'storeMessage'        => isset($quote->store_message) ? self::stringOrNull($quote->store_message) : null,
			'declinedAt'          => isset($quote->declined_at) ? self::dateTime($quote->declined_at) : null,
			'declinedById'        => isset($quote->declined_by_user_id) ? self::intOrNull($quote->declined_by_user_id) : null,
			// The store's own note: for back-office readers only - filter() takes it off for everybody
			// else, and webhooks never carry it (ConfigboxWebhookEvents::getResource()).
			'internalNote'        => isset($quote->internal_note) ? self::stringOrNull($quote->internal_note) : null,
			'internalNoteUpdatedAt'   => isset($quote->internal_note_updated_at) ? self::dateTime($quote->internal_note_updated_at) : null,
			'internalNoteUpdatedById' => isset($quote->internal_note_updated_by_user_id) ? self::intOrNull($quote->internal_note_updated_by_user_id) : null,
			'createdAt'           => self::dateTime($quote->created_at),
			'updatedAt'           => self::dateTime($quote->updated_at),
		);

		return $out;

	}

	/**
	 * @param int $id
	 * @return array|null
	 */
	protected static function order($id) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_order` WHERE `id` = ".(int) $id);
		$order = $db->loadObject();

		if (!$order) {
			return null;
		}

		$currency = (string) $order->currency;

		return array(
			'id'                  => (int) $order->id,
			'number'              => (string) $order->order_number,
			'status'              => (string) $order->status,
			'paid'                => ((string) $order->paid === '1'),
			'paidAt'              => self::dateTime($order->paid_on),
			'currency'            => $currency,
			'currencyId'          => isset($order->currency_id) ? self::intOrNull($order->currency_id) : null,
			'currencyRate'        => isset($order->currency_rate) ? self::decimal($order->currency_rate, 5) : null,
			'customerReference'   => self::stringOrNull($order->customer_reference),
			'costCenter'          => isset($order->cost_center) ? self::stringOrNull($order->cost_center) : null,
			'buyerNote'           => self::stringOrNull($order->buyer_note),
			'author'              => self::partyRef($order->author_party_id),
			'customer'            => self::partyRef($order->customer_party_id),
			'createdById'         => self::intOrNull($order->created_by_party_id),
			'handedOverFromId'    => isset($order->handed_over_from_party_id) ? self::intOrNull($order->handed_over_from_party_id) : null,
			'handedOverAt'        => isset($order->handed_over_at) ? self::dateTime($order->handed_over_at) : null,
			'approvedBy'          => !empty($order->approved_by_party_id) ? self::partyRef($order->approved_by_party_id) : null,
			'customerUndisclosed' => !empty($order->customer_undisclosed),
			'salesPartnerId'      => self::intOrNull($order->sales_partner_id),
			'billingAddress'      => self::addressSnapshot($order->billing_address_snapshot),
			'shippingAddress'     => self::addressSnapshot($order->shipping_address_snapshot),
			'quoteId'             => self::intOrNull($order->origin_quote_id),
			'lines'               => self::lines('#__cbx_order_line', 'order_id', '#__cbx_order_line_config', (int) $order->id, $currency),
			'total'               => self::money($order->total_net, $order->total_gross, $currency),
			'listTotal'           => self::money(isset($order->list_total_net) ? $order->list_total_net : null, isset($order->list_total_gross) ? $order->list_total_gross : null, $currency),
			'discount'            => self::money($order->total_discount, null, $currency),
			'discountByRate'      => self::discountByRate('order', (int) $order->id),
			'discountPercent'     => isset($order->discount_pct) ? self::decimal($order->discount_pct) : null,
			'taxes'               => self::taxes('order', (int) $order->id),
			'taxPlace'            => self::taxPlace($order),
			'partner'             => self::partnerFigures($order, $currency, true),
			'payment'             => array(
				'providerKey'   => ($order->payment_provider_key !== null && $order->payment_provider_key !== '') ? (string) $order->payment_provider_key : null,
				'transactionId' => ($order->payment_transaction_id !== null && $order->payment_transaction_id !== '') ? (string) $order->payment_transaction_id : null,
			),
			'storeApproval'       => self::storeApproval($order),
			'placedByAgent'       => self::agentLabel($order),
			'source'              => (string) $order->source,
			'createdAt'           => self::dateTime($order->created_at),
			'updatedAt'           => self::dateTime($order->updated_at),
		);

	}

	/**
	 * The frozen lines of a quote or an order with everything configured on each.
	 *
	 * @param string $lineTable
	 * @param string $fk
	 * @param string $configTable
	 * @param int    $docId
	 * @param string $currency
	 * @return array[]
	 */
	protected static function lines($lineTable, $fk, $configTable, $docId, $currency) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `".$lineTable."` WHERE `".$fk."` = ".(int) $docId." ORDER BY `ordering`, `id`");
		$lines = $db->loadObjectList();

		if (!$lines) {
			return array();
		}

		$ids = array();
		foreach ($lines as $line) {
			$ids[] = (int) $line->id;
		}

		$db->setQuery("SELECT * FROM `".$configTable."` WHERE `line_id` IN (".implode(',', $ids).") ORDER BY `line_id`, `ordering`, `id`");
		$byLine = array();
		foreach ($db->loadObjectList() ?: array() as $config) {
			$byLine[(int) $config->line_id][] = $config;
		}

		$out = array();

		foreach ($lines as $line) {

			$product = self::decode($line->product_snapshot);
			$rate = ($line->tax_rate !== null && $line->tax_rate !== '') ? (float) $line->tax_rate : null;
			$unitNet = Commerce2QuoteService::effectiveUnitNet($line);
			$withRate = function ($net) use ($rate) {
				return ($rate === null || $net === null || $net === '') ? null : round((float) $net * (1 + $rate / 100), 4);
			};

			$selections = array();

			foreach (isset($byLine[(int) $line->id]) ? $byLine[(int) $line->id] : array() as $config) {
				$question = self::decode($config->question_snapshot);
				$priceNet = ($config->price_net !== null && (float) $config->price_net != 0.0) ? $config->price_net : null;
				$selections[] = array(
					'questionId' => self::intOrNull($config->question_id),
					'answerId'   => self::intOrNull($config->answer_id),
					'question'   => isset($question['question_title']) ? (string) $question['question_title'] : '',
					'value'      => (string) $config->output_value,
					'price'      => ($priceNet === null) ? null : self::money($priceNet, $withRate($priceNet), $currency),
					'shown'      => ((string) $config->show_in_overviews === '1'),
				);
			}

			$hasPartner = ($line->commission_pct !== null || $line->overage_pct !== null || $line->partner_unit_price_net !== null);

			$out[] = array(
				'id'                => (int) $line->id,
				'productId'         => self::intOrNull($line->product_id),
				'title'             => isset($product['title']) ? (string) $product['title'] : '',
				'sku'               => isset($product['sku']) ? (string) $product['sku'] : '',
				'configurationCode' => (isset($line->configuration_code) && $line->configuration_code !== '') ? self::stringOrNull($line->configuration_code) : null,
				'quantity'          => (int) $line->quantity,
				'unitPrice'         => self::money($unitNet, $withRate($unitNet), $currency),
				'lineTotal'         => self::money($line->line_total_net, ($line->line_total_net === null) ? null : (float) $line->line_total_net + (float) $line->tax_amount, $currency),
				'taxRate'           => self::rateDecimal($rate),
				'taxStatus'         => self::stringOrNull($line->tax_status),
				'priceOverridden'   => ($line->price_override_net !== null),
				'overrideReason'    => ($line->price_override_net !== null) ? self::stringOrNull($line->override_reason) : null,
				// The three prices (ConfigboxLinePrices) - store readers only, filter() takes them off.
				'prices'            => ConfigboxLinePrices::projectLayers($line),
				'partner'           => $hasPartner ? array(
					'commissionPercent'   => self::decimal($line->commission_pct),
					'commission'          => self::money($line->commission_amount, null, $currency),
					'overagePercent'      => self::decimal($line->overage_pct),
					'overage'             => self::money($line->overage_amount, null, $currency),
					'partnerUnitPriceNet' => self::decimal($line->partner_unit_price_net),
				) : null,
				'selections'        => $selections,
				'updatedAt'         => self::dateTime($line->updated_at),
			);

		}

		return $out;

	}

	/**
	 * A discount on the whole document, per tax rate (ConfigboxDocumentDiscount).
	 *
	 * @param string $docType quote|order
	 * @param int    $docId
	 * @return array[] {rate: string, discount: string, tax: string}
	 */
	protected static function discountByRate($docType, $docId) {
		$out = array();
		foreach (ConfigboxDocumentDiscount::getByRate($docType, $docId) as $row) {
			$out[] = array(
				'rate'     => self::rateDecimal($row['rate']),
				'discount' => self::decimal($row['net']),
				'tax'      => self::decimal($row['tax']),
			);
		}
		return $out;
	}

	/**
	 * Where a document is taxed and why it pays less: the country whose rate it was charged (taxationCountry), the
	 * delivery country, whether it is declared in the One-Stop Shop return (oss), and the customer's tax exemption
	 * (certificate number as it was when the document was made). 3.8.406 / 3.8.407.
	 *
	 * @param object $doc
	 * @return array
	 */
	protected static function taxPlace($doc) {
		return array(
			'taxationCountry'    => !empty($doc->taxation_country) ? (string) $doc->taxation_country : null,
			'deliveryCountry'    => !empty($doc->delivery_country) ? (string) $doc->delivery_country : null,
			'oss'                => !empty($doc->oss_scheme),
			'exemptionId'        => !empty($doc->tax_exemption_id) ? (int) $doc->tax_exemption_id : null,
			'exemptionCertificate' => (isset($doc->tax_exemption_ref) && $doc->tax_exemption_ref !== '') ? (string) $doc->tax_exemption_ref : null,
		);
	}

	/**
	 * The tax per rate, from the document's frozen rates.
	 *
	 * @param string $docType quote|order
	 * @param int    $docId
	 * @return array[] {name: ?string, rate: string, taxable: string, amount: string}
	 */
	protected static function taxes($docType, $docId) {

		$isQuote = ($docType === 'quote');
		$fk = $isQuote ? 'quote_id' : 'order_id';
		$rateTable = $isQuote ? '#__cbx_quote_tax_rate' : '#__cbx_order_tax_rate';
		$lineTable = $isQuote ? '#__cbx_quote_line' : '#__cbx_order_line';

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT ROUND(`rate`, 2) AS `rate`, MIN(`tax_name`) AS `name`, SUM(`taxable_amount`) AS `taxable`, SUM(`tax_amount`) AS `amount`
			FROM `".$rateTable."` WHERE `".$fk."` = :docId AND `tax_amount` <> 0
			GROUP BY ROUND(`rate`, 2) ORDER BY ROUND(`rate`, 2)", array('docId' => (int) $docId));
		$rows = $db->loadObjectList();

		if (empty($rows)) {
			$db->setPreparedQuery("
				SELECT ROUND(`tax_rate`, 2) AS `rate`, NULL AS `name`, SUM(`taxable_amount`) AS `taxable`, SUM(`tax_amount`) AS `amount`
				FROM `".$lineTable."` WHERE `".$fk."` = :docId AND `tax_amount` <> 0 AND `tax_rate` IS NOT NULL
				GROUP BY ROUND(`tax_rate`, 2) ORDER BY ROUND(`tax_rate`, 2)", array('docId' => (int) $docId));
			$rows = $db->loadObjectList();
		}

		$out = array();
		foreach ((array) $rows as $row) {
			$out[] = array(
				'name'   => ($row->name !== null && $row->name !== '') ? (string) $row->name : null,
				'rate'    => self::rateDecimal($row->rate),
				'taxable' => self::decimal($row->taxable),
				'amount'  => self::decimal($row->amount),
				'kind'    => 'primary',
			);
		}

		// A rate made of several taxes (GST + PST ...): one entry per tax, with its own name and kind (ConfigboxTaxRates)
		return self::expandTaxEntries($out, $docType, (int) $docId);

	}

	/**
	 * Splits a combined rate into its taxes (GST + PST ...), each with its own name and kind (ConfigboxTaxRates::expand()).
	 *
	 * @param array[] $out     Entries: name, rate, taxable, amount, kind
	 * @param string  $docType quote or order
	 * @param int     $docId
	 * @return array[]
	 */
	protected static function expandTaxEntries(array $out, $docType, $docId) {

		$expanded = ConfigboxTaxRates::expand($out, ConfigboxTaxRates::componentsOfDocument($docType, (int) $docId));
		foreach ($expanded as $index => $entry) {
			if (isset($entry['compound'])) {
				$expanded[$index] = array(
					'name'    => ($entry['name'] !== '') ? (string) $entry['name'] : null,
					'rate'    => self::rateDecimal($entry['rate']),
					'taxable' => self::decimal($entry['taxable']),
					'amount'  => self::decimal($entry['amount']),
					'kind'    => (string) $entry['kind'],
				);
			}
		}

		return $expanded;

	}

	/**
	 * What the sales partner that raised a document earns on it. null without a partner.
	 *
	 * @param object $doc
	 * @param string $currency
	 * @param bool   $isOrder An order can have deductions after refunds
	 * @return array|null
	 */
	protected static function partnerFigures($doc, $currency, $isOrder = false) {

		if (empty($doc->sales_partner_id)) {
			return null;
		}

		$deductions = $isOrder ? \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Commission\DeductionList::class)->getOfOrder((int) $doc->id) : array();

		return array(
			'commission'       => self::money($doc->commission_total, null, $currency),
			'overage'          => self::money($doc->overage_total, null, $currency),
			'deducted'         => self::money(array_sum(array_column($deductions, 'total')), null, $currency),
			'partnerTotalNet'  => self::decimal($doc->partner_total_net),
			'partnerTotalTax'  => isset($doc->partner_total_tax) ? self::decimal($doc->partner_total_tax) : null,
			'partnerTotalGross' => isset($doc->partner_total_gross) ? self::decimal($doc->partner_total_gross) : null,
		);

	}

	/**
	 * A colleague's approval of a quote above a buyer's limit. null when none was asked.
	 *
	 * @param object $quote
	 * @param string $currency
	 * @return array|null
	 */
	protected static function approval($quote, $currency) {

		if (empty($quote->approval_status)) {
			return null;
		}

		return array(
			'status'       => (string) $quote->approval_status,
			'reason'       => self::stringOrNull($quote->approval_reason),
			// Limits are kept in the base currency, whatever the quote is in.
			'limit'        => self::money($quote->approval_limit_net, null, ConfigboxCurrencyHelper::getBaseCurrency()->code),
			'note'         => ($quote->approval_note !== null && $quote->approval_note !== '') ? (string) $quote->approval_note : null,
			'requestedAt'  => self::dateTime($quote->approval_requested_at),
			'requestedBy'  => self::partyRef($quote->approval_requested_by_party_id),
			'decidedAt'    => self::dateTime($quote->approval_decided_at),
			'decidedBy'    => self::partyRef($quote->approval_decided_by_party_id),
			'decisionNote' => ($quote->approval_decision_note !== null && $quote->approval_decision_note !== '') ? (string) $quote->approval_decision_note : null,
		);

	}

	/**
	 * The store's approval of an order an AI agent placed. null when the store holds nothing.
	 *
	 * @param object $doc
	 * @return array|null
	 */
	protected static function storeApproval($doc) {

		$status = isset($doc->store_approval_status) ? (string) $doc->store_approval_status : '';

		if ($status === '' && !empty($doc->store_approval_decided_at)) {
			$status = ConfigboxAgentAccess::STORE_APPROVED;
		}

		if ($status === '') {
			return null;
		}

		return array(
			'status'      => $status,
			'requestedAt' => isset($doc->store_approval_requested_at) ? self::dateTime($doc->store_approval_requested_at) : null,
			'decidedAt'   => isset($doc->store_approval_decided_at) ? self::dateTime($doc->store_approval_decided_at) : null,
			'decidedById' => isset($doc->store_approval_decided_by_user_id) ? self::intOrNull($doc->store_approval_decided_by_user_id) : null,
			'note'        => (isset($doc->store_approval_note) && trim((string) $doc->store_approval_note) !== '') ? (string) $doc->store_approval_note : null,
		);

	}

	/**
	 * @param object $doc
	 * @return string|null The AI agent that placed the document, as the connection named itself.
	 */
	protected static function agentLabel($doc) {
		$label = ConfigboxAgentAccess::getAgentLabel($doc);
		return ($label !== '') ? $label : null;
	}

	// =============================================================================================
	// Companies, members, parties
	// =============================================================================================

	/**
	 * @param int $id
	 * @return array|null
	 */
	protected static function company($id) {

		$company = ConfigboxCommerce2Company::getCompany($id);

		if (!$company) {
			return null;
		}

		$isPartner = ((string) $company->company_type === ConfigboxCommerce2Company::TYPE_SALES_PARTNER);

		$territories = array();
		if ($isPartner) {
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `id` FROM `#__cbx_sales_partner_territory` WHERE `sales_partner_id` = ".(int) $company->id." ORDER BY `country_code`, `region_code`, `id`");
			$territories = array_map('intval', $db->loadResultList() ?: array());
		}

		$value = function ($column) use ($company) {
			return (isset($company->{$column}) && $company->{$column} !== '') ? (string) $company->{$column} : null;
		};

		return array(
			'id'                 => (int) $company->id,
			'partyId'            => self::intOrNull($company->party_id),
			'type'               => (string) $company->company_type,
			'status'             => (string) $company->status,
			'name'               => (string) $company->company_name,
			'partnerCode'        => $isPartner ? $value('partner_code') : null,
			'email'              => $value('company_email'),
			'phone'              => $value('company_phone'),
			'website'            => $value('website'),
			'taxId'              => $value('tax_id'),
			'registrationNumber' => $value('registration_number'),
			'address'            => array(
				'line1'       => $value('address_line1'),
				'line2'       => $value('address_line2'),
				'postalCode'  => $value('postal_code'),
				'city'        => $value('city'),
				'countryCode' => $value('country_code'),
			),
			'contact'            => array(
				'firstName' => $value('contact_first_name'),
				'lastName'  => $value('contact_last_name'),
				'role'      => $value('contact_role'),
			),
			'salesRegion'        => $value('sales_region'),
			'customerGroupId'    => self::intOrNull($company->customer_group_id),
			'regionalManagerId'  => self::intOrNull($company->regional_sales_manager_id),
			'pricingMode'        => (string) $company->pricing_mode,
			'mayPlaceOrders'     => ((int) $company->may_place_orders === 1),
			'customerDisclosure' => (string) $company->customer_disclosure,
			'employeeVisibility' => $isPartner ? (isset($company->employee_visibility) ? (string) $company->employee_visibility : 'inherit') : null,
			'preferredCurrencyId' => isset($company->preferred_currency_id) ? self::intOrNull($company->preferred_currency_id) : null,
			'preferredCurrency'  => self::currencyCode(isset($company->preferred_currency_id) ? $company->preferred_currency_id : null),
			'commission'         => array(
				'override' => ((int) $company->override_commission === 1),
				'percent'  => self::decimal($company->commission_percent),
			),
			'overage'            => array(
				'override' => ((int) $company->override_overage === 1),
				'percent'  => self::decimal($company->overage_percent),
			),
			'territoryIds'       => $territories,
			'memberCount'        => self::countMembers((int) $company->party_id),
			'applicationNote'    => $value('application_note'),
			'decisionNote'       => $value('decision_note'),
			'appliedAt'          => self::dateTime($company->applied_at),
			'decidedAt'          => self::dateTime($company->decided_at),
			'createdAt'          => self::dateTime($company->created_at),
			'updatedAt'          => self::dateTime($company->updated_at),
		);

	}

	/**
	 * @param int $companyPartyId
	 * @return int
	 */
	protected static function countMembers($companyPartyId) {
		if (!$companyPartyId) {
			return 0;
		}
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_party_relationship` WHERE `to_party_id` = ".(int) $companyPartyId." AND `relation` = 'works_at' AND (`valid_to` IS NULL OR `valid_to` > UTC_TIMESTAMP())");
		return (int) $db->loadResult();
	}

	/**
	 * @param int $id A cbx_party_relationship id
	 * @return array|null
	 */
	protected static function member($id) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT r.*, c.`id` AS `company_id`, c.`company_type`
			FROM `#__cbx_party_relationship` AS r
			LEFT JOIN `#__cbx_company` AS c ON c.`party_id` = r.`to_party_id`
			WHERE r.`id` = ".(int) $id." AND r.`relation` = 'works_at'");
		$row = $db->loadObject();

		if (!$row) {
			return null;
		}

		return array(
			'id'                 => (int) $row->id,
			'companyId'          => self::intOrNull($row->company_id),
			'companyPartyId'     => (int) $row->to_party_id,
			'partyId'            => (int) $row->from_party_id,
			'person'             => self::partyRef($row->from_party_id),
			'role'               => self::stringOrNull($row->role),
			// A sales partner's people: employee or supervisor (ConfigboxCommerce2PartnerTeam); null in a buying company.
			'partnerRole'        => ($row->role === null && isset($row->company_type) && $row->company_type === 'sales_partner')
				? ((isset($row->partner_role) && $row->partner_role === 'supervisor') ? 'supervisor' : 'employee')
				: null,
			'orderLimitNet'      => self::decimal($row->order_limit_net),
			'orderLimitMonthNet' => self::decimal($row->order_limit_month_net),
			'primary'            => ((string) $row->is_primary === '1'),
			'validFrom'          => self::dateTime($row->valid_from),
			'validTo'            => self::dateTime($row->valid_to),
			'suspendedAt'        => isset($row->suspended_at) ? self::dateTime($row->suspended_at) : null,
			'createdAt'          => self::dateTime($row->created_at),
			'updatedAt'          => self::dateTime($row->updated_at),
		);

	}

	/**
	 * @param int $id
	 * @return array|null
	 */
	protected static function party($id) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_party` WHERE `id` = ".(int) $id);
		$party = $db->loadObject();

		if (!$party) {
			return null;
		}

		$cbUserId = 0;
		if (!empty($party->platform_user_id)) {
			$db->setQuery("SELECT `id` FROM `#__cbx_users` WHERE `platform_user_id` = ".(int) $party->platform_user_id." AND `is_temporary` = 0 ORDER BY `id` LIMIT 1");
			$cbUserId = (int) $db->loadResult();
		}

		return array(
			'id'                      => (int) $party->id,
			'kind'                    => (string) $party->kind,
			'name'                    => (string) $party->display_name,
			'firstName'               => ($party->first_name !== null && $party->first_name !== '') ? (string) $party->first_name : null,
			'lastName'                => ($party->last_name !== null && $party->last_name !== '') ? (string) $party->last_name : null,
			'email'                   => self::partyEmail($party),
			'phone'                   => ($party->phone !== null && $party->phone !== '') ? (string) $party->phone : null,
			'taxId'                   => ($party->tax_id !== null && $party->tax_id !== '') ? (string) $party->tax_id : null,
			'taxIdType'               => ($party->tax_id_type !== null && $party->tax_id_type !== '') ? (string) $party->tax_id_type : null,
			'customerId'              => $cbUserId ?: null,
			'companyId'               => self::companyIdOfParty((int) $party->id),
			'ownerPartyId'            => self::intOrNull($party->owner_agent_party_id),
			'anonymous'               => ((string) $party->is_anonymous === '1'),
			'preferredCurrencyId'     => isset($party->preferred_currency_id) ? self::intOrNull($party->preferred_currency_id) : null,
			'preferredCurrency'       => self::currencyCode(isset($party->preferred_currency_id) ? $party->preferred_currency_id : null),
			'defaultBillingAddressId' => self::intOrNull($party->default_billing_address_id),
			'defaultShippingAddressId'=> self::intOrNull($party->default_shipping_address_id),
			'createdAt'               => self::dateTime($party->created_at),
			'updatedAt'               => self::dateTime($party->updated_at),
		);

	}

	// =============================================================================================
	// Requests and invitations
	// =============================================================================================

	/**
	 * @param int $id A cbx_company_user id
	 * @return array|null
	 */
	protected static function accountRequest($id) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_company_user` WHERE `id` = ".(int) $id);
		$row = $db->loadObject();

		if (!$row) {
			return null;
		}

		$info = self::decode($row->company_info);

		return array(
			'id'          => (int) $row->id,
			'requestType' => ($row->request_type !== null && $row->request_type !== '') ? (string) $row->request_type : ConfigboxCommerce2Company::TYPE_SALES_PARTNER,
			'status'      => (string) $row->status,
			'person'      => self::partyRef($row->party_id),
			// What the person said about their company when asking - not the company's record.
			'companyAsTyped' => ($row->company_name !== null && $row->company_name !== '') ? (string) $row->company_name : null,
			'companyInfo' => $info ? (object) $info : new stdClass(),
			'companyId'   => self::intOrNull($row->company_id),
			'decisionNote' => ($row->decision_note !== null && $row->decision_note !== '') ? (string) $row->decision_note : null,
			'decidedById' => self::intOrNull($row->decided_by_user_id),
			'requestedAt' => self::dateTime($row->requested_at),
			'decidedAt'   => self::dateTime($row->decided_at),
			'createdAt'   => self::dateTime($row->created_at),
			'updatedAt'   => self::dateTime($row->updated_at),
		);

	}

	/**
	 * @param int $id
	 * @return array|null
	 */
	protected static function agentRequest($id) {

		$request = ConfigboxAgentAccess::getRequest($id);

		if (!$request) {
			return null;
		}

		return array(
			'id'           => (int) $request->id,
			'customerId'   => self::intOrNull($request->cb_user_id),
			'name'         => (string) $request->display_name,
			'email'        => ($request->email !== null && $request->email !== '') ? (string) $request->email : null,
			'company'      => ($request->company_name !== null && $request->company_name !== '') ? (string) $request->company_name : null,
			'software'     => ($request->software !== null && $request->software !== '') ? (string) $request->software : null,
			'purpose'      => (string) $request->purpose,
			'intent'       => (string) $request->intent,
			'status'       => (string) $request->status,
			'language'     => ($request->language_tag !== null && $request->language_tag !== '') ? (string) $request->language_tag : null,
			'decisionNote' => ($request->decision_note !== null && $request->decision_note !== '') ? (string) $request->decision_note : null,
			'decidedById'  => self::intOrNull($request->decided_by_user_id),
			'requestedAt'  => self::dateTime($request->requested_at),
			'decidedAt'    => self::dateTime($request->decided_at),
		);

	}

	/**
	 * @param int $id
	 * @return array|null
	 */
	protected static function invitation($id) {

		$invitation = ConfigboxInvitationHelper::getInvitation($id);

		if (!$invitation) {
			return null;
		}

		$value = function ($column) use ($invitation) {
			return (isset($invitation->{$column}) && $invitation->{$column} !== '') ? (string) $invitation->{$column} : null;
		};

		return array(
			'id'              => (int) $invitation->id,
			'email'           => (string) $invitation->email,
			'firstName'       => $value('first_name'),
			'lastName'        => $value('last_name'),
			'language'        => $value('language_tag'),
			'kind'            => (string) $invitation->kind,
			'companyId'       => self::intOrNull($invitation->company_id),
			'role'            => $value('role'),
			'note'            => $value('note'),
			'status'          => (string) $invitation->effective_status,
			'invitedById'     => self::intOrNull($invitation->invited_by_user_id),
			'invitedByName'   => $value('invited_by_name'),
			'timesSentAgain'  => (int) $invitation->resend_count,
			'customerId'      => self::intOrNull($invitation->cb_user_id),
			'existingAccount' => ((int) $invitation->existing_account === 1),
			'sentAt'          => self::dateTime($invitation->sent_at),
			'openedAt'        => self::dateTime($invitation->opened_at),
			'expiresAt'       => self::dateTime($invitation->expires_at),
			'acceptedAt'      => self::dateTime($invitation->accepted_at),
			'withdrawnAt'     => self::dateTime($invitation->withdrawn_at),
			'createdAt'       => self::dateTime($invitation->created_at),
			'updatedAt'       => self::dateTime($invitation->updated_at),
		);

	}

	// =============================================================================================
	// The classic checkout's order, and the settings
	// =============================================================================================

	/**
	 * An order of the classic checkout (#__cbx_classic_order_records).
	 *
	 * @param int $id
	 * @return array|null
	 */
	protected static function checkoutOrder($id) {

		$orderId = (int) $id;
		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT `id`, `user_id`, `store_id`, `created_on`, `paid`, `paid_on`, `status`, `comment` FROM `#__cbx_classic_order_records` WHERE `id` = ".$orderId);
		$order = $db->loadAssoc();

		if (!$order) {
			return null;
		}

		$db->setQuery("SELECT `id`, `product_id`, `product_sku`, `quantity`, `price_net`, `weight` FROM `#__cbx_classic_order_positions` WHERE `order_id` = ".$orderId." ORDER BY `id`");
		$positions = array();
		$totalNet = 0.0;

		foreach ($db->loadAssocList() ?: array() as $position) {
			// price_net is the position's total, its quantity included (ConfigboxModelOrderrecord::createOrderRecord())
			$lineNet = round((float) $position['price_net'], 4);
			$totalNet += $lineNet;
			$positions[] = array(
				'id'           => (int) $position['id'],
				'productId'    => (int) $position['product_id'],
				'productTitle' => (string) ConfigboxCacheHelper::getOrderTranslation($orderId, 'configbox_strings', 1, $position['product_id']),
				'sku'          => (string) $position['product_sku'],
				'quantity'     => (int) $position['quantity'],
				'priceNet'     => self::decimal(round($lineNet / max(1, (int) $position['quantity']), 4)),
				'lineNet'      => self::decimal($lineNet),
				'weight'       => ($position['weight'] === null) ? null : (float) $position['weight'],
			);
		}

		$db->setQuery("SELECT * FROM `#__cbx_classic_order_users` WHERE `order_id` = ".$orderId." LIMIT 1");
		$address = $db->loadAssoc() ?: array();

		$db->setQuery("SELECT `code` FROM `#__cbx_classic_order_currencies` WHERE `order_id` = ".$orderId." AND `base` = 1 LIMIT 1");
		$currency = (string) $db->loadResult();

		return array(
			'id'         => $orderId,
			'status'     => (int) $order['status'],
			'paid'       => !empty($order['paid']),
			'paidAt'     => self::dateTime($order['paid_on']),
			'comment'    => ($order['comment'] !== null && $order['comment'] !== '') ? (string) $order['comment'] : null,
			'storeId'    => (int) $order['store_id'],
			'customerId' => self::intOrNull($order['user_id']),
			'currency'   => ($currency !== '') ? $currency : null,
			'customer'   => array(
				'billing'   => self::checkoutAddress($address, 'billing'),
				'shipping'  => self::checkoutAddress($address, 'shipping'),
				'vatNumber' => (isset($address['vat_number']) && $address['vat_number'] !== '') ? (string) $address['vat_number'] : null,
				'language'  => (isset($address['language_tag']) && $address['language_tag'] !== '') ? (string) $address['language_tag'] : null,
			),
			'positions'  => $positions,
			'totalNet'   => self::decimal($totalNet),
			'createdAt'  => self::dateTime($order['created_on']),
		);

	}

	/**
	 * @param array  $address
	 * @param string $prefix
	 * @return array
	 */
	protected static function checkoutAddress(array $address, $prefix) {

		$value = function ($key) use ($address, $prefix) {
			return (isset($address[$prefix.'_'.$key]) && $address[$prefix.'_'.$key] !== '') ? (string) $address[$prefix.'_'.$key] : null;
		};

		$countryCode = null;
		if (!empty($address[$prefix.'_country_id'])) {
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `country_2_code` FROM `#__cbx_countries` WHERE `id` = ".(int) $address[$prefix.'_country_id']);
			$countryCode = self::stringOrNull($db->loadResult());
		}

		return array(
			'company'     => $value('company_name'),
			'firstName'   => $value('first_name'),
			'lastName'    => $value('last_name'),
			'line1'       => $value('address_line_1'),
			'line2'       => $value('address_line_2'),
			'postalCode'  => $value('postal_code'),
			'city'        => $value('city'),
			'countryCode' => $countryCode,
			'email'       => $value('email'),
			'phone'       => $value('phone'),
		);

	}

	/**
	 * @param int $id Always 1
	 * @return array|null
	 */
	protected static function commerceSettings($id) {

		if ((int) $id !== 1) {
			return null;
		}

		return array(
			'id'                    => 1,
			'mode'                  => ConfigboxCommerce2Settings::getMode(),
			'quotePricingMode'      => Commerce2QuoteService::getStorePricingMode(),
			'quoteValidityDays'     => (int) Commerce2QuoteService::getValidityDays(),
			'salesPartnersEnabled'  => (bool) ConfigboxCommerce2Partner::isEnabled(),
			'customerDisclosure'    => (string) ConfigboxCommerce2Partner::getStoreCustomerDisclosure(),
			'territoriesEnabled'    => (bool) ConfigboxCommerce2Territory::isEnabled(),
			'companyAccountMode'    => (string) ConfigboxCommerce2CustomerArea::getCompanyAccountMode(),
			'agentAccessMode'       => (string) ConfigboxAgentAccess::getMode(),
			'agentOrdersHeld'       => (bool) ConfigboxAgentAccess::holdsAgentOrders(),
			'invitationValidityDays'=> (int) ConfigboxInvitationHelper::getValidityDays(),
		);

	}

}
