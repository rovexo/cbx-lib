<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Phone numbers: one text per number, country code first - "+43 1 555 0116".
 *
 * That text is what every column, API field, e-mail, PDF and export has. The form field
 * (renderField(), assets/javascript/phonefield.js) shows it as a country code to choose and the number, and
 * posts the one text under the field's name. normalize() is the one place that decides how a number is
 * written; every way in runs through it: the admin forms (the property type `phone`), the storefront's
 * forms, the API and the agent tools, and the migration of what was there before (ConfigboxPhoneUpgradeHelper).
 *
 * Nothing is ever refused or lost here: what is no number, and what stands behind one, stays as it was typed.
 */
class ConfigboxPhoneHelper {

	/** E.164: no number has more digits than this, country code included. */
	const MAX_DIGITS = 15;

	/** Fewer digits than this after the country code are no number. */
	const MIN_NATIONAL_DIGITS = 4;

	/** @var array[]|null ISO country => array(calling code, trunk prefix, length, prefix for abroad, main, longest) */
	protected static $countries = null;

	/** @var string[]|null calling code => ISO code of its main country */
	protected static $mainCountries = null;

	/** @var string|null */
	protected static $storeCountry = null;

	/** @return array[] see helpers/phonecountries.php */
	public static function getCountries() {
		if (static::$countries === null) {
			static::$countries = require(__DIR__.'/phonecountries.php');
		}
		return static::$countries;
	}

	/**
	 * A phone number the way it is stored: "+", country code, space, number in the groups it was typed in.
	 * Slashes, hyphens, dots and brackets become spaces; the 0 dialled within a country goes.
	 *
	 * A number without its country code gets the code of $countryCode. What stands behind the number stays as
	 * it was typed: an extension, a note, a second number ("+43 1 5550127 ext. 12"). Without a country to go
	 * by, and where there is no number in it ("n/a"), the text comes back unchanged.
	 *
	 * normalize(normalize($x)) is normalize($x). NULL stays NULL.
	 *
	 * @param string|null $value
	 * @param string|null $countryCode ISO 3166-1 alpha-2: the country of the person or address the number belongs to
	 * @return string|null
	 */
	public static function normalize($value, $countryCode = null) {

		if ($value === null) {
			return null;
		}

		$original = (string) $value;
		$parts = static::parse($original, $countryCode);

		return ($parts === null) ? $original : '+'.$parts['dial'].' '.$parts['national'].$parts['rest'];
	}

	/**
	 * Whether a text has a phone number whose country is not known: no country code in it.
	 *
	 * @param string|null $value
	 * @return bool
	 */
	public static function needsCountryCode($value) {
		return static::parse((string) $value) === null && static::parse((string) $value, 'AT') !== null;
	}

	/**
	 * The number alone, for a system that takes nothing else (Magento refuses an address whose phone number has
	 * letters in it): without the extension or note behind it.
	 *
	 * @param string|null $value
	 * @return string '' when there is no number in it
	 */
	public static function getPlainNumber($value) {

		$parts = static::parse((string) $value);

		if ($parts !== null) {
			return '+'.$parts['dial'].' '.$parts['national'];
		}

		list($run) = static::splitText(static::cleanText($value));

		return $run;
	}

	/**
	 * @param string $value
	 * @param string|null $countryCode
	 * @return array|null dial (without +), national (in groups), rest (what stands behind the number, as it was
	 *                    typed), assumed (true: the text has no "+" or "00", the country code comes from
	 *                    $countryCode) - null when there is no number, or no country to go by
	 */
	public static function parse($value, $countryCode = null) {

		list($text, $rest) = static::splitText(static::cleanText($value));

		// A date is no number
		if ($text === '' || preg_match('/^\d{1,2}\.\d{1,2}\.(\d{2}|\d{4})$/', $text)) {
			return null;
		}

		$countries = static::getCountries();
		$country = strtoupper(trim((string) $countryCode));
		$country = isset($countries[$country]) ? $country : '';

		$international = false;
		if (preg_match('/^\(?\+/', $text)) {
			$international = true;
			$text = preg_replace('/^\(?\+/', '', $text);
		}
		else {
			$abroad = ($country !== '') ? $countries[$country][3] : '00';
			foreach (array_unique(array($abroad, ($abroad === '-') ? '-' : '00')) as $prefix) {
				if ($prefix !== '-' && strpos($text, $prefix) === 0) {
					$international = true;
					$text = substr($text, strlen($prefix));
					break;
				}
			}
		}

		if ($international) {
			$dial = static::readDialCode((string) preg_replace('/\D/', '', $text));
			if ($dial === '') {
				return null;
			}
			$text = static::dropDigits($text, strlen($dial));
			// Countries that share a calling code dial alike
			$main = static::getMainCountries();
			$country = ($country !== '' && $countries[$country][0] === $dial) ? $country : $main[$dial];
		}
		else {
			if ($country === '') {
				return null;
			}
			$dial = $countries[$country][0];
			if (static::startsWithOwnCode($text, $countries[$country])) {
				$text = static::dropDigits($text, strlen($dial));
			}
		}

		// "+49 (0)30 ...": the bracket says itself that it is left out from abroad
		$text = (string) preg_replace('~^([\s)\-./]*)\(\s*0\s*\)~', '$1 ', $text);

		list(, $trunk, $length) = $countries[$country];
		list($text, $second) = static::cutSecondNumber($text, $trunk);
		$digits = (string) preg_replace('/\D/', '', $text);

		if ($trunk !== '' && strpos($digits, $trunk) === 0 && ($length === 0 || strlen($digits) === strlen($trunk) + $length)) {
			$text = static::dropDigits($text, strlen($trunk));
			$digits = substr($digits, strlen($trunk));
			// Another one behind it (a carrier's code, 00 where that is not certain): no number to read, and
			// saving it again would take the next digit away.
			if (strpos($digits, $trunk) === 0 && $length === 0) {
				return null;
			}
		}

		if (strlen($digits) < static::MIN_NATIONAL_DIGITS || strlen($dial.$digits) > static::MAX_DIGITS || trim($digits, '0') === '') {
			return null;
		}

		$rest = rtrim($second.$rest);

		return array(
			'dial'     => $dial,
			'national' => trim((string) preg_replace('/\D+/', ' ', $text)),
			'rest'     => preg_match('~^[\s.\-/(),;:]*$~', $rest) ? '' : $rest,
			'assumed'  => !$international,
		);
	}

	/** Non-breaking and other wide spaces, the typographic dashes, the full-width plus as plain characters. */
	protected static function cleanText($value) {
		$text = preg_replace(array('/[\x{00A0}\x{2000}-\x{200B}\x{202F}\x{3000}]/u', '/[\x{2010}-\x{2015}\x{2212}]/u', '/\x{FF0B}/u'), array(' ', '-', '+'), (string) $value);
		return trim((string) $text);
	}

	/**
	 * The first number in a text, and what stands around it. A "Tel.:" before the number goes; a name or note
	 * before it is put behind it - the country code comes first.
	 *
	 * @param string $text
	 * @return string[] the number from its first to its last character ('' for none), the rest
	 */
	protected static function splitText($text) {

		$text = (string) preg_replace('/^(?:tel(?:efon|ephone)?|phone|fon|mobile?|mobil|handy|cell|fax|[tmf](?=[.:]))(?![a-z])[.:\s]*/i', '', $text);
		$before = '';

		if (!preg_match('~^\(?\+?[0-9 ()\-./]*~', $text, $match) || !preg_match('/\d/', $match[0])) {
			// Within a text only what is clearly a number: with +, or with the 0 that is dialled first
			if (!preg_match('~(?<=[\s:,;)])\(?(?:\+ ?[1-9]|0)[0-9 ()\-./]{5,}~', $text, $match, PREG_OFFSET_CAPTURE) || preg_match_all('/\d/', $match[0][0]) < 7) {
				return array('', $text);
			}
			$before = ' '.trim(substr($text, 0, $match[0][1]));
			$text = substr($text, $match[0][1]);
			$match = array($match[0][0]);
		}

		$number = (string) preg_replace('/\D+$/', '', $match[0]);

		return array($number, rtrim(substr($text, strlen($number))).$before);
	}

	/**
	 * Whether a number typed without "+" or "00" starts with its country's calling code all the same:
	 * "43 1 5550116" in Austria.
	 *
	 * @param string $text
	 * @param array  $country a row of getCountries()
	 * @return bool
	 */
	protected static function startsWithOwnCode($text, array $country) {

		list($dial, $trunk, $length, , , $longest) = $country;
		list($first) = static::cutSecondNumber($text, '');
		$digits = (string) preg_replace('/\D/', '', $first);

		if (strpos($digits, $dial) !== 0 || ($trunk !== '' && strpos($digits, $trunk) === 0) || strlen($digits) - strlen($dial) < static::MIN_NATIONAL_DIGITS) {
			return false;
		}

		// Where an area code can start with the same digits, the length says which one it is
		if ($length > 0) {
			return strlen($digits) !== $length;
		}

		return $trunk !== '' || strlen($digits) > min(10, $longest);
	}

	/**
	 * "5550127 / 0664 1234567", "5550140/41": from the slash on it is another number (or the end of one). A slash
	 * after an area code ("0664/1234567") only groups the digits.
	 *
	 * @param string $text  a number without its country code
	 * @param string $trunk the country's trunk prefix, which it may still have
	 * @return string[] the number, the rest from the space before the separator on
	 */
	protected static function cutSecondNumber($text, $trunk) {

		$enough = 7 + (($trunk !== '' && strpos((string) preg_replace('/\D/', '', $text), $trunk) === 0) ? strlen($trunk) : 0);

		if (preg_match_all('~\s*/| +- +(?=(?:\D*\d){6})~', $text, $matches, PREG_OFFSET_CAPTURE)) {
			foreach ($matches[0] as $match) {
				$before = substr($text, 0, $match[1]);
				if (preg_match_all('/\d/', $before) >= $enough) {
					return array($before, substr($text, $match[1]));
				}
			}
		}

		return array($text, '');
	}

	/**
	 * The calling code at the start of a number's digits. No code is the beginning of another one, so there
	 * is one answer or none.
	 *
	 * @param string $digits
	 * @return string '' when they start with none
	 */
	protected static function readDialCode($digits) {
		$main = static::getMainCountries();
		for ($length = 1; $length <= 3; $length++) {
			$start = substr($digits, 0, $length);
			if (strlen($start) === $length && isset($main[$start])) {
				return $start;
			}
		}
		return '';
	}

	/** @return string[] calling code => ISO code of the country that comes first for it */
	protected static function getMainCountries() {
		if (static::$mainCountries === null) {
			static::$mainCountries = array();
			foreach (static::getCountries() as $iso => $row) {
				if ($row[4]) {
					static::$mainCountries[$row[0]] = $iso;
				}
			}
		}
		return static::$mainCountries;
	}

	/** Takes the first $count digits off, with whatever stands before and between them. */
	protected static function dropDigits($text, $count) {
		return (string) preg_replace('/^(?:\D*\d){'.(int) $count.'}/', '', $text);
	}

	/**
	 * The store's country: what a number without an address of its own goes by.
	 *
	 * @return string ISO code, '' when the store has none
	 */
	public static function getStoreCountryCode() {
		if (static::$storeCountry === null) {
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT c.`country_2_code` FROM `#__configbox_shopdata` AS s INNER JOIN `#__configbox_countries` AS c ON c.`id` = s.`country_id` ORDER BY s.`id` LIMIT 1");
			static::$storeCountry = strtoupper((string) $db->loadResult());
		}
		return static::$storeCountry;
	}

	/**
	 * The form field: one frame with the country code to choose and the number. It posts one text under
	 * $name. Without the page's script it is a plain phone input that takes the whole number.
	 *
	 * The markup is the template of the view `phonefield`, which a store overrides like any other.
	 *
	 * @param string $name
	 * @param string|null $value
	 * @param array $options
	 *   id            of the number's input, which a <label for> names (default: $name)
	 *   country       ISO code preselected for a number without one (default: the store's country)
	 *   countryField  name of the form's country select the preselection follows (values: ISO codes or ids)
	 *   autocomplete  the section before the tokens: 'billing', 'shipping', or 'off'
	 *   required      bool
	 *   class         more classes for the frame
	 *   attributes    more attributes of the number's input, name => value
	 * @return string HTML
	 */
	public static function renderField($name, $value, array $options = array()) {

		/** @var ConfigboxViewPhonefield $view */
		$view = KenedoView::getView('ConfigboxViewPhonefield');
		return trim($view->setField($name, $value, $options)->getViewOutput('default'));
	}

	/**
	 * The country a person's number belongs to where its own address says none: their default addresses, the
	 * others in the address book, their company, their shop account, their latest order or quote.
	 *
	 * @param int $partyId
	 * @return string ISO code, '' when none is known
	 */
	public static function getPartyCountryCode($partyId) {

		$id = (int) $partyId;

		$country = static::getFirstCountry(array(
			"SELECT a.`country_code` FROM `#__cbx_address` AS a INNER JOIN `#__cbx_party` AS p ON p.`id` = a.`party_id` WHERE a.`party_id` = ".$id." AND a.`country_code` <> ''
				ORDER BY (a.`id` <=> p.`default_billing_address_id`) DESC, (a.`id` <=> p.`default_shipping_address_id`) DESC, a.`id` DESC LIMIT 1",
			"SELECT `country_code` FROM `#__cbx_company` WHERE `party_id` = ".$id." AND `country_code` <> '' LIMIT 1",
			"SELECT c.`country_2_code` FROM `#__cbx_party` AS p INNER JOIN `#__configbox_users` AS u ON u.`platform_user_id` = p.`platform_user_id`
				INNER JOIN `#__configbox_countries` AS c ON c.`id` = COALESCE(NULLIF(u.`billing_country_id`, 0), u.`shipping_country_id`) WHERE p.`id` = ".$id." AND p.`platform_user_id` > 0 ORDER BY u.`id` DESC LIMIT 1",
		));

		if ($country !== '') {
			return $country;
		}

		$latest = '';
		foreach (array('#__cbx_order', '#__cbx_quote') as $table) {
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `created_at`, `billing_address_snapshot`, `shipping_address_snapshot` FROM `".$table."` WHERE `customer_party_id` = ".$id." ORDER BY `id` DESC LIMIT 5");
			foreach ((array) $db->loadObjectList() as $document) {
				foreach (array($document->billing_address_snapshot, $document->shipping_address_snapshot) as $snapshot) {
					$address = json_decode((string) $snapshot, true);
					if (!empty($address['country_code']) && ($country === '' || $document->created_at > $latest)) {
						$country = strtoupper($address['country_code']);
						$latest = $document->created_at;
					}
				}
			}
		}

		return $country;
	}

	/**
	 * The same for a customer account (#__configbox_users): its other address, the person's records in the
	 * address book (getPartyCountryCode()), the latest order of the classic checkout.
	 *
	 * @param int $userId
	 * @return string ISO code, '' when none is known
	 */
	public static function getUserCountryCode($userId) {

		$id = (int) $userId;
		$db = KenedoPlatform::getDb();

		$country = static::getFirstCountry(array(
			"SELECT c.`country_2_code` FROM `#__configbox_users` AS u INNER JOIN `#__configbox_countries` AS c ON c.`id` = COALESCE(NULLIF(u.`billing_country_id`, 0), u.`shipping_country_id`) WHERE u.`id` = ".$id,
		));

		if ($country === '') {
			$db->setQuery("SELECT p.`id` FROM `#__configbox_users` AS u INNER JOIN `#__cbx_party` AS p ON p.`platform_user_id` = u.`platform_user_id` WHERE u.`id` = ".$id." AND u.`platform_user_id` > 0 LIMIT 1");
			$partyId = (int) $db->loadResult();
			$country = $partyId ? static::getPartyCountryCode($partyId) : '';
		}

		return ($country !== '') ? $country : static::getFirstCountry(array(
			"SELECT c.`country_2_code` FROM `#__cbcheckout_order_records` AS r INNER JOIN `#__cbcheckout_order_users` AS o ON o.`order_id` = r.`id`
				INNER JOIN `#__configbox_countries` AS c ON c.`id` = COALESCE(NULLIF(o.`billing_country_id`, 0), o.`shipping_country_id`) WHERE r.`user_id` = ".$id." ORDER BY r.`id` DESC LIMIT 1",
		));
	}

	/** @param string[] $queries @return string the first ISO code one of them finds */
	protected static function getFirstCountry(array $queries) {
		$db = KenedoPlatform::getDb();
		foreach ($queries as $query) {
			$db->setQuery($query);
			$country = strtoupper(trim((string) $db->loadResult()));
			if ($country !== '') {
				return $country;
			}
		}
		return '';
	}

	/** @return string[] country id => ISO code */
	public static function getCountryIds() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `country_2_code` FROM `#__configbox_countries` WHERE `published` = '1'");
		$ids = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$ids[(int) $row->id] = $row->country_2_code;
		}
		return $ids;
	}

}
