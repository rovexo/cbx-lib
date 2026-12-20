<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxDealerTools — the dealer locator for an AI: finding the sales partners near a place, reading
 * one partner's contact details, and sending one a message for the person. One implementation, two
 * callers - the storefront's own AI advisor (ConfigboxChatAdvisor: find_dealers, get_dealer,
 * contact_dealer) and the storefront MCP server for customers' own agents (cbx_shop_find_dealers,
 * cbx_shop_get_dealer, cbx_shop_contact_dealer, declared here by getMcpTools()).
 *
 * Everything rests on ConfigboxPartnerLocator, so an AI sees exactly what the locator page shows: the
 * listed sales partners only, with their public details - address, phone, website, the locator page
 * with their details open. Never an employee's e-mail address: a message goes through the store
 * (ConfigboxPartnerLocator::sendMessage), to the partner's active employees, the same as the page's
 * contact form. Offered only while the locator is switched on (isAvailable()).
 *
 * Doc: docs/admin-guide/commerce/set-up-the-dealer-locator.md (section "The AI assistant and purchasing agents"), docs/technical/com_configbox_chat_advisor.md
 * and docs/technical/com_configbox_storefront_mcp.md ("Finding a dealer").
 */
class ConfigboxDealerTools {

	/** At most this many partners per answer */
	const MAX_RESULTS = 10;

	/**
	 * @return bool Whether an AI gets the dealer tools: the locator is licensed, switched on and listing.
	 */
	public static function isAvailable() {
		return ConfigboxPartnerLocator::isEnabled();
	}

	/**
	 * A country as an AI may give it - an ISO code ("AT") or a name in the store's or the visitor's
	 * language ("Austria", "Österreich") - as its ISO code.
	 *
	 * @param string $country
	 * @return string ISO 3166-1 alpha-2, '' when it is no country this store knows
	 */
	public static function resolveCountry($country) {

		$country = trim((string) $country);

		if ($country === '') {
			return '';
		}

		$countries = ConfigboxCommerce2Territory::getCountries();

		if (strlen($country) === 2 && isset($countries[strtoupper($country)])) {
			return strtoupper($country);
		}

		$wanted = mb_strtolower($country);

		foreach ($countries as $code => $name) {
			if (mb_strtolower((string) $name) === $wanted) {
				return (string) $code;
			}
		}

		// The store's own (English) names, for a visitor writing in another language than the page's.
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `country_2_code` FROM `#__configbox_countries` WHERE LOWER(`country_name`) = :name OR UPPER(`country_3_code`) = :code3 LIMIT 1", array(
			'name' => $wanted,
			'code3' => strtoupper($country),
		));

		$code = strtoupper((string) $db->loadResult());

		if ($code !== '' || !class_exists('Locale')) {
			return $code;
		}

		// The name in one of the store's languages ("Österreich", "Autriche") - the visitor's own words.
		$plain = function($text) {
			$text = mb_strtolower(trim((string) $text));
			return class_exists('Normalizer') ? preg_replace('/\p{Mn}+/u', '', (string) Normalizer::normalize($text, Normalizer::FORM_D)) : $text;
		};

		$wantedPlain = $plain($country);

		foreach (KenedoLanguageHelper::getActiveLanguageTags() as $tag) {
			$locale = str_replace('-', '_', (string) $tag);
			foreach (array_keys($countries) as $candidate) {
				if ($plain(Locale::getDisplayRegion('-'.$candidate, $locale)) === $wantedPlain) {
					return (string) $candidate;
				}
			}
		}

		return '';
	}

	/**
	 * The partners nearest to a place.
	 *
	 * @param array $args country, postal_code, city, limit
	 * @param int $defaultLimit
	 * @return array origin, dealers, total, note - or error
	 */
	public static function find(array $args, $defaultLimit = 3) {

		$countryGiven = isset($args['country']) && is_scalar($args['country']) ? trim((string) $args['country']) : '';
		$postal = isset($args['postal_code']) && is_scalar($args['postal_code']) ? mb_substr(trim((string) $args['postal_code']), 0, 16) : '';
		$city = isset($args['city']) && is_scalar($args['city']) ? mb_substr(trim((string) $args['city']), 0, 100) : '';
		$limit = isset($args['limit']) ? max(1, min(self::MAX_RESULTS, (int) $args['limit'])) : $defaultLimit;

		$country = self::resolveCountry($countryGiven);

		if ($countryGiven !== '' && $country === '') {
			return array('error' => 'This store does not know the country "'.$countryGiven.'". Give it as a two-letter ISO code (AT, DE, US) or by its English name.');
		}

		if ($country === '' && $postal === '' && $city === '') {
			return array('error' => 'Say where: a country, and a postal code or a city in it if the person named one. Ask the person where they are if you do not know.');
		}

		$hit = ConfigboxRateLimitHelper::hit('locator_search');

		if (!$hit['allowed']) {
			return array('error' => 'Too many searches at once. Wait '.(int) $hit['retryAfter'].' seconds before searching again.');
		}

		$found = ConfigboxPartnerLocator::findNearest(array('country' => $country, 'postal' => $postal, 'city' => $city), $limit);

		$dealers = array();

		foreach ($found['partners'] as $partner) {
			$dealers[] = self::describe($partner, false);
		}

		$askedForPlace = ($postal !== '' || $city !== '');

		if (!$dealers) {
			$note = 'This store lists no sales partners at the moment. Tell the person, and point them to the store itself.';
		}
		elseif ($askedForPlace && !$found['origin']) {
			$note = 'The place could not be found on the map, so the partners are ranked by country instead (distanceKm is null). Say so, and ask for a postal code if the person wants the nearest one.';
		}
		elseif ($found['origin']) {
			$note = 'Nearest first. distanceKm is the straight-line distance, not the driving distance. inCountry=false means the partner neither sits in nor sells in that country - say so rather than presenting it as local.';
		}
		else {
			$note = 'No place more precise than the country was given, so the partners in or selling in that country come first, by name. Ask for a postal code or a city to rank them by distance.';
		}

		return array(
			'searchedFor' => array(
				'country' => $country,
				'postalCode' => $postal,
				'city' => $city,
			),
			'origin' => $found['origin'],
			'dealers' => $dealers,
			'totalListed' => (int) $found['total'],
			'note' => $note,
		);
	}

	/**
	 * One partner's public details.
	 *
	 * @param int $partnerId
	 * @return array dealer - or error
	 */
	public static function get($partnerId) {

		$partner = ((int) $partnerId > 0) ? ConfigboxPartnerLocator::getPublicPartner((int) $partnerId) : null;

		if (!$partner) {
			return array('error' => 'There is no sales partner '.(int) $partnerId.' on this store\'s dealer locator. Find one with the dealer search first and use the id it gives.');
		}

		return array('dealer' => self::describe($partner, true));
	}

	/**
	 * Sends a partner the person's message, as the locator page's contact form does.
	 *
	 * @param int $partnerId
	 * @param array $args name, email, phone, postal_code, message
	 * @param string $rateSubject Whose sending is counted ('' = the caller's address)
	 * @param string $via assistant (the shop's AI advisor) or agent (a customer's agent) - said in the partner's e-mail
	 * @return array sent, dealer, note - or sent=false with issues / error
	 */
	public static function contact($partnerId, array $args, $rateSubject = '', $via = 'assistant') {

		$partner = ((int) $partnerId > 0) ? ConfigboxPartnerLocator::getPublicPartner((int) $partnerId) : null;

		if (!$partner) {
			return array('sent' => false, 'error' => 'There is no sales partner '.(int) $partnerId.' on this store\'s dealer locator.');
		}

		if (!$partner['canContact']) {
			return array('sent' => false, 'error' => 'This sales partner cannot be sent a message through the store. Give the person its phone number or website instead.', 'dealer' => self::describe($partner, true));
		}

		$hit = ConfigboxRateLimitHelper::hit('locator_contact', $rateSubject);

		if (!$hit['allowed']) {
			return array('sent' => false, 'error' => 'Too many messages have been sent from here recently. The person can try again in about '.max(1, (int) ceil($hit['retryAfter'] / 60)).' minutes, or call the sales partner.');
		}

		$input = array();
		foreach (array('name' => 'name', 'email' => 'email', 'phone' => 'phone', 'postal' => 'postal_code', 'message' => 'message') as $field => $arg) {
			$input[$field] = isset($args[$arg]) && is_scalar($args[$arg]) ? (string) $args[$arg] : '';
		}

		try {
			ConfigboxPartnerLocator::sendMessage((int) $partnerId, $input, $via);
		}
		catch (KenedoValidationException $e) {

			$issues = array();
			$names = array('postal' => 'postal_code');

			foreach ($e->getIssues() as $issue) {
				$field = isset($issue['field']) ? (string) $issue['field'] : '';
				if ($field === '') {
					continue;
				}
				$issues[] = array('field' => isset($names[$field]) ? $names[$field] : $field, 'message' => isset($issue['message']) ? (string) $issue['message'] : '');
			}

			return array('sent' => false, 'error' => $e->getMessage(), 'issues' => $issues);
		}

		return array(
			'sent' => true,
			'dealer' => array('id' => $partner['id'], 'name' => $partner['name']),
			'note' => 'The message went to the sales partner\'s team by e-mail. They answer the person directly at the e-mail address given - not through this conversation.',
		);
	}

	/**
	 * A partner as an AI gets it.
	 *
	 * @param array $partner ConfigboxPartnerLocator::getPublicPartners() record (with distanceKm, inCountry from findNearest)
	 * @param bool $full With the countries it sells in and its logo
	 * @return array
	 */
	public static function describe(array $partner, $full) {

		$lines = array();
		if ($partner['street'] !== '') {
			$lines[] = $partner['street'];
		}
		$lines[] = trim($partner['postal'].' '.$partner['city']);
		if ($partner['region'] !== '') {
			$lines[] = $partner['region'];
		}
		$lines[] = $partner['countryName'];

		$out = array(
			'id' => (int) $partner['id'],
			'name' => (string) $partner['name'],
			'address' => array(
				'street' => (string) $partner['street'],
				'postalCode' => (string) $partner['postal'],
				'city' => (string) $partner['city'],
				'region' => (string) $partner['region'],
				'countryCode' => (string) $partner['country'],
				'country' => (string) $partner['countryName'],
			),
			'addressText' => implode(', ', array_filter($lines, 'strlen')),
			'phone' => (string) $partner['phone'],
			'website' => (string) $partner['website'],
			'pageUrl' => ConfigboxPartnerLocator::getPartnerPageUrl((int) $partner['id']),
			'canContact' => (bool) $partner['canContact'],
		);

		if (array_key_exists('distanceKm', $partner)) {
			$out['distanceKm'] = ($partner['distanceKm'] === null) ? null : (float) $partner['distanceKm'];
			$out['inCountry'] = (bool) $partner['inCountry'];
		}

		if ($full) {
			$countries = ConfigboxCommerce2Territory::getCountries();
			$serves = array();
			foreach ($partner['serves'] as $code) {
				$serves[] = isset($countries[$code]) ? $countries[$code] : $code;
			}
			$out['sellsIn'] = $serves;
			$out['directionsUrl'] = ($partner['lat'] !== null) ? 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($partner['lat'].','.$partner['lng']) : '';
			$out['logoUrl'] = ($partner['logo'] !== '') ? ConfigboxStorefrontCatalogHelper::absoluteUrl($partner['logo']) : '';
		}

		return $out;
	}

	// ============================================================================================
	// The storefront MCP server
	// ============================================================================================

	/**
	 * The three storefront MCP tools, in ConfigboxStorefrontMcpHelper::getTools()' shape. Marked
	 * `dealer`: listed while the locator is on, run through runMcp().
	 *
	 * @return array[]
	 */
	public static function getMcpTools() {

		$read  = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_READ);
		$write = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_WRITE);

		$address = array(
			'type' => 'object',
			'properties' => array(
				'street' => array('type' => 'string'),
				'postalCode' => array('type' => 'string'),
				'city' => array('type' => 'string'),
				'region' => array('type' => 'string'),
				'countryCode' => array('type' => 'string', 'description' => 'ISO 3166-1 alpha-2.'),
				'country' => array('type' => 'string'),
			),
		);

		$dealer = array(
			'type' => 'object',
			'required' => array('id', 'name', 'address', 'addressText', 'phone', 'website', 'pageUrl', 'canContact'),
			'properties' => array(
				'id' => array('type' => 'integer', 'description' => 'For cbx_shop_get_dealer and cbx_shop_contact_dealer.'),
				'name' => array('type' => 'string'),
				'address' => $address,
				'addressText' => array('type' => 'string', 'description' => 'The address on one line, to show the person.'),
				'phone' => array('type' => 'string', 'description' => 'As the partner gave it; empty when none.'),
				'website' => array('type' => 'string', 'description' => 'Absolute; empty when none.'),
				'pageUrl' => array('type' => 'string', 'description' => 'The store\'s dealer locator with this partner\'s details open - map, directions and contact form. An absolute address to give the person.'),
				'canContact' => array('type' => 'boolean', 'description' => 'Whether cbx_shop_contact_dealer (and the contact form) can reach this partner.'),
				'distanceKm' => array('type' => array('number', 'null'), 'description' => 'Straight-line distance from the place searched; null when unknown.'),
				'inCountry' => array('type' => 'boolean', 'description' => 'The partner sits in, or sells in, the country searched.'),
				'sellsIn' => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'The countries it sells in besides its own (where the store assigns sales territories).'),
				'directionsUrl' => array('type' => 'string', 'description' => 'Route planner to the partner; empty when it has no pin.'),
				'logoUrl' => array('type' => 'string', 'description' => 'Its logo, absolute; empty when none.'),
			),
		);

		return array(

			'cbx_shop_find_dealers' => array(
				'summary' => 'Find the store\'s sales partners (dealers, resellers, local partners) nearest to a place - for when the person wants to buy locally, see products in person, get advice or installation near them, or asks "who sells this near me?". Give the country and, when the person named one, a postal code or a city; the partners come nearest first, each with address, phone, website, the distance, whether it sits or sells in that country, and `pageUrl` - the store\'s dealer locator with that partner open (map, directions, contact form), to give the person. Read-only; works for the public tier. Only offered while the store runs its dealer locator.',
				'scope' => $read,
				'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
				'dealer' => true,
				'schema' => array(
					'type' => 'object',
					'properties' => array(
						'country' => array('type' => 'string', 'maxLength' => 64, 'description' => 'The country: an ISO code (AT, DE, US) or its English name.'),
						'postal_code' => array('type' => 'string', 'maxLength' => 16, 'description' => 'Optional. A postal code in that country - the most precise way to find the nearest partner.'),
						'city' => array('type' => 'string', 'maxLength' => 100, 'description' => 'Optional. A city or town, when no postal code is known.'),
						'limit' => array('type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_RESULTS, 'description' => 'How many partners at most. Defaults to 3.'),
					),
				),
				'outputSchema' => array(
					'type' => 'object',
					'required' => array('dealers', 'totalListed', 'note'),
					'properties' => array(
						'searchedFor' => array('type' => 'object', 'properties' => array('country' => array('type' => 'string'), 'postalCode' => array('type' => 'string'), 'city' => array('type' => 'string'))),
						'origin' => array(
							'type' => array('object', 'null'),
							'description' => 'Where the place was found on the map; null when it could not be (the partners are then ranked by country).',
							'properties' => array('lat' => array('type' => 'number'), 'lng' => array('type' => 'number'), 'country' => array('type' => 'string'), 'postalCode' => array('type' => 'string'), 'place' => array('type' => 'string')),
						),
						'dealers' => array('type' => 'array', 'items' => $dealer),
						'totalListed' => array('type' => 'integer', 'description' => 'How many partners the store lists in all.'),
						'note' => array('type' => 'string', 'description' => 'How to read the ranking.'),
					),
				),
			),

			'cbx_shop_get_dealer' => array(
				'summary' => 'One sales partner\'s details, by the id cbx_shop_find_dealers gave: address, phone, website, the countries it sells in, a route planner link, its logo, and `pageUrl` - the store\'s dealer locator with its details open. Everything needed to tell the person how to reach it. Partners are contacted through the store, never at an employee\'s address - with cbx_shop_contact_dealer when `canContact` is true. Read-only; works for the public tier.',
				'scope' => $read,
				'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
				'dealer' => true,
				'schema' => array(
					'type' => 'object',
					'properties' => array(
						'dealer_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'The partner\'s id from cbx_shop_find_dealers.'),
					),
					'required' => array('dealer_id'),
				),
				'outputSchema' => array(
					'type' => 'object',
					'required' => array('dealer'),
					'properties' => array(
						'dealer' => $dealer,
					),
				),
			),

			'cbx_shop_contact_dealer' => array(
				'summary' => 'Send a sales partner a message from the person you act for - the dealer locator\'s contact form. It is e-mailed to the partner\'s team, who answer the person directly at the e-mail address given; it is not a quote or an order and binds nobody. ONLY when the person asked you to get in touch, and only with what THEY want said: show them the message and the name and e-mail address it goes out with, and send after they agreed. The e-mail address must be the person\'s own (cbx_shop_get_account has it). Needs a token bound to a customer; partners whose `canContact` is false cannot be reached this way - give their phone or website instead.',
				'scope' => $write,
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true),
				'dealer' => true,
				'schema' => array(
					'type' => 'object',
					'properties' => array(
						'dealer_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'The partner\'s id from cbx_shop_find_dealers.'),
						'name' => array('type' => 'string', 'maxLength' => 200, 'description' => 'The person\'s name, as the partner should address them.'),
						'email' => array('type' => 'string', 'maxLength' => 254, 'description' => 'The person\'s own e-mail address - where the partner answers.'),
						'phone' => array('type' => 'string', 'maxLength' => 64, 'description' => 'Optional. A phone number, if the person wants a call back.'),
						'postal_code' => array('type' => 'string', 'maxLength' => 32, 'description' => 'Optional. The person\'s postal code - helps the partner plan a visit or delivery.'),
						'message' => array('type' => 'string', 'minLength' => ConfigboxPartnerLocator::MESSAGE_MIN, 'maxLength' => ConfigboxPartnerLocator::MESSAGE_MAX, 'description' => 'What the person wants - which product, roughly how many, by when, a configuration they made. In the person\'s words and language.'),
					),
					'required' => array('dealer_id', 'name', 'email', 'message'),
				),
				'outputSchema' => array(
					'type' => 'object',
					'required' => array('sent'),
					'properties' => array(
						'sent' => array('type' => 'boolean'),
						'dealer' => array('type' => 'object', 'properties' => array('id' => array('type' => 'integer'), 'name' => array('type' => 'string'))),
						'error' => array('type' => 'string', 'description' => 'Why it was not sent.'),
						'issues' => array('type' => 'array', 'description' => 'What to correct, per field.', 'items' => array('type' => 'object', 'properties' => array('field' => array('type' => 'string'), 'message' => array('type' => 'string')))),
						'note' => array('type' => 'string'),
					),
				),
			),

		);
	}

	/**
	 * Runs one of getMcpTools().
	 *
	 * @param string $name
	 * @param array $args
	 * @param int $userId The customer the connection is bound to; 0 for the public tier
	 * @return array
	 * @throws Exception when the locator is off, or a public connection tries to send a message
	 */
	public static function runMcp($name, array $args, $userId) {

		if (!self::isAvailable()) {
			throw new Exception('"'.$name.'" is not available: this store does not run a dealer locator.');
		}

		switch ($name) {

			case 'cbx_shop_find_dealers':
				$result = self::find($args, 3);
				break;

			case 'cbx_shop_get_dealer':
				$result = self::get(isset($args['dealer_id']) ? (int) $args['dealer_id'] : 0);
				break;

			case 'cbx_shop_contact_dealer':

				if (!$userId) {
					throw new Exception('"'.$name.'" sends a message in a person\'s name, which needs a connection bound to that customer. This connection is the anonymous public tier: give the person the partner\'s `pageUrl` (its contact form), phone or website instead.');
				}

				$result = self::contact(isset($args['dealer_id']) ? (int) $args['dealer_id'] : 0, $args, 'customer:'.(int) $userId, 'agent');

				// Refused with something to correct: a result the agent can act on, not a failure.
				return $result;

			default:
				throw new Exception('Unknown dealer tool "'.$name.'".');
		}

		if (isset($result['error'])) {
			throw new Exception($result['error']);
		}

		return $result;
	}

}
