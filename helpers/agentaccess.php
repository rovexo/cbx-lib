<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxAgentAccess — who may use an AI agent in this store, and what happens to an agent's order.
 * ===================================================================================================
 *
 * "Agent" here is anything that acts in the store for a signed-in customer through the storefront
 * MCP endpoint: an AI assistant a person connected (OAuth), a machine client, a token the store
 * minted for a customer - and a PunchOut account, which is bound to a customer the same way.
 *
 * ONE GATE: mayUseAgents($cbUserId). It is asked
 *   - on the consent card (ConfigboxControllerOauth::renderConsent(), consent()),
 *   - when a token is issued or renewed (ConfigboxOauthHelper::issueTokens(), redeemRefresh()),
 *   - on every MCP call of a customer-bound token (ConfigboxControllerApiv1::handleMcp()),
 *   - when a PunchOut session starts (ConfigboxPunchoutHelper).
 * and it follows ONE CASCADE (resolve()), the least specific level first - the most specific level
 * that says something decides:
 *   the store's switch     `agent_enabled` (Settings, Customers' AI Assistants) - off closes the door,
 *                          whatever comes below
 *   the store, per kind    `agent_access_personal`, `agent_access_company`, `agent_access_partners`
 *                          (getKind(): personal account, member of a company account, sales partner)
 *   the customer group     `#__configbox_groups.agent_access`
 *   the company / partner  `#__cbx_company.agent_access` (the company account or the sales partner)
 *   the person             `#__configbox_users.agent_use`
 *   the person's company   `#__cbx_party_relationship.agents_allowed` (where it exists) - can only say no
 * Every level below the store says inherit (as the level above) | everyone (always allowed) |
 * on_request | none (not allowed). On request means: not until the request is approved - and approving
 * sets the person's own level to everyone. A level can lift what the levels above it say: a company
 * set to Always allowed lets its people use agents where the store says Not allowed for company
 * accounts. ConfigboxInheritedValues shows the cascade on every one of these fields.
 *
 * WHO DECIDES A REQUEST (`agent_request_approver`): store staff (mailed at `agent_notify_emails`), or
 * the regional sales manager of the account's company - who then sees the request in their Account
 * requests and decides it there (ConfigboxCommerce2ManagerScope switch `requests`). A company without
 * a manager, or a manager without an e-mail address, falls back to the staff.
 *
 * SEVERAL AGENTS PER ACCOUNT. Every connection (ConfigboxApiTokenHelper::getConnectionKey(): an
 * application x a customer, or a key the store made) has a row in `#__cbx_agent_connection` with a
 * NAME - the application's own name, with a number where the same name is there already ("Claude 2"),
 * or the name the store gave a key. The customer renames it on the AI agents page. The row's id is how
 * the agent activity list is narrowed to one agent (`agents[]=<id>`).
 *
 * After the cascade, the person's buying company can only say no on top of a yes (state
 * `company_denied`, isDeniedByCompany()). A denied member's connections stay, and are turned away on each call
 * while the denial lasts - like every other withdrawal below.
 *
 * WITHDRAWING THE PERMISSION DOES NOT END THE CONNECTION. The tokens stay as they are; each call is
 * refused while the gate says no, and works again the moment it says yes. That is deliberate: a store
 * that switches to "on request", or staff who take the permission from one account and give it back
 * a day later, should not leave every customer to connect their assistant from scratch.
 *
 * A REQUEST (`#__cbx_agent_request`) is a person asking for the permission while their cascade says
 * "on request". Staff decide on the Account requests screen; approving sets the account's own level
 * to Always allowed.
 *
 * THE STORE'S APPROVAL OF AGENT ORDERS (`agent_order_approval` = hold) reuses the parked quote of
 * ConfigboxCommerce2Mandate: an agent's order stays a quote with `store_approval_status = 'pending'`
 * until staff approve it (which converts it) or decline it. Nothing is reserved, numbered or paid
 * before that - there is no order yet. The customer's own limits come first, the store second.
 *
 * LIMITS A CUSTOMER SETS (`#__cbx_agent_connection`, per connection = client x customer): the largest
 * single order and the total per calendar month, both optional. Above them the order is parked for
 * the person's own approval, as the consent card's ceiling always did.
 *
 * @see docs/technical/com_configbox_agent_access_and_order_approval.md
 */
class ConfigboxAgentAccess {

	const MODE_EVERYONE   = 'everyone';
	const MODE_ON_REQUEST = 'on_request';
	const MODE_NONE       = 'none';

	/** A level below the store that leaves the decision to the level above it. */
	const INHERIT = 'inherit';

	/** The kinds of customer the store decides for separately. */
	const KIND_PERSONAL = 'personal';
	const KIND_COMPANY  = 'company';
	const KIND_PARTNER  = 'partner';

	/** The levels of the decision, the least specific first (resolveChain()). */
	const LEVEL_STORE   = 'store';
	const LEVEL_GROUP   = 'group';
	const LEVEL_COMPANY = 'company';
	const LEVEL_PARTNER = 'partner';
	const LEVEL_PERSON  = 'person';

	/** Who decides a request to use an AI agent. */
	const APPROVER_STAFF   = 'staff';
	const APPROVER_MANAGER = 'manager';

	/** The longest name a customer can give one of their agents. */
	const NAME_MAX_LENGTH = 100;

	/** The person's own field (#__configbox_users.agent_use) - the same words as every level below the store. */
	const USE_DEFAULT    = 'inherit';
	const USE_ENABLED    = 'everyone';
	const USE_ON_REQUEST = 'on_request';
	const USE_BLOCKED    = 'none';

	/** This kind of request in the Account requests screen's registry. */
	const REQUEST_TYPE = 'ai_agent';

	const REQUEST_PENDING  = 'pending';
	const REQUEST_APPROVED = 'approved';
	const REQUEST_REJECTED = 'rejected';

	const ORDERS_AUTO = 'auto';
	const ORDERS_HOLD = 'hold';

	const STORE_PENDING  = 'pending';
	const STORE_APPROVED = 'approved';
	const STORE_DECLINED = 'declined';

	/** @var array|null The agent acting in this request: tokenId, clientId, label, connectionKey, cbUserId */
	protected static $actingAgent = null;

	/** @var string[] cb user id => agent_use */
	protected static $memoUse = array();

	/** @var array[] cb user id => kind, company, groupId (getContext()) */
	protected static $memoKind = array();

	/** @var array[] cb user id => resolve() */
	protected static $memoResolved = array();

	/** @var string[] customer group id => agent_access */
	protected static $memoGroup = array();

	/** @var bool[] cb user id => whether their company denies them agents (isDeniedByCompany()) */
	protected static $memoCompanyDenied = array();

	// ================================================================================================
	// The store's settings and the levels below them
	// ================================================================================================

	/** @return string[] mode => label - the store's choices for a kind of customer */
	public static function getModes() {
		return array(
			self::MODE_EVERYONE   => KText::_('AGENT_ACCESS_MODE_ALWAYS', 'Always allowed'),
			self::MODE_ON_REQUEST => KText::_('AGENT_MODE_ON_REQUEST', 'On request'),
			self::MODE_NONE       => KText::_('AGENT_ACCESS_MODE_NONE', 'Not allowed'),
		);
	}

	/** @return string[] value => label - the choices of a level below the store (group, company, sales partner, person) */
	public static function getOverrideChoices() {
		return array(self::INHERIT => KText::_('AGENT_OVERRIDE_INHERIT', 'As the level above')) + self::getModes();
	}

	/**
	 * @param mixed $value What a level below the store holds (NULL and '' are "as the level above"; the
	 *                     person's field before 3.8.95 said default | enabled | blocked)
	 * @return string inherit | everyone | on_request | none
	 */
	public static function normaliseOverride($value) {

		$value = (string) $value;
		$legacy = array('default' => self::INHERIT, 'enabled' => self::MODE_EVERYONE, 'blocked' => self::MODE_NONE);

		if (isset($legacy[$value])) {
			return $legacy[$value];
		}

		return array_key_exists($value, self::getModes()) ? $value : self::INHERIT;
	}

	/** @return string[] kind => what the store calls it */
	public static function getKinds() {
		return array(
			self::KIND_PERSONAL => KText::_('AGENT_KIND_PERSONAL', 'Personal accounts'),
			self::KIND_COMPANY  => KText::_('AGENT_KIND_COMPANY', 'Company accounts'),
			self::KIND_PARTNER  => KText::_('AGENT_KIND_PARTNER', 'Sales partners'),
		);
	}

	/**
	 * @param string $kind personal | company | partner
	 * @return string The key of the kind's setting in the Commerce settings store.
	 */
	public static function getModeSettingKey($kind) {

		switch ($kind) {
			case self::KIND_PARTNER: return 'agent_access_partners';
			case self::KIND_COMPANY: return 'agent_access_company';
			default:                 return 'agent_access_personal';
		}
	}

	/**
	 * What the store set for one kind of customer. A store that never chose for three kinds reads what
	 * there was before: `agent_access_direct` (3.8.95 work in progress) and before that the one setting
	 * `agent_access_mode` for everybody.
	 *
	 * @param string $kind personal | company | partner
	 * @return string everyone | on_request | none
	 */
	public static function getModeFor($kind) {

		$legacy = (ConfigboxCommerce2Settings::get('agent_access_mode', self::MODE_EVERYONE) === self::MODE_ON_REQUEST) ? self::MODE_ON_REQUEST : self::MODE_EVERYONE;

		if ($kind !== self::KIND_PARTNER) {
			$direct = (string) ConfigboxCommerce2Settings::get('agent_access_direct', '');
			$legacy = array_key_exists($direct, self::getModes()) ? $direct : $legacy;
		}

		$mode = (string) ConfigboxCommerce2Settings::get(self::getModeSettingKey($kind), $legacy);

		return array_key_exists($mode, self::getModes()) ? $mode : $legacy;
	}

	/**
	 * Which kind of customer an account is: somebody who works for an approved sales partner is a sales
	 * partner; a member of an approved company account (a direct customer company) is a company account;
	 * everybody else with an account a personal account. A sales partner's own customers are party
	 * records without a sign-in of their own: they connect no agent. A company that is not approved
	 * (applied, declined, suspended) decides nothing - its people count as personal accounts, as they do
	 * for the customer group (ConfigboxCommerce2Company::getCustomerGroupIdForPlatformUser()).
	 *
	 * @param int $cbUserId
	 * @return string personal | company | partner
	 */
	public static function getKind($cbUserId) {
		$context = self::getContext($cbUserId);
		return $context['kind'];
	}

	/**
	 * @param int $cbUserId
	 * @return array kind, company (the approved #__cbx_company row the account belongs to, or null),
	 *               groupId (the customer group the account has - its company's where that names one)
	 */
	protected static function getContext($cbUserId) {

		$cbUserId = (int) $cbUserId;

		if (!isset(self::$memoKind[$cbUserId])) {

			$context = array('kind' => self::KIND_PERSONAL, 'company' => null, 'groupId' => 0);

			if ($cbUserId > 0) {

				try {
					if (ConfigboxCommerce2Settings::isEnabled()) {
						$partyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId, false);
						$partner = ($partyId && ConfigboxCommerce2Partner::isEnabled()) ? ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId) : null;

						if ($partner) {
							$context['kind'] = self::KIND_PARTNER;
							$context['company'] = $partner;
						}
						elseif ($partyId) {
							$company = ConfigboxCommerce2Company::getCompanyForParty($partyId);
							if ($company && $company->company_type === ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER && $company->status === 'approved') {
								$context['kind'] = self::KIND_COMPANY;
								$context['company'] = $company;
							}
						}
					}
				}
				catch (Throwable $e) {
					// A store without companies, or one whose tables are not there yet: a personal account.
				}

				$user = ConfigboxUserHelper::getUser($cbUserId, true, false);
				$context['groupId'] = ($user && !empty($user->group_id)) ? (int) $user->group_id : 0;
			}

			self::$memoKind[$cbUserId] = $context;
		}

		return self::$memoKind[$cbUserId];
	}

	/**
	 * @param int $groupId
	 * @return string inherit | everyone | on_request | none - the customer group's own choice
	 */
	public static function getGroupOverride($groupId) {

		$groupId = (int) $groupId;

		if ($groupId <= 0) {
			return self::INHERIT;
		}

		if (!isset(self::$memoGroup[$groupId])) {

			$value = self::INHERIT;

			if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_groups', 'agent_access')) {
				$db = KenedoPlatform::getDb();
				$db->setPreparedQuery("SELECT `agent_access` FROM `#__configbox_groups` WHERE `id` = ?", array($groupId));
				$value = self::normaliseOverride($db->loadResult());
			}

			self::$memoGroup[$groupId] = $value;
		}

		return self::$memoGroup[$groupId];
	}

	/**
	 * @param int $groupId
	 * @return string The customer group's title
	 */
	protected static function getGroupTitle($groupId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `title` FROM `#__configbox_groups` WHERE `id` = ?", array((int) $groupId));
		return (string) $db->loadResult();
	}

	/**
	 * THE DECISION for one account, level by level: the store's setting for the account's kind, its
	 * customer group, its company or sales partner, the account itself. The most specific level that
	 * says something decides. What the gate, the pages, the consent card and every form's cascade say
	 * all come from here.
	 *
	 * @param int $cbUserId
	 * @return array resolveChain()
	 */
	public static function resolve($cbUserId) {

		$cbUserId = (int) $cbUserId;

		if (!isset(self::$memoResolved[$cbUserId])) {
			$context = self::getContext($cbUserId);
			self::$memoResolved[$cbUserId] = self::resolveChain($context['kind'], $context['groupId'], $context['company'], ($cbUserId > 0) ? self::getAccountUse($cbUserId) : null, $cbUserId);
		}

		return self::$memoResolved[$cbUserId];
	}

	/**
	 * The cascade of an account with its own level set to a value of the caller's - what the customer
	 * form shows for the value on it, and for "As the level above".
	 *
	 * @param int    $cbUserId
	 * @param string $personUse
	 * @return array resolveChain()
	 */
	public static function resolveChainForUser($cbUserId, $personUse) {
		$context = self::getContext($cbUserId);
		return self::resolveChain($context['kind'], $context['groupId'], $context['company'], (string) $personUse, (int) $cbUserId);
	}

	/**
	 * The cascade from the levels given - for an account (resolve()), and for a form that is itself one
	 * of the levels (a customer group, a company, a sales partner), which shows the levels above it.
	 *
	 * @param string      $kind      personal | company | partner
	 * @param int         $groupId   0: no customer group level
	 * @param object|null $company   A #__cbx_company row (agent_access, company_name, company_type), null: no such level
	 * @param string|null $personUse The account's own field, null: no account level
	 * @param int         $cbUserId  The account, for the company's word on its member (0: none)
	 * @return array kind; steps (level, label, value, valueText, decides); mode (what applies); level (who
	 *               decided); memberDenied (the person's company does not let them); allowed
	 */
	public static function resolveChain($kind, $groupId, $company, $personUse = null, $cbUserId = 0) {

		$kinds = self::getKinds();
		$kind = isset($kinds[$kind]) ? $kind : self::KIND_PERSONAL;

		$steps = array();

		$steps[] = array(
			'level' => self::LEVEL_STORE,
			'label' => sprintf(KText::_('AGENT_LEVEL_STORE', 'Store setting for %s'), mb_strtolower($kinds[$kind])),
			'value' => self::getModeFor($kind),
		);

		if ($groupId) {
			$steps[] = array(
				'level' => self::LEVEL_GROUP,
				'label' => sprintf(KText::_('AGENT_LEVEL_GROUP', 'Customer group "%s"'), self::getGroupTitle($groupId)),
				'value' => self::getGroupOverride($groupId),
			);
		}

		if ($company) {
			$isPartner = (isset($company->company_type) && $company->company_type === ConfigboxCommerce2Company::TYPE_SALES_PARTNER);
			$steps[] = array(
				'level' => $isPartner ? self::LEVEL_PARTNER : self::LEVEL_COMPANY,
				'label' => sprintf($isPartner ? KText::_('AGENT_LEVEL_PARTNER', 'Sales partner "%s"') : KText::_('AGENT_LEVEL_COMPANY', 'Company "%s"'), isset($company->company_name) ? (string) $company->company_name : ''),
				'value' => self::normaliseOverride(isset($company->agent_access) ? $company->agent_access : null),
			);
		}

		if ($personUse !== null) {
			$steps[] = array(
				'level' => self::LEVEL_PERSON,
				'label' => KText::_('AGENT_LEVEL_PERSON', 'The person\'s own account'),
				'value' => self::normaliseOverride($personUse),
			);
		}

		$deciding = 0;

		foreach ($steps as $index => $step) {
			if ($step['value'] !== self::INHERIT) {
				$deciding = $index;
			}
		}

		$choices = self::getOverrideChoices();

		foreach ($steps as $index => &$step) {
			$step['valueText'] = $choices[$step['value']];
			$step['decides'] = ($index === $deciding);
		}
		unset($step);

		$mode = $steps[$deciding]['value'];
		$memberDenied = ($cbUserId > 0 && $mode === self::MODE_EVERYONE) ? self::isDeniedByCompany($cbUserId) : false;

		return array(
			'kind'         => $kind,
			'steps'        => $steps,
			'mode'         => $mode,
			'level'        => $steps[$deciding]['level'],
			'memberDenied' => $memberDenied,
			'allowed'      => (self::isSwitchedOn() && $mode === self::MODE_EVERYONE && !$memberDenied),
		);
	}

	/**
	 * The last word, which can only say no: whether the person's buying company does not let them set
	 * up AI agents (the company tab's "May set up AI agents", `#__cbx_party_relationship.agents_allowed`,
	 * set by its administrator or by the store's staff on the company record).
	 *
	 * @param int $cbUserId
	 * @return bool
	 */
	public static function isDeniedByCompany($cbUserId) {

		$cbUserId = (int) $cbUserId;

		if ($cbUserId <= 0) {
			return false;
		}

		if (!array_key_exists($cbUserId, self::$memoCompanyDenied)) {

			$denied = false;

			try {
				if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_party_relationship', 'agents_allowed')) {
					$partyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId, false);
					$membership = $partyId ? ConfigboxCommerce2Mandate::getMembership($partyId) : null;
					$denied = ($membership && isset($membership->agents_allowed) && (int) $membership->agents_allowed === 0);
				}
			}
			catch (Throwable $e) {
				$denied = false;
			}

			self::$memoCompanyDenied[$cbUserId] = $denied;
		}

		return self::$memoCompanyDenied[$cbUserId];
	}

	/**
	 * What applies about AI agents for one member of a buying company - the hint under "May set up AI
	 * agents" on the company tab and in the back office. The cascade decides first, then this setting.
	 *
	 * @param int $cbUserId The member's shop account; 0 for "somebody new" (the store's word for company accounts only)
	 * @return string
	 */
	public static function getMemberSettingHint($cbUserId) {

		if (self::isSwitchedOn() == false) {
			return KText::_('COMMERCE2_COMPANY_AGENTS_HINT_OFF', 'The shop does not take AI agents at the moment, whatever is chosen here.');
		}

		$cbUserId = (int) $cbUserId;

		if ($cbUserId === 0) {
			return (self::getModeFor(self::KIND_COMPANY) === self::MODE_EVERYONE)
				? KText::_('COMMERCE2_COMPANY_AGENTS_HINT_EVERYONE', 'The shop allows AI agents for everybody; this setting decides for the person.')
				: KText::_('COMMERCE2_COMPANY_AGENTS_HINT_ON_REQUEST', 'The shop enables AI agents per person on request; this setting applies once the person is enabled.');
		}

		switch (self::getState($cbUserId)) {
			case 'enabled':
				return KText::_('COMMERCE2_COMPANY_AGENTS_HINT_APPLIES_YES', 'Applies now: this person may set up AI agents.');
			case 'company_denied':
				return KText::_('COMMERCE2_COMPANY_AGENTS_HINT_APPLIES_NO', 'Applies now: this person may not set up AI agents. Agents they connected earlier are turned away until it is allowed again.');
			case 'not_allowed':
				// A level above the person (store, group, company) decides - in its own words.
				return self::getReason($cbUserId);
			case 'blocked':
				return KText::_('COMMERCE2_COMPANY_AGENTS_HINT_BLOCKED', 'The shop has switched AI agents off for this person - that comes first, whatever is chosen here.');
		}

		return KText::_('COMMERCE2_COMPANY_AGENTS_HINT_NOT_ENABLED', 'The shop enables AI agents per person on request, and this person is not enabled yet. This setting applies once they are.');
	}

	/**
	 * The store's mode before 3.8.95, when one setting held it for everybody - what personal accounts
	 * get now. Kept for readers that report one store-wide mode (the settings API's representation).
	 *
	 * @return string everyone | on_request | none
	 */
	public static function getMode() {
		return self::getModeFor(self::KIND_PERSONAL);
	}

	/**
	 * @param array $resolved resolveChain()
	 * @return string What comes of it, for the end of a cascade: allowed / on request / not allowed
	 */
	public static function getOutcomeText(array $resolved) {

		if (self::isSwitchedOn() == false) {
			return KText::_('AGENT_OUTCOME_OFF', 'not allowed - the store has customers\' AI agents switched off');
		}

		if (!empty($resolved['memberDenied'])) {
			return KText::_('AGENT_OUTCOME_MEMBER', 'not allowed - their company does not let this member set up AI agents');
		}

		switch ($resolved['mode']) {
			case self::MODE_EVERYONE:   return KText::_('AGENT_OUTCOME_ALLOWED', 'allowed');
			case self::MODE_ON_REQUEST: return KText::_('AGENT_OUTCOME_REQUEST', 'not allowed until approved - a request can be sent');
			default:                    return KText::_('AGENT_OUTCOME_NONE', 'not allowed');
		}
	}

	/**
	 * In one sentence for the customer, without the store's internal names: why they may or may not use
	 * an AI agent.
	 *
	 * @param int $cbUserId
	 * @return string
	 */
	public static function getReason($cbUserId) {

		$resolved = self::resolve($cbUserId);

		if (self::isSwitchedOn() == false) {
			return '';
		}

		if (!empty($resolved['memberDenied'])) {
			return KText::_('AGENT_WHY_MEMBER', 'Your company does not let you set up AI agents. Your company\'s administrator can change that.');
		}

		$sentences = array(
			self::MODE_EVERYONE => array(
				self::LEVEL_STORE   => KText::_('AGENT_WHY_ALLOWED_STORE', 'We allow AI agents for accounts like yours.'),
				self::LEVEL_GROUP   => KText::_('AGENT_WHY_ALLOWED_GROUP', 'We allow AI agents for the customers of your group.'),
				self::LEVEL_COMPANY => KText::_('AGENT_WHY_ALLOWED_COMPANY', 'We allow AI agents for your company.'),
				self::LEVEL_PARTNER => KText::_('AGENT_WHY_ALLOWED_PARTNER', 'We allow AI agents for your sales partner company.'),
				self::LEVEL_PERSON  => KText::_('AGENT_WHY_ALLOWED_PERSON', 'We have enabled AI agents for your account.'),
			),
			self::MODE_ON_REQUEST => array(
				self::LEVEL_STORE   => KText::_('AGENT_WHY_REQUEST_STORE', 'We enable AI agents for accounts like yours on request.'),
				self::LEVEL_GROUP   => KText::_('AGENT_WHY_REQUEST_GROUP', 'We enable AI agents for the customers of your group on request.'),
				self::LEVEL_COMPANY => KText::_('AGENT_WHY_REQUEST_COMPANY', 'We enable AI agents for your company on request.'),
				self::LEVEL_PARTNER => KText::_('AGENT_WHY_REQUEST_PARTNER', 'We enable AI agents for your sales partner company on request.'),
				self::LEVEL_PERSON  => KText::_('AGENT_WHY_REQUEST_PERSON', 'We enable AI agents for your account on request.'),
			),
			self::MODE_NONE => array(
				self::LEVEL_STORE   => KText::_('AGENT_WHY_NONE_STORE', 'We do not let AI agents work for accounts like yours at the moment.'),
				self::LEVEL_GROUP   => KText::_('AGENT_WHY_NONE_GROUP', 'We do not let AI agents work for the customers of your group at the moment.'),
				self::LEVEL_COMPANY => KText::_('AGENT_WHY_NONE_COMPANY', 'We do not let AI agents work for your company at the moment.'),
				self::LEVEL_PARTNER => KText::_('AGENT_WHY_NONE_PARTNER', 'We do not let AI agents work for your sales partner company at the moment.'),
				self::LEVEL_PERSON  => KText::_('AGENT_WHY_NONE_PERSON', 'We have switched off AI agents for your account.'),
			),
		);

		return $sentences[$resolved['mode']][$resolved['level']];
	}

	/**
	 * @return bool Whether some level anywhere says "on request" - the request form and the queue exist.
	 */
	public static function anyOnRequest() {

		foreach (array_keys(self::getKinds()) as $kind) {
			if (self::getModeFor($kind) === self::MODE_ON_REQUEST) {
				return true;
			}
		}

		$db = KenedoPlatform::getDb();

		foreach (array('#__configbox_groups' => 'agent_access', '#__cbx_company' => 'agent_access', '#__configbox_users' => 'agent_use') as $table => $column) {
			if (ConfigboxUpdateHelper::tableFieldExists($table, $column)) {
				$db->setQuery("SELECT COUNT(*) FROM `".$table."` WHERE `".$column."` = 'on_request'");
				if ((int) $db->loadResult() > 0) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * How many records below the store setting for a kind say something of their own - what the store
	 * setting's field shows. Customer groups and customers are counted whatever their kind; companies
	 * only those of the kind (approved direct-customer companies, or approved sales partners).
	 *
	 * @param string $kind KIND_*
	 * @return int[] group, company, person
	 */
	public static function countOverrides($kind) {

		$db = KenedoPlatform::getDb();
		$counts = array('group' => 0, 'company' => 0, 'person' => 0);

		if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_groups', 'agent_access')) {
			$db->setQuery("SELECT COUNT(*) FROM `#__configbox_groups` WHERE `agent_access` IN ('everyone', 'on_request', 'none')");
			$counts['group'] = (int) $db->loadResult();
		}

		if ($kind !== self::KIND_PERSONAL && ConfigboxUpdateHelper::tableFieldExists('#__cbx_company', 'agent_access')) {
			$type = ($kind === self::KIND_PARTNER) ? ConfigboxCommerce2Company::TYPE_SALES_PARTNER : ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER;
			$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_company` WHERE `company_type` = ? AND `status` = 'approved' AND `agent_access` IN ('everyone', 'on_request', 'none')", array($type));
			$counts['company'] = (int) $db->loadResult();
		}

		$db->setQuery("SELECT COUNT(*) FROM `#__configbox_users` WHERE `agent_use` IN ('everyone', 'on_request', 'none', 'enabled', 'blocked')");
		$counts['person'] = (int) $db->loadResult();

		return $counts;
	}

	/** @return string[] approver => label */
	public static function getApprovers() {
		return array(
			self::APPROVER_STAFF   => KText::_('AGENT_APPROVER_STAFF', 'Store staff'),
			self::APPROVER_MANAGER => KText::_('AGENT_APPROVER_MANAGER', 'The customer\'s regional sales manager'),
		);
	}

	/** @return string staff | manager */
	public static function getApprover() {
		return (ConfigboxCommerce2Settings::get('agent_request_approver', self::APPROVER_STAFF) === self::APPROVER_MANAGER) ? self::APPROVER_MANAGER : self::APPROVER_STAFF;
	}

	/**
	 * The regional sales manager who decides an account's request - while the store lets the managers
	 * decide, and the account's company has one. null: the store staff decide.
	 *
	 * @param int $cbUserId
	 * @return object|null id, display_name, email (#__cbx_regional_sales_manager)
	 */
	public static function getRequestManager($cbUserId) {

		if (self::getApprover() !== self::APPROVER_MANAGER) {
			return null;
		}

		try {
			$company = ConfigboxCommerce2Settings::isEnabled() ? ConfigboxCommerce2Company::getCompanyForCbUser((int) $cbUserId) : null;
		}
		catch (Throwable $e) {
			$company = null;
		}

		if (!$company || empty($company->regional_sales_manager_id)) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `display_name`, `email`, `platform_user_id` FROM `#__cbx_regional_sales_manager` WHERE `id` = ?", array((int) $company->regional_sales_manager_id));
		$manager = $db->loadObject();

		return $manager ? $manager : null;
	}

	/**
	 * Who is told about a request: the account's regional sales manager where they decide (and have
	 * an e-mail address), the store's recipients otherwise.
	 *
	 * @param int $cbUserId
	 * @return string[]
	 */
	public static function getRequestNotifyAddresses($cbUserId) {

		$manager = self::getRequestManager($cbUserId);

		if ($manager) {
			$addresses = ConfigboxCommerce2PartnerMail::parseAddresses((string) $manager->email);
			if ($addresses) {
				return $addresses;
			}
		}

		return self::getNotifyAddresses();
	}

	/**
	 * Whether the back-office user of this request may decide this request: staff always; a regional
	 * sales manager while the store lets the managers decide (and lets them decide account requests),
	 * and only for the accounts whose company they look after.
	 *
	 * @param object $request A request row (getRequest()).
	 * @return bool
	 */
	public static function mayDecideRequest($request) {

		if (ConfigboxCommerce2ManagerScope::isRestricted() == false) {
			return true;
		}

		if (!$request || ConfigboxCommerce2ManagerScope::may('requests') == false) {
			return false;
		}

		$manager = self::getRequestManager((int) $request->cb_user_id);

		return ($manager && (int) $manager->id === (int) ConfigboxCommerce2ManagerScope::getCurrentManagerId());
	}

	/** @return bool Whether the store lets customers connect an agent at all (the existing switch). */
	public static function isSwitchedOn() {
		return ConfigboxStorefrontMcpHelper::isEnabled();
	}

	/** @return string[] how agent orders are treated => label */
	public static function getOrderApprovalModes() {
		return array(
			self::ORDERS_AUTO => KText::_('AGENT_ORDERS_AUTO', 'Accepted automatically'),
			self::ORDERS_HOLD => KText::_('AGENT_ORDERS_HOLD', 'Held until you approve them'),
		);
	}

	/** @return bool Whether an agent's order waits for the store's approval. */
	public static function holdsAgentOrders() {
		return (ConfigboxCommerce2Settings::get('agent_order_approval', self::ORDERS_AUTO) === self::ORDERS_HOLD);
	}

	/**
	 * @return string[] Who at the store is told about a request and about an agent's order that waits.
	 *                  The sales partner recipients stand in while nobody was named here.
	 */
	public static function getNotifyAddresses() {
		return ConfigboxApprovalRecipients::getAddresses(ConfigboxApprovals::TYPE_AGENT_USE);
	}

	// ================================================================================================
	// The account's field and the gate
	// ================================================================================================

	/** @return string[] agent_use => label, for the customer form and the list filter */
	public static function getUseChoices() {
		return self::getOverrideChoices();
	}

	/**
	 * @param int $cbUserId
	 * @return string inherit | everyone | on_request | none - the account's own level
	 */
	public static function getAccountUse($cbUserId) {

		$cbUserId = (int) $cbUserId;

		if ($cbUserId <= 0) {
			return self::USE_DEFAULT;
		}

		if (!isset(self::$memoUse[$cbUserId])) {

			$use = self::USE_DEFAULT;

			if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_users', 'agent_use')) {
				$db = KenedoPlatform::getDb();
				$db->setPreparedQuery("SELECT `agent_use` FROM `#__configbox_users` WHERE `id` = ?", array($cbUserId));
				$use = self::normaliseOverride($db->loadResult());
			}

			self::$memoUse[$cbUserId] = $use;
		}

		return self::$memoUse[$cbUserId];
	}

	/**
	 * @param int    $cbUserId
	 * @param string $use inherit | everyone | on_request | none (the words before 3.8.95 are read too)
	 */
	public static function setAccountUse($cbUserId, $use) {

		$use = self::normaliseOverride($use);
		$before = self::mayUseAgents($cbUserId);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__configbox_users` SET `agent_use` = ? WHERE `id` = ?", array($use, (int) $cbUserId));
		$db->query();

		self::$memoUse[(int) $cbUserId] = $use;
		unset(self::$memoResolved[(int) $cbUserId]);

		self::noteUseChange($cbUserId, $before);
	}

	/**
	 * Writes "the store enabled / switched off" to the agent activity log when what the account may
	 * do changed - whoever changed the field (a request approved, the customer form, a program).
	 *
	 * @param int  $cbUserId
	 * @param bool $before What mayUseAgents() said before the change.
	 */
	public static function noteUseChange($cbUserId, $before) {

		unset(self::$memoUse[(int) $cbUserId]);
		$after = self::mayUseAgents($cbUserId);

		if ((bool) $before !== $after) {
			self::logEvent($after ? 'agent_use_approved' : 'agent_use_withdrawn', 0, $cbUserId);
		}
	}

	/**
	 * One line in the agent activity log for something that is not a tool call. Never throws.
	 *
	 * @param string $event    A key of ConfigboxAgentLogHelper::getToolMap().
	 * @param int    $tokenId  The connection it is about, 0 when it is about the account.
	 * @param int    $cbUserId
	 * @param array  $params   Placeholders of the sentence.
	 */
	public static function logEvent($event, $tokenId, $cbUserId, array $params = array()) {

		if ((int) $cbUserId <= 0) {
			return;
		}

		ConfigboxAgentLogHelper::recordEvent($event, (int) $tokenId, (int) $cbUserId, $params);
	}

	/**
	 * The same for an agent's order: the connection and the customer are read from the quote.
	 *
	 * @param string $event
	 * @param object $quote cbx_quote row
	 */
	protected static function logOrderEvent($event, $quote) {

		$tokenId = !empty($quote->agent_token_id) ? (int) $quote->agent_token_id : 0;

		if (!$tokenId) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `cb_user_id` FROM `#__configbox_api_tokens` WHERE `id` = ?", array($tokenId));
		$cbUserId = (int) $db->loadResult();

		self::logEvent($event, $tokenId, $cbUserId, array('quote' => (string) $quote->quote_number));
	}

	/** Forget what was read - after an account's field, a group, a company or a setting changed elsewhere. */
	public static function flushCache() {
		self::$memoUse = array();
		self::$memoKind = array();
		self::$memoResolved = array();
		self::$memoGroup = array();
		self::$memoCompanyDenied = array();
	}

	/**
	 * THE GATE. Whether an agent may act for this account right now (resolve()).
	 *
	 * @param int $cbUserId
	 * @return bool
	 */
	public static function mayUseAgents($cbUserId) {

		if ((int) $cbUserId <= 0 || self::isSwitchedOn() == false) {
			return false;
		}

		$resolved = self::resolve($cbUserId);

		return $resolved['allowed'];
	}

	/**
	 * Where an account stands, for the pages that explain it.
	 *
	 * @param int $cbUserId
	 * @return string off (the store closed the door) | enabled | blocked (the account's own level says
	 *                Not allowed) | not_allowed (a level above it says so) | company_denied (every level
	 *                says yes, the person's buying company does not let them) | request (may ask) | pending (asked, waiting) | rejected (asked, declined -
	 *                may ask again)
	 */
	public static function getState($cbUserId) {

		if (self::isSwitchedOn() == false) {
			return 'off';
		}

		$resolved = self::resolve($cbUserId);

		if ($resolved['allowed']) {
			return 'enabled';
		}

		if ($resolved['mode'] === self::MODE_NONE) {
			return ($resolved['level'] === self::LEVEL_PERSON) ? 'blocked' : 'not_allowed';
		}

		if ($resolved['mode'] === self::MODE_EVERYONE) {
			// Allowed by every level, and turned down by the person's own company.
			return 'company_denied';
		}

		$request = self::getLatestRequest($cbUserId);

		if ($request && $request->status === self::REQUEST_PENDING) {
			return 'pending';
		}

		if ($request && $request->status === self::REQUEST_REJECTED) {
			return 'rejected';
		}

		return 'request';
	}

	/**
	 * Why an agent is turned away, in a sentence it can pass on to its person.
	 *
	 * @param int $cbUserId
	 * @return string '' when the account may use agents
	 */
	public static function getRefusal($cbUserId) {

		switch (self::getState($cbUserId)) {

			case 'enabled':
				return '';

			case 'off':
				return 'This store does not take connections from AI agents at the moment.';

			case 'blocked':
				return 'The store has switched off the use of AI agents for this account. The customer can ask the store about it; they keep shopping in the store themselves as before.';

			case 'company_denied':
				return 'The customer\'s company does not let them use AI agents in this store. Their company\'s administrator can allow it on the Company tab of the customer area; until then every call is turned away, and the connection works again once it is allowed.';

			case 'not_allowed':
				return 'This store does not let AI agents work for this account at the moment. The customer keeps shopping in the store themselves as before.';

			case 'pending':
				return 'This store lets customers use AI agents on request. This customer has asked and the store has not decided yet. Nothing was lost: the connection works again as soon as the store has enabled the account. Status: '.self::getPageUrl();

			case 'rejected':
				return 'This store lets customers use AI agents on request, and it declined this customer\'s request. They can read what the store wrote and ask again here: '.self::getPageUrl();
		}

		return 'This store lets customers use AI agents on request, and this account is not enabled for it. The customer sends the request here: '.self::getPageUrl().' - the connection works as soon as the store has enabled the account.';
	}

	// ================================================================================================
	// Addresses
	// ================================================================================================

	/**
	 * The page that explains agent use, with the request form and the person's connections - before
	 * routing. Somebody of a sales partner gets the partner area's section, everybody else the page
	 * of its own.
	 *
	 * @return string
	 */
	public static function getPageLink() {

		if (ConfigboxCommerce2Settings::isEnabled() && ConfigboxCommerce2Partner::isCurrentUserInArea()) {
			return ConfigboxCommerce2Partner::getAreaLink('agents');
		}

		// Everybody else who is signed in has the customer area, and the section is a tab of it.
		if (ConfigboxCommerce2CustomerArea::isCurrentUserInArea()) {
			return ConfigboxCommerce2CustomerArea::getAreaLink('agents');
		}

		return self::getStandaloneLink();
	}

	/** @return string The page of its own, before routing - what the direct customer area links to. */
	public static function getStandaloneLink() {
		return 'index.php?option=com_configbox&view=agentaccess';
	}

	/** @return string The standalone page's absolute address - for a mail and for an agent's answer. */
	public static function getPageUrl() {
		return ConfigboxAgentAccessMail::storefrontUrl(self::getStandaloneLink());
	}

	/** @return string The address an AI assistant is connected to. */
	public static function getMcpUrl() {
		return ConfigboxOauthHelper::getResourceUri();
	}

	// ================================================================================================
	// Requests
	// ================================================================================================

	/** @return string[] intent => label: what the person wants the agent to do */
	public static function getIntents() {
		return array(
			'read'   => KText::_('AGENT_REQUEST_INTENT_READ', 'Look up products and prices'),
			'quotes' => KText::_('AGENT_REQUEST_INTENT_QUOTES', 'Configure products and prepare quotes'),
			'orders' => KText::_('AGENT_REQUEST_INTENT_ORDERS', 'Also place orders'),
		);
	}

	/**
	 * File a request. One open request per account: asking again while one waits changes that one.
	 *
	 * @param int   $cbUserId
	 * @param array $fields company_name, software, purpose, intent
	 * @return object The request row.
	 * @throws KenedoValidationException
	 */
	public static function fileRequest($cbUserId, array $fields) {

		$cbUserId = (int) $cbUserId;
		$state = self::getState($cbUserId);

		if ($state === 'enabled') {
			throw new KenedoValidationException(KText::_('AGENT_REQUEST_NOT_NEEDED', 'Your account can use AI agents already - there is nothing to request.'));
		}

		if ($state === 'off' || $state === 'blocked' || $state === 'not_allowed' || $state === 'company_denied') {
			throw new KenedoValidationException(KText::_('AGENT_REQUEST_NOT_POSSIBLE', 'A request cannot be sent for this account. Please contact us.'));
		}

		$purpose = trim(isset($fields['purpose']) ? (string) $fields['purpose'] : '');

		if ($purpose === '') {
			$message = KText::_('AGENT_REQUEST_PURPOSE_MISSING', 'Please tell us what you want to use the AI agent for.');
			throw new KenedoValidationException($message, array(array('field' => 'purpose', 'label' => 'purpose', 'message' => $message)));
		}

		$intent = isset($fields['intent']) ? (string) $fields['intent'] : 'read';
		$intent = array_key_exists($intent, self::getIntents()) ? $intent : 'read';

		$company = trim(isset($fields['company_name']) ? (string) $fields['company_name'] : '');
		$software = trim(isset($fields['software']) ? (string) $fields['software'] : '');
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		$db = KenedoPlatform::getDb();
		$open = self::getLatestRequest($cbUserId);

		$values = array(
			'company'  => ($company !== '') ? mb_substr($company, 0, 255) : null,
			'software' => ($software !== '') ? mb_substr($software, 0, 255) : null,
			'purpose'  => mb_substr($purpose, 0, 4000),
			'intent'   => $intent,
			'lang'     => (string) KText::getLanguageTag(),
			'now'      => $now,
		);

		if ($open && $open->status === self::REQUEST_PENDING) {
			$db->setPreparedQuery("UPDATE `#__cbx_agent_request` SET `company_name` = :company, `software` = :software, `purpose` = :purpose, `intent` = :intent, `language_tag` = :lang, `requested_at` = :now WHERE `id` = :id", $values + array('id' => (int) $open->id));
			$db->query();
			$requestId = (int) $open->id;
		}
		else {
			$db->setPreparedQuery("INSERT INTO `#__cbx_agent_request` (`cb_user_id`, `company_name`, `software`, `purpose`, `intent`, `status`, `language_tag`, `requested_at`)
				VALUES (:user, :company, :software, :purpose, :intent, 'pending', :lang, :now)", $values + array('user' => $cbUserId));
			$db->query();
			$requestId = (int) $db->insertid();
		}

		$request = self::getRequest($requestId);

		self::logEvent('agent_use_requested', 0, $cbUserId);

		ConfigboxAgentAccessMail::notifyStoreOfRequest($request);
		ConfigboxAgentAccessMail::confirmRequest($request);

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::AGENT_REQUEST_CREATED, (int) $requestId, array(), array(), 'created');

		return $request;
	}

	/**
	 * @param string $where SQL condition on alias r
	 * @param array  $params
	 * @return object[] Request rows with the person: display_name, email, account_company
	 */
	protected static function loadRequests($where, array $params = array()) {

		if (ConfigboxUpdateHelper::tableExists('#__cbx_agent_request') == false) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT r.*, u.`billing_first_name`, u.`billing_last_name`, u.`billing_email` AS `email`, u.`billing_company_name` AS `account_company`, u.`agent_use`
			FROM `#__cbx_agent_request` AS r
			LEFT JOIN `#__configbox_users` AS u ON u.`id` = r.`cb_user_id`
			WHERE ".$where."
			ORDER BY r.`requested_at`, r.`id`", $params);

		$rows = (array) $db->loadObjectList();

		foreach ($rows as $row) {
			$name = trim(trim((string) $row->billing_first_name).' '.trim((string) $row->billing_last_name));
			$row->display_name = ($name !== '') ? $name : (string) $row->email;
		}

		return $rows;
	}

	/**
	 * @param int $requestId
	 * @return object|null
	 */
	public static function getRequest($requestId) {
		$rows = self::loadRequests('r.`id` = ?', array((int) $requestId));
		return $rows ? $rows[0] : null;
	}

	/**
	 * @param int $cbUserId
	 * @return object|null The account's newest request.
	 */
	public static function getLatestRequest($cbUserId) {
		$rows = self::loadRequests('r.`cb_user_id` = ?', array((int) $cbUserId));
		return $rows ? end($rows) : null;
	}

	/**
	 * The waiting requests as the Account requests screen lists them - its third kind, next to the
	 * sales partner and company account requests (ConfigboxCommerce2CustomerArea::getRequestTypeRegistry()).
	 *
	 * @return object[] getPendingRequests() rows with what every row of that list has
	 */
	public static function getQueueRows() {

		$rows = self::getPendingRequests();

		foreach ($rows as $row) {
			$row->request_type = self::REQUEST_TYPE;
			$row->said_company = (string) $row->company_name;
			// The list shows one company per row: the one the store knows, else the one they named.
			$row->company_name = (trim((string) $row->store_company) !== '') ? (string) $row->store_company
				: ((trim((string) $row->account_company) !== '') ? (string) $row->account_company : (string) $row->company_name);
			$row->created_at = $row->requested_at;
			$row->info = array();
			$row->similar = array();
		}

		return $rows;
	}

	/**
	 * @return bool Whether the Account requests screen has this kind to show: the store enables
	 *              accounts on request, or some request still waits from when it did.
	 */
	public static function hasQueue() {
		return (self::isSwitchedOn() && (self::anyOnRequest() || self::countPendingRequests() > 0));
	}

	/** @return bool Whether regional sales managers see the requests of their accounts (and decide them). */
	public static function managersDecide() {
		return (self::getApprover() === self::APPROVER_MANAGER);
	}

	/**
	 * The requests waiting for a decision, oldest first. A regional sales manager sees the requests of
	 * the accounts whose company they look after, while the store lets the managers decide - none
	 * otherwise.
	 *
	 * @return object[] with store_company, store_company_id, manager_id, manager_name (who decides; 0 / '' = staff)
	 */
	public static function getPendingRequests() {

		$restricted = ConfigboxCommerce2ManagerScope::isRestricted();

		if ($restricted && self::managersDecide() == false) {
			return array();
		}

		$rows = self::loadRequests("r.`status` = 'pending'");
		$out = array();

		foreach ($rows as $row) {
			// The company the store knows the person by, when there is one.
			$company = ConfigboxCommerce2Settings::isEnabled() ? ConfigboxCommerce2Company::getCompanyForCbUser((int) $row->cb_user_id) : null;
			$row->store_company = $company ? (string) $company->company_name : '';
			$row->store_company_id = $company ? (int) $company->id : 0;

			$manager = self::getRequestManager((int) $row->cb_user_id);
			$row->manager_id = $manager ? (int) $manager->id : 0;
			$row->manager_name = $manager ? (string) $manager->display_name : '';

			if ($restricted && $row->manager_id !== (int) ConfigboxCommerce2ManagerScope::getCurrentManagerId()) {
				continue;
			}

			$out[] = $row;
		}

		return $out;
	}

	/** @return int */
	public static function countPendingRequests() {

		if (ConfigboxUpdateHelper::tableExists('#__cbx_agent_request') == false) {
			return 0;
		}

		if (ConfigboxCommerce2ManagerScope::isRestricted()) {
			return count(self::getPendingRequests());
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_agent_request` WHERE `status` = 'pending'");

		return (int) $db->loadResult();
	}

	/**
	 * Decide a request. Approving sets the account's field; declining leaves it as it is.
	 *
	 * @param int    $requestId
	 * @param bool   $approve
	 * @param string $note     The store's message to the person.
	 * @param int    $byUserId The back-office user.
	 * @return object The request row, decided.
	 * @throws KenedoValidationException
	 */
	public static function decideRequest($requestId, $approve, $note = '', $byUserId = 0) {

		$request = self::getRequest($requestId);

		if (!$request || $request->status !== self::REQUEST_PENDING) {
			throw new KenedoValidationException(KText::_('AGENT_REQUEST_NOT_PENDING', 'This request is not waiting for a decision any more.'));
		}

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$note = trim((string) $note);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_agent_request` SET `status` = :status, `decision_note` = :note, `decided_at` = :now, `decided_by_user_id` = :user WHERE `id` = :id AND `status` = 'pending'", array(
			'status' => $approve ? self::REQUEST_APPROVED : self::REQUEST_REJECTED,
			'note'   => ($note !== '') ? mb_substr($note, 0, 2000) : null,
			'now'    => $now,
			'user'   => (int) $byUserId,
			'id'     => (int) $requestId,
		));
		$db->query();

		if ((int) $db->getAffectedRows() !== 1) {
			throw new KenedoValidationException(KText::_('AGENT_REQUEST_NOT_PENDING', 'This request is not waiting for a decision any more.'));
		}

		if ($approve) {
			// Says so in the agent activity log itself (noteUseChange).
			self::setAccountUse((int) $request->cb_user_id, self::USE_ENABLED);
		}
		else {
			self::logEvent('agent_use_rejected', 0, (int) $request->cb_user_id);
		}

		$request = self::getRequest($requestId);

		ConfigboxAgentAccessMail::sendDecision($request);

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::AGENT_REQUEST_DECIDED, (int) $requestId, array('status' => array(self::REQUEST_PENDING, (string) $request->status)), array('approved' => (bool) $approve), $now);

		KLog::log('Request '.(int) $requestId.' for AI agent use of customer '.(int) $request->cb_user_id.' was '.($approve ? 'approved' : 'declined').' by back-office user '.(int) $byUserId.'.', 'debug');

		return $request;
	}

	// ================================================================================================
	// The agent acting in this request
	// ================================================================================================

	/**
	 * The transport's handover: which connection acts in this request. null = nobody's agent (a person
	 * in the shop, the back office, the anonymous catalogue).
	 *
	 * @param object|null $token A token row from ConfigboxApiTokenHelper::verify().
	 */
	public static function setActingAgent($token) {

		if (!$token || ConfigboxApiTokenHelper::getBoundUserId($token) <= 0) {
			self::$actingAgent = null;
			return;
		}

		// The label is what the customer calls the agent ("Claude 2", "Purchasing bot") - it goes on the
		// quotes and orders the agent raises, and into the mails about them.
		$label = self::getConnectionName($token);

		self::$actingAgent = array(
			'tokenId'       => (int) $token->id,
			'clientId'      => isset($token->client_id) ? (string) $token->client_id : '',
			'label'         => ($label !== '') ? $label : (isset($token->name) ? (string) $token->name : ''),
			'connectionKey' => ConfigboxApiTokenHelper::getConnectionKey($token),
			'cbUserId'      => ConfigboxApiTokenHelper::getBoundUserId($token),
		);
	}

	/** @return array|null tokenId, clientId, label, connectionKey, cbUserId */
	public static function getActingAgent() {
		return self::$actingAgent;
	}

	/**
	 * Write the acting agent on a quote or an order: who raised it.
	 *
	 * @param string $table #__cbx_quote | #__cbx_order
	 * @param int    $id
	 * @param bool   $accepting For a quote: the agent asks to turn it into an order.
	 */
	public static function stamp($table, $id, $accepting = false) {

		$agent = self::$actingAgent;

		if (!$agent || !in_array($table, array('#__cbx_quote', '#__cbx_order'), true) || ConfigboxUpdateHelper::tableFieldExists($table, 'agent_label') == false) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `".$table."` SET `agent_client_id` = :client, `agent_token_id` = :token, `agent_label` = :label"
			.(($accepting && $table === '#__cbx_quote') ? ", `agent_accepted_at` = :now" : '')." WHERE `id` = :id",
			array(
				'client' => ($agent['clientId'] !== '') ? $agent['clientId'] : null,
				'token'  => $agent['tokenId'],
				'label'  => mb_substr($agent['label'], 0, 255),
				'id'     => (int) $id,
			) + (($accepting && $table === '#__cbx_quote') ? array('now' => KenedoTimeHelper::getFormattedOnly('now', 'datetime')) : array()));
		$db->query();

		ConfigboxCommerceTouch::document(($table === '#__cbx_order') ? 'order' : 'quote', $id);
	}

	/**
	 * @param object $document A quote or order row.
	 * @return string The agent that raised it, as people read it; '' when a person did.
	 */
	public static function getAgentLabel($document) {

		if (empty($document->agent_token_id) && empty($document->agent_client_id)) {
			return '';
		}

		return (isset($document->agent_label) && trim((string) $document->agent_label) !== '') ? (string) $document->agent_label : KText::_('AGENT_LABEL_UNNAMED', 'an AI agent');
	}

	/**
	 * Who made a quote or an order, as the person looking at it reads it:
	 *   their own, by hand                 "You"
	 *   their own, through an assistant    "You, via Claude"
	 *   a colleague's                      "Anna Berger"
	 *   a colleague's, through an assistant "Anna Berger, via Claude"
	 *
	 * @param object      $document      A quote or order row (author_party_id, agent_* columns).
	 * @param int         $viewerPartyId The person looking.
	 * @param string|null $authorName    The author's name when the caller has it; looked up otherwise.
	 * @return string Plain text - escape it.
	 */
	public static function getAuthorLine($document, $viewerPartyId, $authorName = null) {

		$isOwn = ((int) $document->author_party_id === (int) $viewerPartyId);
		$agent = self::getAgentLabel($document);

		// Made by a colleague who left the company: their name stays, with who has it now
		// (ConfigboxCommerce2Mandate::removeMember()).
		if (!empty($document->handed_over_from_party_id)) {

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `display_name` FROM `#__cbx_party` WHERE `id` = ?", array((int) $document->handed_over_from_party_id));
			$makerName = (string) $db->loadResult();

			if ($isOwn) {
				return sprintf(KText::_('COMMERCE2_HANDED_OVER_TO_YOU', '%s, handed over to you'), $makerName);
			}

			if ($authorName === null) {
				$db->setPreparedQuery("SELECT `display_name` FROM `#__cbx_party` WHERE `id` = ?", array((int) $document->author_party_id));
				$authorName = (string) $db->loadResult();
			}

			return sprintf(KText::_('COMMERCE2_HANDED_OVER_TO_NAME', '%s, handed over to %s'), $makerName, (string) $authorName);
		}

		if ($isOwn) {
			return ($agent !== '') ? sprintf(KText::_('AGENT_BY_YOU_VIA', 'You, via %s'), $agent) : KText::_('COMMERCE2_CUSTOMER_BY_YOU', 'You');
		}

		if ($authorName === null) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `display_name` FROM `#__cbx_party` WHERE `id` = ?", array((int) $document->author_party_id));
			$authorName = (string) $db->loadResult();
		}

		return ($agent !== '') ? sprintf(KText::_('AGENT_BY_NAME_VIA', '%s, via %s'), (string) $authorName, $agent) : (string) $authorName;
	}

	// ================================================================================================
	// A connection's row and its name
	// ================================================================================================

	/** @var object[] connection key => #__cbx_agent_connection row, for this request */
	protected static $memoConnection = array();

	/**
	 * The connection a token belongs to, as its row in #__cbx_agent_connection - made, with its default
	 * name, when it is not there yet. Every token bound to a customer has one: issueTokens(), the
	 * listing, the log and the migration 3.8.95 make sure of it.
	 *
	 * The default name is the application's own name (what the token is named after), or the name the
	 * store gave a key it made; where the account has an agent of that name already, a number follows
	 * ("Claude 2"). It is written once, so the numbers never shift when a connection is turned off.
	 *
	 * @param object $token id, name, client_id, cb_user_id
	 * @return object|null id, connection_key, cb_user_id, name, order_limit_net, order_limit_month_net; null for a token bound to nobody
	 */
	public static function ensureConnection($token) {

		$cbUserId = ($token && isset($token->cb_user_id)) ? (int) $token->cb_user_id : 0;

		if ($cbUserId <= 0 || ConfigboxUpdateHelper::tableFieldExists('#__cbx_agent_connection', 'name') == false) {
			return null;
		}

		$key = ConfigboxApiTokenHelper::getConnectionKey($token);

		if (isset(self::$memoConnection[$key]) && self::$memoConnection[$key]->name !== null) {
			return self::$memoConnection[$key];
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `connection_key`, `cb_user_id`, `name`, `order_limit_net`, `order_limit_month_net` FROM `#__cbx_agent_connection` WHERE `connection_key` = ?", array($key));
		$row = $db->loadObject();

		if (!$row || $row->name === null || trim((string) $row->name) === '') {

			$name = self::makeDefaultName($token, $cbUserId);

			$db->setPreparedQuery("INSERT INTO `#__cbx_agent_connection` (`connection_key`, `cb_user_id`, `name`, `updated_at`) VALUES (:key, :user, :name, :now)
				ON DUPLICATE KEY UPDATE `name` = IF(`name` IS NULL OR `name` = '', VALUES(`name`), `name`)", array(
				'key'  => $key,
				'user' => $cbUserId,
				'name' => $name,
				'now'  => KenedoTimeHelper::getFormattedOnly('now', 'datetime'),
			));
			$db->query();

			$db->setPreparedQuery("SELECT `id`, `connection_key`, `cb_user_id`, `name`, `order_limit_net`, `order_limit_month_net` FROM `#__cbx_agent_connection` WHERE `connection_key` = ?", array($key));
			$row = $db->loadObject();
		}

		if ($row) {
			self::$memoConnection[$key] = $row;
		}

		return $row ? $row : null;
	}

	/**
	 * @param object $token
	 * @param int    $cbUserId
	 * @return string The application's (or the key's) name, numbered where the account has it already.
	 */
	protected static function makeDefaultName($token, $cbUserId) {

		$base = '';
		$clientId = isset($token->client_id) ? trim((string) $token->client_id) : '';

		if ($clientId !== '') {
			$client = ConfigboxOauthHelper::getClient($clientId);
			$base = ConfigboxOauthHelper::sanitiseClientName($client ? (string) $client->client_name : (string) $token->name);
		}
		else {
			// A key the store made: the name the store gave it.
			$base = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $token->name)));
			if ($base === '') {
				$base = sprintf(KText::_('AGENT_NAME_KEY', 'Access key %s'), '#'.(int) $token->id);
			}
		}

		$base = mb_substr($base, 0, self::NAME_MAX_LENGTH - 4);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT LOWER(`name`) FROM `#__cbx_agent_connection` WHERE `cb_user_id` = ? AND `name` IS NOT NULL", array((int) $cbUserId));
		$taken = array_map('strval', (array) $db->loadResultList());

		$name = $base;
		$number = 1;

		while (in_array(mb_strtolower($name), $taken, true)) {
			$number++;
			$name = $base.' '.$number;
		}

		return $name;
	}

	/**
	 * @param object $token
	 * @return string What the customer calls the connection this token belongs to; '' for a token bound to nobody.
	 */
	public static function getConnectionName($token) {
		$row = self::ensureConnection($token);
		return $row ? (string) $row->name : '';
	}

	/**
	 * The names of connections, by key - for lists that carry the key (the agent activity log).
	 *
	 * @param string[] $keys
	 * @return string[] key => name (only those that have one)
	 */
	public static function getConnectionNames(array $keys) {

		$keys = array_values(array_unique(array_filter(array_map('strval', $keys))));

		if (!$keys || ConfigboxUpdateHelper::tableFieldExists('#__cbx_agent_connection', 'name') == false) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `connection_key`, `name` FROM `#__cbx_agent_connection` WHERE `connection_key` IN (:keys) AND `name` IS NOT NULL AND `name` != ''", array('keys' => $keys));

		$out = array();

		foreach ((array) $db->loadObjectList() as $row) {
			$out[(string) $row->connection_key] = (string) $row->name;
		}

		return $out;
	}

	/**
	 * The connection keys of the rows of #__cbx_agent_connection named by their ids - of one customer
	 * when one is given. What `agents[]=<id>` in an activity list's address stands for.
	 *
	 * @param int[] $ids
	 * @param int   $cbUserId 0 = anybody's (the back office)
	 * @return string[] id => connection key
	 */
	public static function getConnectionKeysForIds(array $ids, $cbUserId = 0) {

		$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

		if (!$ids || ConfigboxUpdateHelper::tableExists('#__cbx_agent_connection') == false) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$params = array('ids' => $ids);
		$scope = '';

		if ((int) $cbUserId > 0) {
			$scope = ' AND `cb_user_id` = :user';
			$params['user'] = (int) $cbUserId;
		}

		$db->setPreparedQuery("SELECT `id`, `connection_key` FROM `#__cbx_agent_connection` WHERE `id` IN (:ids)".$scope, $params);

		$out = array();

		foreach ((array) $db->loadObjectList() as $row) {
			$out[(int) $row->id] = (string) $row->connection_key;
		}

		return $out;
	}

	/**
	 * The customer renames one of THEIR agents.
	 *
	 * @param int    $tokenId  The connection's handle on the page (its newest token).
	 * @param int    $cbUserId The customer doing it.
	 * @param string $name
	 * @return bool Whether a connection of theirs was renamed (false: not theirs, or not there).
	 * @throws KenedoValidationException An empty name, one that is too long, or one another of their agents has.
	 */
	public static function renameConnection($tokenId, $cbUserId, $name) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `name`, `client_id`, `cb_user_id` FROM `#__configbox_api_tokens` WHERE `id` = ? AND `cb_user_id` = ?", array((int) $tokenId, (int) $cbUserId));
		$token = $db->loadObject();

		if (!$token || (int) $cbUserId <= 0) {
			return false;
		}

		$name = self::cleanName($name);

		if ($name === '') {
			$message = KText::_('AGENT_NAME_MISSING', 'Please give the agent a name.');
			throw new KenedoValidationException($message, array(array('field' => 'agent_name', 'label' => 'agent_name', 'message' => $message)));
		}

		if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
			$message = sprintf(KText::_('AGENT_NAME_TOO_LONG', 'Please use at most %s characters.'), self::NAME_MAX_LENGTH);
			throw new KenedoValidationException($message, array(array('field' => 'agent_name', 'label' => 'agent_name', 'message' => $message)));
		}

		$row = self::ensureConnection($token);

		if (!$row) {
			return false;
		}

		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_agent_connection` WHERE `cb_user_id` = ? AND `id` != ? AND LOWER(`name`) = ?", array((int) $cbUserId, (int) $row->id, mb_strtolower($name)));

		if ((int) $db->loadResult() > 0) {
			$message = KText::_('AGENT_NAME_TAKEN', 'Another of your agents has this name already. Please choose another one, so you can tell them apart.');
			throw new KenedoValidationException($message, array(array('field' => 'agent_name', 'label' => 'agent_name', 'message' => $message)));
		}

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_agent_connection', 'named_at')) {
			$db->setPreparedQuery("UPDATE `#__cbx_agent_connection` SET `name` = ?, `named_at` = ?, `updated_at` = ? WHERE `id` = ?", array($name, $now, $now, (int) $row->id));
		}
		else {
			$db->setPreparedQuery("UPDATE `#__cbx_agent_connection` SET `name` = ?, `updated_at` = ? WHERE `id` = ?", array($name, $now, (int) $row->id));
		}
		$db->query();

		self::forgetConnection((string) $row->connection_key);

		return true;
	}

	/**
	 * @param string $name What somebody typed as an agent's name
	 * @return string Without markup, control characters and runs of spaces; '' for nothing usable.
	 */
	public static function cleanName($name) {
		return trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', strip_tags((string) $name))));
	}

	/**
	 * Forget a connection's row as read in this request - after it changed.
	 *
	 * @param string $connectionKey
	 */
	public static function forgetConnection($connectionKey) {
		unset(self::$memoConnection[(string) $connectionKey]);
	}

	// ================================================================================================
	// What the customer set for a connection
	// ================================================================================================

	/**
	 * @param string $connectionKey ConfigboxApiTokenHelper::getConnectionKey()
	 * @return array perOrder (float|null), perMonth (float|null), exists (bool)
	 */
	public static function getConnectionLimits($connectionKey) {

		$out = array('perOrder' => null, 'perMonth' => null, 'exists' => false);

		if ((string) $connectionKey === '' || ConfigboxUpdateHelper::tableExists('#__cbx_agent_connection') == false) {
			return $out;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `order_limit_net`, `order_limit_month_net` FROM `#__cbx_agent_connection` WHERE `connection_key` = ?", array((string) $connectionKey));
		$row = $db->loadObject();

		if ($row) {
			$out['exists'] = true;
			$out['perOrder'] = ($row->order_limit_net !== null) ? (float) $row->order_limit_net : null;
			$out['perMonth'] = ($row->order_limit_month_net !== null) ? (float) $row->order_limit_month_net : null;
		}

		return $out;
	}

	/**
	 * What a connection may order by itself, all told: the lower of what rides on the token (the
	 * consent card's figure, or the store's for a client or token it made) and what the customer set
	 * afterwards.
	 *
	 * @param object $token A token row from verify().
	 * @return array perOrder (float|null), perMonth (float|null)
	 */
	public static function getEffectiveLimits($token) {

		$own = self::getConnectionLimits(ConfigboxApiTokenHelper::getConnectionKey($token));
		$tokenLimit = (isset($token->order_limit_net) && $token->order_limit_net !== null) ? (float) $token->order_limit_net : null;

		$perOrder = $own['perOrder'];

		if ($tokenLimit !== null && ($perOrder === null || $tokenLimit < $perOrder)) {
			$perOrder = $tokenLimit;
		}

		return array('perOrder' => $perOrder, 'perMonth' => $own['perMonth']);
	}

	/**
	 * The customer sets the limits of one of THEIR connections. Both empty = no limit.
	 *
	 * The figure given on the consent card rides on the connection's tokens; for a connection the
	 * customer made themselves it is theirs to change, so it is taken off the tokens and kept here
	 * from now on. A limit the STORE put on a machine client or on a token it minted stays where it
	 * is - the customer's own limits apply beside it, and the lower one counts.
	 *
	 * @param int   $tokenId  The connection's handle on the page (its newest token).
	 * @param int   $cbUserId The customer doing it.
	 * @param mixed $perOrder
	 * @param mixed $perMonth
	 * @return bool Whether a connection of theirs was changed.
	 */
	public static function saveConnectionLimits($tokenId, $cbUserId, $perOrder, $perMonth) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `client_id`, `cb_user_id` FROM `#__configbox_api_tokens` WHERE `id` = ? AND `cb_user_id` = ?", array((int) $tokenId, (int) $cbUserId));
		$token = $db->loadObject();

		if (!$token || (int) $cbUserId <= 0) {
			return false;
		}

		$perOrder = ConfigboxCommerce2Mandate::normaliseLimit($perOrder);
		$perMonth = ConfigboxCommerce2Mandate::normaliseLimit($perMonth);
		$key = ConfigboxApiTokenHelper::getConnectionKey($token);

		$db->setPreparedQuery("INSERT INTO `#__cbx_agent_connection` (`connection_key`, `cb_user_id`, `order_limit_net`, `order_limit_month_net`, `updated_at`)
			VALUES (:key, :user, :order, :month, :now)
			ON DUPLICATE KEY UPDATE `order_limit_net` = VALUES(`order_limit_net`), `order_limit_month_net` = VALUES(`order_limit_month_net`), `updated_at` = VALUES(`updated_at`)", array(
			'key'   => $key,
			'user'  => (int) $cbUserId,
			'order' => $perOrder,
			'month' => $perMonth,
			'now'   => KenedoTimeHelper::getFormattedOnly('now', 'datetime'),
		));
		$db->query();

		// The consent card's figure, of a connection the customer made: kept here from now on.
		if ((string) $token->client_id !== '' && ConfigboxOauthHelper::isSelfRegisteredClientId((string) $token->client_id)) {
			foreach (array('#__configbox_api_tokens', '#__configbox_oauth_refresh_tokens') as $table) {
				$db->setPreparedQuery("UPDATE `".$table."` SET `order_limit_net` = NULL WHERE `client_id` = ? AND `cb_user_id` = ?", array((string) $token->client_id, (int) $cbUserId));
				$db->query();
			}
		}

		$currency = ConfigboxCurrencyHelper::getBaseCurrency();
		$code = $currency ? (string) $currency->code : '';
		self::logEvent('connection_limits_changed', (int) $token->id, (int) $cbUserId, array(
			'order' => ($perOrder !== null) ? ConfigboxAgentLogHelper::formatAmount($perOrder, $code) : '',
			'month' => ($perMonth !== null) ? ConfigboxAgentLogHelper::formatAmount($perMonth, $code) : '',
		));

		return true;
	}

	/**
	 * The customer's connections with their limits - what the account page and the partner area list.
	 *
	 * @param int $cbUserId
	 * @return object[] ConfigboxApiActivityHelper::getConnectionsForCustomer() rows - `name` being what
	 *                  the customer calls it, `app_name` the application's (or the key's) own name,
	 *                  `connection_id` its row in #__cbx_agent_connection - plus limit_order,
	 *                  limit_month (float|null), store_limit (float|null: a ceiling the store set that
	 *                  the customer cannot lift), may_order (bool)
	 */
	public static function getConnections($cbUserId) {

		$connections = ConfigboxApiActivityHelper::getConnectionsForCustomer($cbUserId);

		if (!$connections) {
			return array();
		}

		$db = KenedoPlatform::getDb();

		foreach ($connections as $connection) {

			$db->setPreparedQuery("SELECT `id`, `client_id`, `cb_user_id`, `order_limit_net` FROM `#__configbox_api_tokens` WHERE `id` = ?", array((int) $connection->id));
			$token = $db->loadObject();

			// Its row and its name: what the customer calls it, the application's own name beside it.
			$token->name = (string) $connection->name;
			$row = self::ensureConnection($token);
			$connection->app_name = (string) $connection->name;
			$connection->connection_id = $row ? (int) $row->id : 0;
			$connection->name = ($row && trim((string) $row->name) !== '') ? (string) $row->name : (string) $connection->name;

			$own = self::getConnectionLimits(ConfigboxApiTokenHelper::getConnectionKey($token));
			$tokenLimit = ($token->order_limit_net !== null) ? (float) $token->order_limit_net : null;
			$ownedByCustomer = ((string) $token->client_id !== '' && ConfigboxOauthHelper::isSelfRegisteredClientId((string) $token->client_id));

			// A figure from the consent card shows as the customer's own until they change it.
			$connection->limit_order = ($own['perOrder'] !== null) ? $own['perOrder'] : ($ownedByCustomer ? $tokenLimit : null);
			$connection->limit_month = $own['perMonth'];
			$connection->store_limit = $ownedByCustomer ? null : $tokenLimit;
			$connection->may_order = (strpos((string) $connection->scopes, ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_ORDER)) !== false);

			// What it may do (ConfigboxAgentPermission): the level in force, the customer's choice, the
			// ceiling and why the levels above it are not there. Ordering also needs the token to carry
			// it - a key the store made without it cannot order whatever is chosen.
			$connection->connection_key = ConfigboxApiTokenHelper::getConnectionKey($token);
			$connection->permission = ConfigboxAgentPermission::getForConnection($connection->connection_key, $cbUserId);

			if (!$connection->may_order && ConfigboxAgentPermission::getRank($connection->permission['max']) > ConfigboxAgentPermission::getRank(ConfigboxAgentPermission::QUOTES)) {
				$connection->permission['max'] = ConfigboxAgentPermission::QUOTES;
				$connection->permission['why'][ConfigboxAgentPermission::ORDERS] = KText::_('AGENT_LEVEL_WHY_KEY_NO_ORDERS', 'This access was set up without the right to order. Connect the agent again to give it that right.');
				$connection->permission['level'] = ConfigboxAgentPermission::lower($connection->permission['level'], ConfigboxAgentPermission::QUOTES);
			}

			// Whether the customer named it (on the consent card or here) - the page asks for a name until then.
			$connection->named = false;
			if ($row && ConfigboxUpdateHelper::tableFieldExists('#__cbx_agent_connection', 'named_at')) {
				$db->setPreparedQuery("SELECT `named_at` FROM `#__cbx_agent_connection` WHERE `id` = ?", array((int) $row->id));
				$connection->named = ($db->loadResult() !== null);
			}
		}

		return $connections;
	}

	/**
	 * What the acting connection has ordered this calendar month (net): the orders that carry its
	 * stamp, cancelled ones left out.
	 *
	 * @param int $partyId The person the connection acts for.
	 * @return float
	 */
	public static function getOrderedThisMonth($partyId) {

		$agent = self::$actingAgent;

		if (!$agent || ConfigboxUpdateHelper::tableFieldExists('#__cbx_order', 'agent_token_id') == false) {
			return 0.0;
		}

		$db = KenedoPlatform::getDb();
		$monthStart = gmdate('Y-m-01 00:00:00');

		if ($agent['clientId'] !== '') {
			$db->setPreparedQuery("SELECT COALESCE(SUM(".ConfigboxDocumentCurrency::sqlToBase('`total_net`')."), 0) FROM `#__cbx_order`
				WHERE `agent_client_id` = ? AND (`author_party_id` = ? OR `created_by_party_id` = ?) AND `status` != 'cancelled' AND `created_at` >= ? AND ".ConfigboxCommerce2Provisional::sqlVisible(),
				array($agent['clientId'], (int) $partyId, (int) $partyId, $monthStart));
		}
		else {
			$db->setPreparedQuery("SELECT COALESCE(SUM(".ConfigboxDocumentCurrency::sqlToBase('`total_net`')."), 0) FROM `#__cbx_order`
				WHERE `agent_token_id` = ? AND `agent_client_id` IS NULL AND `status` != 'cancelled' AND `created_at` >= ? AND ".ConfigboxCommerce2Provisional::sqlVisible(),
				array($agent['tokenId'], $monthStart));
		}

		return (float) $db->loadResult();
	}

	// ================================================================================================
	// The store's approval of an agent's order
	// ================================================================================================

	/**
	 * Park an agent's order for the store: the quote stays a quote and waits. Tells the store and the
	 * person.
	 *
	 * @param int $quoteId
	 * @param int $requesterPartyId The person the agent acts for.
	 * @return array reason, limit, text - the shape ConfigboxCommerce2ApprovalRequired carries.
	 */
	public static function requestStoreApproval($quoteId, $requesterPartyId) {

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `store_approval_status` = 'pending', `store_approval_requested_at` = ?, `store_approval_decided_at` = NULL, `store_approval_decided_by_user_id` = NULL, `store_approval_note` = NULL WHERE `id` = ?", array($now, (int) $quoteId));
		$db->query();
		ConfigboxCommerceTouch::quote($quoteId);

		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = ?", array((int) $quoteId));
		$quote = $db->loadObject();

		self::logOrderEvent('agent_order_held', $quote);

		ConfigboxAgentAccessMail::notifyStoreOfOrder($quote, (int) $requesterPartyId);
		ConfigboxAgentAccessMail::tellPersonOrderWaits($quote, (int) $requesterPartyId);

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::QUOTE_STORE_APPROVAL_REQUESTED, (int) $quoteId, array(), array(), $now);

		return array(
			'reason' => 'store_approval',
			'limit'  => null,
			'text'   => KText::_('AGENT_ORDER_WAITS_FOR_STORE', 'The store looks at every order an AI agent places before it accepts it.'),
		);
	}

	/**
	 * The store approves or declines an agent's order. Approving turns the quote into the order where the customer
	 * orders on account; for one who pays first (requesterChecksOut()) the quote stays open, approved, and goes to its
	 * checkout - the customer is mailed the link, the agent reads it on the quote.
	 *
	 * @param int    $quoteId
	 * @param bool   $approve
	 * @param string $note     The store's message to the customer.
	 * @param int    $byUserId The back-office user.
	 * @return int The order's id when approved and ordered; 0 when declined, or approved for a customer who pays first.
	 * @throws KenedoValidationException
	 */
	public static function decideStoreApproval($quoteId, $approve, $note = '', $byUserId = 0) {

		$quoteId = (int) $quoteId;
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$note = trim((string) $note);
		$db = KenedoPlatform::getDb();

		// Conditional, so two people deciding at once produce one order.
		$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `store_approval_status` = :status, `store_approval_decided_at` = :now, `store_approval_decided_by_user_id` = :user, `store_approval_note` = :note
			WHERE `id` = :id AND `store_approval_status` = 'pending'", array(
			'status' => $approve ? self::STORE_APPROVED : self::STORE_DECLINED,
			'now'    => $now,
			'user'   => (int) $byUserId,
			'note'   => ($note !== '') ? mb_substr($note, 0, 2000) : null,
			'id'     => $quoteId,
		));
		$db->query();

		if ((int) $db->getAffectedRows() !== 1) {
			throw new KenedoValidationException(KText::_('AGENT_ORDER_NOT_WAITING', 'This order is not waiting for your approval any more.'));
		}

		ConfigboxCommerceTouch::quote($quoteId);

		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = ?", array($quoteId));
		$quote = $db->loadObject();

		$requesterId = !empty($quote->approval_requested_by_party_id) ? (int) $quote->approval_requested_by_party_id : (int) $quote->author_party_id;
		$orderId = 0;

		// Who asked pays first (not on account): no order before the payment. Approved, the quote is checked out and paid
		// like any quote - by the customer or their agent (the store's approval counts there: Commerce2QuoteService::
		// clearForOrder()). On account the approval makes the order, as always.
		$checksOut = $approve && self::requesterChecksOut($requesterId);

		if ($checksOut) {
			$blocker = Commerce2QuoteService::getAcceptBlocker($quote, true);
			if ($blocker !== '') {
				$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `store_approval_status` = 'pending', `store_approval_decided_at` = NULL, `store_approval_decided_by_user_id` = NULL, `store_approval_note` = NULL WHERE `id` = ?", array($quoteId));
				$db->query();
				ConfigboxCommerceTouch::quote($quoteId);
				throw new KenedoValidationException($blocker);
			}
		}
		elseif ($approve) {

			try {
				$orderId = (int) Commerce2QuoteService::accept($quoteId, $requesterId, null, true, true);
			}
			catch (Exception $e) {
				// Could not become an order (the quote ran out meanwhile, say): it waits again, and the
				// store reads why.
				$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `store_approval_status` = 'pending', `store_approval_decided_at` = NULL, `store_approval_decided_by_user_id` = NULL, `store_approval_note` = NULL WHERE `id` = ?", array($quoteId));
				$db->query();
				ConfigboxCommerceTouch::quote($quoteId);
				throw new KenedoValidationException($e->getMessage());
			}

			$db->setPreparedQuery("UPDATE `#__cbx_order` SET `store_approval_note` = :note, `store_approval_decided_at` = :now, `store_approval_decided_by_user_id` = :user WHERE `id` = :id", array(
				'note' => ($note !== '') ? mb_substr($note, 0, 2000) : null,
				'now'  => $now,
				'user' => (int) $byUserId,
				'id'   => $orderId,
			));
			$db->query();
			ConfigboxCommerceTouch::order($orderId);
		}

		self::logOrderEvent($approve ? 'agent_order_approved' : 'agent_order_declined', $quote);

		ConfigboxAgentAccessMail::tellPersonOrderDecided($quote, $requesterId, (bool) $approve, $orderId);

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::QUOTE_STORE_APPROVAL_DECIDED, (int) $quoteId, array(), array('approved' => (bool) $approve, 'orderId' => $orderId ? (int) $orderId : null), $now);

		KLog::log('Agent order (quote '.$quoteId.') was '.($approve ? 'approved -> order '.$orderId : 'declined').' by back-office user '.(int) $byUserId.'.', 'debug');

		return $orderId;
	}

	/**
	 * Whether an agent's order the store approves goes to its customer's checkout instead of becoming the order at once:
	 * the person who asked pays first (ConfigboxBuyingOptions::ordersOnAccount(), whose event a store's observer can
	 * answer) and the store runs the checkout.
	 *
	 * @param int $requesterId
	 * @return bool
	 */
	public static function requesterChecksOut($requesterId) {

		if (ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			return false;
		}

		return !ConfigboxBuyingOptions::ordersOnAccount((int) $requesterId, null);
	}

	/**
	 * The agent orders waiting for the store, oldest first. A regional sales manager sees none (the
	 * queue is closed to them).
	 *
	 * @return object[] cbx_quote rows with customer_name, requested_by_name, requested_by_email
	 */
	public static function getPendingStoreApprovals() {

		if (ConfigboxCommerce2ManagerScope::isRestricted() || ConfigboxUpdateHelper::tableFieldExists('#__cbx_quote', 'store_approval_status') == false) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT d.*, c.`display_name` AS `customer_name`, a.`display_name` AS `requested_by_name`, a.`email` AS `requested_by_email`
			FROM `#__cbx_quote` AS d
			LEFT JOIN `#__cbx_party` AS c ON c.`id` = d.`customer_party_id`
			LEFT JOIN `#__cbx_party` AS a ON a.`id` = d.`author_party_id`
			WHERE d.`store_approval_status` = 'pending'
			ORDER BY d.`store_approval_requested_at`, d.`id`");

		return (array) $db->loadObjectList();
	}

	/** @return int */
	public static function countPendingStoreApprovals() {

		if (ConfigboxCommerce2ManagerScope::isRestricted() || ConfigboxUpdateHelper::tableFieldExists('#__cbx_quote', 'store_approval_status') == false) {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_quote` WHERE `store_approval_status` = 'pending'");

		return (int) $db->loadResult();
	}

	/** @return string The back office's queue of agent orders, before routing. */
	public static function getOrderQueueLink() {
		return 'index.php?option=com_configbox&controller=salesorders&show=agentorders';
	}

	/**
	 * The store's approval as part of a quote's or order's projection.
	 *
	 * @param object $document A quote or order row.
	 * @return array|null null when the store never had to approve it.
	 */
	public static function projectStoreApproval($document) {

		$status = isset($document->store_approval_status) ? (string) $document->store_approval_status : '';

		// An order only exists once the store approved.
		if ($status === '' && !empty($document->store_approval_decided_at)) {
			$status = self::STORE_APPROVED;
		}

		if ($status === '') {
			return null;
		}

		$out = array('status' => $status);

		if (!empty($document->store_approval_requested_at)) {
			$out['requestedAt'] = $document->store_approval_requested_at;
		}

		if (!empty($document->store_approval_decided_at)) {
			$out['decidedAt'] = $document->store_approval_decided_at;
		}

		if (isset($document->store_approval_note) && trim((string) $document->store_approval_note) !== '') {
			$out['note'] = (string) $document->store_approval_note;
		}

		return $out;
	}

}

/**
 * The e-mails around agent use: a request (to the store, to the person, the decision) and an agent's
 * order that waits for the store (to the store, to the person, the decision).
 *
 * Built-in translated texts written as plain text and sent in the store's e-mail frame, never fatal - the rules of ConfigboxCommerce2PartnerMail,
 * whose sender, address building and test seam (`ConfigboxCommerce2PartnerMail::$dispatched`) these
 * mails share.
 */
class ConfigboxAgentAccessMail extends ConfigboxCommerce2PartnerMail {

	/** What onConfigboxCommerceBeforeMail calls these mails ($mail['type']) */
	const MAIL_TYPE = 'ai_agent';

	/**
	 * @param string $link A storefront page's link before routing.
	 * @return string Its absolute address, wherever the mail is sent from.
	 */
	public static function storefrontUrl($link) {
		return self::getStorefrontUrl($link);
	}

	/** @return string */
	protected static function shopName() {
		$shopData = ConfigboxStoreHelper::getStoreRecord();
		return ($shopData && !empty($shopData->shopname)) ? (string) $shopData->shopname : (string) KenedoPlatform::p()->getMailerFromName();
	}

	/**
	 * @param string $path The back office's address after index.php?option=com_configbox
	 * @return string '' where the back office's address is not known (see getApprovalsUrl())
	 */
	protected static function backOfficeUrl($path) {

		// A platform that knows its back office's address from anywhere says so (optional method).
		if (method_exists(KenedoPlatform::p(), 'getBackOfficeUrl')) {
			return (string) KenedoPlatform::p()->getBackOfficeUrl('index.php?option=com_configbox'.$path);
		}

		if (KenedoPlatform::getName() !== 'joomla') {
			return '';
		}

		return self::siteRoot().'/administrator/index.php?option=com_configbox'.$path;
	}

	/**
	 * @param string $what For the log.
	 * @param callable $send Sends; returns what the caller returns.
	 * @return mixed false when it threw
	 */
	protected static function guarded($what, $send) {
		try {
			return $send();
		}
		catch (Exception $e) {
			KLog::log('Sending the '.$what.' failed: '.$e->getMessage(), 'error');
			return false;
		}
	}

	/**
	 * @param string[] $recipients
	 * @param string   $subject
	 * @param string   $body
	 * @param array    $button The main action: array(url, label) - a button, the address small below it
	 * @return int How many went out.
	 */
	protected static function sendToAll(array $recipients, $subject, $body, array $button = array()) {

		$sent = 0;

		foreach ($recipients as $recipient) {
			if (self::send($recipient, $subject, trim(preg_replace("/\n{3,}/", "\n\n", $body)), array(), $button)) {
				$sent++;
			}
		}

		return $sent;
	}

	// --- Requests ---------------------------------------------------------------------------------

	public static function notifyStoreOfRequest($request) {

		return self::guarded('store notification about AI agent request '.(int) $request->id, function() use ($request) {

			$build = function() use ($request) {

			$intents = ConfigboxAgentAccess::getIntents();

			$lines = array(
				sprintf(KText::_('AGENT_MAIL_STORE_REQUEST_INTRO', '%s asks to use an AI agent in your shop.'), $request->display_name.(!empty($request->email) ? ' <'.$request->email.'>' : '')),
				'',
			);

			if (trim((string) $request->company_name) !== '') {
				$lines[] = KText::_('AGENT_REQUEST_FIELD_COMPANY', 'Company').': '.$request->company_name;
			}
			if (trim((string) $request->software) !== '') {
				$lines[] = KText::_('AGENT_REQUEST_FIELD_SOFTWARE', 'Which AI agent or software').': '.$request->software;
			}

			$lines[] = KText::_('AGENT_REQUEST_FIELD_INTENT', 'What it should be able to do').': '.(isset($intents[$request->intent]) ? $intents[$request->intent] : $request->intent);
			$lines[] = KText::_('AGENT_REQUEST_FIELD_PURPOSE', 'What they want to use it for').':';
			$lines[] = (string) $request->purpose;
			$lines[] = '';

			$url = self::backOfficeUrl('&controller=companies&show=requests');
			$lines[] = ($url !== '')
				? KText::_('AGENT_MAIL_STORE_REQUEST_DECIDE', 'Approve or decline the request here:')."\n".$url
				: KText::_('AGENT_MAIL_STORE_REQUEST_DECIDE_NO_LINK', 'Approve or decline the request in the back office under Account requests.');

			return $lines;
			};

			// The account's regional sales manager where the managers decide, the store's recipients
			// otherwise - one e-mail each, in their language and time zone.
			$manager = ConfigboxAgentAccess::getRequestManager((int) $request->cb_user_id);
			$managerAddresses = $manager ? self::parseAddresses((string) $manager->email) : array();
			$recipients = $managerAddresses ? array(ConfigboxApprovalRecipients::forAddress($managerAddresses[0])) : null;

			return ConfigboxApprovalRecipients::notify(ConfigboxApprovals::TYPE_AGENT_USE, function($recipient) use ($request, $build) {
				$lines = $build();
				$lines[] = '';
				$lines[] = ConfigboxApprovalRecipients::getMailFooter($recipient);
				return self::sendToAll(array($recipient->email), sprintf(KText::_('AGENT_MAIL_STORE_REQUEST_SUBJECT', 'AI agent use requested: %s'), $request->display_name), implode("\n", $lines)) > 0;
			}, $recipients);
		});
	}

	public static function confirmRequest($request) {

		return self::guarded('confirmation of AI agent request '.(int) $request->id, function() use ($request) {

			if (empty($request->email)) {
				return 0;
			}

			$values = array('{name}' => (string) $request->display_name, '{shop_name}' => self::shopName(), '{page_url}' => ConfigboxAgentAccess::getPageUrl());

			return self::sendToAll(array((string) $request->email),
				strtr(KText::_('AGENT_MAIL_REQUEST_RECEIVED_SUBJECT', 'Your request to use an AI agent at {shop_name}'), $values),
				ConfigboxMailHelper::fillPlaceholders(KText::_('AGENT_MAIL_REQUEST_RECEIVED_BODY', "Hello {name},\n\nwe have received your request to use an AI agent in our shop.\n\nWe will look at it and write to you as soon as it is decided. Until then there is nothing you need to do.\n\nYou can see your request here: {page_url}\n\nBest regards\n{shop_name}"), $values));
		});
	}

	public static function sendDecision($request) {

		return self::guarded('decision on AI agent request '.(int) $request->id, function() use ($request) {

			if (empty($request->email)) {
				return 0;
			}

			$values = array(
				'{name}'      => (string) $request->display_name,
				'{shop_name}' => self::shopName(),
				'{page_url}'  => ConfigboxAgentAccess::getPageUrl(),
				'{mcp_url}'   => ConfigboxAgentAccess::getMcpUrl(),
				'{message}'   => trim((string) $request->decision_note),
			);

			if ($request->status === ConfigboxAgentAccess::REQUEST_APPROVED) {
				$subject = KText::_('AGENT_MAIL_REQUEST_APPROVED_SUBJECT', 'You can now use an AI agent at {shop_name}');
				$body = KText::_('AGENT_MAIL_REQUEST_APPROVED_BODY', "Hello {name},\n\nyour account is enabled: you can now connect an AI assistant to our shop.\n\n{message}\n\nHow to connect it, step by step: {page_url}\nThe address your assistant needs: {mcp_url}\n\nBest regards\n{shop_name}");
			}
			else {
				$subject = KText::_('AGENT_MAIL_REQUEST_DECLINED_SUBJECT', 'About your request to use an AI agent at {shop_name}');
				$body = KText::_('AGENT_MAIL_REQUEST_DECLINED_BODY', "Hello {name},\n\nwe have looked at your request to use an AI agent in our shop and cannot approve it.\n\n{message}\n\nYour customer account is not affected by this.\n\nBest regards\n{shop_name}");
			}

			return self::sendToAll(array((string) $request->email), strtr($subject, $values), ConfigboxMailHelper::fillPlaceholders($body, $values));
		});
	}

	// --- An agent's order that waits for the store ----------------------------------------------------

	/**
	 * @param object $quote
	 * @return string[] placeholder => value
	 */
	protected static function orderValues($quote, $partyId) {

		$person = Commerce2QuoteService::projectParty((int) $partyId);

		return array(
			'{name}'      => $person ? (string) $person['name'] : '',
			'{email}'     => ($person && !empty($person['email'])) ? (string) $person['email'] : '',
			'{shop_name}' => self::shopName(),
			'{quote}'     => (string) $quote->quote_number,
			// As the quote shows it: in its currency, the store's number format ("€ 7,560.00")
			'{total}'     => cbdocprice((float) $quote->total_net, $quote),
			'{agent}'     => ConfigboxAgentAccess::getAgentLabel($quote),
			'{quote_url}' => self::getStorefrontUrl('index.php?option=com_configbox&controller=commerce2quotes&task=showQuote&quote_id='.(int) $quote->id),
			'{message}'   => isset($quote->store_approval_note) ? trim((string) $quote->store_approval_note) : '',
		);
	}

	public static function notifyStoreOfOrder($quote, $partyId) {

		return self::guarded('store notification about agent order '.(int) $quote->id, function() use ($quote, $partyId) {

			// One e-mail per person, in their language and time zone (the request's time in theirs).
			return ConfigboxApprovalRecipients::notify(ConfigboxApprovals::TYPE_AGENT_ORDER, function($recipient) use ($quote, $partyId) {

				$values = self::orderValues($quote, $partyId);
				$url = self::backOfficeUrl('&controller=salesorders&show=agentorders');

				$body = strtr(KText::_('AGENT_MAIL_STORE_ORDER_BODY', "The AI agent {agent} placed an order for {name}: quote {quote} over {total} net.\n\nIt is not an order yet. It waits until you approve or decline it."), $values)."\n\n"
					.(!empty($quote->store_approval_requested_at) ? ConfigboxCommerce2Mandate::describeRequest($quote->store_approval_requested_at)."\n\n" : '')
					.(($url !== '') ? KText::_('AGENT_MAIL_STORE_ORDER_DECIDE', 'Approve or decline it here:')."\n".$url : KText::_('AGENT_MAIL_STORE_ORDER_DECIDE_NO_LINK', 'Approve or decline it in the back office under Orders, Agent orders waiting for approval.'))
					."\n\n".ConfigboxApprovalRecipients::getMailFooter($recipient);

				return self::sendToAll(array($recipient->email), strtr(KText::_('AGENT_MAIL_STORE_ORDER_SUBJECT', 'An AI agent order waits for your approval: {quote}'), $values), $body,
					($url !== '') ? array($url, KText::_('MAIL_BUTTON_DECIDE', 'Approve or decline'), ConfigboxMailHelper::getBackOfficeLinkText()) : array()) > 0;
			});
		});
	}

	public static function tellPersonOrderWaits($quote, $partyId) {

		return self::guarded('notice about waiting agent order '.(int) $quote->id, function() use ($quote, $partyId) {

			$values = self::orderValues($quote, $partyId);

			if ($values['{email}'] === '') {
				return 0;
			}

			return self::sendToAll(array($values['{email}']),
				strtr(KText::_('AGENT_MAIL_ORDER_WAITS_SUBJECT', 'Your order {quote} waits for our approval'), $values),
				ConfigboxMailHelper::fillPlaceholders(KText::_('AGENT_MAIL_ORDER_WAITS_BODY', "Hello {name},\n\nyour AI agent {agent} placed an order with us: quote {quote} over {total} net.\n\nWe look at every order an AI agent places before we accept it. It is not ordered yet - we will write to you as soon as it is decided.\n\nYou can see it here: {quote_url}\n\nBest regards\n{shop_name}"), $values),
				array($values['{quote_url}'], KText::_('MAIL_BUTTON_VIEW_QUOTE', 'View the quote')));
		});
	}

	public static function tellPersonOrderDecided($quote, $partyId, $approved, $orderId) {

		return self::guarded('decision on agent order '.(int) $quote->id, function() use ($quote, $partyId, $approved, $orderId) {

			$values = self::orderValues($quote, $partyId);

			if ($values['{email}'] === '') {
				return 0;
			}

			if ($approved && !$orderId) {
				// Approved for somebody who pays first: the order follows the payment in the quote's checkout
				$values['{checkout_url}'] = self::getStorefrontUrl(Commerce2QuoteService::checkoutLink((int) $quote->id));
				$subject = KText::_('AGENT_MAIL_ORDER_APPROVED_CHECKOUT_SUBJECT', 'Your order {quote} is approved - please check it out');
				$button = array($values['{checkout_url}'], KText::_('MAIL_BUTTON_CHECKOUT', 'Check out'));
				$body = KText::_('AGENT_MAIL_ORDER_APPROVED_CHECKOUT_BODY', "Hello {name},\n\nwe have approved the order your AI agent {agent} placed: quote {quote} over {total} net. It is ordered once it is paid. Check out now, or let your agent do it: {checkout_url}\n\n{message}\n\nBest regards\n{shop_name}");
			}
			elseif ($approved && ConfigboxCommerce2OrderMail::takeOver((int) $orderId, (int) $partyId, 'agent', $values['{message}'])) {
				// The order's own e-mail says it was accepted, with the store's message - not two mails
				return 0;
			}
			elseif ($approved) {
				$values['{order_url}'] = self::getStorefrontUrl('index.php?option=com_configbox&controller=commerce2order&task=showOrder&order_id='.(int) $orderId);
				$subject = KText::_('AGENT_MAIL_ORDER_APPROVED_SUBJECT', 'Your order {quote} is accepted');
				$button = array($values['{order_url}'], KText::_('MAIL_BUTTON_VIEW_ORDER', 'View your order'));
				$body = KText::_('AGENT_MAIL_ORDER_APPROVED_BODY', "Hello {name},\n\nwe have accepted the order your AI agent {agent} placed: quote {quote} over {total} net. It is an order now.\n\n{message}\n\nYou find it here: {order_url}\n\nBest regards\n{shop_name}");
			}
			else {
				$subject = KText::_('AGENT_MAIL_ORDER_DECLINED_SUBJECT', 'About the order {quote} your AI agent placed');
				$button = array($values['{quote_url}'], KText::_('MAIL_BUTTON_VIEW_QUOTE', 'View the quote'));
				$body = KText::_('AGENT_MAIL_ORDER_DECLINED_BODY', "Hello {name},\n\nwe have looked at the order your AI agent {agent} placed - quote {quote} over {total} net - and do not accept it. Nothing was ordered.\n\n{message}\n\nThe quote is still in your account: {quote_url}\n\nBest regards\n{shop_name}");
			}

			return self::sendToAll(array($values['{email}']), strtr($subject, $values), ConfigboxMailHelper::fillPlaceholders($body, $values), $button);
		});
	}

}
