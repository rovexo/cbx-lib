<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Admin CRUD over #__configbox_api_tokens - the bearer tokens the HTTP API authenticates with.
 *
 * The table and its life cycle belong to ConfigboxApiTokenHelper (mint, verify, revoke); this model
 * exists so the standard Kenedo admin screens can LIST and EDIT tokens. Two operations deliberately
 * do NOT run through the generic pipeline:
 *
 * - CREATE goes through ConfigboxApiTokenHelper::mint() (see ConfigboxControllerAdminapitokens::store()).
 *   A generic INSERT would write a row with an empty token_hash - a token that shows as active and
 *   that no presented credential can ever match. validateData() refuses inserts outright.
 * - The secret is not a property. Only its SHA-256 is stored (column token_hash), and that column
 *   stays out of the definitions so it is never selected, rendered, posted or serialized into the
 *   form's data-record JSON.
 *
 * @see ConfigboxApiTokenHelper   minting, verification, revocation - and the scope vocabulary
 * @see ConfigboxControllerAdminapitokens
 */
class ConfigboxModelApiTokens extends KenedoModel {

	/** KSession key carrying a freshly minted token from the store POST to the next rendered view. */
	const FLASH_KEY_MINTED_TOKEN = 'apitokens.mintedToken';

	/** @var bool Set by validateData() when a save turns the Revoked box on. */
	protected $revokedInThisSave = false;

	/**
	 * Deliberately unnamed: getEntityName() is the opt-in switch for BOTH type generation and the
	 * public entity API (the /cbx-api/v1/ registry and the MCP tools derive from the same list).
	 * A credential store must not auto-publish itself through the API it guards.
	 *
	 * @return string
	 */
	function getEntityName() {
		return '';
	}

	/**
	 * Belt and braces next to the empty entity name: even if this model ever gets an entity name
	 * (say, for type generation), no API operation may run against it.
	 *
	 * @return string[]
	 */
	function getApiOperations() {
		return array();
	}

	/**
	 * @return string Table used for storage
	 */
	function getTableName() {
		return '#__configbox_api_tokens';
	}

	/**
	 * @return string Name of the table's primary key
	 */
	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array (
			'name'=>'id',
			'label'=>KText::_('ID'),
			'type'=>'id',
			'default'=>0,
			'positionList'=>10,
			'canSortBy'=>true,
			'positionForm'=>100,
		);

		$propDefs['name'] = array (
			'name'=>'name',
			'label'=>KText::_('Name'),
			'tooltip'=>KText::_('Names the holder, so the right key can be told apart when it is time to revoke one - e.g. Staging importer.'),
			'type'=>'string',
			'required'=>1,
			'positionList'=>20,
			'canSortBy'=>true,
			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'adminapitokens',
			'positionForm'=>200,
			'apiTitle'=>'Name',
			'apiDescription'=>'Free text naming the token holder, used to tell tokens apart when revoking.',
		);

		// The stored kind of key: '' for one the store made, 'customer' for one a customer or sales
		// partner issued in their own area (ConfigboxCustomerApiKeys). The list says it in words in the
		// Kind column (key_kind below). Not in the form, so a save posts nothing for it.
		$propDefs['kind'] = array (
			'name'=>'kind',
			'label'=>KText::_('API_TOKEN_KIND', 'Made by'),
			'type'=>'dropdown',
			'choices'=>array(
				'' => KText::_('API_TOKEN_KIND_STAFF', 'Back office'),
				ConfigboxCustomerApiKeys::KIND => KText::_('API_TOKEN_KIND_CUSTOMER', 'Customer'),
			),
			'default'=>'',
			'apiTitle'=>'Made by',
			'apiDescription'=>'Empty for a key made in the back office or on the CLI, `customer` for a key a customer or sales partner issued in their own area. A customer key works on /cbx-api/v1/my and the MCP endpoint only.',
		);

		$propDefs['cb_user_id'] = array (
			'name'=>'cb_user_id',
			'label'=>KText::_('API_TOKEN_HOLDER', 'Acts as'),
			'type'=>'join',
			'propNameKey'=>'id',
			'propNameDisplay'=>'billing_email',
			'joinAdditionalProps'=>array(
				array('propertyName'=>'billing_email', 'selectAliasOverride'=>'holder_email'),
			),
			'modelClass'=>'ConfigboxModelCustomers',
			'modelMethod'=>'getFilterSelectData',
			'apiTitle'=>'Acts as',
			'apiDescription'=>'The customer account the key acts as, or empty for a key that is not bound to a customer.',
		);

		$propDefs['scopes'] = array (
			'name'=>'scopes',
			'label'=>KText::_('Scopes'),
			'tooltip'=>KText::_('What this key may touch, one row per area of the store, and how: read, or read and write. Write includes read; rows are independent; every key reads the store row. Pick one of the presets for a common job, then adjust. Tick "code" only when you deliberately allow this caller to put program code on the server - no preset does.'),
			'type'=>'apitokenscopes',
			'required'=>1,
			'default'=>ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_CATALOG, ConfigboxApiTokenHelper::LEVEL_READ),
			'addDropdownFilter'=>true,
			'positionForm'=>300,
			'apiTitle'=>'Scopes',
			'apiDescription'=>'Comma-separated list of granted scopes, each `<area>:<level>` - catalog:write, orders:read. Seven areas (catalog, store, customers, orders, conversations, code, system), read or write. Write covers read within its area; nothing carries across areas; store:read is every token\'s floor and is not stored.',
		);

		$propDefs['expires'] = array (
			'name'=>'expires',
			'label'=>KText::_('Expires'),
			'tooltip'=>KText::_('The key stops working at the start of this day, UTC time. Leave empty for a key that never expires.'),
			'type'=>'datetime',
			'positionList'=>60,
			'canSortBy'=>true,
			'positionForm'=>400,
			'apiTitle'=>'Expires',
			'apiDescription'=>'UTC datetime after which the token stops working, or empty for no expiry.',
		);

		$propDefs['revoked'] = array (
			'name'=>'revoked',
			'label'=>KText::_('Revoked'),
			'tooltip'=>KText::_('Revoking is permanent - a revoked key cannot be re-enabled. Create a new one instead.'),
			'type'=>'boolean',
			'default'=>0,
			'positionForm'=>500,
			'apiTitle'=>'Revoked',
			'apiDescription'=>'Whether the token was revoked. Revocation is one-way; kept as a flag so the audit trail survives.',
		);

		// The two timestamps are list-only: ConfigboxViewAdminapitoken drops them from the form
		// (the date-only form control would truncate their time part on every save).
		$propDefs['created'] = array (
			'name'=>'created',
			'label'=>KText::_('Created'),
			'type'=>'datetime',
			'positionList'=>45,
			'canSortBy'=>true,
			'apiTitle'=>'Created',
			'apiDescription'=>'UTC datetime the token was minted.',
		);

		$propDefs['last_used'] = array (
			'name'=>'last_used',
			'label'=>KText::_('Last used'),
			'type'=>'datetime',
			'positionList'=>65,
			'canSortBy'=>true,
			'apiTitle'=>'Last used',
			'apiDescription'=>'UTC datetime the token last authenticated a request, or empty if never used.',
		);

		// -----------------------------------------------------------------------------------------
		// The overview: facts that follow from a key (KenedoPropertyApitokenfacet) - whose it is, what
		// kind, who made it, whether it still works. Listed and filtered, never stored or edited.
		// -----------------------------------------------------------------------------------------

		$joins = self::getFacetJoins();

		$propDefs['search'] = array (
			'name'=>'search',
			'label'=>KText::_('API_KEYS_SEARCH', 'Name or owner'),
			'type'=>'apitokenfacet',
			'facetJoins'=>$joins,
			'addSearchBox'=>true,
			'searchSql'=>array(
				'`apitokens`.`name`',
				'`tok_owner`.`billing_email`',
				"CONCAT(COALESCE(`tok_owner`.`billing_first_name`, ''), ' ', COALESCE(`tok_owner`.`billing_last_name`, ''))",
				'`tok_owner`.`billing_company_name`',
				'`tok_company`.`company_name`',
				'`tok_access`.`name`',
			),
			// Which rows the overview is about: every key - the store's, the customers' and the API
			// keys of system accesses. Not the hourly access tokens AI agents and systems fetch
			// through OAuth: those are sign-ins of a connection, ended under Agent activity or
			// System accesses, and would bury the keys under dozens of rows per connection.
			'listWhere'=>"`apitokens`.`client_id` = '' OR `tok_access`.`id` IS NOT NULL",
			'apiTitle'=>'Search',
			'apiDescription'=>'List filter only: matches the key name, the owner\'s name, e-mail and company, and the system access name.',
		);

		$propDefs['key_kind'] = array (
			'name'=>'key_kind',
			'label'=>KText::_('API_KEYS_COL_KIND', 'Kind and permissions'),
			'type'=>'apitokenfacet',
			'facetJoins'=>$joins,
			'facetSql'=>"CASE WHEN `tok_access`.`id` IS NOT NULL THEN 'system' WHEN `apitokens`.`kind` = '".ConfigboxCustomerApiKeys::KIND."' THEN 'customer' WHEN `apitokens`.`cb_user_id` > 0 THEN 'store_customer' ELSE 'store' END",
			'choices'=>self::getKindChoices(),
			'listValue'=>array('ConfigboxModelApiTokens', 'renderKindCell'),
			'positionList'=>25,
			'addDropdownFilter'=>true,
			'apiTitle'=>'Kind',
			'apiDescription'=>'store, store_customer (a store key acting as one customer), customer (made in the customer or partner area) or system (the API key of a system access).',
		);

		$propDefs['owner_type'] = array (
			'name'=>'owner_type',
			'label'=>KText::_('API_KEYS_COL_OWNER', 'Owner'),
			'type'=>'apitokenfacet',
			'facetJoins'=>$joins,
			'facetSql'=>"CASE WHEN `apitokens`.`cb_user_id` = 0 THEN 'store' WHEN `tok_company`.`company_type` = 'sales_partner' THEN 'partner' WHEN `tok_company`.`id` IS NOT NULL THEN 'company' ELSE 'customer' END",
			'facetSelects'=>array(
				'owner_first_name'   => '`tok_owner`.`billing_first_name`',
				'owner_last_name'    => '`tok_owner`.`billing_last_name`',
				'owner_email'        => '`tok_owner`.`billing_email`',
				'owner_company_id'   => '`tok_company`.`id`',
				'owner_company_name' => '`tok_company`.`company_name`',
				'access_id'          => '`tok_access`.`id`',
				'access_name'        => '`tok_access`.`name`',
				'level'              => '`apitokens`.`level`',
			),
			'choices'=>self::getOwnerTypeChoices(),
			'listValue'=>array('ConfigboxModelApiTokens', 'renderOwnerCell'),
			'positionList'=>30,
			'addDropdownFilter'=>true,
			'apiTitle'=>'Owner',
			'apiDescription'=>'Whose key it is: store, customer (a customer without a company), company (a direct-customer company\'s person) or partner (a sales partner\'s person).',
		);

		$propDefs['owner_company'] = array (
			'name'=>'owner_company',
			'label'=>KText::_('API_KEYS_FILTER_COMPANY', 'Company or partner'),
			'type'=>'apitokenfacet',
			'facetJoins'=>$joins,
			'facetSql'=>'`tok_company`.`id`',
			'filterChoicesCallback'=>array('ConfigboxModelApiTokens', 'getCompanyFilterChoices'),
			'addDropdownFilter'=>true,
			'apiTitle'=>'Company or partner',
			'apiDescription'=>'List filter only: the id of the company or sales partner the key\'s owner belongs to.',
		);

		$propDefs['made_by'] = array (
			'name'=>'made_by',
			'label'=>KText::_('API_KEYS_COL_MADE_BY', 'Made by'),
			'type'=>'apitokenfacet',
			'facetJoins'=>$joins,
			'facetSelects'=>array(
				'made_via'            => '`apitokens`.`created_via`',
				'made_by_user_id'     => '`apitokens`.`created_by_user_id`',
				'maker_id'            => '`tok_maker`.`id`',
				'maker_first_name'    => '`tok_maker`.`billing_first_name`',
				'maker_last_name'     => '`tok_maker`.`billing_last_name`',
				'maker_email'         => '`tok_maker`.`billing_email`',
				'revoked_by'          => '`apitokens`.`revoked_by`',
				'revoked_by_user_id'  => '`apitokens`.`revoked_by_user_id`',
				'revoked_at'          => '`apitokens`.`revoked_at`',
				'revoke_reason'       => '`apitokens`.`revoke_reason`',
			),
			'listValue'=>array('ConfigboxModelApiTokens', 'renderMadeByCell'),
			'positionList'=>50,
			'apiTitle'=>'Made by',
			'apiDescription'=>'Who made the key: the customer or company administrator, the person who set up the system access, the back-office user, or the command line. Not recorded for back-office and command-line keys made before 3.8.255.',
		);

		$propDefs['status'] = array (
			'name'=>'status',
			'label'=>KText::_('API_KEYS_COL_STATUS', 'Status'),
			'type'=>'apitokenfacet',
			'facetJoins'=>$joins,
			'facetSql'=>"CASE WHEN `apitokens`.`revoked` = 1 THEN 'revoked' WHEN `apitokens`.`expires` IS NOT NULL AND `apitokens`.`expires` < UTC_TIMESTAMP() THEN 'expired' ELSE 'active' END",
			'choices'=>self::getStatusChoices(),
			'listValue'=>array('ConfigboxModelApiTokens', 'renderStatusCell'),
			'positionList'=>70,
			'addDropdownFilter'=>true,
			'apiTitle'=>'Status',
			'apiDescription'=>'active, expired or revoked.',
		);

		$propDefs['row_actions'] = array (
			'name'=>'row_actions',
			'label'=>KText::_('API_KEYS_COL_ACTION', 'Action'),
			'type'=>'apitokenfacet',
			'listValue'=>array('ConfigboxModelApiTokens', 'renderActionCell'),
			'positionList'=>80,
			'apiTitle'=>'Action',
			'apiDescription'=>'List only: the Revoke button of an active key.',
		);

		return $propDefs;

	}

	/**
	 * Add and Remove only. Copy is deliberately absent: a copied row would carry the original's
	 * hash or an empty one - either way not a working token, since each secret exists once, at
	 * mint time. The controller refuses the task too, for callers that skip the toolbar.
	 *
	 * @return array
	 */
	function getListingTasks() {
		$tasks = array(
			array('title'=>KText::_('Add'), 'task'=>'add', 'primary'=>true),
			array('title'=>KText::_('API_KEYS_REVOKE_SELECTED', 'Revoke'), 'task'=>'revokeKeys'),
			array('title'=>KText::_('Remove'), 'task'=>'remove'),
		);
		return $tasks;
	}

	/**
	 * Newest key first.
	 *
	 * @return array
	 */
	function getDefaultListSort() {
		return array('id', 'DESC');
	}

	/**
	 * Refuses what the generic store pipeline must not do to a credential row, then validates
	 * normally. Runs for EVERY surface that reaches the pipeline, not just the admin form.
	 *
	 * @param object $data
	 * @param string $context
	 * @return true
	 * @throws KenedoValidationException
	 */
	function validateData($data, $context = '') {

		// Inserts do not happen here - see the class docblock.
		if (empty($data->{$this->getTableKey()})) {
			throw new KenedoValidationException(KText::_('API keys are created, not inserted - use the Add button (or the configbox:token:mint CLI command), which creates the secret along with the record.'));
		}

		// Revocation is one-way. verify() refuses revoked tokens forever; letting the flag flip
		// back would turn "revoked" into "paused", which is not the promise the audit trail makes.
		$existing = $this->getRecord($data->{$this->getTableKey()});

		// Revoked through the form's box: afterStore() records who did it.
		$this->revokedInThisSave = ($existing && (int) $existing->revoked === 0 && !empty($data->revoked));

		if ($existing && (int) $existing->revoked === 1 && empty($data->revoked)) {
			throw new KenedoValidationException(
				KText::_('This key is revoked, and revoking is permanent. Create a new key instead.'),
				array(array('field' => 'revoked', 'label' => KText::_('Revoked'), 'message' => KText::_('Revocation cannot be undone.')))
			);
		}

		// Who made the key and who it acts as are listed, never edited: the form does not post them,
		// and the store pipeline would write an absent field as its default (unbinding the key, or
		// turning a customer key into a back-office one). They always keep the stored values.
		if ($existing) {
			$data->kind = (string) $existing->kind;
			$data->cb_user_id = (int) $existing->cb_user_id;
		}

		// The two kinds stay apart on an edit too: mint() refuses a mixed grant, so must a save.
		// A key bound to a customer holds only scopes that act as that customer; an unbound key
		// holds none of those (it would act as nobody).
		if ($existing && isset($data->scopes) && $data->scopes !== NULL) {
			$bound = ((int) $existing->cb_user_id > 0);
			foreach (array_filter(array_map('trim', explode(',', (string) $data->scopes))) as $scope) {
				if (ConfigboxApiTokenHelper::isStorefrontScope($scope) !== $bound) {
					throw new KenedoValidationException(
						$bound
							? KText::_('API_TOKEN_BOUND_SCOPES_ONLY', 'This key acts as a customer. It can only hold the storefront, account and sales partner scopes.')
							: KText::_('API_TOKEN_UNBOUND_NO_PARTY_SCOPES', 'The storefront, account and sales partner scopes act as one customer. Create a key for that customer instead.'),
						array(array('field' => 'scopes', 'label' => KText::_('Scopes'), 'message' => $scope))
					);
				}
			}
		}

		return parent::validateData($data, $context);

	}

	/**
	 * The store wrote revoked = 1 through the form: record that the store did it, and who.
	 *
	 * @param int  $id
	 * @param bool $wasInsert
	 * @return bool
	 */
	function afterStore($id, $wasInsert) {

		if ($this->revokedInThisSave) {
			$this->revokedInThisSave = false;
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__configbox_api_tokens` SET `revoked_at` = :now, `revoked_by` = :by, `revoked_by_user_id` = :user WHERE `id` = :id AND `revoked` = 1 AND `revoked_at` IS NULL", array(
				'now'  => gmdate('Y-m-d H:i:s'),
				'by'   => ConfigboxApiTokenHelper::REVOKED_BY_STORE,
				'user' => (int) ConfigboxBackOfficeAccounts::getCurrentUserId(),
				'id'   => (int) $id,
			));
			$db->query();
		}

		return parent::afterStore($id, $wasInsert);
	}

	// ---------------------------------------------------------------------------------------------
	// The overview's facts
	// ---------------------------------------------------------------------------------------------

	/**
	 * The joins every fact of the overview reads from, in order (tok_company reads tok_owner,
	 * tok_maker reads tok_access). One set for all facets: the same alias is one join.
	 *
	 *   tok_owner    the customer account the key acts as
	 *   tok_company  the company or sales partner that person works at - a partner first, when
	 *                somebody works at both; the company whose own party the person is, too
	 *   tok_access   the system access whose API key this is
	 *   tok_maker    the customer account that made it: who set up the system access, or who issued
	 *                the customer key (the owner, or their company's administrator)
	 *
	 * @return string[] alias => LEFT JOIN ...
	 */
	public static function getFacetJoins() {
		return array(
			'tok_owner' => "LEFT JOIN `#__configbox_users` AS `tok_owner` ON `tok_owner`.`id` = `apitokens`.`cb_user_id`",
			'tok_company' => "LEFT JOIN `#__cbx_company` AS `tok_company` ON `tok_company`.`id` = (
				SELECT c.`id`
				FROM `#__cbx_party` AS p
				LEFT JOIN `#__cbx_party_relationship` AS r ON r.`from_party_id` = p.`id` AND r.`relation` = 'works_at'
					AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
				JOIN `#__cbx_company` AS c ON c.`party_id` = r.`to_party_id` OR c.`party_id` = p.`id`
				WHERE `tok_owner`.`platform_user_id` <> 0 AND p.`platform_user_id` = `tok_owner`.`platform_user_id`
				ORDER BY (c.`company_type` = 'sales_partner') DESC, r.`is_primary` DESC, c.`id`
				LIMIT 1)",
			'tok_access' => "LEFT JOIN `#__cbx_machine_access` AS `tok_access` ON `tok_access`.`api_key_token_id` = `apitokens`.`id`",
			'tok_maker' => "LEFT JOIN `#__configbox_users` AS `tok_maker` ON `tok_maker`.`id` = IF(`tok_access`.`id` IS NOT NULL, `tok_access`.`owner_cb_user_id`, `apitokens`.`issued_by_user_id`)",
		);
	}

	/** @return string[] */
	public static function getKindChoices() {
		return array(
			'store'          => KText::_('API_KEYS_KIND_STORE', 'Store key'),
			'store_customer' => KText::_('API_KEYS_KIND_STORE_CUSTOMER', 'Store key acting as a customer'),
			'customer'       => KText::_('API_KEYS_KIND_CUSTOMER', 'Customer key'),
			'system'         => KText::_('API_KEYS_KIND_SYSTEM', 'System access key'),
		);
	}

	/** @return string[] */
	public static function getOwnerTypeChoices() {
		return array(
			'store'    => KText::_('API_KEYS_OWNER_STORE', 'The store'),
			'customer' => KText::_('API_KEYS_OWNER_CUSTOMER', 'Customer without a company'),
			'company'  => KText::_('API_KEYS_OWNER_COMPANY', 'Company'),
			'partner'  => KText::_('API_KEYS_OWNER_PARTNER', 'Sales partner'),
		);
	}

	/** @return string[] */
	public static function getStatusChoices() {
		return array(
			'active'  => KText::_('API_KEYS_STATUS_ACTIVE', 'Active'),
			'expired' => KText::_('API_KEYS_STATUS_EXPIRED', 'Expired'),
			'revoked' => KText::_('API_KEYS_STATUS_REVOKED', 'Revoked'),
		);
	}

	/**
	 * The Company or partner filter: the companies and sales partners whose people hold a key.
	 *
	 * @return string[] company id => "Name (Sales partner)"
	 */
	public static function getCompanyFilterChoices() {

		$joins = self::getFacetJoins();
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT DISTINCT `tok_company`.`id`, `tok_company`.`company_name`, `tok_company`.`company_type`
			FROM `#__configbox_api_tokens` AS `apitokens`
			".$joins['tok_owner']."
			".$joins['tok_company']."
			WHERE `apitokens`.`cb_user_id` > 0 AND `tok_company`.`id` IS NOT NULL
			ORDER BY `tok_company`.`company_name`");

		$types = self::getOwnerTypeChoices();
		$choices = array();

		foreach ((array) $db->loadObjectList() as $row) {
			$type = ((string) $row->company_type === 'sales_partner') ? $types['partner'] : $types['company'];
			$choices[(int) $row->id] = (string) $row->company_name.' ('.$type.')';
		}

		return $choices;
	}

	/**
	 * The secret's visible part: the key's prefix and id ("cbx_123_..."). The secret itself exists once,
	 * at mint time - only its hash is stored.
	 *
	 * @param object $record
	 * @return string
	 */
	public static function getKeyPrefix($record) {
		return ConfigboxApiTokenHelper::PREFIX.'_'.(int) $record->id.'_…';
	}

	/**
	 * @param object $record
	 * @return string HTML
	 */
	public static function renderKindCell($record) {
		$choices = self::getKindChoices();
		$label = isset($choices[$record->key_kind]) ? $choices[$record->key_kind] : (string) $record->key_kind;
		// What it may do, under its kind: the scopes, or the preset a customer picked.
		$scopes = str_replace(',', ', ', (string) $record->scopes);
		if ((string) $record->key_kind === 'customer') {
			$presets = ConfigboxCustomerApiKeys::getPresets((string) $record->owner_type === 'partner');
			if (isset($presets[$record->level]) && (string) $record->level !== ConfigboxCustomerApiKeys::PRESET_CUSTOM) {
				$scopes = (string) $presets[$record->level]['label'];
			}
		}

		return '<div class="cb-api-key-kind">'.hsc($label).'</div>'
			.'<div class="small cb-api-key-scopes">'.hsc($scopes).'</div>'
			.'<div class="small text-body-secondary"><code class="cb-api-key-prefix">'.hsc(self::getKeyPrefix($record)).'</code></div>';
	}

	/**
	 * Person (linked to the customer record) and company or partner (linked to its record).
	 *
	 * @param object $record
	 * @return string HTML
	 */
	public static function renderOwnerCell($record) {

		$types = self::getOwnerTypeChoices();

		if ((string) $record->owner_type === 'store') {
			return '<span class="cb-api-key-owner text-body-secondary">'.hsc($types['store']).'</span>';
		}

		$html = '';

		if (!empty($record->access_id)) {
			$html .= '<div class="cb-api-key-owner-system">'.hsc(sprintf(KText::_('API_KEYS_OWNER_SYSTEM', 'System: %s'), (string) $record->access_name)).'</div>';
		}
		else {
			$name = trim((string) $record->owner_first_name.' '.(string) $record->owner_last_name);
			$label = ($name !== '') ? $name : (string) $record->owner_email;
			if ($label === '') {
				$label = '#'.(int) $record->cb_user_id;
			}
			$url = KLink::getRoute('index.php?option=com_configbox&controller=admincustomers&task=edit&id='.(int) $record->cb_user_id, false);
			$html .= '<div><a class="cb-api-key-owner" href="'.hsc($url).'">'.hsc($label).'</a></div>';
			if ($name !== '' && (string) $record->owner_email !== '') {
				$html .= '<div class="small text-body-secondary">'.hsc($record->owner_email).'</div>';
			}
		}

		if (!empty($record->owner_company_id)) {
			$url = KLink::getRoute('index.php?option=com_configbox&controller=companies&task=edit&id='.(int) $record->owner_company_id, false);
			$html .= '<div class="small"><a class="cb-api-key-owner-company" href="'.hsc($url).'">'.hsc($record->owner_company_name).'</a> · '.hsc(isset($types[$record->owner_type]) ? $types[$record->owner_type] : '').'</div>';
		}
		else {
			$html .= '<div class="small text-body-secondary">'.hsc($types['customer']).'</div>';
		}

		return $html;
	}

	/**
	 * @param object $record
	 * @return string HTML
	 */
	public static function renderMadeByCell($record) {

		$via = (string) $record->made_via;
		$makerName = trim((string) $record->maker_first_name.' '.(string) $record->maker_last_name);
		if ($makerName === '') {
			$makerName = (string) $record->maker_email;
		}

		if (($via === ConfigboxApiTokenHelper::CREATED_VIA_CUSTOMER || $via === ConfigboxApiTokenHelper::CREATED_VIA_SYSTEM) && !empty($record->maker_id)) {
			$url = KLink::getRoute('index.php?option=com_configbox&controller=admincustomers&task=edit&id='.(int) $record->maker_id, false);
			return '<a class="cb-api-key-maker" href="'.hsc($url).'">'.hsc($makerName).'</a>';
		}

		if ($via === ConfigboxApiTokenHelper::CREATED_VIA_BACKOFFICE) {
			// created_via `backoffice`: a back-office user (on Magento an admin user, never the customer with that number)
			$name = ConfigboxBackOfficeAccounts::getFullName((int) $record->made_by_user_id);
			return '<span class="cb-api-key-maker">'.hsc(($name !== '') ? $name : KText::_('API_TOKEN_KIND_STAFF', 'Back office')).'</span>';
		}

		if ($via === ConfigboxApiTokenHelper::CREATED_VIA_CLI) {
			return '<span class="cb-api-key-maker">'.hsc(KText::_('API_KEYS_MADE_BY_CLI', 'Command line')).'</span>';
		}

		if ($via === ConfigboxApiTokenHelper::CREATED_VIA_AGENT) {
			return '<span class="cb-api-key-maker">'.hsc(KText::_('API_KEYS_MADE_BY_AGENT', 'AI agent')).'</span>';
		}

		$since = KenedoTimeHelper::getFormatted(ConfigboxApiTokenHelper::MAKER_RECORDED_SINCE.' 00:00:00', 'date');
		$title = sprintf(KText::_('API_KEYS_MADE_BY_UNKNOWN', 'Not recorded for keys made before %s'), $since);

		return '<span class="cb-api-key-maker cb-api-key-maker-unknown text-body-secondary" title="'.hsc($title).'" data-bs-toggle="tooltip">—<span class="visually-hidden"> '.hsc($title).'</span></span>';
	}

	/**
	 * The status as a badge; a revoked key says by whom and why underneath.
	 *
	 * @param object $record
	 * @return string HTML
	 */
	public static function renderStatusCell($record) {

		$choices = self::getStatusChoices();
		$badges = array('active' => 'success', 'expired' => 'secondary', 'revoked' => 'danger');
		$status = (string) $record->status;

		$html = '<span class="badge text-bg-'.hsc(isset($badges[$status]) ? $badges[$status] : 'secondary').' cb-api-key-status" data-status="'.hsc($status).'">'.hsc(isset($choices[$status]) ? $choices[$status] : $status).'</span>';

		if ($status === 'revoked') {

			$by = '';
			switch ((string) $record->revoked_by) {
				case ConfigboxApiTokenHelper::REVOKED_BY_STORE:
					$by = KText::_('API_KEYS_REVOKED_BY_STORE', 'by the store');
					// revoked_by `store`: a back-office user (on Magento an admin user)
					$name = ConfigboxBackOfficeAccounts::getFullName((int) $record->revoked_by_user_id);
					if ($name !== '') {
						$who = sprintf(KText::_('API_KEYS_REVOKED_BY_STORE_NAMED', 'by the store (%s)'), $name);
					}
					break;
				case ConfigboxApiTokenHelper::REVOKED_BY_OWNER:
					$by = KText::_('API_KEYS_REVOKED_BY_OWNER', 'by the owner');
					break;
				case ConfigboxApiTokenHelper::REVOKED_BY_COMPANY_ADMIN:
					$by = KText::_('API_KEYS_REVOKED_BY_COMPANY_ADMIN', 'by the company administrator');
					break;
			}

			$when = !empty($record->revoked_at) ? KenedoTimeHelper::getFormatted($record->revoked_at, 'date') : '';

			// Who exactly (the back-office user's name) on hover: the column stays narrow.
			if ($by !== '') {
				$html .= '<div class="small text-body-secondary cb-api-key-revoked-by"'.(isset($who) ? ' title="'.hsc($who).'"' : '').'>'.hsc($by).'</div>';
			}
			if ($when !== '') {
				$html .= '<div class="small text-body-secondary cb-api-key-revoked-at">'.hsc($when).'</div>';
			}
			if ((string) $record->revoke_reason !== '') {
				$html .= '<div class="small text-body-secondary cb-api-key-revoke-reason">'.hsc($record->revoke_reason).'</div>';
			}
		}

		return $html;
	}

	/**
	 * Revoke, for an active key. The script (configbox/adminApiTokens) asks first, with the key's name.
	 *
	 * @param object $record
	 * @return string HTML
	 */
	public static function renderActionCell($record) {

		if ((string) $record->status !== 'active') {
			return '';
		}

		return '<button type="button" class="btn btn-sm btn-outline-danger cb-api-key-revoke" data-id="'.(int) $record->id.'">'
			.'<span class="spinner-border spinner-border-sm d-none me-1" aria-hidden="true"></span>'
			.hsc(KText::_('API_KEYS_REVOKE', 'Revoke')).'</button>';
	}

	/**
	 * Hands the one-time cleartext token from the minting request to the next rendered view, and
	 * forgets it. KSession-backed so it survives the redirect/XHR hop between the store POST and
	 * the re-rendered list or form - and ONLY that hop.
	 *
	 * @return string|null The minted token, or null when there is nothing to show
	 */
	public static function takeMintedTokenFlash() {

		$token = KSession::get(self::FLASH_KEY_MINTED_TOKEN);

		if ($token !== null) {
			KSession::delete(self::FLASH_KEY_MINTED_TOKEN);
		}

		return $token;

	}

}
