<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxTaxExemption - customers who do not pay tax: a resale certificate, a government or charity exemption, a
 * diplomatic mission ...
 *
 * An exemption (#__cbx_tax_exemption, model ConfigboxModelTaxExemptions) belongs to one customer or to a customer
 * group, and is set by the store only. It names the certificate (number, type, reason, issuing state or province),
 * when it is valid (from / until) and its scope:
 *   scope_taxes      all       - no tax at all: treatment kind `customer_exempt`
 *                    secondary - only the second tax of a rate (PST, QST ...): the first is charged
 *   scope_countries  ISO codes, comma-separated - empty for every country
 *   scope_states     state / province codes (US-CA, CA-BC) - empty for every state of those countries
 *
 * A customer's own exemption comes before their group's. An exemption that is not published, not valid yet or expired
 * does nothing; the dashboard lists those that expire within EXPIRY_WARN_DAYS days and those that expired lately.
 *
 * Applied in ConfigboxTaxTreatment (forCustomer(); Commerce documents through Commerce2FreezeService::
 * documentTreatment()); a document keeps the exemption it was made with (tax_exemption_id, tax_exemption_ref) and
 * prints the certificate number in its note.
 *
 * Event: onConfigboxFindTaxExemption(&$exemption, $customerId, $groupId, $place) - a store decides otherwise ($exemption
 * an object as describe() returns it, or null).
 */
class ConfigboxTaxExemption {

	const SCOPE_ALL = 'all';
	const SCOPE_SECONDARY = 'secondary';

	const EXPIRY_WARN_DAYS = 30;

	/** @var array memo */
	protected static $memo = array();

	/**
	 * @return bool Whether exemptions apply (the switch "Tax-exempt customers", Settings, Legal and tax). Off: tax is
	 *              charged to everybody, the records are kept, the screen and the fields are hidden.
	 */
	public static function isEnabled() {
		return ConfigboxComplianceRules::isFeatureOn('tax_exemptions');
	}

	/**
	 * @return string[] the types with their labels
	 */
	public static function getTypeChoices() {
		$choices = array(
			'resale'        => KText::_('TAX_EXEMPTION_TYPE_RESALE', 'Resale'),
			'government'    => KText::_('TAX_EXEMPTION_TYPE_GOVERNMENT', 'Government'),
			'nonprofit'     => KText::_('TAX_EXEMPTION_TYPE_NONPROFIT', 'Charity or non-profit organisation'),
			'diplomatic'    => KText::_('TAX_EXEMPTION_TYPE_DIPLOMATIC', 'Diplomatic mission or international organisation'),
			'manufacturing' => KText::_('TAX_EXEMPTION_TYPE_MANUFACTURING', 'Manufacturing or production use'),
			'agricultural'  => KText::_('TAX_EXEMPTION_TYPE_AGRICULTURAL', 'Agricultural use'),
			'other'         => KText::_('TAX_EXEMPTION_TYPE_OTHER', 'Other'),
		);
		KenedoObserver::triggerEvent('onConfigboxGetTaxExemptionTypes', array(&$choices));
		return $choices;
	}

	/**
	 * @return string[]
	 */
	public static function getScopeChoices() {
		return array(
			self::SCOPE_ALL       => KText::_('TAX_EXEMPTION_SCOPE_ALL', 'All taxes'),
			self::SCOPE_SECONDARY => KText::_('TAX_EXEMPTION_SCOPE_SECONDARY', 'Only the second tax (e.g. PST, QST)'),
		);
	}

	/**
	 * The exemption that applies to a customer for a delivery place today.
	 *
	 * @param int    $customerId   #__configbox_users id, 0 for none
	 * @param int    $groupId      #__configbox_groups id, 0 for none
	 * @param string $countryCode  delivery country (ISO)
	 * @param int    $stateId      delivery state (#__configbox_states), 0 if not known
	 * @param string $date         Y-m-d, today if empty
	 * @return object|null see describe()
	 */
	public static function find($customerId, $groupId, $countryCode, $stateId = 0, $date = '') {

		$customerId = (int) $customerId;
		$groupId = (int) $groupId;

		if (($customerId === 0 && $groupId === 0) || !ConfigboxUpdateHelper::tableExists('#__cbx_tax_exemption')) {
			return null;
		}

		// Switched off (Settings, Legal and tax: "Tax-exempt customers"): no exemption applies - they stay on file
		if (!self::isEnabled()) {
			return null;
		}

		$date = ($date !== '') ? substr((string) $date, 0, 10) : gmdate('Y-m-d');
		$countryCode = strtoupper((string) $countryCode);
		$stateCode = $stateId ? self::stateCode((int) $stateId) : '';
		$key = implode('|', array($customerId, $groupId, $countryCode, $stateCode, $date));

		if (array_key_exists($key, self::$memo)) {
			return self::$memo[$key];
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_tax_exemption`
			WHERE `published` = 1 AND (`customer_id` = :customer OR `group_id` = :grp)
			AND (`valid_from` IS NULL OR `valid_from` <= :fromDate) AND (`expires_on` IS NULL OR `expires_on` >= :untilDate)
			ORDER BY (`customer_id` IS NULL) ASC, `id` ASC",
			array('customer' => $customerId ?: -1, 'grp' => $groupId ?: -1, 'fromDate' => $date, 'untilDate' => $date));

		$found = null;
		foreach ((array) $db->loadObjectList() as $row) {
			if (self::coversPlace($row, $countryCode, $stateCode)) {
				$found = self::describe($row);
				break;
			}
		}

		$place = (object) array('countryCode' => $countryCode, 'stateCode' => $stateCode, 'date' => $date);
		KenedoObserver::triggerEvent('onConfigboxFindTaxExemption', array(&$found, $customerId, $groupId, $place));

		return self::$memo[$key] = $found;
	}

	/**
	 * The customer record (#__configbox_users) and group of a Commerce party: its own login's, else - for a person who
	 * buys for a company - the company's.
	 *
	 * @param int $partyId
	 * @return int[] {customerId, groupId}
	 */
	public static function customerOfParty($partyId) {

		$partyId = (int) $partyId;
		if ($partyId === 0) {
			return array('customerId' => 0, 'groupId' => 0);
		}

		$db = KenedoPlatform::getDb();
		$membership = ConfigboxCommerce2Mandate::getMembership($partyId);
		foreach (array_filter(array($partyId, $membership ? (int) $membership->to_party_id : 0)) as $id) {
			$db->setPreparedQuery("SELECT u.`id`, u.`group_id` FROM `#__cbx_party` AS p
				JOIN `#__configbox_users` AS u ON u.`platform_user_id` = p.`platform_user_id` AND u.`is_temporary` = 0
				WHERE p.`id` = :id AND p.`platform_user_id` IS NOT NULL AND p.`platform_user_id` <> 0 ORDER BY u.`id` LIMIT 1", array('id' => $id));
			$row = $db->loadObject();
			if ($row) {
				return array('customerId' => (int) $row->id, 'groupId' => (int) $row->group_id);
			}
		}

		return array('customerId' => 0, 'groupId' => 0);
	}

	/**
	 * An exemption by id, as describe() gives it (for a document that names one).
	 *
	 * @param int $id
	 * @return object|null
	 */
	public static function get($id) {
		if (!(int) $id || !ConfigboxUpdateHelper::tableExists('#__cbx_tax_exemption')) {
			return null;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_tax_exemption` WHERE `id` = :id", array('id' => (int) $id));
		$row = $db->loadObject();
		return $row ? self::describe($row) : null;
	}

	/**
	 * @param object $row a #__cbx_tax_exemption row
	 * @return object {id, certificateNumber, type, typeLabel, reason, region, validFrom, expiresOn, scopeTaxes, note
	 *                (the line documents print)}
	 */
	public static function describe($row) {
		$types = self::getTypeChoices();
		$out = new stdClass();
		$out->id = (int) $row->id;
		$out->certificateNumber = (string) $row->certificate_number;
		$out->type = (string) $row->exemption_type;
		$out->typeLabel = isset($types[$out->type]) ? $types[$out->type] : $out->type;
		$out->reason = (string) $row->reason;
		$out->region = (string) $row->issuing_region;
		$out->validFrom = $row->valid_from ? (string) $row->valid_from : null;
		$out->expiresOn = $row->expires_on ? (string) $row->expires_on : null;
		$out->scopeTaxes = ($row->scope_taxes === self::SCOPE_SECONDARY) ? self::SCOPE_SECONDARY : self::SCOPE_ALL;
		$out->note = self::noteFor($out->certificateNumber, $out->typeLabel, $out->region, $out->scopeTaxes);
		return $out;
	}

	/**
	 * The line a document prints for an exempt sale.
	 *
	 * @param string $certificate
	 * @param string $typeLabel
	 * @param string $region
	 * @param string $scope
	 * @return string
	 */
	public static function noteFor($certificate, $typeLabel, $region, $scope = self::SCOPE_ALL) {
		$details = trim($typeLabel.(($region !== '') ? ', '.$region : ''));
		if ($scope === self::SCOPE_SECONDARY) {
			$text = KText::_('TAX_EXEMPTION_NOTE_SECONDARY', 'Exempt from the second tax - exemption certificate %s (%s).');
		}
		else {
			$text = KText::_('TAX_EXEMPTION_NOTE_ALL', 'Tax-exempt sale - exemption certificate %s (%s).');
		}
		return sprintf($text, $certificate, $details);
	}

	/**
	 * Exemptions that expire within EXPIRY_WARN_DAYS days, or expired in the last 30 (published ones only).
	 *
	 * @return object[] id, certificate_number, expires_on, customer / group name, expired (bool)
	 */
	public static function getExpiring() {

		if (!ConfigboxUpdateHelper::tableExists('#__cbx_tax_exemption') || !self::isEnabled()) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT e.`id`, e.`certificate_number`, e.`expires_on`, e.`customer_id`, e.`group_id`,
				TRIM(CONCAT(IFNULL(u.`billing_company_name`, ''), ' ', IFNULL(u.`billing_first_name`, ''), ' ', IFNULL(u.`billing_last_name`, ''))) AS `customer_name`, g.`title` AS `group_name`
			FROM `#__cbx_tax_exemption` AS e
			LEFT JOIN `#__configbox_users` AS u ON u.`id` = e.`customer_id`
			LEFT JOIN `#__configbox_groups` AS g ON g.`id` = e.`group_id`
			WHERE e.`published` = 1 AND e.`expires_on` IS NOT NULL AND e.`expires_on` <= :until AND e.`expires_on` >= :since
			ORDER BY e.`expires_on`",
			array('until' => gmdate('Y-m-d', strtotime('+'.self::EXPIRY_WARN_DAYS.' days')), 'since' => gmdate('Y-m-d', strtotime('-30 days'))));

		$rows = (array) $db->loadObjectList();
		foreach ($rows as $row) {
			$row->expired = ($row->expires_on < gmdate('Y-m-d'));
		}
		return $rows;
	}

	/**
	 * Forget what find() remembered (after an exemption changed in this request).
	 */
	public static function forget() {
		self::$memo = array();
		ConfigboxPrices::forgetTaxRates();
	}

	protected static function coversPlace($row, $countryCode, $stateCode) {

		$countries = self::codeList($row->scope_countries);
		if ($countries && !in_array($countryCode, $countries, true)) {
			return false;
		}

		$states = self::codeList($row->scope_states);
		if ($states) {
			if ($stateCode === '') {
				return false;
			}
			$bare = (strpos($stateCode, '-') !== false) ? substr($stateCode, strpos($stateCode, '-') + 1) : $stateCode;
			foreach ($states as $state) {
				if ($state === $stateCode || $state === $countryCode.'-'.$bare) {
					return true;
				}
			}
			return false;
		}

		return true;
	}

	/**
	 * @param string|null $list "US, CA" or "US-CA;CA-BC"
	 * @return string[]
	 */
	public static function codeList($list) {
		$codes = preg_split('/[\s,;]+/', strtoupper(trim((string) $list)));
		return array_values(array_filter($codes, 'strlen'));
	}

	protected static function stateCode($stateId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT s.`iso_code`, c.`country_2_code` FROM `#__configbox_states` AS s JOIN `#__configbox_countries` AS c ON c.`id` = s.`country_id` WHERE s.`id` = :id", array('id' => (int) $stateId));
		$row = $db->loadObject();
		if (!$row || (string) $row->iso_code === '') {
			return '';
		}
		$code = strtoupper((string) $row->iso_code);
		return (strpos($code, '-') === false) ? strtoupper((string) $row->country_2_code).'-'.$code : $code;
	}

}
