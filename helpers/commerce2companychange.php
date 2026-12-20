<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A company asks the store to change its company details - and the store decides.
 *
 * Two kinds of company ask: a sales partner (anybody who signs in for it, in the partner area or
 * through their AI agent with cbx_shop_request_company_change) and a direct customer's company
 * account (its administrators, in the customer area's Company tab). Either proposes new values for
 * the company's profile fields or only writes a message. The proposal waits in #__cbx_company_change_request; the company record
 * stays as it is. The people the store named for new sales partner requests (`partner_notify_emails`)
 * are told by e-mail, the dashboard and the Account requests screen show it, the companies list
 * marks the company (`change_requested`) and its form shows what was proposed next to what is.
 *
 * The store then either saves the company's form - with the proposed values, as they are or
 * adjusted; that applies the request (ConfigboxControllerCompanies::afterStore()) - or declines it
 * with a note. The partner is told either way, and the company tab shows the outcome.
 *
 * One open request per company: asking again replaces what waits (and tells the store again).
 * The partner may withdraw it while it waits.
 *
 * The fields are those of the sales partner application (ConfigboxCommerce2Partner::
 * getApplicationFields(false)) except the application's own note - the company profile the partner
 * area shows. A direct customer's company has the same profile without what only a partner has
 * ("Where do you sell"); for it only the company name is needed (getFields()).
 */
class ConfigboxCommerce2CompanyChange {

	const STATUS_PENDING   = 'pending';
	const STATUS_APPLIED   = 'applied';
	const STATUS_DECLINED  = 'declined';
	const STATUS_WITHDRAWN = 'withdrawn';

	/** The kind in the Account requests screen (ConfigboxCommerce2CustomerArea::getRequestTypeRegistry()) */
	const REQUEST_TYPE = 'company_change';

	/** The profile fields only a sales partner has - a direct customer's company is not asked for them. */
	const PARTNER_ONLY_FIELDS = array('sales_region');

	/**
	 * The company fields a change may be asked for.
	 *
	 * @param string $companyType ConfigboxCommerce2Company::TYPE_* - the fields of that kind of company;
	 *                            '' for every field there is (to name a field whatever company it is of)
	 * @return array[] name => field as ConfigboxCommerce2Partner::getApplicationFields() gives it
	 */
	public static function getFields($companyType = '') {

		$fields = ConfigboxCommerce2Partner::getApplicationFields(false);
		unset($fields['application_note']);
		// A preference the company's administrators change themselves (the "Currency" card), no request.
		unset($fields['preferred_currency_id']);

		if ($companyType === ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER) {
			foreach (self::PARTNER_ONLY_FIELDS as $name) {
				unset($fields[$name]);
			}
			// The partner application's settings say what a partner must fill in; a customer's company
			// only has to keep its name - the rest may stay empty, as its request for the account allowed.
			foreach ($fields as $name => $field) {
				$fields[$name]['mode'] = $field['locked'] ? 'required' : 'optional';
			}
		}

		return $fields;
	}

	/**
	 * @param string $companyType ConfigboxCommerce2Company::TYPE_*
	 * @return bool Whether a company of this kind may ask for a change
	 */
	public static function isPossibleFor($companyType) {
		return in_array((string) $companyType, array(ConfigboxCommerce2Company::TYPE_SALES_PARTNER, ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER), true);
	}

	/**
	 * @return string[] status => what it is called
	 */
	public static function getStatusLabels() {
		return array(
			self::STATUS_PENDING   => KText::_('COMPANY_CHANGE_STATUS_PENDING', 'waiting for the store'),
			self::STATUS_APPLIED   => KText::_('COMPANY_CHANGE_STATUS_APPLIED', 'applied'),
			self::STATUS_DECLINED  => KText::_('COMPANY_CHANGE_STATUS_DECLINED', 'declined'),
			self::STATUS_WITHDRAWN => KText::_('COMPANY_CHANGE_STATUS_WITHDRAWN', 'withdrawn'),
		);
	}

	/**
	 * @return bool Whether the table is there (the migration ran)
	 */
	protected static function isInstalled() {
		return ConfigboxUpdateHelper::tableExists('#__cbx_company_change_request');
	}

	/**
	 * @param object $row
	 * @return object The row with proposed/previous/applied decoded to arrays
	 */
	protected static function decode($row) {

		foreach (array('proposed_values', 'previous_values', 'applied_values') as $column) {
			$decoded = json_decode((string) $row->$column, true);
			$row->{str_replace('_values', '', $column)} = is_array($decoded) ? $decoded : array();
		}

		return $row;
	}

	/**
	 * @param int $requestId
	 * @return object|null
	 */
	public static function getRequest($requestId) {

		if (self::isInstalled() == false) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_company_change_request` WHERE `id` = ?", array((int) $requestId));
		$row = $db->loadObject();

		return $row ? self::decode($row) : null;
	}

	/**
	 * @param int $companyId
	 * @return object|null The request that waits for the store, if one does
	 */
	public static function getOpen($companyId) {

		$latest = self::getLatest($companyId);

		return ($latest && $latest->status === self::STATUS_PENDING) ? $latest : null;
	}

	/**
	 * @param int $companyId
	 * @return object|null The company's newest request, whatever became of it
	 */
	public static function getLatest($companyId) {

		if (self::isInstalled() == false) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_company_change_request` WHERE `company_id` = ? ORDER BY `id` DESC LIMIT 1", array((int) $companyId));
		$row = $db->loadObject();

		return $row ? self::decode($row) : null;
	}

	/**
	 * The company's current values of the fields a change may be asked for.
	 *
	 * @param object $company #__cbx_company row
	 * @return string[] name => value ('' for none)
	 */
	public static function getCurrentValues($company) {

		$values = array();

		foreach (self::getFields(isset($company->company_type) ? (string) $company->company_type : '') as $name => $field) {
			$values[$name] = isset($company->$name) ? trim((string) $company->$name) : '';
		}

		return $values;
	}

	/**
	 * Checks proposed values: required fields stay filled, e-mail, country and website are what they
	 * say. Only the fields sent are looked at.
	 *
	 * @param array  $input       name => value
	 * @param string $companyType ConfigboxCommerce2Company::TYPE_* - whose fields are looked at
	 * @return string[] name => cleaned value
	 * @throws KenedoValidationException with every problem, each on its field
	 */
	public static function validate(array $input, $companyType = ConfigboxCommerce2Company::TYPE_SALES_PARTNER) {

		$fields = self::getFields($companyType);
		$values = array();
		$problems = array();

		foreach ($input as $name => $value) {

			if (!isset($fields[$name]) || is_array($value)) {
				continue;
			}

			$field = $fields[$name];
			$value = trim((string) $value);

			if ($value === '' && ($field['mode'] === 'required' || $field['locked'])) {
				$problems[] = array('field' => $name, 'label' => $field['label'], 'message' => sprintf(KText::_('COMMERCE2_PARTNER_FIELD_MISSING', 'Please fill in: %s.'), $field['label']));
				continue;
			}

			if ($value !== '' && $field['input'] === 'email' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
				$problems[] = array('field' => $name, 'label' => $field['label'], 'message' => KText::_('COMMERCE2_PARTNER_EMAIL_INVALID', 'That e-mail address is not valid.'));
				continue;
			}

			if ($field['input'] === 'country') {
				$value = strtoupper($value);
				if ($value !== '' && (!preg_match('/^[A-Z]{2}$/', $value) || !ConfigboxCommerce2Company::getCountryIdForCode($value))) {
					$problems[] = array('field' => $name, 'label' => $field['label'], 'message' => KText::_('COMMERCE2_PARTNER_COUNTRY_INVALID', 'The country is a two-letter code, like AT or DE.'));
					continue;
				}
			}
			elseif ($field['input'] === 'url' && $value !== '' && !preg_match('#^https?://#i', $value)) {
				$value = 'https://'.$value;
			}

			$values[$name] = mb_substr($value, 0, ($field['input'] === 'textarea') ? 5000 : 255);
		}

		if ($problems) {
			throw new KenedoValidationException($problems[0]['message'], $problems);
		}

		return $values;
	}

	/**
	 * A company asks for a change. Only fields whose value differs from the company's are kept as
	 * proposed; a request with no such field needs a message. An open request is replaced.
	 *
	 * @param int    $companyId     The sales partner or the direct customer's company (#__cbx_company)
	 * @param int    $partyId       Who asks (a person who signs in for it)
	 * @param array  $values        name => proposed value (fields not sent stay as they are)
	 * @param string $message       What they want to tell the store
	 * @param bool   $viaAgent      Asked through an AI agent
	 * @return object The request
	 * @throws KenedoValidationException
	 */
	public static function file($companyId, $partyId, array $values, $message, $viaAgent = false) {

		$company = ConfigboxCommerce2Company::getCompany((int) $companyId);

		if (!$company || self::isPossibleFor($company->company_type) == false || self::isInstalled() == false) {
			throw new KenedoValidationException(KText::_('COMPANY_CHANGE_NOT_POSSIBLE', 'A change cannot be requested for this company.'));
		}

		$clean = self::validate($values, (string) $company->company_type);
		$current = self::getCurrentValues($company);
		$proposed = array();
		$previous = array();

		foreach ($clean as $name => $value) {
			if ($value !== $current[$name]) {
				$proposed[$name] = $value;
				$previous[$name] = $current[$name];
			}
		}

		$message = trim((string) $message);

		if (!$proposed && $message === '') {
			$text = KText::_('COMPANY_CHANGE_NOTHING', 'Please change at least one field, or write what should change in the message.');
			throw new KenedoValidationException($text, array(array('field' => 'change_message', 'label' => 'change_message', 'message' => $text)));
		}

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$params = array(
			'party'    => (int) $partyId ?: null,
			'agent'    => $viaAgent ? 1 : 0,
			'proposed' => json_encode((object) $proposed, JSON_UNESCAPED_UNICODE),
			'previous' => json_encode((object) $previous, JSON_UNESCAPED_UNICODE),
			'message'  => ($message !== '') ? mb_substr($message, 0, 5000) : null,
			'now'      => $now,
		);

		$db = KenedoPlatform::getDb();
		$open = self::getOpen((int) $company->id);

		if ($open) {
			$db->setPreparedQuery("UPDATE `#__cbx_company_change_request` SET `requested_by_party_id` = :party, `via_agent` = :agent, `proposed_values` = :proposed, `previous_values` = :previous, `message` = :message, `requested_at` = :now, `updated_at` = :now WHERE `id` = :id", $params + array('id' => (int) $open->id));
			$db->query();
			$requestId = (int) $open->id;
		}
		else {
			$db->setPreparedQuery("INSERT INTO `#__cbx_company_change_request` (`company_id`, `requested_by_party_id`, `via_agent`, `status`, `proposed_values`, `previous_values`, `message`, `requested_at`, `created_at`, `updated_at`)
				VALUES (:company, :party, :agent, 'pending', :proposed, :previous, :message, :now, :now, :now)", $params + array('company' => (int) $company->id));
			$db->query();
			$requestId = (int) $db->insertid();
		}

		self::setFlag((int) $company->id, true);

		$request = self::getRequest($requestId);

		ConfigboxCommerce2PartnerMail::notifyStoreOfChangeRequest($request, $company);

		return $request;
	}

	/**
	 * The partner takes back what waits.
	 *
	 * @param int $companyId
	 * @return object The request, withdrawn
	 * @throws KenedoValidationException when nothing waits
	 */
	public static function withdraw($companyId) {

		$open = self::getOpen((int) $companyId);

		if (!$open) {
			throw new KenedoValidationException(KText::_('COMPANY_CHANGE_NONE_OPEN', 'There is no change request waiting.'));
		}

		self::close($open, self::STATUS_WITHDRAWN, array(), '', 0);

		return self::getRequest((int) $open->id);
	}

	/**
	 * The store saved the company's form with the request in it: the request is applied. What was
	 * saved (which may differ from the proposal) is kept, and the company is told.
	 *
	 * @param int $companyId
	 * @param int $staffUserId
	 * @return object|null The request, applied; null when none waited
	 */
	public static function markApplied($companyId, $staffUserId) {

		$open = self::getOpen((int) $companyId);
		$company = ConfigboxCommerce2Company::getCompany((int) $companyId);

		if (!$open || !$company) {
			return null;
		}

		$now = self::getCurrentValues($company);
		$applied = array();

		foreach (array_keys($open->proposed) as $name) {
			$applied[$name] = isset($now[$name]) ? $now[$name] : '';
		}

		self::close($open, self::STATUS_APPLIED, $applied, '', (int) $staffUserId);

		$request = self::getRequest((int) $open->id);
		ConfigboxCommerce2PartnerMail::notifyPartnerOfChangeDecision($request, $company);

		return $request;
	}

	/**
	 * The store declines: the company stays as it is, the company gets the note.
	 *
	 * @param int    $companyId
	 * @param string $note
	 * @param int    $staffUserId
	 * @return object The request, declined
	 * @throws KenedoValidationException
	 */
	public static function decline($companyId, $note, $staffUserId) {

		$open = self::getOpen((int) $companyId);
		$company = ConfigboxCommerce2Company::getCompany((int) $companyId);

		if (!$open || !$company) {
			throw new KenedoValidationException(KText::_('COMPANY_CHANGE_NONE_OPEN', 'There is no change request waiting.'));
		}

		self::close($open, self::STATUS_DECLINED, array(), trim((string) $note), (int) $staffUserId);

		$request = self::getRequest((int) $open->id);
		ConfigboxCommerce2PartnerMail::notifyPartnerOfChangeDecision($request, $company);

		return $request;
	}

	/**
	 * @param object $request
	 * @param string $status
	 * @param array  $applied
	 * @param string $note
	 * @param int    $staffUserId
	 */
	protected static function close($request, $status, array $applied, $note, $staffUserId) {

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		$db->setPreparedQuery("UPDATE `#__cbx_company_change_request` SET `status` = :status, `applied_values` = :applied, `decision_note` = :note, `decided_at` = :now, `decided_by_user_id` = :user, `updated_at` = :now WHERE `id` = :id AND `status` = 'pending'", array(
			'status'  => $status,
			'applied' => $applied ? json_encode((object) $applied, JSON_UNESCAPED_UNICODE) : null,
			'note'    => ($note !== '') ? mb_substr($note, 0, 5000) : null,
			'now'     => $now,
			'user'    => $staffUserId ?: null,
			'id'      => (int) $request->id,
		));
		$db->query();

		self::setFlag((int) $request->company_id, false);

		KLog::log('Company change request '.(int) $request->id.' of company '.(int) $request->company_id.': '.$status.($staffUserId ? ' by back-office user '.$staffUserId : '').'.', 'info');
	}

	/**
	 * Keeps the companies list's marker in step.
	 *
	 * @param int  $companyId
	 * @param bool $open
	 */
	protected static function setFlag($companyId, $open) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_company` SET `change_requested` = ? WHERE `id` = ?", array($open ? 1 : 0, (int) $companyId));
		$db->query();
	}

	/**
	 * A field's value as a person reads it: a country by its name.
	 *
	 * @param string $name
	 * @param string $value
	 * @return string
	 */
	public static function displayValue($name, $value) {

		$fields = self::getFields();
		$value = (string) $value;

		if ($value !== '' && isset($fields[$name]) && $fields[$name]['input'] === 'country') {
			$country = ConfigboxCountryHelper::getCountry((int) ConfigboxCommerce2Company::getCountryIdForCode($value));
			if ($country && !empty($country->country_name)) {
				return ConfigboxCountryHelper::getLocalizedName($value, (string) $country->country_name);
			}
		}

		return $value;
	}

	/**
	 * The requests that wait, for the Account requests screen and the dashboard - only the companies
	 * a regional sales manager looks after for them.
	 *
	 * @return object[] with request_type, display_name, company_name, created_at, info, similar
	 */
	public static function getQueueRows() {

		if (self::isInstalled() == false) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("
			SELECT r.*, c.`company_name`, c.`company_type`, p.`display_name` AS `requester_name`
			FROM `#__cbx_company_change_request` AS r
			INNER JOIN `#__cbx_company` AS c ON c.`id` = r.`company_id`
			LEFT JOIN `#__cbx_party` AS p ON p.`id` = r.`requested_by_party_id`
			WHERE r.`status` = 'pending' AND ".ConfigboxCommerce2ManagerScope::getPartnerCondition('c.`id`')."
			ORDER BY r.`requested_at`, r.`id`");

		$rows = array();

		foreach ((array) $db->loadObjectList() as $row) {
			$row = self::decode($row);
			$row->request_type = self::REQUEST_TYPE;
			$row->display_name = (trim((string) $row->requester_name) !== '') ? (string) $row->requester_name : (string) $row->company_name;
			$row->created_at = $row->requested_at;
			$row->info = array();
			$row->similar = array();
			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * @return int How many wait (as getQueueRows() sees them)
	 */
	public static function countPending() {
		return count(self::getQueueRows());
	}

	/**
	 * What the agent tool and the partner area say about a request.
	 *
	 * @param object|null $request
	 * @return array|null
	 */
	public static function project($request) {

		if (!$request) {
			return null;
		}

		$labels = self::getStatusLabels();
		$fields = self::getFields();
		$changes = array();

		foreach ($request->proposed as $name => $value) {
			$changes[] = array(
				'field'    => $name,
				'label'    => isset($fields[$name]) ? $fields[$name]['label'] : $name,
				'was'      => isset($request->previous[$name]) ? (string) $request->previous[$name] : '',
				'proposed' => (string) $value,
				'applied'  => array_key_exists($name, $request->applied) ? (string) $request->applied[$name] : null,
			);
		}

		return array(
			'id'           => (int) $request->id,
			'status'       => (string) $request->status,
			'statusLabel'  => isset($labels[$request->status]) ? $labels[$request->status] : (string) $request->status,
			'requestedAt'  => (string) $request->requested_at,
			'decidedAt'    => $request->decided_at ? (string) $request->decided_at : null,
			'message'      => (string) $request->message,
			'decisionNote' => (string) $request->decision_note,
			'viaAgent'     => ((int) $request->via_agent === 1),
			'changes'      => $changes,
		);
	}

}
