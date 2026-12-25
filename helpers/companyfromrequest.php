<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCompanyFromRequest — "A new company" when an account request is approved: the store fills in the
 * whole company form (in a dialog on the back office's Account requests and on the storefront page Approvals),
 * and the company is stored together with the approval.
 *
 *  - getDraft(): the company as the request describes it, on top of a new company's defaults.
 *  - getFormProperties(): the fields of the form - those of the company model (ConfigboxModelCompany), a store's
 *    own ones included, without what only an existing company has.
 *  - readPosted(): the draft with what the form sent.
 *  - create(): stores it the way the company form does (validation, events, organization party).
 *
 * Deciding stays with ConfigboxApprovals: it calls create() while the request is locked, so a company is only
 * made for a request that still waits and that the person may decide.
 *
 * Events: onConfigBoxCompanyFromRequestDraft, onConfigBoxCompanyFromRequestFields,
 * onConfigBoxBeforeCompanyFromRequest, onConfigBoxAfterCompanyFromRequest
 * (docs/customization/com_configbox_events_and_observers.md).
 */
class ConfigboxCompanyFromRequest {

	/** What the form leaves out: set by the approval itself, or there only once the company exists. */
	const LEFT_OUT = array('id', 'company_type', 'status', 'change_requested', 'decision_note', 'application_note');

	/** @var int The account request a company is being stored for, 0 otherwise (the company.created webhook names it) */
	protected static $currentRequestId = 0;

	/** @return bool Whether a request of this kind ends in a company (a sales partner's or a direct customer's) */
	public static function isCompanyRequestType($type) {
		return in_array($type, array(ConfigboxApprovals::TYPE_SALES_PARTNER, ConfigboxApprovals::TYPE_DIRECT_CUSTOMER), true);
	}

	/** @return int */
	public static function getCurrentRequestId() {
		return self::$currentRequestId;
	}

	/**
	 * The company type a request of this kind makes.
	 *
	 * @param string $type ConfigboxApprovals::TYPE_SALES_PARTNER | TYPE_DIRECT_CUSTOMER
	 * @return string
	 */
	public static function getCompanyType($type) {
		return ($type === ConfigboxApprovals::TYPE_SALES_PARTNER) ? ConfigboxCommerce2Company::TYPE_SALES_PARTNER : ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER;
	}

	/**
	 * What the person said about their company, as columns of the company record.
	 *
	 * @param string $type
	 * @param object $request The account request (`info`, `company_name`, `email`)
	 * @return array column => value; what they left empty is not in it
	 */
	public static function getRequestValues($type, $request) {

		$info = is_array($request->info) ? $request->info : array();
		$columns = ConfigboxUpdateHelper::getColumnNames('#__cbx_company');
		$values = array();

		if ($type === ConfigboxApprovals::TYPE_SALES_PARTNER) {
			$names = array_keys(ConfigboxCommerce2Partner::getApplicationFields(false));
		}
		else {
			$names = array('tax_id', 'address_line1', 'address_line2', 'postal_code', 'city', 'country_code', 'state_id', 'contact_first_name', 'contact_last_name', 'company_phone', 'preferred_currency_id');
		}

		foreach ($names as $name) {
			// What they wrote to the store about themselves is the request's, not the company's.
			if ($name !== 'application_note' && isset($columns[$name]) && isset($info[$name]) && trim((string) $info[$name]) !== '') {
				$values[$name] = (string) $info[$name];
			}
		}

		// The preferred currency asked for - if the store still has it enabled.
		if (isset($values['preferred_currency_id']) && !ConfigboxDocumentCurrency::getEnabled((int) $values['preferred_currency_id'])) {
			unset($values['preferred_currency_id']);
		}

		if (!empty($values['country_code']) && isset($columns['country_id'])) {
			$values['country_id'] = ConfigboxCommerce2Company::getCountryIdForCode($values['country_code']);
		}

		if ($type !== ConfigboxApprovals::TYPE_SALES_PARTNER && trim((string) $request->email) !== '') {
			$values['company_email'] = (string) $request->email;
		}

		$values['company_name'] = mb_substr(trim((string) $request->company_name), 0, 255);

		return $values;
	}

	/**
	 * A new company as the request describes it.
	 *
	 * @param string $type
	 * @param object $request
	 * @return object The record the form starts with
	 */
	public static function getDraft($type, $request) {

		$model = self::getModel();
		$draft = new stdClass();

		foreach ($model->getProperties() as $name => $property) {
			if ($property->getStorageKind() !== 'layout') {
				$draft->$name = $property->getPropertyDefinition('default', null);
			}
		}

		foreach (self::getRequestValues($type, $request) as $name => $value) {
			$draft->$name = $value;
		}

		$draft->id = 0;
		$draft->company_type = self::getCompanyType($type);
		$draft->status = ConfigboxCommerce2Partner::STATUS_APPROVED;

		// A sales partner has a customer group: the one the applicant's own account is in - so nobody's prices
		// change by being approved - else the store's default group.
		if ($type === ConfigboxApprovals::TYPE_SALES_PARTNER) {
			$draft->customer_group_id = ConfigboxCommerce2Company::getDefaultPartnerGroupId(array((int) $request->party_id));
		}

		// The company a regional sales manager adds is theirs to look after.
		if (ConfigboxCommerce2ManagerScope::isRestricted()) {
			$draft->regional_sales_manager_id = ConfigboxCommerce2ManagerScope::getCurrentManagerId();
		}

		KenedoObserver::triggerEvent('onConfigBoxCompanyFromRequestDraft', array(&$draft, $type, $request));

		return $draft;
	}

	/**
	 * The form's fields in their order, with the groups they stand in.
	 *
	 * @param string $type
	 * @return KenedoProperty[] name => property
	 */
	public static function getFormProperties($type) {

		$companyType = self::getCompanyType($type);
		$fields = array();

		foreach (self::getModel()->getProperties() as $name => $property) {

			if (in_array($name, self::LEFT_OUT, true) || $property->getPropertyDefinition('invisible') || $property->getType() === 'childentries') {
				continue;
			}

			// Territories only while the store works with them.
			if ($property->getType() === 'salesterritories' && ConfigboxCommerce2Territory::isEnabled() == false) {
				continue;
			}

			$appliesWhen = $property->getPropertyDefinition('appliesWhen', array());

			// The kind of company is settled: what the other kind has is not asked for.
			if (isset($appliesWhen['company_type']) && !in_array($companyType, (array) $appliesWhen['company_type'], true)) {
				continue;
			}

			$fields[$name] = $property;
		}

		$fields = self::withoutEmptyGroups($fields);

		KenedoObserver::triggerEvent('onConfigBoxCompanyFromRequestFields', array(&$fields, $type));

		return $fields;
	}

	/**
	 * @param KenedoProperty[] $fields
	 * @return KenedoProperty[] without the groups nothing is left in
	 */
	protected static function withoutEmptyGroups(array $fields) {

		$openGroup = null;

		foreach ($fields as $name => $property) {
			if ($property->getType() === 'groupstart') {
				$openGroup = $name;
			}
			elseif ($property->getType() === 'groupend') {
				if ($openGroup !== null) {
					unset($fields[$openGroup], $fields[$name]);
				}
				$openGroup = null;
			}
			else {
				$openGroup = null;
			}
		}

		return $fields;
	}

	/**
	 * What the form sent, on top of the draft: a field the form did not send, or that the person may only read
	 * (property definition `readOnly`), keeps the draft's value.
	 *
	 * @param string $type
	 * @param object $request
	 * @return object
	 */
	public static function readPosted($type, $request) {

		$data = self::getDraft($type, $request);

		foreach (self::getFormProperties($type) as $name => $property) {

			if ($property->getStorageKind() === 'layout' || self::isLocked($property)) {
				continue;
			}

			$posted = new stdClass();
			$property->getDataFromRequest($posted);

			// Not sent at all is not the same as sent empty.
			if ((!property_exists($posted, $name) || $posted->$name === null) && KRequest::getVar($name, null) === null && count((array) $posted) <= 1) {
				continue;
			}

			foreach ((array) $posted as $key => $value) {
				$data->$key = $value;
			}
		}

		return $data;
	}

	/**
	 * @param KenedoProperty $property
	 * @return bool Whether the person sees the field without being able to change it
	 */
	public static function isLocked($property) {
		return (bool) $property->getPropertyDefinition('readOnly')
			|| ($property->propertyName === 'regional_sales_manager_id' && ConfigboxCommerce2ManagerScope::isRestricted());
	}

	/**
	 * Whether the person can be approved for a new company at all - asked before the company is made, so a refused
	 * approval leaves no company behind.
	 *
	 * @param string $type
	 * @param object $request
	 * @throws KenedoValidationException
	 */
	public static function assertPersonIsFree($type, $request) {
		if ($type === ConfigboxApprovals::TYPE_DIRECT_CUSTOMER && ConfigboxCommerce2Partner::getPartnerForParty((int) $request->party_id)) {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_MEMBER_IS_PARTNER', 'That person belongs to a sales partner and cannot join a company account.'));
		}
	}

	/**
	 * Stores the company. Only ConfigboxApprovals calls this, for a request it holds.
	 *
	 * @param string $type
	 * @param object $request
	 * @param object $data    From readPosted()
	 * @return int The company's ID
	 * @throws KenedoValidationException With the fields that are not right
	 */
	public static function create($type, $request, $data) {

		self::assertPersonIsFree($type, $request);

		$data->id = 0;
		$data->company_type = self::getCompanyType($type);
		$data->status = ConfigboxCommerce2Partner::STATUS_APPROVED;

		KenedoObserver::triggerEvent('onConfigBoxBeforeCompanyFromRequest', array(&$data, $type, $request));

		self::$currentRequestId = (int) $request->id;

		try {
			$result = ConfigboxCommerce2ManagerScope::whileAddingRequestedCompany(function() use ($data) {
				return ConfigboxEntityApiHelper::runStorePipeline(self::getModel(), $data);
			});
		}
		finally {
			self::$currentRequestId = 0;
		}

		$companyId = (int) $result['id'];

		KenedoObserver::triggerEvent('onConfigBoxAfterCompanyFromRequest', array($companyId, $type, $request));

		return $companyId;
	}

	/** @return ConfigboxModelCompany */
	protected static function getModel() {
		return KenedoModel::getModel('ConfigboxModelCompany');
	}

}
