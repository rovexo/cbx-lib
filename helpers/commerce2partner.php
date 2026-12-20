<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCommerce2Partner — sales partners: external sales companies that quote and order for
 * customers of their own.
 *
 * THE SHAPE. A sales partner is a COMPANY the store keeps: an organization party plus one
 * `cbx_company` row with everything the store agreed with it - prices, conditions, commission,
 * territories, its partner code. Nobody applies for a company and nobody approves one; the store's
 * staff add and edit them. A company is active (status `approved`) or `suspended`.
 *
 * Its EMPLOYEES are the users: person parties with a login. Each has one `cbx_company_user`
 * row. A person asks for a sales partner account and says which company they work for - that is
 * informative, kept as typed. The store approves the PERSON and says which company they belong to
 * (or makes the company first). An approved employee is tied to the company by a `works_at`
 * relationship, which is what the rest of Commerce 2 reads. The company's customers are parties
 * without a login whose `owner_agent_party_id` names the company - so every colleague sees the same
 * customers and the same documents.
 *
 * WHY APPROVAL. Being a partner's employee changes what somebody is shown and may do: partner prices
 * (the company's customer group), documents raised in another party's name, and - when the store
 * allows it - binding orders. None of that should follow from filling in a form.
 *
 * @see docs/internal/specs/com_configbox_agentic_procurement_spec.md
 */
class ConfigboxCommerce2Partner {

	const STATUS_PENDING   = 'pending';
	const STATUS_APPROVED  = 'approved';
	const STATUS_REJECTED  = 'rejected';
	const STATUS_SUSPENDED = 'suspended';

	/** Per-request cache: party id => partner row|false (any status). */
	protected static $byParty = array();

	/** Per-request cache: party id => employee row|false. */
	protected static $employeeByParty = array();

	/**
	 * Whether this store works with sales partners at all. On by default; switched off in the sales
	 * partner settings (`partners_enabled`). Off, nobody is a sales partner: the application page, the
	 * agent tools, the map and the partner screens are gone, and existing records are left alone.
	 *
	 * @return bool
	 */
	public static function isEnabled() {
		// Licensed AND switched on (spec §4.2): without the `portal` add-on every caller behaves as if
		// sales partners were switched off. isSwitchedOn() is the store's choice alone.
		return ConfigboxLicense::has(ConfigboxLicense::ADDON_PORTAL) && self::isSwitchedOn();
	}

	/**
	 * The store's own switch, whatever the licence says - for the screens that must tell "switched
	 * off" from "not in your licence", and for what stays base (the deal pipeline).
	 *
	 * @return bool
	 */
	public static function isSwitchedOn() {
		return ConfigboxCommerce2Settings::isEnabled() && ConfigboxCommerce2Settings::get('partners_enabled', '1') !== '0';
	}

	/**
	 * @return string What the back office says where a sales partner screen was asked for while sales
	 *                partners are switched off.
	 */
	public static function getDisabledNotice() {
		return KText::_('COMMERCE2_PARTNERS_OFF_REDIRECT', 'Sales partners are switched off. Switch them on here to use that page.');
	}

	/**
	 * The sales partner a party belongs to - whatever its status. The party may be the organization
	 * itself or one of its people.
	 *
	 * @param int $partyId
	 * @return object|null The cbx_company row, with `company_name` added.
	 */
	public static function getPartnerForParty($partyId) {

		$partyId = (int) $partyId;
		// A store that does not work with sales partners has none - whatever its tables still hold.
		if ($partyId === 0 || self::isEnabled() == false) {
			return null;
		}

		if (!array_key_exists($partyId, self::$byParty)) {

			$ids = ConfigboxCommerce2Party::getActingPartyIds($partyId);

			$db = KenedoPlatform::getDb();
			// An active company first: somebody who works at two is an agent if either is active.
			$db->setQuery("SELECT sp.*
				FROM `#__cbx_company` AS sp
				WHERE sp.`party_id` IN (".implode(',', $ids).") AND sp.`company_type` = 'sales_partner'
				ORDER BY (sp.`status` = 'approved') DESC, sp.`id`
				LIMIT 1");
			$row = $db->loadObject();

			self::$byParty[$partyId] = $row ? $row : false;
		}

		return self::$byParty[$partyId] ? self::$byParty[$partyId] : null;
	}

	/**
	 * @param int $partyId
	 * @return object|null The party's sales partner, only when the store approved it.
	 */
	public static function getApprovedPartnerForParty($partyId) {

		$partner = self::getPartnerForParty($partyId);

		return ($partner && $partner->status === self::STATUS_APPROVED) ? $partner : null;
	}

	/**
	 * @param int $partnerId
	 * @return object|null
	 */
	public static function getPartner($partnerId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT sp.*, sp.`tax_id` AS `company_tax_id`,
				TRIM(CONCAT(COALESCE(sp.`contact_first_name`, ''), ' ', COALESCE(sp.`contact_last_name`, ''))) AS `contact_name`,
				m.`display_name` AS `manager_name`, m.`email` AS `manager_email`, m.`phone` AS `manager_phone`
			FROM `#__cbx_company` AS sp
			LEFT JOIN `#__cbx_regional_sales_manager` AS m ON m.`id` = sp.`regional_sales_manager_id`
			WHERE sp.`id` = ".(int) $partnerId);
		$row = $db->loadObject();

		return $row ? $row : null;
	}

	/**
	 * Splits a person's name as somebody typed it into first and last name: everything before the
	 * last space is the first name ("Anna Maria Huber" -> "Anna Maria", "Huber"); one word is a last name.
	 *
	 * @param string $name
	 * @return string[] array(first name, last name)
	 */
	public static function splitName($name) {

		$name = trim(preg_replace('/\s+/u', ' ', (string) $name));
		$position = mb_strrpos($name, ' ');

		if ($position === false) {
			return array('', $name);
		}

		return array(mb_substr($name, 0, $position), mb_substr($name, $position + 1));
	}

	// ================================================================================================
	// The application: which company data is asked for
	// ================================================================================================

	/**
	 * The fields of the company profile, as the application asks for them.
	 *
	 * They are the properties of ConfigboxModelCompany that carry an `applicationField` entry -
	 * a customization's own properties included - each with what the store's settings say about it:
	 *   required  asked for, and the application is refused without it
	 *   optional  asked for
	 *   hidden    not asked for
	 *
	 * @param bool $onlyAsked true: leave out the hidden ones (what a form shows)
	 * @return array[] name => array(name, label, section, input, width, mode, default, locked)
	 */
	public static function getApplicationFields($onlyAsked = true) {

		$settings = json_decode((string) ConfigboxCommerce2Settings::get('partner_application_fields', ''), true);
		$settings = is_array($settings) ? $settings : array();

		$fields = array();

		foreach (KenedoModel::getModel('ConfigboxModelCompany')->getProperties() as $name => $property) {

			$definition = $property->getPropertyDefinition('applicationField');

			if (!is_array($definition)) {
				continue;
			}

			$default = isset($definition['default']) ? (string) $definition['default'] : 'optional';
			$locked = !empty($definition['locked']);
			$mode = (!$locked && isset($settings[$name]) && in_array($settings[$name], array('required', 'optional', 'hidden'), true)) ? $settings[$name] : $default;

			if ($onlyAsked && $mode === 'hidden') {
				continue;
			}

			$fields[$name] = array(
				'name'    => $name,
				// A field whose label leans on its group's heading in the company form ("First name"
				// under "Contact person") names itself in full where it stands alone.
				'label'   => isset($definition['settingsLabel']) ? (string) $definition['settingsLabel'] : (string) $property->getPropertyDefinition('label', $name),
				// What the application form prints above the input, where the section heading already
				// says whose data it is ("Who we talk to" > "First name").
				'formLabel' => isset($definition['formLabel']) ? (string) $definition['formLabel'] : (string) $property->getPropertyDefinition('label', $name),
				'section' => isset($definition['section']) ? (string) $definition['section'] : 'company',
				'input'   => isset($definition['input']) ? (string) $definition['input'] : 'text',
				'width'   => isset($definition['width']) ? (int) $definition['width'] : 12,
				'mode'    => $mode,
				'default' => $default,
				'locked'  => $locked,
			);
		}

		return $fields;
	}

	/**
	 * Stores which company data the application asks for.
	 *
	 * @param string[] $modes field name => required | optional | hidden (unknown names and locked fields are ignored)
	 */
	public static function setApplicationFieldModes(array $modes) {

		$clean = array();

		foreach (self::getApplicationFields(false) as $name => $field) {
			if (!$field['locked'] && isset($modes[$name]) && in_array($modes[$name], array('required', 'optional', 'hidden'), true)) {
				$clean[$name] = $modes[$name];
			}
		}

		ConfigboxCommerce2Settings::set('partner_application_fields', json_encode($clean));
	}

	/** The form's sections, in order, with their headings. */
	public static function getApplicationSections() {
		return array(
			'company' => KText::_('COMMERCE2_PARTNER_SECTION_COMPANY', 'Your company'),
			'address' => KText::_('COMMERCE2_PARTNER_SECTION_ADDRESS', 'Address'),
			'contact' => KText::_('COMMERCE2_PARTNER_SECTION_CONTACT', 'Who we talk to'),
			'about'   => KText::_('COMMERCE2_PARTNER_SECTION_ABOUT', 'About your business'),
		);
	}

	/**
	 * Checks an application against what the store asks for and returns the values to store.
	 *
	 * @param array $input field name => value (anything else is ignored)
	 * @return array field name => trimmed string|null, for every field that is asked for
	 * @throws KenedoValidationException naming every field that is missing or wrong
	 */
	public static function validateApplication(array $input) {

		$values = array();
		$problems = array();

		foreach (self::getApplicationFields(true) as $name => $field) {

			$value = isset($input[$name]) ? trim((string) $input[$name]) : '';

			if ($value === '' && $field['mode'] === 'required') {
				$problems[] = array('field' => $name, 'label' => $field['label'], 'message' => sprintf(KText::_('COMMERCE2_PARTNER_FIELD_MISSING', 'Please fill in: %s.'), $field['label']));
			}
			elseif ($value !== '' && $field['input'] === 'email' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
				$problems[] = array('field' => $name, 'label' => $field['label'], 'message' => KText::_('COMMERCE2_PARTNER_EMAIL_INVALID', 'That e-mail address is not valid.'));
			}
			elseif ($value !== '' && $field['input'] === 'currency' && !ConfigboxDocumentCurrency::getEnabled((int) $value)) {
				$problems[] = array('field' => $name, 'label' => $field['label'], 'message' => sprintf(KText::_('CURRENCY_NOT_ENABLED', 'The currency %s is not one of the store\'s enabled currencies.'), $value));
			}
			elseif ($value !== '' && $field['input'] === 'country' && !preg_match('/^[A-Za-z]{2}$/', $value)) {
				$problems[] = array('field' => $name, 'label' => $field['label'], 'message' => KText::_('COMMERCE2_PARTNER_COUNTRY_INVALID', 'The country is a two-letter code, like AT or DE.'));
			}

			if ($field['input'] === 'country') {
				$value = strtoupper($value);
			}
			elseif ($field['input'] === 'url' && $value !== '' && !preg_match('#^https?://#i', $value)) {
				$value = 'https://'.$value;
			}

			$values[$name] = ($value !== '') ? mb_substr($value, 0, ($field['input'] === 'textarea') ? 5000 : 255) : null;
		}

		if ($problems) {

			$messages = array();
			foreach ($problems as $problem) {
				$messages[] = $problem['message'];
			}

			throw new KenedoValidationException(implode(' ', array_unique($messages)), $problems);
		}

		return $values;
	}

	/**
	 * A person asks for a sales partner account.
	 *
	 * What they say about their company is kept with the request as they typed it - it tells the store
	 * who is asking and is not the company's record. The store approves the person and names the
	 * company (decideEmployee()). Asking twice gives the same request back; somebody who was declined
	 * may ask again, which reopens their request rather than leaving a trail of them.
	 *
	 * Afterwards: the people the store named are told by e-mail, and `partner.applied` fires.
	 *
	 * @param int   $personPartyId The person asking (a party with a login).
	 * @param array $fields        What they say about their company, by field name (see
	 *                             getApplicationFields()). Accepted for older callers: email, phone, note.
	 * @return object The employee row (see getEmployee()).
	 * @throws KenedoValidationException
	 */
	public static function apply($personPartyId, array $fields) {

		$personPartyId = (int) $personPartyId;

		if ($personPartyId === 0) {
			throw new KenedoValidationException('Sign in to ask for a sales partner account.');
		}

		foreach (array('email' => 'company_email', 'phone' => 'company_phone', 'note' => 'application_note') as $old => $name) {
			if (isset($fields[$old]) && !isset($fields[$name])) {
				$fields[$name] = $fields[$old];
			}
		}

		// The contact person used to be one field.
		if (isset($fields['contact_name']) && !isset($fields['contact_first_name']) && !isset($fields['contact_last_name'])) {
			list($fields['contact_first_name'], $fields['contact_last_name']) = self::splitName($fields['contact_name']);
		}

		// Somebody the store already put in a company has nothing to ask for.
		$partner = self::getPartnerForParty($personPartyId);

		if ($partner) {
			self::markEmployeeApproved((int) $partner->id, $personPartyId);
			return self::getEmployee($personPartyId);
		}

		$existing = self::getEmployee($personPartyId);

		// One request per person: a request for a company account that still waits is decided first.
		if ($existing && $existing->status === self::STATUS_PENDING && ConfigboxCommerce2CustomerArea::isCompanyRequest($existing)) {
			throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_REQUEST_COMPANY_PENDING', 'You have asked for a company account. We get back to you on that first.'));
		}

		if ($existing && $existing->status !== self::STATUS_REJECTED) {
			return $existing;
		}

		$values = self::validateApplication($fields);

		$companyName = isset($values['company_name']) ? (string) $values['company_name'] : '';
		$info = array();

		foreach ($values as $name => $value) {
			if ($name !== 'company_name' && $value !== null) {
				$info[$name] = $value;
			}
		}

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		$db->setPreparedQuery("INSERT INTO `#__cbx_company_user`
				(`party_id`, `company_id`, `status`, `company_name`, `company_info`, `decision_note`, `requested_at`, `decided_at`, `decided_by_user_id`, `created_at`, `updated_at`)
			VALUES (:party, NULL, 'pending', :name, :info, NULL, :now, NULL, NULL, :now2, :now3)
			ON DUPLICATE KEY UPDATE `status` = 'pending', `request_type` = 'sales_partner', `company_name` = VALUES(`company_name`), `company_info` = VALUES(`company_info`),
				`decision_note` = NULL, `requested_at` = VALUES(`requested_at`), `decided_at` = NULL, `decided_by_user_id` = NULL, `updated_at` = VALUES(`updated_at`)", array(
			'party' => $personPartyId,
			'name'  => $companyName,
			'info'  => $info ? json_encode($info, JSON_UNESCAPED_UNICODE) : null,
			'now'   => $now,
			'now2'  => $now,
			'now3'  => $now,
		));
		$db->query();

		self::flushCache();

		$employee = self::getEmployee($personPartyId);

		KLog::log('Sales partner account request '.$employee->id.' (company as typed: "'.$companyName.'") filed by party '.$personPartyId.'.', 'debug');

		ConfigboxCommerce2PartnerMail::notifyStoreOfApplication((int) $employee->id);

		// And the person who asked hears that it arrived.
		ConfigboxCommerce2PartnerMail::confirmApplicationToApplicant((int) $employee->id);

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::ACCOUNT_REQUEST_CREATED, (int) $employee->id, array(), array(), $now);

		return $employee;
	}

	// ================================================================================================
	// Employees: the people who ask for, and have, a sales partner account
	// ================================================================================================

	/**
	 * @param string $where SQL condition on alias e
	 * @return object[] Employee rows: the table's columns plus `display_name`, `email` (the person),
	 *                  `partner_name`, `partner_code` (their company, once approved) and `info` (what
	 *                  they said about their company when asking, field name => value).
	 */
	protected static function loadEmployees($where) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT e.*, p.`display_name`, p.`email`, sp.`company_name` AS `partner_name`, sp.`partner_code`
			FROM `#__cbx_company_user` AS e
			JOIN `#__cbx_party` AS p ON p.`id` = e.`party_id`
			LEFT JOIN `#__cbx_company` AS sp ON sp.`id` = e.`company_id`
			WHERE ".$where."
			ORDER BY e.`requested_at`, e.`id`");
		$rows = (array) $db->loadObjectList();

		foreach ($rows as $row) {
			$info = json_decode((string) $row->company_info, true);
			$row->info = is_array($info) ? $info : array();

			// The party does not always carry an address; the person's shop account does.
			if (trim((string) $row->email) === '') {
				$cbUserIds = ConfigboxCommerce2Party::getCbUserIdsForParty((int) $row->party_id);
				if ($cbUserIds) {
					$db->setQuery("SELECT `billing_email` FROM `#__configbox_users` WHERE `id` IN (".implode(',', array_map('intval', $cbUserIds)).") AND `billing_email` != '' ORDER BY `id` LIMIT 1");
					$row->email = (string) $db->loadResult();
				}
			}
		}

		return $rows;
	}

	/**
	 * The employee record of a person: their request, or their standing once the store decided.
	 *
	 * @param int $personPartyId
	 * @return object|null see loadEmployees()
	 */
	public static function getEmployee($personPartyId) {

		$personPartyId = (int) $personPartyId;

		if ($personPartyId === 0) {
			return null;
		}

		if (!array_key_exists($personPartyId, self::$employeeByParty)) {
			$rows = self::loadEmployees("e.`party_id` = ".$personPartyId);
			self::$employeeByParty[$personPartyId] = $rows ? $rows[0] : false;
		}

		return self::$employeeByParty[$personPartyId] ? self::$employeeByParty[$personPartyId] : null;
	}

	/**
	 * @param int $employeeId
	 * @return object|null see loadEmployees()
	 */
	public static function getEmployeeById($employeeId) {

		$rows = self::loadEmployees("e.`id` = ".(int) $employeeId);

		return $rows ? $rows[0] : null;
	}

	/**
	 * @return object[] The requests that wait for the store's decision, the oldest first.
	 */
	public static function getPendingEmployees() {
		// A regional sales manager decides on the requests from their partners' territories.
		return self::loadEmployees("e.`status` = 'pending' AND ".ConfigboxCommerce2ManagerScope::getRequestCondition('e'));
	}

	/**
	 * Where a person stands, for the pages and tools that talk to them:
	 *   none       never asked
	 *   pending    asked, the store has not decided
	 *   rejected   the store declined
	 *   approved   works for an active sales partner
	 *   suspended  works for a sales partner the store paused
	 *
	 * @param int $personPartyId
	 * @return string
	 */
	/** The English word that stands for the partner area in an address when no menu item leads to it. */
	const SEGMENT_AREA = 'partner-area';
	/** The same for the page a sales partner account is requested on. */
	const SEGMENT_REQUEST = 'partner-account-request';

	/**
	 * THE word map of the partner area's addresses: per language, the word a visitor reads in the
	 * address for each thing the area knows. This is the single source on every platform - Joomla's
	 * router (ConfigboxControllerCommerce2Partner::getUrlSegments(), getSegmentMatching(),
	 * getSegmentParsing() and ConfigboxParseRoute()) reads it through getPathWord() / getPathKey(),
	 * and the WordPress and Magento adapters are to read the same two methods instead of keeping
	 * words of their own.
	 *
	 * Keys of the outer array are the two-letter language code (the part of the tag before the
	 * dash, so de-AT and de-CH read the German words). Keys of the inner arrays are the logical
	 * names - they are the English words and at the same time the values of the request parameters
	 * `tab` and `act`, so code never sees a translated word:
	 *
	 *   area, request                       the two pages' own word where no menu item leads to them
	 *   invitation                          the page an invitation's link opens (ConfigboxInvitationHelper);
	 *                                       its one further word is the link's token
	 *   quotes, orders, customers, company  the tabs (`tab`)
	 *   customer-area, company-request      the same two words for the customer area
	 *                                       (ConfigboxCommerce2CustomerArea) and its request page
	 *   approvals, addresses                the customer area's further tabs
	 *   edit                                an address of the customer area being changed
	 *   savedcarts                          the tab "Saved carts" of both areas (ConfigboxSavedCarts)
	 *   new, pdf, customer-pdf              what a visible link can ask for (`act`)
	 *   checkout, checkout-or-quote,        the steps of the Commerce checkout (ConfigboxStepAddresses):
	 *   payment, quote, request-quote,      /cart/checkout-or-quote, /checkout/payment/9, /checkout/quote/7,
	 *   quote-requested                     /cart/request-quote, /cart/quote-requested/9 (classic quote request)
	 *
	 * Rules:
	 *  - English is the base and stays as it is. A language without an entry, and a word missing
	 *    in an entry, fall back to English.
	 *  - Building always writes the word of the link's language; reading accepts that word AND the
	 *    English one in every language, so old links and bookmarks keep working.
	 *  - Words are lowercase ASCII letters and dashes (no diacritics), unique within a language,
	 *    and none may be an English word with another meaning.
	 *  - A row is keyed by the language code (de), or by the full lowercase tag (pt-pt) where one
	 *    language has country variants with different words; the full tag is looked up first. A
	 *    full-tag row may hold only the words that differ (fr-ca: soumissions) - the rest come from
	 *    the language code's row (fr), then English. Reading also accepts the code row's word, so a
	 *    link written before the variant got its own word keeps working.
	 *  - Form targets that are only ever posted to (apply, save, accept, prices, approval, details) are not
	 *    in the map: no visitor reads them in a link, so they stay English everywhere.
	 */
	const PATH_WORDS = array(
		'en' => array('area' => self::SEGMENT_AREA, 'request' => self::SEGMENT_REQUEST, 'invitation' => 'invitation', 'quotes' => 'quotes', 'orders' => 'orders', 'customers' => 'customers', 'company' => 'company', 'new' => 'new', 'pdf' => 'pdf', 'customer-pdf' => 'customer-pdf', 'activity' => 'activity', 'customer-area' => 'customer-area', 'company-request' => 'company-account-request', 'approvals' => 'approvals', 'addresses' => 'addresses', 'edit' => 'edit', 'agents' => 'ai-agents', 'security' => 'security', 'checkout' => 'checkout', 'checkout-or-quote' => 'checkout-or-quote', 'payment' => 'payment', 'quote' => 'quote', 'request-quote' => 'request-quote', 'quote-requested' => 'quote-requested', 'save' => 'save', 'savedcarts' => 'saved-carts'),
		'cs' => array('area' => 'partnerska-zona', 'request' => 'stante-se-partnerem', 'invitation' => 'pozvanka', 'quotes' => 'nabidky', 'orders' => 'objednavky', 'customers' => 'zakaznici', 'company' => 'firma', 'new' => 'nova', 'customer-pdf' => 'pdf-zakaznika', 'activity' => 'aktivita', 'customer-area' => 'zakaznicka-zona', 'company-request' => 'zadost-o-firemni-ucet', 'approvals' => 'schvalovani', 'addresses' => 'adresy', 'edit' => 'upravit', 'agents' => 'ai-agenti', 'security' => 'zabezpeceni-uctu', 'checkout' => 'pokladna', 'checkout-or-quote' => 'pokladna-nebo-nabidka', 'payment' => 'platba', 'quote' => 'nabidka', 'request-quote' => 'zadost-o-nabidku', 'quote-requested' => 'nabidka-vyzadana', 'save' => 'ulozit', 'savedcarts' => 'ulozene-kosiky'),
		'da' => array('area' => 'partneromraade', 'request' => 'bliv-partner', 'invitation' => 'invitation', 'quotes' => 'tilbud', 'orders' => 'ordrer', 'customers' => 'kunder', 'company' => 'virksomhed', 'new' => 'ny', 'customer-pdf' => 'kunde-pdf', 'activity' => 'aktivitet', 'customer-area' => 'kundeomraade', 'company-request' => 'anmod-om-virksomhedskonto', 'approvals' => 'godkendelser', 'addresses' => 'adresser', 'edit' => 'rediger', 'agents' => 'ai-agenter', 'security' => 'kontosikkerhed', 'checkout' => 'kasse', 'checkout-or-quote' => 'kasse-eller-tilbud', 'payment' => 'betaling', 'quote' => 'tilbuddet', 'request-quote' => 'anmod-om-tilbud', 'quote-requested' => 'tilbud-anmodet', 'save' => 'gem', 'savedcarts' => 'gemte-kurve'),
		'de' => array('area' => 'partnerbereich', 'request' => 'partner-werden', 'invitation' => 'einladung', 'quotes' => 'angebote', 'orders' => 'auftraege', 'customers' => 'kunden', 'company' => 'firma', 'new' => 'neu', 'customer-pdf' => 'kunden-pdf', 'activity' => 'aktivitaet', 'customer-area' => 'kundenbereich', 'company-request' => 'firmenkonto-anfragen', 'approvals' => 'freigaben', 'addresses' => 'adressen', 'edit' => 'bearbeiten', 'agents' => 'ki-agenten', 'security' => 'kontosicherheit', 'checkout' => 'kasse', 'checkout-or-quote' => 'kasse-oder-angebot', 'payment' => 'zahlung', 'quote' => 'angebot', 'request-quote' => 'angebot-anfragen', 'quote-requested' => 'angebot-angefragt', 'save' => 'speichern', 'savedcarts' => 'gespeicherte-warenkoerbe'),
		'fr' => array('area' => 'espace-partenaire', 'request' => 'devenir-partenaire', 'quotes' => 'devis', 'orders' => 'commandes', 'customers' => 'clients', 'company' => 'societe', 'new' => 'nouveau', 'customer-pdf' => 'pdf-client', 'activity' => 'activite', 'customer-area' => 'espace-client', 'company-request' => 'demande-compte-societe', 'approvals' => 'validations', 'addresses' => 'adresses', 'edit' => 'modifier', 'agents' => 'agents-ia', 'security' => 'securite-du-compte', 'checkout' => 'caisse', 'checkout-or-quote' => 'caisse-ou-devis', 'payment' => 'paiement', 'quote' => 'offre', 'request-quote' => 'demander-un-devis', 'quote-requested' => 'devis-demande', 'save' => 'enregistrer', 'savedcarts' => 'paniers-enregistres'),
		'fr-ca' => array('quotes' => 'soumissions', 'checkout-or-quote' => 'caisse-ou-soumission', 'quote' => 'soumission', 'request-quote' => 'demander-une-soumission', 'quote-requested' => 'soumission-demandee'),
		'es' => array('area' => 'area-de-socios', 'request' => 'hacerse-socio', 'invitation' => 'invitacion', 'quotes' => 'presupuestos', 'orders' => 'pedidos', 'customers' => 'clientes', 'company' => 'empresa', 'new' => 'nuevo', 'customer-pdf' => 'pdf-cliente', 'activity' => 'actividad', 'customer-area' => 'area-de-clientes', 'company-request' => 'solicitar-cuenta-de-empresa', 'approvals' => 'aprobaciones', 'addresses' => 'direcciones', 'edit' => 'editar', 'agents' => 'agentes-ia', 'security' => 'seguridad-de-la-cuenta', 'checkout' => 'finalizar-compra', 'checkout-or-quote' => 'compra-o-presupuesto', 'payment' => 'pago', 'quote' => 'presupuesto', 'request-quote' => 'solicitar-presupuesto', 'quote-requested' => 'presupuesto-solicitado', 'save' => 'guardar', 'savedcarts' => 'carritos-guardados'),
		'fi' => array('area' => 'kumppaniportaali', 'request' => 'ryhdy-kumppaniksi', 'invitation' => 'kutsu', 'quotes' => 'tarjoukset', 'orders' => 'tilaukset', 'customers' => 'asiakkaat', 'company' => 'yritys', 'new' => 'uusi', 'customer-pdf' => 'asiakas-pdf', 'activity' => 'tapahtumat', 'customer-area' => 'asiakasportaali', 'company-request' => 'yritystilin-hakemus', 'approvals' => 'hyvaksynnat', 'addresses' => 'osoitteet', 'edit' => 'muokkaa', 'agents' => 'tekoalyagentit', 'security' => 'tilin-suojaus', 'checkout' => 'kassa', 'checkout-or-quote' => 'kassa-tai-tarjous', 'payment' => 'maksu', 'quote' => 'tarjous', 'request-quote' => 'pyyda-tarjous', 'quote-requested' => 'tarjous-pyydetty', 'save' => 'tallenna', 'savedcarts' => 'tallennetut-ostoskorit'),
		'hu' => array('area' => 'partnerportal', 'request' => 'legyen-partnerunk', 'invitation' => 'meghivo', 'quotes' => 'arajanlatok', 'orders' => 'rendelesek', 'customers' => 'ugyfelek', 'company' => 'ceg', 'new' => 'uj', 'customer-pdf' => 'ugyfel-pdf', 'activity' => 'tevekenyseg', 'customer-area' => 'ugyfelportal', 'company-request' => 'ceges-fiok-igenylese', 'approvals' => 'jovahagyasok', 'addresses' => 'cimek', 'edit' => 'szerkesztes', 'agents' => 'ai-ugynokok', 'security' => 'fiokbiztonsag', 'checkout' => 'penztar', 'checkout-or-quote' => 'penztar-vagy-arajanlat', 'payment' => 'fizetes', 'quote' => 'arajanlat', 'request-quote' => 'arajanlat-kerese', 'quote-requested' => 'arajanlat-elkuldve', 'save' => 'mentes', 'savedcarts' => 'mentett-kosarak'),
		'it' => array('area' => 'area-partner', 'request' => 'diventa-partner', 'invitation' => 'invito', 'quotes' => 'preventivi', 'orders' => 'ordini', 'customers' => 'clienti', 'company' => 'azienda', 'new' => 'nuovo', 'customer-pdf' => 'pdf-cliente', 'activity' => 'attivita', 'customer-area' => 'area-clienti', 'company-request' => 'richiesta-conto-aziendale', 'approvals' => 'approvazioni', 'addresses' => 'indirizzi', 'edit' => 'modifica', 'agents' => 'agenti-ia', 'security' => 'sicurezza-account', 'checkout' => 'cassa', 'checkout-or-quote' => 'cassa-o-preventivo', 'payment' => 'pagamento', 'quote' => 'preventivo', 'request-quote' => 'richiedi-preventivo', 'quote-requested' => 'preventivo-richiesto', 'save' => 'salva', 'savedcarts' => 'carrelli-salvati'),
		'nb' => array('area' => 'partneromrade', 'request' => 'bli-partner', 'invitation' => 'invitasjon', 'quotes' => 'tilbud', 'orders' => 'ordrer', 'customers' => 'kunder', 'company' => 'firma', 'new' => 'ny', 'customer-pdf' => 'kunde-pdf', 'activity' => 'aktivitet', 'customer-area' => 'kundeomrade', 'company-request' => 'be-om-firmakonto', 'approvals' => 'godkjenninger', 'addresses' => 'adresser', 'edit' => 'endre', 'agents' => 'ki-agenter', 'security' => 'kontosikkerhet', 'checkout' => 'kasse', 'checkout-or-quote' => 'kasse-eller-tilbud', 'payment' => 'betaling', 'quote' => 'tilbudet', 'request-quote' => 'be-om-tilbud', 'quote-requested' => 'tilbud-forespurt', 'save' => 'lagre', 'savedcarts' => 'lagrede-handlekurver'),
		'nl' => array('area' => 'partneromgeving', 'request' => 'partner-worden', 'invitation' => 'uitnodiging', 'quotes' => 'offertes', 'orders' => 'bestellingen', 'customers' => 'klanten', 'company' => 'bedrijf', 'new' => 'nieuw', 'customer-pdf' => 'klant-pdf', 'activity' => 'activiteit', 'customer-area' => 'klantomgeving', 'company-request' => 'bedrijfsaccount-aanvragen', 'approvals' => 'goedkeuringen', 'addresses' => 'adressen', 'edit' => 'bewerken', 'agents' => 'ai-agents', 'security' => 'accountbeveiliging', 'checkout' => 'afrekenen', 'checkout-or-quote' => 'afrekenen-of-offerte', 'payment' => 'betaling', 'quote' => 'offerte', 'request-quote' => 'offerte-aanvragen', 'quote-requested' => 'offerte-aangevraagd', 'save' => 'opslaan', 'savedcarts' => 'opgeslagen-winkelwagens'),
		'pl' => array('area' => 'strefa-partnera', 'request' => 'zostan-partnerem', 'invitation' => 'zaproszenie', 'quotes' => 'oferty', 'orders' => 'zamowienia', 'customers' => 'klienci', 'company' => 'firma', 'new' => 'nowy', 'customer-pdf' => 'pdf-klienta', 'activity' => 'aktywnosc', 'customer-area' => 'strefa-klienta', 'company-request' => 'wniosek-o-konto-firmowe', 'approvals' => 'zatwierdzenia', 'addresses' => 'adresy', 'edit' => 'edytuj', 'agents' => 'agenci-ai', 'security' => 'bezpieczenstwo-konta', 'checkout' => 'kasa', 'checkout-or-quote' => 'kasa-lub-oferta', 'payment' => 'platnosc', 'quote' => 'oferta', 'request-quote' => 'zapytanie-ofertowe', 'quote-requested' => 'zapytanie-wyslane', 'save' => 'zapisz', 'savedcarts' => 'zapisane-koszyki'),
		'pt-br' => array('area' => 'area-do-parceiro', 'request' => 'seja-parceiro', 'invitation' => 'convite', 'quotes' => 'orcamentos', 'orders' => 'pedidos', 'customers' => 'clientes', 'company' => 'empresa', 'new' => 'novo', 'customer-pdf' => 'pdf-cliente', 'activity' => 'atividade', 'customer-area' => 'area-do-cliente', 'company-request' => 'solicitar-conta-empresarial', 'approvals' => 'aprovacoes', 'addresses' => 'enderecos', 'edit' => 'editar', 'agents' => 'agentes-ia', 'security' => 'seguranca-da-conta', 'checkout' => 'finalizar-compra', 'checkout-or-quote' => 'compra-ou-orcamento', 'payment' => 'pagamento', 'quote' => 'orcamento', 'request-quote' => 'solicitar-orcamento', 'quote-requested' => 'orcamento-solicitado', 'save' => 'salvar', 'savedcarts' => 'carrinhos-salvos'),
		'pt-pt' => array('area' => 'area-de-parceiro', 'request' => 'tornar-se-parceiro', 'invitation' => 'convite', 'quotes' => 'orcamentos', 'orders' => 'encomendas', 'customers' => 'clientes', 'company' => 'empresa', 'new' => 'novo', 'customer-pdf' => 'pdf-cliente', 'activity' => 'atividade', 'customer-area' => 'area-de-cliente', 'company-request' => 'pedir-conta-empresarial', 'approvals' => 'aprovacoes', 'addresses' => 'moradas', 'edit' => 'editar', 'agents' => 'agentes-ia', 'security' => 'seguranca-da-conta', 'checkout' => 'finalizar-compra', 'checkout-or-quote' => 'compra-ou-orcamento', 'payment' => 'pagamento', 'quote' => 'orcamento', 'request-quote' => 'pedir-orcamento', 'quote-requested' => 'orcamento-pedido', 'save' => 'guardar', 'savedcarts' => 'carrinhos-guardados'),
		'ro' => array('area' => 'portal-partener', 'request' => 'devino-partener', 'invitation' => 'invitatie', 'quotes' => 'oferte', 'orders' => 'comenzi', 'customers' => 'clienti', 'company' => 'companie', 'new' => 'nou', 'customer-pdf' => 'pdf-client', 'activity' => 'activitate', 'customer-area' => 'cont-client', 'company-request' => 'solicitare-cont-companie', 'approvals' => 'aprobari', 'addresses' => 'adrese', 'edit' => 'editare', 'agents' => 'agenti-ai', 'security' => 'securitate-cont', 'checkout' => 'finalizare-comanda', 'checkout-or-quote' => 'comanda-sau-oferta', 'payment' => 'plata', 'quote' => 'oferta', 'request-quote' => 'cere-oferta', 'quote-requested' => 'oferta-ceruta', 'save' => 'salveaza', 'savedcarts' => 'cosuri-salvate'),
		'ru' => array('area' => 'kabinet-partnera', 'request' => 'stat-partnerom', 'invitation' => 'priglashenie', 'quotes' => 'predlozheniya', 'orders' => 'zakazy', 'customers' => 'klienty', 'company' => 'kompaniya', 'new' => 'novyi', 'customer-pdf' => 'pdf-klienta', 'activity' => 'aktivnost', 'customer-area' => 'lichnyi-kabinet', 'company-request' => 'zapros-akkaunta-kompanii', 'approvals' => 'soglasovaniya', 'addresses' => 'adresa', 'edit' => 'izmenit', 'agents' => 'ii-agenty', 'security' => 'bezopasnost', 'checkout' => 'oformlenie-zakaza', 'checkout-or-quote' => 'zakaz-ili-predlozhenie', 'payment' => 'oplata', 'quote' => 'predlozhenie', 'request-quote' => 'zaprosit-predlozhenie', 'quote-requested' => 'zapros-otpravlen', 'save' => 'sokhranit', 'savedcarts' => 'sokhranennye-korziny'),
		'sk' => array('area' => 'partnerska-zona', 'request' => 'stat-sa-partnerom', 'invitation' => 'pozvanka', 'quotes' => 'cenove-ponuky', 'orders' => 'objednavky', 'customers' => 'zakaznici', 'company' => 'firma', 'new' => 'novy', 'customer-pdf' => 'pdf-zakaznika', 'activity' => 'aktivita', 'customer-area' => 'zakaznicka-zona', 'company-request' => 'ziadost-o-firemny-ucet', 'approvals' => 'schvalenia', 'addresses' => 'adresy', 'edit' => 'upravit', 'agents' => 'ai-agenti', 'security' => 'zabezpecenie-uctu', 'checkout' => 'pokladna', 'checkout-or-quote' => 'pokladna-alebo-ponuka', 'payment' => 'platba', 'quote' => 'cenova-ponuka', 'request-quote' => 'ziadost-o-ponuku', 'quote-requested' => 'ponuka-vyziadana', 'save' => 'ulozit', 'savedcarts' => 'ulozene-kosiky'),
		'sv' => array('area' => 'partneromrade', 'request' => 'bli-partner', 'invitation' => 'inbjudan', 'quotes' => 'offerter', 'orders' => 'order', 'customers' => 'kunder', 'company' => 'foretag', 'new' => 'ny', 'customer-pdf' => 'kund-pdf', 'activity' => 'aktivitet', 'customer-area' => 'kundomrade', 'company-request' => 'ansok-om-foretagskonto', 'approvals' => 'godkannanden', 'addresses' => 'adresser', 'edit' => 'andra', 'agents' => 'ai-agenter', 'security' => 'kontosakerhet', 'checkout' => 'kassa', 'checkout-or-quote' => 'kassa-eller-offert', 'payment' => 'betalning', 'quote' => 'offert', 'request-quote' => 'begar-offert', 'quote-requested' => 'offert-begard', 'save' => 'spara', 'savedcarts' => 'sparade-varukorgar'),
		'tr' => array('area' => 'is-ortagi-paneli', 'request' => 'is-ortagi-ol', 'invitation' => 'davet', 'quotes' => 'teklifler', 'orders' => 'siparisler', 'customers' => 'musteriler', 'company' => 'firma', 'new' => 'yeni', 'customer-pdf' => 'musteri-pdf', 'activity' => 'etkinlik', 'customer-area' => 'musteri-paneli', 'company-request' => 'firma-hesabi-talebi', 'approvals' => 'onaylar', 'addresses' => 'adresler', 'edit' => 'duzenle', 'agents' => 'yapay-zeka-ajanlari', 'security' => 'hesap-guvenligi', 'checkout' => 'siparisi-tamamla', 'checkout-or-quote' => 'siparis-veya-teklif', 'payment' => 'odeme', 'quote' => 'teklif', 'request-quote' => 'teklif-iste', 'quote-requested' => 'teklif-istendi', 'save' => 'kaydet', 'savedcarts' => 'kayitli-sepetler'),
	);

	/**
	 * @param string $langTag A language tag (de-DE) or code (de); '' for the current language
	 * @return string[] The address words of that language, logical name => word (see PATH_WORDS).
	 *                  Complete: what the language does not name is the English word.
	 */
	public static function getPathWords($langTag = '') {

		if ((string) $langTag === '') {
			$langTag = (string) KenedoPlatform::p()->getLanguageTag();
		}

		// A language written differently per country (pt-PT, pt-BR, fr-CA) has a row under its full
		// tag; it may name only the words that differ from the language code's row
		$tag = strtolower((string) $langTag);
		$code = substr($tag, 0, 2);

		$words = (isset(self::PATH_WORDS[$tag]) && $tag !== $code) ? self::PATH_WORDS[$tag] : array();
		$words += (isset(self::PATH_WORDS[$code]) ? self::PATH_WORDS[$code] : array());

		return $words + self::PATH_WORDS['en'];
	}

	/**
	 * For reading an address: the words besides the language's own that still lead to the same place -
	 * the language code's row under a full-tag row (fr for fr-CA), then English.
	 *
	 * @param string $langTag A language tag or code; '' for the current language
	 * @return string[][] Word lists, logical name => word, in the order they are tried
	 */
	protected static function getFallbackPathWords($langTag = '') {

		if ((string) $langTag === '') {
			$langTag = (string) KenedoPlatform::p()->getLanguageTag();
		}

		$tag = strtolower((string) $langTag);
		$code = substr($tag, 0, 2);

		$lists = array();
		if ($tag !== $code && isset(self::PATH_WORDS[$tag]) && isset(self::PATH_WORDS[$code])) {
			$lists[] = self::PATH_WORDS[$code];
		}
		$lists[] = self::PATH_WORDS['en'];

		return $lists;
	}

	/**
	 * For building an address: the word a language uses for one of the logical names.
	 *
	 * @param string $key     A logical name (see PATH_WORDS): quotes, orders, customers, new, pdf ...
	 * @param string $langTag A language tag or code; '' for the current language
	 * @return string The word; $key itself for a name the map does not know (apply, save, accept ...)
	 */
	public static function getPathWord($key, $langTag = '') {
		$words = self::getPathWords($langTag);
		return isset($words[$key]) ? $words[$key] : (string) $key;
	}

	/**
	 * For reading an address: the logical name a word of it stands for. The language's own word and
	 * the English word are both understood (old links keep working).
	 *
	 * @param string $word    A word of the address
	 * @param string $langTag A language tag or code; '' for the current language
	 * @return string The logical name; $word itself for a word the map does not know (a number, a
	 *                form target)
	 */
	public static function getPathKey($word, $langTag = '') {

		$word = (string) $word;
		$key = array_search($word, self::getPathWords($langTag), true);

		foreach (self::getFallbackPathWords($langTag) as $words) {
			if ($key !== false) {
				break;
			}
			$key = array_search($word, $words, true);
		}

		return ($key === false) ? $word : (string) $key;
	}

	/**
	 * For reading the FIRST word of an address: whether it is the word of a logical name - the
	 * language's own or the English one. Unlike getPathKey() it does not let an unknown word through,
	 * so the logical name itself (/request, /area) is not an address unless it is also the word.
	 *
	 * @param string $word    A word of the address
	 * @param string $key     A logical name (see PATH_WORDS)
	 * @param string $langTag A language tag or code; '' for the current language
	 * @return bool
	 */
	public static function isPathWord($word, $key, $langTag = '') {
		$word = (string) $word;
		if ($word === '') {
			return false;
		}
		if ($word === self::getPathWord($key, $langTag)) {
			return true;
		}
		foreach (self::getFallbackPathWords($langTag) as $words) {
			if (isset($words[$key]) && $words[$key] === $word) {
				return true;
			}
		}
		// English as getPathWord() spells it: a word missing in the English row is the logical name
		return ($word === self::getPathWord($key, 'en'));
	}

	/**
	 * The partner area's link, before routing - `view=`, so the router can turn it into the address
	 * of its menu item (or, without one, into .../partner-area).
	 *
	 * Everything in the area has an address under it - see
	 * ConfigboxControllerCommerce2Partner::getUrlSegments() for how the parameters become words:
	 *   tab=quotes                          .../quotes
	 *   tab=quotes, quote_id=12             .../quotes/12
	 *   tab=quotes, quote_id=12, act=pdf    .../quotes/12/pdf
	 *   tab=customers, act=new              .../customers/new
	 * The words are the language's own (.../angebote/12/pdf in German) - PATH_WORDS holds them. The
	 * parameters given here are always the logical, English names.
	 * Anything else in $params stays a query parameter (the list filters).
	 *
	 * @param string $tab    quotes | orders | customers | company | '' for the area's first tab
	 * @param array  $params Further parameters: quote_id, order_id, customer_party_id, act, filters
	 * @return string
	 */
	public static function getAreaLink($tab = '', array $params = array()) {

		$link = 'index.php?option=com_configbox&view=commerce2partner'.(($tab !== '') ? '&tab='.rawurlencode($tab) : '');

		foreach ($params as $key => $value) {
			$link .= '&'.rawurlencode($key).'='.rawurlencode((string) $value);
		}

		return $link;
	}

	/** What can be done with a quote or an order by its address: act => the task that does it. */
	const DOCUMENT_ACTS = array(
		'quote' => array('' => 'showQuote', 'pdf' => 'downloadPdf', 'customer-pdf' => 'downloadPdf', 'accept' => 'acceptQuote', 'prices' => 'setCustomerPrices', 'approval' => 'decideApproval', 'details' => 'saveQuoteDetails', 'amend' => 'amendQuote', 'copy' => 'copyQuote', 'deal' => 'setDeal', 'customer' => 'setQuoteCustomer'),
		'order' => array('' => 'showOrder', 'pdf' => 'downloadPdf'),
	);

	/**
	 * @return string[] The partner area's tabs, tab => label
	 */
	public static function getTabs() {

		$tabs = array(
			'overview'  => KText::_('COMMERCE2_PARTNER_TAB_OVERVIEW', 'Overview'),
			'quotes'    => KText::_('COMMERCE2_PARTNER_TAB_QUOTES', 'Quotes'),
			'orders'    => KText::_('COMMERCE2_PARTNER_TAB_ORDERS', 'Orders'),
			'customers' => KText::_('COMMERCE2_PARTNER_TAB_CUSTOMERS', 'Customers'),
			'savedcarts' => KText::_('SAVED_CARTS_TAB', 'Saved carts'),
			'company'   => KText::_('COMMERCE2_PARTNER_TAB_COMPANY', 'Company'),
			// What the person's own AI assistants did here as them - their own entries, nobody else's.
			'activity'  => KText::_('AGENTLOG_TITLE', 'Agent activity'),
		);

		// Only where this person may save carts, or has saved one
		if (ConfigboxSavedCarts::isOffered() == false) {
			unset($tabs['savedcarts']);
		}

		// "AI agents": how to let an assistant work with this account (ConfigboxViewAgentaccess holds
		// the content). Not there where the store closed the door to customers' assistants.
		if (ConfigboxAgentAccess::isSwitchedOn()) {
			$tabs['agents'] = KText::_('AGENT_PAGE_TITLE', 'AI agents');
		}

		// "Account security": password, authenticator app, backup codes, passkeys (ConfigboxViewAccountsecurity holds the content).
		if (ConfigboxAccountSecurity::isAvailable()) {
			$tabs['security'] = KText::_('ACCOUNT_TAB_TITLE', 'Account');
		}

		return $tabs;
	}

	/**
	 * The link of a quote or an order, before routing. Somebody who works for an approved sales
	 * partner gets the address inside the partner area (.../partner-area/quotes/12); everybody else
	 * the plain one of the storefront's quote and order pages.
	 *
	 * @param string $type   quote | order
	 * @param int    $id
	 * @param string $act    '' to show it, or a key of DOCUMENT_ACTS (pdf, customer-pdf, accept, prices, approval, details)
	 * @param array  $params Further query parameters (placed=1)
	 * @return string
	 */
	public static function getDocumentLink($type, $id, $act = '', array $params = array()) {

		$type = ($type === 'order') ? 'order' : 'quote';
		$act = isset(self::DOCUMENT_ACTS[$type][$act]) ? $act : '';

		if (self::isCurrentUserInArea()) {
			$area = array($type.'_id' => (int) $id);
			if ($act !== '') {
				$area['act'] = $act;
			}
			return self::getAreaLink($type.'s', $area + $params);
		}

		// Somebody who buys for themselves finds the same pages inside the customer area. Its
		// addresses know what is shown and downloaded; the forms keep their plain targets.
		if (in_array($act, array('', 'pdf'), true) && ConfigboxCommerce2CustomerArea::isCurrentUserInArea()) {
			$area = array($type.'_id' => (int) $id);
			if ($act !== '') {
				$area['act'] = $act;
			}
			return ConfigboxCommerce2CustomerArea::getAreaLink($type.'s', $area + $params);
		}

		$link = 'index.php?option=com_configbox&controller='.(($type === 'order') ? 'commerce2order' : 'commerce2quotes')
			.'&task='.self::DOCUMENT_ACTS[$type][$act].'&'.$type.'_id='.(int) $id;

		if ($act === 'customer-pdf') {
			$link .= '&copy=customer';
		}

		foreach ($params as $key => $value) {
			$link .= '&'.rawurlencode($key).'='.rawurlencode((string) $value);
		}

		return $link;
	}

	/**
	 * The link of a quote or an order for ONE person, before routing - whoever is signed in right now.
	 *
	 * getDocumentLink() answers for the signed-in person. A link that leaves the process - in a tool
	 * answer an AI assistant hands to its person, in a feed - is built while nobody is signed in, and
	 * used to fall back to the plain controller address (?controller=commerce2quotes&task=downloadPdf
	 * &quote_id=12). This gives the address the person finds the document under when they open it:
	 * inside the partner area for somebody who works for an approved sales partner, inside the
	 * customer area for everybody else. Both route to words (.../customer-area/quotes/12/pdf, in the
	 * language's own words) on every platform that routes the areas.
	 *
	 * @param string $type    quote | order
	 * @param int    $id
	 * @param string $act     '' to show it, or pdf, customer-pdf (see DOCUMENT_ACTS)
	 * @param int    $partyId The person the link is for
	 * @return string
	 */
	public static function getDocumentLinkForParty($type, $id, $act, $partyId) {

		$type = ($type === 'order') ? 'order' : 'quote';
		$act = isset(self::DOCUMENT_ACTS[$type][$act]) ? $act : '';

		$area = array($type.'_id' => (int) $id);

		if ($act !== '') {
			$area['act'] = $act;
		}

		if ($partyId && self::isEnabled() && self::getApprovedPartnerForParty((int) $partyId)) {
			return self::getAreaLink($type.'s', $area);
		}

		if ($partyId && in_array($act, array('', 'pdf'), true) && ConfigboxCommerce2Settings::isEnabled()) {
			return ConfigboxCommerce2CustomerArea::getAreaLink($type.'s', $area);
		}

		return 'index.php?option=com_configbox&controller='.(($type === 'order') ? 'commerce2order' : 'commerce2quotes')
			.'&task='.self::DOCUMENT_ACTS[$type][$act].'&'.$type.'_id='.(int) $id.(($act === 'customer-pdf') ? '&copy=customer' : '');
	}

	/**
	 * @return int The product list the partner area's "Configure a product" button leads to, as the
	 *             store chose it in its settings; 0 when it chose none (getProductListUrl() then takes
	 *             the shop's "continue shopping" list).
	 */
	public static function getAreaProductListId() {
		return max(0, (int) ConfigboxCommerce2Settings::get('partner_area_list_id', 0));
	}

	/**
	 * @return string The address "Configure a product" leads to: the list the store chose for the partner
	 *                area, else the shop's "continue shopping" list (Settings, Checkout); '' when it
	 *                chose neither, or when that list is gone or unpublished - no button then.
	 */
	public static function getProductListUrl() {

		// The host has the product pages (Magento): there is no list to choose, the shop's start page it is.
		if (KenedoPlatform::p()->hostOwnsProductPages()) {
			return ConfigboxStorefrontCatalogHelper::getProductListUrl(0, false);
		}

		$listId = self::getAreaProductListId();

		if (!$listId) {
			$listId = (int) CbSettings::getInstance()->get('continue_list_id');
		}

		if (!$listId) {
			return '';
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__configbox_lists` WHERE `id` = ".$listId." AND `published` = '1'");

		if (!(int) $db->loadResult()) {
			return '';
		}

		return ConfigboxStorefrontCatalogHelper::getProductListUrl($listId, false);
	}

	/**
	 * @return bool Whether the signed-in person works for an approved sales partner - the people the
	 *              partner area is for, and whose quote and order pages live inside it.
	 */
	public static function isCurrentUserInArea() {

		if (self::isEnabled() == false || KenedoPlatform::p()->isLoggedIn() == false) {
			return false;
		}

		$partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();

		return ($partyId && self::getApprovedPartnerForParty($partyId)) ? true : false;
	}

	/**
	 * Which buttons finish a configuration for this visitor. Kept for templates and views that ask here; the answer
	 * is ConfigboxBuyingOptions::forConfigurator()'s, for everybody and not only a sales partner's people.
	 *
	 * @param int $productId The product configured; 0 = leave the product's own price switches out
	 * @return bool[] quote, cart, quoteNeedsLogin
	 */
	public static function getConfiguratorFinishOptions($productId = 0) {
		return ConfigboxBuyingOptions::forConfigurator($productId);
	}


	/**
	 * Where "Back" on a quote or order page leads for somebody of a sales partner: the page of the
	 * partner area they came from (the overview, a filtered list, a customer) - remembered for the
	 * visit, so it is still right after the page reloaded itself (saving prices on a quote). Anybody
	 * else, and anybody who came from elsewhere (the checkout, an e-mail), gets the list given.
	 *
	 * The address comes from the Referer header and is used only when it is a page of the partner
	 * area on this site - nothing a link from outside could set.
	 *
	 * @param string $key      What the page is, e.g. quote_12
	 * @param string $fallback The routed address of the list
	 * @return string
	 */
	public static function getBackUrl($key, $fallback) {

		$inCustomerArea = (self::isCurrentUserInArea() == false && ConfigboxCommerce2CustomerArea::isCurrentUserInArea());

		if (self::isCurrentUserInArea() == false && $inCustomerArea == false) {
			return $fallback;
		}

		$areaLink = $inCustomerArea ? ConfigboxCommerce2CustomerArea::getAreaLink() : self::getAreaLink();
		$areaView = $inCustomerArea ? 'commerce2customer' : 'commerce2partner';

		$sessionKey = 'commerce2_back_'.preg_replace('/[^a-z0-9_]/i', '_', (string) $key);
		$referer = isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : '';
		$host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';
		$here = isset($_SERVER['REQUEST_URI']) ? (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH) : '';
		$parts = ($referer !== '') ? parse_url($referer) : false;

		if (is_array($parts) && isset($parts['host'], $parts['path']) && $host !== ''
			&& strcasecmp($parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : ''), $host) === 0) {

			$query = isset($parts['query']) ? (string) $parts['query'] : '';

			// The area's own address, without what the host puts behind it (.html).
			$area = (string) parse_url((string) KLink::getRoute($areaLink, false), PHP_URL_PATH);
			$area = preg_replace('/\.[a-z]+$/i', '', $area);

			$inArea = (strpos($area, 'index.php') === false)
				? ($area !== '' && ($parts['path'] === $area || strpos($parts['path'], $area.'/') === 0 || strpos($parts['path'], $area.'.') === 0))
				: (preg_match('/(^|&)view='.$areaView.'(&|$)/', $query) === 1);

			// The page itself is no place to go back to, and neither is another quote or order page.
			$documentWords = array_unique(array(self::getPathWord('quotes'), self::getPathWord('orders'), self::getPathWord('quotes', 'en'), self::getPathWord('orders', 'en')));
			$isDocument = (preg_match('#/('.implode('|', array_map('preg_quote', $documentWords)).')/\d+#', $parts['path']) === 1 || preg_match('/(^|&)(quote_id|order_id)=\d/', $query) === 1);

			if ($inArea && !$isDocument && $parts['path'] !== $here) {
				$back = $parts['path'].(($query !== '') ? '?'.$query : '');
				KSession::set($sessionKey, $back);
				return $back;
			}
		}

		$remembered = KSession::get($sessionKey, '');

		return (is_string($remembered) && $remembered !== '' && $remembered[0] === '/' && substr($remembered, 0, 2) !== '//') ? $remembered : $fallback;
	}

	/**
	 * @return string The link of the page a sales partner account is requested on, before routing
	 */
	public static function getRequestLink() {
		return 'index.php?option=com_configbox&view=commerce2partnerrequest';
	}

	public static function getStateForParty($personPartyId) {

		if (self::isEnabled() == false) {
			return 'none';
		}

		$partner = self::getPartnerForParty($personPartyId);

		if ($partner) {
			return ($partner->status === self::STATUS_APPROVED) ? self::STATUS_APPROVED : self::STATUS_SUSPENDED;
		}

		$employee = self::getEmployee($personPartyId);

		// A request for a company account to buy with (ConfigboxCommerce2CustomerArea) is not a
		// request for a sales partner account - the partner pages do not speak of it.
		if ($employee && ConfigboxCommerce2CustomerArea::isCompanyRequest($employee)) {
			return 'none';
		}

		if ($employee && in_array($employee->status, array(self::STATUS_PENDING, self::STATUS_REJECTED), true)) {
			return (string) $employee->status;
		}

		return 'none';
	}

	/**
	 * Writes down that a person is an approved employee of a company (whoever asked, or nobody did).
	 *
	 * @param int $partnerId
	 * @param int $personPartyId
	 */
	protected static function markEmployeeApproved($partnerId, $personPartyId) {

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		// The row says what the person is in: a sales partner's employee, or one of a company that buys.
		$company = self::getPartner($partnerId);
		$type = ($company && $company->company_type !== ConfigboxCommerce2Company::TYPE_SALES_PARTNER) ? ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER : ConfigboxCommerce2Company::TYPE_SALES_PARTNER;

		$db->setPreparedQuery("INSERT INTO `#__cbx_company_user` (`party_id`, `company_id`, `status`, `request_type`, `decided_at`, `created_at`, `updated_at`)
			VALUES (:party, :partner, 'approved', :type, :now, :now2, :now3)
			ON DUPLICATE KEY UPDATE `company_id` = VALUES(`company_id`), `status` = 'approved', `request_type` = VALUES(`request_type`),
				`decided_at` = IF(`status` = 'approved' AND `decided_at` IS NOT NULL, `decided_at`, VALUES(`decided_at`)), `updated_at` = VALUES(`updated_at`)", array(
			'party' => (int) $personPartyId, 'partner' => (int) $partnerId, 'type' => $type, 'now' => $now, 'now2' => $now, 'now3' => $now,
		));
		$db->query();

		self::$employeeByParty = array();
	}

	/**
	 * The store decides a person's request: approve them as an employee of one of its sales partner
	 * companies, or decline. Idempotent - deciding the same thing twice changes nothing but the note.
	 *
	 * Approving ties the person to the company, puts them in its customer group, hands the customers
	 * they kept to the company, sends them the welcome e-mail (once, when the store switched that on)
	 * and fires `partner.decided`.
	 *
	 * @param int    $employeeId
	 * @param string $status          approved | rejected
	 * @param string $note            Shown to the person.
	 * @param int    $decidedByUserId The host user deciding (0 from the CLI).
	 * @param int    $partnerId       Approving: the company the person belongs to.
	 * @return object The employee row.
	 * @throws KenedoValidationException|KenedoNotFoundException
	 */
	public static function decideEmployee($employeeId, $status, $note = '', $decidedByUserId = 0, $partnerId = 0) {

		$employee = self::getEmployeeById($employeeId);

		if (!$employee) {
			throw new KenedoNotFoundException('There is no sales partner account request with ID '.(int) $employeeId.'.');
		}

		if (!in_array($status, array(self::STATUS_APPROVED, self::STATUS_REJECTED), true)) {
			throw new KenedoValidationException('"'.$status.'" is not a decision. Use one of: approved, rejected.');
		}

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$partyId = (int) $employee->party_id;
		$partner = null;

		if ($status === self::STATUS_APPROVED) {

			$partner = self::getPartner($partnerId);

			if (!$partner) {
				throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_JOIN_CHOOSE', 'Choose the company the applicant belongs to.'));
			}
		}

		$db->startTransaction();

		try {

			// Whatever company they were with before - a person has one. Somebody who is declined keeps
			// the company they buy with: asking for a partner account costs nobody their own company.
			$former = !empty($employee->company_id) ? self::getPartner((int) $employee->company_id) : null;
			$keepsFormer = ($former && !$partner && $former->company_type !== ConfigboxCommerce2Company::TYPE_SALES_PARTNER);

			if ($former && $keepsFormer == false && (!$partner || (int) $former->id !== (int) $partner->id)) {
				$db->setQuery("DELETE FROM `#__cbx_party_relationship` WHERE `relation` = 'works_at' AND `from_party_id` = ".$partyId." AND `to_party_id` = ".(int) $former->party_id);
				$db->query();
			}

			if ($partner) {
				self::addPersonParty((int) $partner->id, $partyId);

				// Invited as a supervisor by one of the partner's supervisors (ConfigboxCommerce2PartnerTeam::joinFromInvitation()).
				if (isset($employee->info['partner_role']) && $employee->info['partner_role'] === ConfigboxCommerce2PartnerTeam::ROLE_SUPERVISOR) {
					$db->setPreparedQuery("UPDATE `#__cbx_party_relationship` SET `partner_role` = 'supervisor' WHERE `relation` = 'works_at' AND `from_party_id` = :person AND `to_party_id` = :company",
						array('person' => $partyId, 'company' => (int) $partner->party_id));
					$db->query();
				}
			}

			$db->setPreparedQuery("UPDATE `#__cbx_company_user`
				SET `status` = :status, `company_id` = :partner, `decision_note` = :note, `decided_at` = :now, `decided_by_user_id` = :user, `updated_at` = :now2
				WHERE `id` = :id", array(
				'status'  => $status,
				'partner' => $partner ? (int) $partner->id : ($keepsFormer ? (int) $former->id : null),
				'note'    => (trim((string) $note) !== '') ? trim((string) $note) : null,
				'now'     => $now,
				'user'    => $decidedByUserId ? (int) $decidedByUserId : null,
				'now2'    => $now,
				'id'      => (int) $employee->id,
			));
			$db->query();

			$db->commitTransaction();

		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		self::flushCache();

		if ($partner) {
			self::applyCustomerGroup((int) $partner->id);
		}

		KLog::log('Sales partner account request '.$employee->id.' (party '.$partyId.') set to "'.$status.'"'.($partner ? ' for partner '.$partner->id.' ("'.$partner->company_name.'")' : '').' by user '.(int) $decidedByUserId.'.', 'debug');

		if ($partner && $partner->status === self::STATUS_APPROVED && empty($employee->welcome_sent_at) && ConfigboxCommerce2PartnerMail::welcomeIsAutomatic()) {
			// Told once, on the way in; the back office can send the e-mail again by hand.
			ConfigboxCommerce2PartnerMail::sendWelcomeToEmployee((int) $employee->id);
		}

		if ($status === self::STATUS_REJECTED && $employee->status !== self::STATUS_REJECTED) {
			// Told once, when the decision is made; declining what is already declined writes nothing.
			ConfigboxCommerce2PartnerMail::sendDeclineToApplicant((int) $employee->id);
		}

		if ($status !== $employee->status || (int) $employee->company_id !== (int) ($partner ? $partner->id : 0)) {
			ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::ACCOUNT_REQUEST_DECIDED, (int) $employee->id, array('status' => array((string) $employee->status, $status)), array(), $status.':'.$now);
		}

		return self::getEmployeeById($employee->id);
	}

	/**
	 * Makes a sales partner company out of what a person said about theirs when asking - for a request
	 * from a company the store does not keep yet. The store then approves the person for it and
	 * completes the record: what it holds from here on is the store's data, not the applicant's.
	 *
	 * @param int    $employeeId
	 * @param string $companyName The name the store wants the company to have ('' = as the person typed it)
	 * @param int    $managerId   The regional sales manager (0 = nobody yet)
	 * @return object The partner row.
	 * @throws KenedoValidationException|KenedoNotFoundException
	 */
	public static function createPartnerForEmployee($employeeId, $companyName = '', $managerId = 0) {

		$employee = self::getEmployeeById($employeeId);

		if (!$employee) {
			throw new KenedoNotFoundException('There is no sales partner account request with ID '.(int) $employeeId.'.');
		}

		$companyName = (trim((string) $companyName) !== '') ? trim((string) $companyName) : trim((string) $employee->company_name);

		if ($companyName === '') {
			$label = KText::_('COMMERCE2_PARTNER_FIELD_COMPANY', 'Company name');
			$message = sprintf(KText::_('COMMERCE2_PARTNER_FIELD_MISSING', 'Please fill in: %s.'), $label);
			throw new KenedoValidationException($message, array(array('field' => 'company_name', 'label' => $label, 'message' => $message)));
		}

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$columns = ConfigboxUpdateHelper::getColumnNames('#__cbx_company');

		$partner = new stdClass();

		foreach (self::getApplicationFields(false) as $name => $field) {
			// What they wrote to the store about themselves is the request's, not the company's.
			if ($name !== 'application_note' && isset($columns[$name]) && isset($employee->info[$name])) {
				$partner->$name = (string) $employee->info[$name];
			}
		}

		if (!empty($partner->country_code) && isset($columns['country_id'])) {
			$partner->country_id = ConfigboxCommerce2Company::getCountryIdForCode($partner->country_code);
		}

		// The preferred currency asked for - if the store still has it enabled.
		if (isset($partner->preferred_currency_id)) {
			$partner->preferred_currency_id = ConfigboxDocumentCurrency::getEnabled((int) $partner->preferred_currency_id) ? (int) $partner->preferred_currency_id : null;
		}

		$partner->id = null;
		$partner->company_type = ConfigboxCommerce2Company::TYPE_SALES_PARTNER;
		$partner->company_name = mb_substr($companyName, 0, 255);
		$partner->party_id = self::createOrganizationParty($partner);
		$partner->status = self::STATUS_APPROVED;
		$partner->pricing_mode = 'inherit';
		$partner->may_place_orders = 1;
		$partner->customer_disclosure = 'inherit';
		// A sales partner has a customer group. The one the applicant's own account is in - so nobody's
		// prices change by being approved - else the store's default group. The store changes it on
		// the company's record.
		$partner->customer_group_id = ConfigboxCommerce2Company::getDefaultPartnerGroupId(array((int) $employee->party_id));
		$partner->applied_at = $now;
		$partner->created_at = $now;
		$partner->updated_at = $now;
		KenedoPlatform::getDb()->insertObject('#__cbx_company', $partner, 'id');

		if ($managerId) {
			self::setManager((int) $partner->id, $managerId);
		}

		self::flushCache();

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::COMPANY_CREATED, (int) $partner->id, array(), array('accountRequestId' => (int) $employee->id), 'created');

		return self::getPartner((int) $partner->id);
	}

	// ================================================================================================
	// The company's party, and its people
	// ================================================================================================

	/**
	 * Creates the organization party that stands for a company on documents.
	 *
	 * @param object $profile company_name, company_email, company_phone, tax_id
	 * @return int the party id
	 */
	public static function createOrganizationParty($profile) {

		$partyModel = KenedoModel::getModel('ConfigboxModelParty');

		$organization = ConfigboxCommerce2Party::emptyPartyRecord($partyModel);
		$organization->kind = 'organization';
		$organization->is_anonymous = 0;
		$organization->platform_user_id = null;
		$organization->display_name = isset($profile->company_name) ? trim((string) $profile->company_name) : '';
		$organization->email = !empty($profile->company_email) ? (string) $profile->company_email : null;
		$organization->phone = !empty($profile->company_phone) ? (string) $profile->company_phone : null;
		$organization->tax_id = !empty($profile->tax_id) ? (string) $profile->tax_id : null;

		$partyModel->prepareForStorage($organization);
		$partyModel->store($organization);

		return (int) $organization->id;
	}

	/**
	 * Copies name, e-mail, phone and tax id from the partner record onto its organization party -
	 * documents and the party lists read the party.
	 *
	 * @param int $partnerId
	 */
	public static function syncOrganizationParty($partnerId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_company` WHERE `id` = ".(int) $partnerId);
		$partner = $db->loadObject();

		if (!$partner || empty($partner->party_id)) {
			return;
		}

		$update = new stdClass();
		$update->id = (int) $partner->party_id;
		$update->display_name = (string) $partner->company_name;
		$update->email = ($partner->company_email !== null && $partner->company_email !== '') ? $partner->company_email : null;
		$update->phone = ($partner->company_phone !== null && $partner->company_phone !== '') ? $partner->company_phone : null;
		$update->tax_id = ($partner->tax_id !== null && $partner->tax_id !== '') ? $partner->tax_id : null;
		$update->updated_at = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$db->updateObject('#__cbx_party', $update, 'id');
	}

	/**
	 * The people who sign in for a company.
	 *
	 * @param int $partnerId
	 * @return object[] party_id, display_name, email, employee_id, requested_at, decided_at, welcome_sent_at
	 */
	/**
	 * The store's sign-in page - ConfigBox's or the platform's, the setting `login_page` decides - set
	 * to bring the customer back to a page of the partner pages.
	 *
	 * @param string $link Where to come back to, before routing
	 * @return string
	 * @see ConfigboxLoginHelper::getLoginUrl()
	 */
	public static function getLoginUrl($link) {
		return ConfigboxLoginHelper::getLoginUrl(KLink::getRoute($link, false));
	}

	public static function getPeople($partnerId) {

		$partner = self::getPartner($partnerId);

		if (!$partner) {
			return array();
		}

		$memberIds = ConfigboxCommerce2Party::getMemberIds((int) $partner->party_id);

		if (!$memberIds) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		// A contact without an address of its own is reached at the address of its shop account.
		$db->setQuery("SELECT p.`id` AS `party_id`, p.`display_name`,
				COALESCE(NULLIF(p.`email`, ''), (SELECT u.`billing_email` FROM `#__configbox_users` AS u WHERE u.`platform_user_id` = p.`platform_user_id` AND u.`is_temporary` = 0 ORDER BY u.`id` LIMIT 1)) AS `email`,
				(SELECT u.`id` FROM `#__configbox_users` AS u WHERE u.`platform_user_id` = p.`platform_user_id` AND p.`platform_user_id` > 0 AND u.`is_temporary` = 0 ORDER BY u.`id` LIMIT 1) AS `shop_user_id`,
				e.`id` AS `employee_id`, e.`requested_at`, e.`decided_at`, e.`welcome_sent_at`
			FROM `#__cbx_party` AS p
			LEFT JOIN `#__cbx_company_user` AS e ON e.`party_id` = p.`id`
			WHERE p.`id` IN (".implode(',', array_map('intval', $memberIds)).") ORDER BY p.`display_name`");
		$people = $db->loadObjectList();

		return $people ? $people : array();
	}

	/**
	 * Makes a person party one of the company's employees - approved, whether or not they asked.
	 * Does nothing when they already are.
	 *
	 * @param int $partnerId
	 * @param int $personPartyId
	 */
	public static function addPersonParty($partnerId, $personPartyId) {

		$partner = self::getPartner($partnerId);

		if (!$partner || (int) $personPartyId === 0) {
			throw new KenedoNotFoundException('There is no sales partner with ID '.(int) $partnerId.'.');
		}

		if (in_array((int) $personPartyId, ConfigboxCommerce2Party::getMemberIds((int) $partner->party_id), true)) {
			self::markEmployeeApproved((int) $partner->id, (int) $personPartyId);
			// A sales partner's person: out of the "Direct customers" the store gave them by itself, into
			// "Sales partners" now (ConfigboxSetupGroups). A company that buys for itself changes no group here.
			if ($partner->company_type === ConfigboxCommerce2Company::TYPE_SALES_PARTNER) {
				ConfigboxSetupGroups::onBecamePartner(ConfigboxCommerce2Party::getPlatformUserIdOfParty((int) $personPartyId));
			}
			return;
		}

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$db = KenedoPlatform::getDb();

		// A person belongs to one company: joining this one is leaving the other.
		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_party_relationship` WHERE `relation` = 'works_at' AND `from_party_id` = :person AND `to_party_id` != :company",
			array('person' => (int) $personPartyId, 'company' => (int) $partner->party_id));
		$leaving = array();
		foreach ((array) $db->loadResultList() as $formerId) {
			$leaving[(int) $formerId] = ConfigboxApiRepresentation::get('member', (int) $formerId);
		}

		$db->setQuery("DELETE FROM `#__cbx_party_relationship` WHERE `relation` = 'works_at' AND `from_party_id` = ".(int) $personPartyId." AND `to_party_id` != ".(int) $partner->party_id);
		$db->query();

		foreach ($leaving as $formerId => $before) {
			ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::MEMBER_REMOVED, $formerId, array(), array(), 'removed', $before);
		}

		$relation = new stdClass();
		$relation->id = null;
		$relation->from_party_id = (int) $personPartyId;
		$relation->to_party_id = (int) $partner->party_id;
		$relation->relation = 'works_at';
		$relation->is_primary = 1;
		$relation->valid_from = $now;
		$relation->valid_to = null;

		if ($partner->company_type !== ConfigboxCommerce2Company::TYPE_SALES_PARTNER) {
			// In a company that buys for itself everybody has a role; the first one in administers it.
			$relation->role = (count(ConfigboxCommerce2Party::getMemberIds((int) $partner->party_id)) === 0) ? ConfigboxCommerce2Mandate::ROLE_ADMIN : ConfigboxCommerce2Mandate::ROLE_BUYER;
		}
		$relation->created_at = $now;
		$relation->updated_at = $now;
		KenedoPlatform::getDb()->insertObject('#__cbx_party_relationship', $relation, 'id');

		self::markEmployeeApproved((int) $partner->id, (int) $personPartyId);

		// A sales partner's person: out of the "Direct customers" the store gave them by itself, into
		// "Sales partners" now (ConfigboxSetupGroups). A company that buys for itself changes no group here.
		if ($partner->company_type === ConfigboxCommerce2Company::TYPE_SALES_PARTNER) {
			ConfigboxSetupGroups::onBecamePartner(ConfigboxCommerce2Party::getPlatformUserIdOfParty((int) $personPartyId));
		}

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::MEMBER_ADDED, (int) $relation->id, array(), array(), 'added');

		self::flushCache();
		ConfigboxCommerce2Mandate::flushCache();
		self::adoptCustomers($partnerId);
	}

	/**
	 * Customers belong to the company, not to the employee who entered them. Whatever an employee
	 * kept under their own name (from before the company was approved, or before they joined it)
	 * becomes the company's - so the whole list is in one place, for every colleague and on the
	 * company's record, and stays when the employee leaves. A paused company adopts nothing.
	 *
	 * @param int $partnerId
	 * @return int How many customers changed hands.
	 */
	public static function adoptCustomers($partnerId) {

		$partner = self::getPartner($partnerId);

		if (!$partner || $partner->status !== self::STATUS_APPROVED) {
			return 0;
		}

		$memberIds = ConfigboxCommerce2Party::getMemberIds((int) $partner->party_id);

		if (!$memberIds) {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_party` SET `owner_agent_party_id` = :company WHERE `owner_agent_party_id` IN (:members)",
			array('company' => (int) $partner->party_id, 'members' => array_map('intval', $memberIds)));
		$db->query();

		return (int) $db->getAffectedRows();
	}

	/**
	 * The store adds one of its customers to a company, by the e-mail address of their shop account.
	 *
	 * Only somebody who has an account can sign in for a company - so an address nobody registered
	 * with is refused with what to do about it, rather than creating a login behind anybody's back.
	 *
	 * @param int    $partnerId
	 * @param string $email
	 * @return int the person's party id
	 * @throws KenedoValidationException
	 */
	public static function addPersonByEmail($partnerId, $email) {

		$email = trim((string) $email);

		if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_EMAIL_INVALID', 'That e-mail address is not valid.'));
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__configbox_users`
			WHERE `billing_email` = '".$db->getEscaped($email)."' AND `platform_user_id` IS NOT NULL AND `platform_user_id` != 0 AND `is_temporary` = 0
			ORDER BY `id` LIMIT 1");
		$cbUserId = (int) $db->loadResult();

		if ($cbUserId === 0) {
			throw new KenedoValidationException(sprintf(KText::_('COMMERCE2_PARTNER_PERSON_NO_ACCOUNT', 'Nobody has a shop account with the address %s. Ask them to register in the shop first, then add them here.'), $email));
		}

		return self::addPersonByCbUser($partnerId, $cbUserId);
	}

	/**
	 * Lets the owner of a shop account sign in for a company.
	 *
	 * @param int $partnerId
	 * @param int $cbUserId The shop account (configbox_users).
	 * @return int The person's party id.
	 * @throws KenedoValidationException When there is no such account, or they sign in for another sales partner.
	 */
	public static function addPersonByCbUser($partnerId, $cbUserId) {

		ConfigboxGuestAccount::assertConfirmed((int) $cbUserId);

		$personPartyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser((int) $cbUserId);

		if ($personPartyId === 0) {
			throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_PERSON_NO_SUCH_ACCOUNT', 'That is not a registered shop account.'));
		}

		$other = self::getPartnerForParty($personPartyId);

		if ($other && (int) $other->id !== (int) $partnerId) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `display_name` FROM `#__cbx_party` WHERE `id` = :id", array('id' => $personPartyId));
			throw new KenedoValidationException(sprintf(KText::_('COMMERCE2_PARTNER_PERSON_ELSEWHERE', '%1$s already signs in for %2$s.'), (string) $db->loadResult(), $other->company_name));
		}

		self::addPersonParty($partnerId, $personPartyId);
		self::applyCustomerGroup($partnerId);

		return $personPartyId;
	}

	/**
	 * The registered shop accounts matching a search text - for choosing who signs in for a company.
	 * Without a text, the newest accounts.
	 *
	 * @param string $search Part of a name, an e-mail address, a company name or a city.
	 * @param int    $limit
	 * @return array[] id, name, email, company, place, companyId, companyName (the company they belong to now, if any)
	 */
	public static function searchShopAccounts($search, $limit = 25) {

		$db = KenedoPlatform::getDb();
		$search = trim((string) $search);
		$params = array();
		$where = "u.`is_temporary` = 0 AND u.`platform_user_id` IS NOT NULL AND u.`platform_user_id` != 0";

		// Every word has to be somewhere in the account's data.
		foreach (array_slice(array_filter(preg_split('/\s+/', $search)), 0, 5) as $index => $word) {
			$like = '%'.addcslashes($word, '%_\\').'%';
			$fields = array();
			foreach (array('billing_first_name', 'billing_last_name', 'billing_email', 'billing_company_name', 'billing_city') as $field) {
				$name = 'w'.$index.$field;
				$fields[] = "u.`".$field."` LIKE :".$name;
				$params[$name] = $like;
			}
			$where .= " AND (".implode(' OR ', $fields).")";
		}

		$db->setPreparedQuery("SELECT u.`id`, u.`billing_first_name`, u.`billing_last_name`, u.`billing_email`, u.`billing_company_name`, u.`billing_city`,
				c.`id` AS `company_id`, c.`company_name`, c.`company_type`
			FROM `#__configbox_users` AS u
			LEFT JOIN `#__cbx_party` AS p ON p.`platform_user_id` = u.`platform_user_id`
			LEFT JOIN `#__cbx_party_relationship` AS r ON r.`from_party_id` = p.`id` AND r.`relation` = 'works_at' AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
			LEFT JOIN `#__cbx_company` AS c ON c.`party_id` = r.`to_party_id`
			WHERE ".$where."
			ORDER BY ".(($search === '') ? "u.`id` DESC" : "u.`billing_last_name`, u.`billing_first_name`, u.`id`")."
			LIMIT ".max(1, (int) $limit), $params);

		$accounts = array();

		foreach ((array) $db->loadObjectList() as $row) {
			$name = trim($row->billing_first_name.' '.$row->billing_last_name);
			$accounts[] = array(
				'id'          => (int) $row->id,
				'name'        => ($name !== '') ? $name : (string) $row->billing_email,
				'email'       => (string) $row->billing_email,
				'company'     => trim((string) $row->billing_company_name),
				'place'       => trim((string) $row->billing_city),
				'companyId'   => (int) $row->company_id,
				'companyName' => (string) $row->company_name,
				// Somebody of another sales partner has to be taken off it there first (addPersonByCbUser()).
				'movable'     => ((string) $row->company_type !== ConfigboxCommerce2Company::TYPE_SALES_PARTNER),
			);
		}

		return $accounts;
	}

	/**
	 * Takes a person off a company. Their account stays; they are a regular customer again.
	 *
	 * @param int $partnerId
	 * @param int $personPartyId
	 */
	public static function removePersonParty($partnerId, $personPartyId) {

		$partner = self::getPartner($partnerId);

		if (!$partner) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("DELETE FROM `#__cbx_party_relationship` WHERE `relation` = 'works_at' AND `from_party_id` = ".(int) $personPartyId." AND `to_party_id` = ".(int) $partner->party_id);
		$db->query();

		// No longer an employee - and free to ask again.
		$db->setQuery("DELETE FROM `#__cbx_company_user` WHERE `party_id` = ".(int) $personPartyId." AND `company_id` = ".(int) $partner->id);
		$db->query();

		self::flushCache();
	}

	/**
	 * Names the regional sales manager who looks after a partner.
	 *
	 * @param int $partnerId
	 * @param int $managerId 0 = nobody
	 * @throws KenedoValidationException when there is no such manager
	 */
	public static function setManager($partnerId, $managerId) {

		$db = KenedoPlatform::getDb();
		$managerId = (int) $managerId;

		if ($managerId) {
			$db->setQuery("SELECT COUNT(*) FROM `#__cbx_regional_sales_manager` WHERE `id` = ".$managerId);
			if ((int) $db->loadResult() === 0) {
				throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_MANAGER_UNKNOWN', 'That regional sales manager does not exist any more. Choose another one.'));
			}
		}

		// Explicit SQL: updateObject() leaves NULLs out, and "nobody" is a NULL.
		$db->setQuery("UPDATE `#__cbx_company` SET `regional_sales_manager_id` = ".($managerId ? $managerId : 'NULL')." WHERE `id` = ".(int) $partnerId);
		$db->query();

		self::$byParty = array();
	}

	// ================================================================================================
	// Which company a request is about, and a company's own status
	// ================================================================================================

	/**
	 * A company name reduced to what identifies the company: lower case, no punctuation, no legal form.
	 * "Montage Nord GmbH & Co. KG" and "montage-nord" both become "montage nord".
	 *
	 * @param string $name
	 * @return string
	 */
	public static function normalizeCompanyName($name) {

		$name = mb_strtolower(trim((string) $name));
		$name = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name);
		$name = preg_replace('/\b(gmbh|mbh|ag|kg|og|ug|se|eu|ek|gbr|co|ltd|limited|llc|inc|corp|corporation|plc|sa|sarl|sas|srl|spa|bv|nv|ab|as|oy|aps|sro|doo|kft|sp z o o|company|und|and|the)\b/u', ' ', $name);

		return trim(preg_replace('/\s+/u', ' ', $name));
	}

	/**
	 * The store's sales partners whose name looks like the company a person named when asking - so
	 * whoever decides the request is shown the company the person most likely belongs to.
	 *
	 * Looks like: the same name once legal form and punctuation are gone, one name containing the
	 * other, or names that are at least 80 % alike.
	 *
	 * @param string $companyName The name as the person typed it.
	 * @return object[] id, company_name, partner_code, status, city, country_code - the closest first
	 */
	public static function findSimilar($companyName) {

		$name = self::normalizeCompanyName($companyName);

		if ($name === '') {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `company_name`, `partner_code`, `status`, `city`, `country_code` FROM `#__cbx_company` WHERE `company_type` = 'sales_partner' AND ".ConfigboxCommerce2ManagerScope::getPartnerCondition('`id`'));

		$matches = array();

		foreach ((array) $db->loadObjectList() as $other) {

			$otherName = self::normalizeCompanyName($other->company_name);

			if ($otherName === '') {
				continue;
			}

			if ($otherName === $name) {
				$score = 100.0;
			}
			elseif (mb_strlen($name) >= 4 && mb_strlen($otherName) >= 4 && (mb_strpos($otherName, $name) !== false || mb_strpos($name, $otherName) !== false)) {
				$score = 90.0;
			}
			else {
				similar_text($name, $otherName, $score);
			}

			if ($score >= 80) {
				$other->score = $score;
				$matches[] = $other;
			}
		}

		usort($matches, function($a, $b) { return ($b->score <=> $a->score) ?: strcasecmp($a->company_name, $b->company_name); });

		return $matches;
	}

	/**
	 * The store pauses a company or takes it back: `suspended` | `approved` (= active). There is no
	 * approving a company - the store keeps its companies itself; what is approved is the employee
	 * (decideEmployee()). Idempotent.
	 *
	 * @param int      $partnerId
	 * @param string   $status           approved | suspended
	 * @param string   $note             Shown to the company's employees with the status.
	 * @param int      $decidedByUserId  The host user (0 from the CLI).
	 * @return object The partner row.
	 * @throws KenedoValidationException|KenedoNotFoundException
	 */
	public static function setStatus($partnerId, $status, $note = '', $decidedByUserId = 0) {

		$partner = self::getPartner($partnerId);

		if (!$partner) {
			throw new KenedoNotFoundException('There is no sales partner with ID '.(int) $partnerId.'.');
		}

		if (!ConfigboxCommerceEnums::isValid('companyStatus', $status)) {
			throw new KenedoValidationException('"'.$status.'" is not a sales partner status. Use one of: '.implode(', ', ConfigboxCommerceEnums::keys('companyStatus')).'.');
		}

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		$db->setPreparedQuery("UPDATE `#__cbx_company` SET `status` = :status, `decision_note` = :note, `decided_at` = :now, `decided_by_user_id` = :user, `updated_at` = :now2 WHERE `id` = :id", array(
			'status' => $status,
			'note'   => (trim((string) $note) !== '') ? trim((string) $note) : null,
			'now'    => $now,
			'user'   => $decidedByUserId ? (int) $decidedByUserId : null,
			'now2'   => $now,
			'id'     => (int) $partner->id,
		));
		$db->query();

		self::flushCache();

		if ($status === self::STATUS_APPROVED) {
			self::applyCustomerGroup((int) $partner->id);
			self::adoptCustomers((int) $partner->id);
		}

		KLog::log('Company '.$partner->id.' ("'.$partner->company_name.'") set to "'.$status.'" by user '.(int) $decidedByUserId.'.', 'debug');

		if ($status !== $partner->status) {
			ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::COMPANY_STATUS_CHANGED, (int) $partner->id, array('status' => array((string) $partner->status, $status)), array('note' => (trim((string) $note) !== '') ? trim((string) $note) : null), $status.':'.$now);
		}

		return self::getPartner($partner->id);
	}

	/**
	 * A company's customer group reaches its people the moment they are looked up - see
	 * ConfigboxCommerce2Company::getCustomerGroupIdForPlatformUser(). Nothing is copied onto the shop
	 * accounts, so there is nothing to apply; what is left to do after a change is to forget what this
	 * request already looked up.
	 *
	 * @param int $partnerId
	 */
	public static function applyCustomerGroup($partnerId) {
		ConfigboxCommerce2Company::flushCache();
	}

	/**
	 * Whether a party's company may place binding orders at all - accept a quote, or order (as
	 * opposed to quotes only). A party that is no partner's is not restricted by this at all - the
	 * question only exists for partners. Whether it may order STRAIGHT FROM THE CART is
	 * mayOrderDirectly(): a partner whose prices come on request orders by accepting a quote whose
	 * prices the store released, never from the cart.
	 *
	 * @param int $partyId
	 * @return bool
	 */
	public static function mayPlaceOrders($partyId) {
		return (self::getPermissionOrderBlocker($partyId) === '');
	}

	/**
	 * Whether a party's company may order straight from the cart (Add to cart, checkout, place_order):
	 * mayPlaceOrders() and its prices are not on request.
	 *
	 * @param int $partyId
	 * @return bool
	 */
	public static function mayOrderDirectly($partyId) {
		return (self::getOrderBlocker($partyId) === '');
	}

	/**
	 * Why a party's company may not place an order at all (also not by accepting a quote): the store
	 * did not allow it to order, or it is not active. '' when it may.
	 *
	 * @param int $partyId
	 * @return string
	 */
	public static function getPermissionOrderBlocker($partyId) {

		$partner = self::getPartnerForParty($partyId);

		if (!$partner) {
			return '';
		}

		if ($partner->status !== self::STATUS_APPROVED || (int) $partner->may_place_orders !== 1) {
			return KText::_('COMMERCE2_PARTNER_MAY_NOT_ORDER', 'Your company can raise quotes, but the store has not enabled it to place orders. Ask the store to turn the quote into an order.');
		}

		return '';
	}

	/**
	 * Why a party's company may not order straight from the cart - the one answer the storefront, the
	 * checkout and the MCP place_order give.
	 *
	 * Two reasons, in this order: the store did not allow the company to order at all
	 * (getPermissionOrderBlocker()), or its quotes are priced on request - then nothing in its cart has
	 * a price the store released, so it orders by accepting a quote once the store released its prices.
	 *
	 * @param int $partyId
	 * @return string '' when it may order from the cart, else the sentence to show
	 */
	public static function getOrderBlocker($partyId) {

		$blocker = self::getPermissionOrderBlocker($partyId);

		return ($blocker !== '') ? $blocker : self::getPricingOrderBlocker($partyId);
	}

	/**
	 * The second reason of getOrderBlocker() alone: the company's quotes are priced on request. Holds
	 * for every order straight from the cart, also one the company places for itself.
	 *
	 * @param int $partyId
	 * @return string '' or the sentence to show
	 */
	public static function getPricingOrderBlocker($partyId) {

		$partner = self::getPartnerForParty($partyId);

		if (!$partner || self::getEffectivePricingMode($partner) !== 'on_request') {
			return '';
		}

		return KText::_('COMMERCE2_PARTNER_PRICES_ON_REQUEST_NO_ORDER', 'Your company gets its prices from the store on request, so it cannot order straight from the cart. Request a quote - once the store has released its prices, you can accept it as your order.');
	}

	/**
	 * How the company's quotes get their prices, everything counted: a customer group that may not
	 * see prices, then the company's own choice, then the customer group's, then the store setting
	 * (Commerce2QuoteService::pickPricingMode()).
	 *
	 * @param object $partner A cbx_company row
	 * @return string auto | on_request
	 */
	public static function getEffectivePricingMode($partner) {

		$groupId = !empty($partner->customer_group_id) ? (int) $partner->customer_group_id : 0;
		$group = $groupId ? ConfigboxUserHelper::getGroupData($groupId) : null;
		$canSeePricing = (!$group || !empty($group->enable_see_pricing));

		return Commerce2QuoteService::pickPricingMode($canSeePricing, $partner, $group);
	}

	/**
	 * Whether a sales partner's settings say less than they seem to: it may place orders, but its prices
	 * come on request - so it cannot order straight from the cart (getOrderBlocker()), only accept a
	 * quote once the store released its prices. Said on its form, in the store settings and in the
	 * setup checklist.
	 *
	 * @param object $partner A cbx_company row
	 * @return bool
	 */
	public static function hasOrderPricingConflict($partner) {

		if (!$partner || $partner->company_type !== ConfigboxCommerce2Company::TYPE_SALES_PARTNER) {
			return false;
		}

		return ((int) $partner->may_place_orders === 1 && self::getEffectivePricingMode($partner) === 'on_request');
	}

	/**
	 * @return object[] The active sales partners whose settings contradict each other (hasOrderPricingConflict()), by name
	 */
	public static function getPartnersWithOrderPricingConflict() {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_company` WHERE `company_type` = 'sales_partner' AND `status` = 'approved' AND `may_place_orders` = 1 ORDER BY `company_name`");

		$found = array();

		foreach ((array) $db->loadObjectList() as $row) {
			if (self::hasOrderPricingConflict($row)) {
				$found[] = $row;
			}
		}

		return $found;
	}

	/**
	 * @return string required | optional - the store's default for whether a sales partner's documents
	 *                must name the customer they are for.
	 */
	public static function getStoreCustomerDisclosure() {

		$mode = ConfigboxCommerce2Settings::get('partner_customer_disclosure', 'required');

		return ConfigboxCommerceEnums::isValid('customerDisclosure', $mode) ? $mode : 'required';
	}

	/**
	 * @param object $partner A cbx_company row.
	 * @return string required | optional - the partner's own setting, else the store's.
	 */
	public static function getCustomerDisclosure($partner) {

		if ($partner && isset($partner->customer_disclosure) && ConfigboxCommerceEnums::isValid('customerDisclosure', $partner->customer_disclosure)) {
			return (string) $partner->customer_disclosure;
		}

		return self::getStoreCustomerDisclosure();
	}

	/**
	 * Whether a document this person raises WITHOUT naming a customer is one "for an undisclosed
	 * customer" - and whether that is allowed at all.
	 *
	 * A sales partner sells on: what it quotes and orders is for a customer of its own. The store
	 * decides whether it wants to know who - per partner, with a store-wide default:
	 *   required  every document of the partner names one of the customers it keeps here
	 *   optional  the partner may leave the customer out; the document then says so
	 *
	 * Somebody who is not an approved partner buys for themselves, and nothing is undisclosed.
	 *
	 * @param int $authorPartyId
	 * @param int $customerPartyId
	 * @return bool true when the document is for a customer the partner does not disclose
	 * @throws KenedoValidationException when the partner has to name the customer and did not
	 */
	public static function resolveUndisclosedCustomer($authorPartyId, $customerPartyId) {

		if ((int) $authorPartyId !== (int) $customerPartyId) {
			return false;
		}

		$partner = self::getApprovedPartnerForParty($authorPartyId);

		if (!$partner) {
			return false;
		}

		if (self::getCustomerDisclosure($partner) === 'optional') {
			return true;
		}

		throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_CUSTOMER_REQUIRED', 'Quotes and orders of a sales partner name the customer they are for. Please choose one of your customers, or add the customer first.'));
	}

	/** Forget what this request has read (after a write made behind this class's back). */
	public static function flushCache() {
		ConfigboxCommerce2Company::flushCache();
		// Which partners a regional sales manager sees follows what was just written.
		ConfigboxCommerce2ManagerScope::flushCache();
		self::$byParty = array();
		self::$employeeByParty = array();
		ConfigboxCommerce2PartnerTeam::flushCache();
	}

}
