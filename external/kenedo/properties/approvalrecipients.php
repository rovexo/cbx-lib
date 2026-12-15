<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Who decides the store's approvals and is told about them: per kind of approval, a list of user
 * accounts. A row "Every kind" stands for the kinds that name nobody of their own. Only accounts -
 * since 3.8.285 no website groups and no e-mail addresses of people without an account.
 *
 * No column and no table of its own - kept by ConfigboxApprovalRecipients in the Commerce settings
 * (`approval_recipients`). Being listed lets an account decide; adding one puts it into the website
 * group for approvers, removing one takes it out again (ConfigboxApprovalRecipients::setConfig()).
 *
 * On a record the value is the map: row (default or a kind) => {users: [ids]}. An API write takes the
 * same map and replaces it as a whole; the form posts the rows it shows and leaves the others alone.
 *
 * @see ConfigboxApprovalRecipients
 * @see assets/javascript/properties/accountList.js
 */
class KenedoPropertyApprovalrecipients extends KenedoProperty {

	function getJsInitCallsOnce() {
		return array('configbox/properties/accountList::initOnce');
	}

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/accountlist.css');
	}

	/**
	 * @return array
	 */
	public function getApiValueSchema() {
		return array(
			'type' => 'object',
			'description' => 'Row => the accounts that decide it. Rows: `default` (every kind that names nobody of its own) and the kinds of approval (sales_partner, direct_customer, company_change, ai_agent, machine_access, agent_order). `users`: platform user ids - any account of the site; being listed lets the account decide and puts it into the website group for approvers. Groups and e-mail addresses are not accepted (since 3.8.285).',
			'additionalProperties' => array(
				'type' => 'object',
				'properties' => array(
					'users' => array('type' => 'array', 'items' => array('type' => array('number', 'string'))),
				),
			),
		);
	}

	/**
	 * @return string[] row => label, as the form lists them: Every kind, then the kinds the store uses
	 *                  and any kind that names somebody already
	 */
	public static function getRows() {

		$rows = array(ConfigboxApprovalRecipients::DEFAULT_ROW => KText::_('APPROVALS_RECIPIENTS_DEFAULT_ROW', 'Every kind'));
		$config = ConfigboxApprovalRecipients::getConfig();

		foreach (ConfigboxApprovals::getTypes() as $type => $definition) {
			// Prices are told by a setting of their own - Who prices requested quotes (3.8.190).
			if ($definition['scope'] !== ConfigboxApprovals::SCOPE_STORE || $type === ConfigboxApprovals::TYPE_PRICE_RELEASE) {
				continue;
			}
			if (!empty($definition['inUse']) || !empty($config[$type]['users'])) {
				$rows[$type] = $definition['labelPlural'];
			}
		}

		return $rows;
	}

	/**
	 * The form posts `<name>[<row>][users][]` per account listed, `<name>[__rows][]` per row it shows
	 * and `<name>[__sent]`. Nothing posted at all means "not part of this request".
	 *
	 * @param object $data
	 */
	function getDataFromRequest(&$data) {

		if (KRequest::getVar($this->propertyName, NULL) === NULL) {
			$data->{$this->propertyName} = NULL;
			return;
		}

		$posted = KRequest::getArray($this->propertyName, array());
		$shown = (isset($posted['__rows']) && is_array($posted['__rows'])) ? $posted['__rows'] : null;
		unset($posted['__sent'], $posted['__rows']);

		// The form: the rows it showed, the others as they are.
		if ($shown !== null) {
			$config = ConfigboxApprovalRecipients::getConfig();
			foreach ($shown as $row) {
				$row = (string) $row;
				$config[$row] = isset($posted[$row]) ? $posted[$row] : array('users' => array());
			}
			$posted = $config;
		}

		$data->{$this->propertyName} = $posted;
	}

	/**
	 * @param object $data
	 * @return true
	 * @throws KenedoValidationException for a row that names groups or e-mail addresses
	 */
	function check($data) {

		$config = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : NULL;

		if ($config === NULL) {
			return true;
		}

		if (is_object($config)) {
			$config = json_decode(json_encode($config), true);
		}

		if (!is_array($config)) {
			throw KenedoValidationException::forProperty($this, KText::_('APPROVALS_RECIPIENTS_INVALID', 'The recipients could not be read.'));
		}

		foreach ($config as $entry) {
			if (is_array($entry) && (!empty($entry['emails']) || !empty($entry['groups']))) {
				throw KenedoValidationException::forProperty($this, KText::_('APPROVALS_RECIPIENTS_ACCOUNTS_ONLY', 'Only user accounts can decide approvals. Add the person\'s account instead of an e-mail address or a group.'));
			}
		}

		return true;
	}

	function getDataKeysForBaseTable($data) {
		return array();
	}

	/**
	 * Writes the lists - unless they are what is there already.
	 *
	 * @param object $data
	 * @return bool
	 */
	function store(&$data) {

		$config = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : NULL;
		unset($data->{$this->propertyName});

		if ($config === NULL) {
			return true;
		}

		if (is_object($config)) {
			$config = json_decode(json_encode($config), true);
		}

		// Rows that name nobody are not kept (setConfig()), so an untouched form compares equal.
		$clean = array();
		foreach ((array) $config as $row => $entry) {
			$entry = ConfigboxApprovalRecipients::cleanEntry($entry);
			if ($entry['users']) {
				$clean[(string) $row] = $entry;
			}
		}

		if (json_encode($clean) !== json_encode(ConfigboxApprovalRecipients::getConfig())) {
			ConfigboxApprovalRecipients::setConfig($clean);
		}

		return true;
	}

	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {
		return array();
	}

	public function getWheres($filters) {
		return array();
	}

	public function appendDataForGetRecord(&$data) {
		$data->{$this->propertyName} = ConfigboxApprovalRecipients::getConfig();
	}

	public function appendDataForPostCaching(&$data) {
		$this->appendDataForGetRecord($data);
	}

	/**
	 * On records, not a column of the model's table.
	 * @return string
	 */
	public function getStorageKind() {
		return 'derived';
	}

}
