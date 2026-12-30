<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Api\Keys\ActingPerson;
use Rovexo\CbxCore\Api\Keys\StaffKeys;
use Rovexo\CbxCore\Cbx;

/**
 * The MCP surface's ADMIN half: running the store, describing the install, and reporting what this
 * store has been customized with.
 *
 * WHY A SECOND FILE. helpers/mcp.php owns the protocol, the entity whitelist and the generated
 * schemas. What is here is a different job - operations that are not entity CRUD, and introspection
 * of the install rather than the catalog - and it follows the split helpers/mcprules.php and
 * helpers/mcpcalculations.php already established. mcp.php dispatches to it and knows nothing else
 * about it.
 *
 * WHAT AN "OPERATION" IS, AND WHAT IT IS NOT. An operation is admin work with no record to PUT: clear
 * the cache, run the migrations, convert the charset, set an order's status. Anything expressible as
 * a record - a tax class, a customer, a store setting - is NOT here, because it is already an entity
 * and two ways to write one thing is precisely the drift this surface exists to avoid.
 *
 * EVERY OPERATION CALLS WHAT THE CLI CALLS. clear_cache is ConfigboxCliHelper::clearCache(), the same
 * function `configbox:cache:clear` runs; apply_migrations is ConfigboxCliHelper::applyMigrations(),
 * the same one `configbox:migrate` runs. The CLI wrapper and this tool are two front doors onto one
 * implementation, so a fix to the operation reaches both and neither can drift from the other.
 *
 * WHY NOT ConfigboxCliHelper::runTask(). It exists, it runs any admin controller task, and it is the
 * wrong door here: admin tasks begin `$this->isAuthorized() or $this->abortUnauthorized()`, and
 * isAuthorized() resolves against the HOST's current user (Joomla/WP/M2), who is a guest on the CLI
 * and on a token-authenticated HTTP request alike. Going that way, every operation would be refused.
 * So operations reach the MODEL directly, exactly as every other MCP tool does, and authorization is
 * the scope layer's job - which is the design ConfigboxMcpHelper::getToolScopes() states.
 *
 * @see ConfigboxMcpHelper       the protocol, the entity tools and the scope table
 * @see ConfigboxCliHelper       the operation implementations, shared with the console commands
 */
class ConfigboxMcpAdminHelper {

	/**
	 * The admin operations. Each becomes ONE MCP tool (cbx_<operation>, see toolNameFor()) with the
	 * scope and annotations declared here, so a tool cannot exist without a scope and an operation
	 * cannot exist without a tool. ConfigboxMcpHelper::getToolScopes() and getToolAnnotations() both
	 * read this catalogue rather than repeating it.
	 *
	 * `scope` is the operation's own: system:manage for install surgery, orders:manage for an order's
	 * status, and ANY_WRITE for clear_cache, which belongs to whoever just wrote something.
	 *
	 * `destructive` is advisory and travels into the tool description, so a client can warn a user
	 * before it calls one rather than after.
	 *
	 * `openWorld` says the operation talks to something outside this install - a payment provider,
	 * the AI vendor - so its outcome depends on a system nobody here controls. Absent means closed,
	 * which is what nearly all of these are.
	 *
	 * @return array<string, array{summary: string, parameters: array, required: string[], scope: string, destructive: bool, idempotent?: bool, openWorld?: bool}>
	 */
	public static function getOperations() {

		$system        = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SYSTEM, ConfigboxApiTokenHelper::LEVEL_MANAGE);
		$orders        = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_ORDERS, ConfigboxApiTokenHelper::LEVEL_MANAGE);
		$payments      = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_PAYMENTS, ConfigboxApiTokenHelper::LEVEL_MANAGE);
		$conversations = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_CONVERSATIONS, ConfigboxApiTokenHelper::LEVEL_MANAGE);
		$accessRead    = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_CONNECTIONS, ConfigboxApiTokenHelper::LEVEL_VIEW);
		$accessWrite   = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_CONNECTIONS, ConfigboxApiTokenHelper::LEVEL_MANAGE);

		return array(

			// ACCESS: who and what may connect. The same functions as the back office (PunchOut and
			// purchase orders; API keys) and the CLI (configbox:punchout:account, cbx:key:*).
			// A secret is in the answer of the call that makes it and never again; the agent activity
			// log withholds it (ConfigboxAgentLogHelper::isWithheldKey()).
			'list_punchout_accounts' => array(
				'summary'     => 'List the PunchOut accounts purchasing systems (SAP Ariba, Coupa, SAP SRM ...) sign in with: id, OCI or cXML, identity, the customer it shops as, on or off, last use, and the system access it belongs to if the customer set it up themselves. Never a secret.',
				'parameters'  => array(
					'only_on' => array('type' => 'boolean', 'description' => 'Leave out the accounts that are turned off.'),
				),
				'required'    => array(),
				'scope'       => $accessRead,
				'readOnly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),

			'create_punchout_account' => array(
				'summary'     => 'Set up a PunchOut account for one customer: whoever arrives through it shops as that customer, at that customer\'s prices. The answer carries the secret ONCE - show it to the person to pass on to the customer and do not repeat it later; it cannot be read again (cbx_new_punchout_secret makes a new one). It also carries what to enter in the purchasing system: the address and the sign-in fields. Find the customer id with cbx_list_entities on the "customer" entity. Needs customers:manage besides connections:manage - the account shops as that customer.',
				'parameters'  => array(
					'customer_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'The customer the account shops as (a customer record id).'),
					'protocol'    => array('type' => 'string', 'enum' => array('oci', 'cxml'), 'description' => 'What the purchasing system speaks: oci (SAP SRM, S/4HANA) or cxml (SAP Ariba, Coupa, Oracle, Jaggaer).'),
					'identity'    => array('type' => 'string', 'description' => 'What the purchasing system signs in as: the USERNAME (OCI) or the sender identity (cXML). Agreed with the customer; unique per protocol.'),
					'title'       => array('type' => 'string', 'description' => 'A name for the store\'s own list, e.g. "ACME Ariba". Default: the identity.'),
				),
				'required'    => array('customer_id', 'protocol', 'identity'),
				'scope'       => $accessWrite,
				'destructive' => false,
				'idempotent'  => false,
			),

			'revoke_punchout_account' => array(
				'summary'     => 'Turn a PunchOut account off for good: the purchasing system can no longer sign in with it. Cannot be undone - a new account is set up instead. Its purchase orders and documents stay. An account a customer set up with a system access is refused here: it is ended under System accesses, so the customer is told.',
				'parameters'  => array(
					'account_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'The account\'s id from cbx_list_punchout_accounts.'),
				),
				'required'    => array('account_id'),
				'scope'       => $accessWrite,
				'destructive' => true,
				'idempotent'  => true,
			),

			'new_punchout_secret' => array(
				'summary'     => 'Give a PunchOut account a new secret. The answer carries it ONCE - show it to the person and do not repeat it later. The old secret keeps working for `overlap_hours` (0 to 168), so the purchasing system can be switched over without a gap; 0 when the old one got into the wrong hands. Refused for an account of a system access (the customer changes that one in their account). Needs customers:manage besides connections:manage.',
				'parameters'  => array(
					'account_id'    => array('type' => 'integer', 'minimum' => 1, 'description' => 'The account\'s id from cbx_list_punchout_accounts.'),
					'overlap_hours' => array('type' => 'integer', 'minimum' => 0, 'maximum' => 168, 'description' => 'How long the old secret keeps working, in hours: 0 (it stops now), or 1 to 168. Default 0.'),
				),
				'required'    => array('account_id'),
				'scope'       => $accessWrite,
				'destructive' => true,
				'idempotent'  => false,
			),

			'list_api_keys' => array(
				'summary'     => 'List the API keys of the store: id, name, scopes, active/expired/revoked, expiry, last use, the customer a key acts as, and how it was made (back office, command line, customer, system access, AI agent). Never a key itself.',
				'parameters'  => array(
					'status' => array('type' => 'string', 'enum' => array('active', 'expired', 'revoked', 'all'), 'description' => 'Which keys. Default: active.'),
				),
				'required'    => array(),
				'scope'       => $accessRead,
				'readOnly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),

			'create_api_key' => array(
				'summary'     => 'Make a key of the store for the REST API and MCP over HTTP. The answer carries the key ONCE - show it to the person and do not repeat it later. A key can hold only permissions this connection holds itself (no key wider than its maker). The decision rights (quotes:price, customers:approve, orders:approve), customers:privacy and code:manage are in no preset: ask for one only when the person named it. The person to ask about the key is whoever this connection works for, or `contact`. A key that acts as one customer (`customer_id`) holds only shop, account, company and partner permissions and needs customers:manage on this connection. Personal keys are made by their owner in the back office, under Keys. The areas are '.implode(', ', array_keys(ConfigboxApiTokenHelper::getAreas())).', each with view and manage where they exist.',
				'parameters'  => array(
					'name'        => array('type' => 'string', 'description' => 'What the key is for, e.g. "ERP importer". Shown in the list.'),
					'contact'     => array('type' => 'string', 'description' => 'User name of the person to ask about the key, when it is somebody else than whoever this connection works for.'),
					'scopes'      => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'Permissions as `<area>:<level>`, e.g. ["catalog:view", "orders:manage"].'),
					'preset'      => array('type' => 'string', 'enum' => array_keys(ConfigboxApiTokenHelper::getPresets()), 'description' => 'A preset to start from; `scopes` are added to it.'),
					'expires'     => array('type' => 'string', 'description' => 'When it stops working, e.g. "2027-06-30" or "+90 days". Default: never.'),
					'customer_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Make a key that acts as this customer (shop, account, company and partner permissions only).'),
					'order_limit' => array('type' => 'number', 'minimum' => 0, 'description' => 'With customer_id and shop:order: what the key may order by itself, net per order in the base currency. Above it an order waits for a person.'),
				),
				'required'    => array('name'),
				'scope'       => $accessWrite,
				'destructive' => false,
				'idempotent'  => false,
			),

			'revoke_api_key' => array(
				'summary'     => 'Revoke an API key: it stops working on the next request, for good. The key of a system access ends the whole access (the customer is told by e-mail). A key that is expired or revoked already is left as it is.',
				'parameters'  => array(
					'key_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'The key\'s id from cbx_list_api_keys.'),
					'reason' => array('type' => 'string', 'description' => 'Why - the key\'s owner reads it in their account. Optional.'),
				),
				'required'    => array('key_id'),
				'scope'       => $accessWrite,
				'destructive' => true,
				'idempotent'  => true,
			),

			// Not a system operation but a "make my write visible" one, so it belongs to whoever
			// wrote: any write scope. Without this a catalog author could change a product and not
			// be able to see the change take effect.
			'clear_cache' => array(
				'summary'     => 'Drop ConfigBox\'s caches (catalog, assignments, rendered strings). Safe and idempotent; the next request rebuilds what it needs. Do this after changing data outside the API, or when a change is not showing up.',
				'parameters'  => array(),
				'required'    => array(),
				'scope'       => ConfigboxMcpHelper::ANY_WRITE,
				'destructive' => false,
				'idempotent'  => true,
			),

			'apply_migrations' => array(
				'summary'     => 'Run every pending ConfigBox database migration, core and customization - what an update would run on the next page load. Idempotent: already-applied scripts are skipped. Reports which ran. A failing script freezes further updates; cbx_describe_install shows the freeze and the error, cbx_unblock_migrations lifts it once the cause is fixed.',
				'parameters'  => array(
					'clear_failed_flag' => array(
						'type'        => 'boolean',
						'description' => 'Clear a stuck failed_update_detected flag first. A failed migration FREEZES all further ones, so this is how a run resumes after the cause was fixed. Do not set it blindly: if the cause is still there the same script fails again.',
					),
				),
				'required'    => array(),
				'scope'       => $system,
				'destructive' => false,
				'idempotent'  => true,
			),

			'unblock_migrations' => array(
				'summary'     => 'Clear the failed-migration freeze, and optionally move the version pointer so scripts at or below it are treated as applied. The pointer move SKIPS those scripts permanently - use it only when you know their work is already done.',
				'parameters'  => array(
					'set_version' => array(
						'type'        => 'string',
						'description' => 'Version to move the pointer to, e.g. "3.7.5". Omit to only clear the freeze.',
					),
					'track'       => array(
						'type'        => 'string',
						'enum'        => array('core', 'customization'),
						'description' => 'Which migration track. Defaults to core.',
					),
				),
				'required'    => array(),
				'scope'       => $system,
				'destructive' => true,
				'idempotent'  => true,
			),

			'convert_charset' => array(
				'summary'     => 'Convert every ConfigBox table that is not already utf8mb4/utf8mb4_unicode_ci. Reports what it changed. Run cbx_describe_install first - it reports which tables are non-conforming, and if none are, this does nothing.',
				'parameters'  => array(),
				'required'    => array(),
				'scope'       => $system,
				'destructive' => false,
				'idempotent'  => true,
			),

			'purge_orphaned_strings' => array(
				'summary'     => 'Delete the translations whose record no longer exists (rows of cbx_strings left behind by records deleted outside the API). Housekeeping that changes nothing visible; cbx_describe_install reports how many there are first. Reports how many went per type.',
				'parameters'  => array(),
				'required'    => array(),
				'scope'       => $system,
				'destructive' => true,
				'idempotent'  => true,
			),

			'set_system_var' => array(
				'summary'     => 'Set one internal system variable. These are ConfigBox\'s own bookkeeping (version pointers, flags), NOT store settings - a store setting is the "settings" entity, written with cbx_update_entity. Changing one by hand can freeze updates or corrupt bookkeeping.',
				'parameters'  => array(
					'key'   => array('type' => 'string', 'description' => 'The system-var key. cbx_describe_install lists the ones this install has.'),
					'value' => array('type' => 'string', 'description' => 'The value. Stored as a string.'),
				),
				'required'    => array('key', 'value'),
				'scope'       => $system,
				'destructive' => true,
				'idempotent'  => true,
			),

			'set_order_status' => array(
				'summary'     => 'Set the status of an order of the store\'s OLDER checkout (the back office\'s "Orders" under Legacy checkout, or under Shop where Commerce is off). Goes through the order model, so the status rules and any side effects a status change carries still run. NOT for a Commerce order: the "sales-order" entity is a different table with different ids - a Commerce order\'s status changes with cbx_change_commerce_record (type "order", change "update", arguments {"status": ...}).',
				'parameters'  => array(
					'order_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'The order\'s id.'),
					'status'   => array('type' => 'integer', 'description' => 'The new status id.'),
				),
				'required'    => array('order_id', 'status'),
				'scope'       => $orders,
				'destructive' => false,
				'idempotent'  => true,
			),

			// PAYMENTS: this moves money-state on real payments and can flip an order to paid.
			'poll_payments' => array(
				'summary'     => 'Ask every pollable payment provider about the payments still pending here - the recovery path for a customer who never came back from the provider, or a webhook that never arrived. Outcomes are amount-verified and recorded on the payment\'s timeline like any other channel; a provider that cannot be polled is skipped, and its webhook or the admin ledger stays its path. Reports one row per payment it moved. Safe to repeat: a payment that is no longer pending is not polled again.',
				'parameters'  => array(
					'minutes' => array('type' => 'integer', 'minimum' => 0, 'description' => 'Only payments untouched for at least this long. Default 30 - a lower number can catch a payment the customer is still in the middle of.'),
					'limit'   => array('type' => 'integer', 'minimum' => 1, 'description' => 'Safety cap on how many to poll in one run. Default 50.'),
				),
				'required'    => array(),
				'scope'       => $payments,
				// Not destructive in the "loses data" sense - it only ever ASKS the provider and
				// records what it is told - but it can settle an order, which is a real-world event.
				'destructive' => false,
				'idempotent'  => true,
				'openWorld'   => true,
			),

			// CONVERSATIONS, because that is what it reads and writes: the journal, and the
			// per-conversation lessons it leaves behind.
			'analyze_conversations' => array(
				'summary'     => 'Write the lessons-learned review for chat conversations that have gone idle and have not been analysed yet - what the visitor wanted, where the catalog could not answer, what to fix - and likewise for the sessions of customers\' own AI agents (what was refused, where the agent went in circles, what it reported and what feedback it gave). This is what the Insights report reads. Prunes the journal to its retention setting first, which happens whether or not analysis is configured. Costs API calls against the store\'s own key, one per conversation, so `max` is a real budget control. Reports what it analysed and what failed.',
				'parameters'  => array(
					'idle_minutes' => array('type' => 'integer', 'minimum' => 0, 'description' => 'How long a conversation must have been quiet before it counts as finished. Default 30 - too low and a visitor still typing gets reviewed mid-conversation.'),
					'max'          => array('type' => 'integer', 'minimum' => 1, 'description' => 'Most conversations to analyse in one run - visitor conversations and agent sessions together. Default 20. Each one is an API call on the store\'s key.'),
					'source'       => array('type' => 'string', 'enum' => array('both', 'human', 'agent'), 'description' => 'Whose to analyse: `human` - conversations visitors had with the store\'s assistant; `agent` - sessions of customers\' own AI agents; `both` (default).'),
				),
				'required'    => array(),
				'scope'       => $conversations,
				'destructive' => false,
				'idempotent'  => true,
				'openWorld'   => true,
			),

		);

	}

	/**
	 * The MCP tool name for an operation. One tool per operation - see the reasoning in
	 * ConfigboxMcpHelper::getToolDefinitions().
	 *
	 * @param string $operation
	 * @return string
	 */
	public static function toolNameFor($operation) {
		return 'cbx_' . $operation;
	}

	/**
	 * The inverse: which operation a tool name stands for, or null if it is not one of ours.
	 *
	 * Consults the catalogue rather than stripping the prefix, so "cbx_drop_database" is nobody's
	 * operation rather than an unknown one that reached the runner.
	 *
	 * @param string $toolName
	 * @return string|null
	 */
	public static function operationForToolName($toolName) {

		foreach (array_keys(self::getOperations()) as $operation) {
			if (self::toolNameFor($operation) === $toolName) {
				return $operation;
			}
		}

		return null;
	}

	/**
	 * Performs one operation.
	 *
	 * @param string $name
	 * @param array  $params
	 * @return array The operation's own result, plus what it was.
	 * @throws Exception If the operation is unknown, the grant lacks its scope, or a parameter is missing.
	 */
	public static function run($name, array $params) {

		$operations = self::getOperations();

		if (!is_string($name) || !isset($operations[$name])) {
			$given = is_scalar($name) ? (string) $name : gettype($name);
			throw new Exception('Unknown operation "' . $given . '". The operations are the cbx_* tools tools/list advertises.');
		}

		$operation = $operations[$name];

		// Belt and braces: executeTool() already gated the tool by this same scope. Kept because this
		// method is public and a future caller may not be the tool dispatcher.
		if (!ConfigboxMcpHelper::hasGrant($operation['scope'])) {
			throw new Exception('Operation "' . $name . '" needs the permission "' . $operation['scope'] . '".');
		}

		foreach ($operation['required'] as $required) {
			if (!isset($params[$required]) || $params[$required] === '') {
				throw new Exception('Operation "' . $name . '" needs the "' . $required . '" parameter.');
			}
		}

		$result = self::perform($name, $params);

		return array('operation' => $name, 'result' => $result);

	}

	/**
	 * The operation bodies. Each is one call into the shared implementation - see the class docblock
	 * on why these are the same functions the console commands run.
	 *
	 * @param string $name
	 * @param array  $params
	 * @return array
	 * @throws Exception
	 */
	protected static function perform($name, array $params) {

		switch ($name) {

			case 'clear_cache':
				return ConfigboxCliHelper::clearCache();

			case 'apply_migrations':
				return ConfigboxCliHelper::applyMigrations(!empty($params['clear_failed_flag']));

			case 'unblock_migrations':
				$version = isset($params['set_version']) && $params['set_version'] !== '' ? (string) $params['set_version'] : null;
				$track   = isset($params['track']) && $params['track'] === 'customization' ? 'customization' : 'core';
				return ConfigboxCliHelper::unblockMigrations(true, $version, $track);

			case 'convert_charset':
				return ConfigboxCliHelper::convertCharset();

			case 'purge_orphaned_strings':
				return ConfigboxCliHelper::purgeOrphanedStrings();

			case 'set_system_var':
				ConfigboxCliHelper::setSystemVar((string) $params['key'], (string) $params['value']);
				return array('key' => (string) $params['key'], 'value' => ConfigboxCliHelper::getSystemVar((string) $params['key']));

			case 'set_order_status':
				// The Orders screen asks for "see orders" (ConfigboxControllerAdminorders::isAuthorized());
				// the panel acts for a person and asks the same.
				if (ConfigboxMcpBackOfficeHelper::forCurrentUser() && ConfigboxPermissionHelper::canSeeOrders(ConfigboxMcpBackOfficeHelper::getActingUserId()) !== true) {
					throw new Exception('Seeing the orders is not among your permissions in the back office, so I cannot change one for you either.');
				}
				return self::setOrderStatus((int) $params['order_id'], (int) $params['status']);

			case 'poll_payments':
				return self::pollPayments($params);

			case 'analyze_conversations':
				// The panel keeps the conversations area for recommendation people without journal
				// rights; reading the transcripts is still the journal's.
				if (!ConfigboxMcpBackOfficeHelper::actingUserMayViewJournal()) {
					throw new Exception('Analysing the visitors\' conversations is for those who may read the conversation journal, and you may not - so I cannot do it for you either.');
				}
				return self::analyzeConversations($params);

			case 'list_punchout_accounts':
				self::assertMayManageAccess(ConfigboxApiTokenHelper::LEVEL_VIEW);
				$accounts = ConfigboxPunchoutHelper::listAccounts(!empty($params['only_on']));
				return array('count' => count($accounts), 'accounts' => $accounts);

			case 'create_punchout_account':
				self::assertMayManageAccess();
				self::assertMayActAsCustomer('A PunchOut account');
				return self::createPunchoutAccount($params);

			case 'revoke_punchout_account':
				self::assertMayManageAccess();
				return self::refuseAsMessage(function () use ($params) {
					return ConfigboxPunchoutHelper::endAccount((int) $params['account_id']);
				});

			case 'new_punchout_secret':
				self::assertMayManageAccess();
				self::assertMayActAsCustomer('A PunchOut secret');
				return self::refuseAsMessage(function () use ($params) {
					$hours = isset($params['overlap_hours']) ? max(0, min(168, (int) $params['overlap_hours'])) : 0;
					$renewed = ConfigboxPunchoutHelper::renewSecret((int) $params['account_id'], $hours * 3600);
					$renewed['handOff'] = ConfigboxPunchoutHelper::getHandOff($renewed['protocol'], $renewed['identity']);
					$renewed['shownOnce'] = true;
					return $renewed;
				});

			case 'list_api_keys':
				self::assertMayManageKeys(ConfigboxApiTokenHelper::LEVEL_VIEW);
				return self::listApiKeys(isset($params['status']) ? (string) $params['status'] : 'active');

			case 'create_api_key':
				self::assertMayManageKeys();
				return self::createApiKey($params);

			case 'revoke_api_key':
				self::assertMayManageKeys();
				return self::refuseAsMessage(function () use ($params) {
					return ConfigboxApiTokenHelper::revokeAsStore((int) $params['key_id'], ConfigboxMcpBackOfficeHelper::getActingUserId(), isset($params['reason']) ? (string) $params['reason'] : '');
				});

		}

		// Unreachable while getOperations() and this switch agree; thrown rather than returning null
		// so that disagreeing is loud.
		throw new Exception('Operation "' . $name . '" is declared but not implemented.');

	}

	/**
	 * Runs one of the shared access functions; a refusal travels as the plain sentence the back office
	 * shows (KenedoValidationException carries it), and the record a refusal names stays the caller's
	 * to correct.
	 *
	 * @param callable $work
	 * @return array
	 * @throws Exception
	 */
	protected static function refuseAsMessage($work) {
		try {
			return $work();
		}
		catch (KenedoValidationException $e) {
			throw new Exception($e->getMessage());
		}
	}

	/**
	 * An API key works on its own and can carry the right to change the settings. An assistant that acts for a person
	 * gives none to somebody who may not change them.
	 *
	 * @throws Exception
	 */
	protected static function assertMayManageKeys($level = ConfigboxApiTokenHelper::LEVEL_MANAGE) {
		if (ConfigboxMcpBackOfficeHelper::forCurrentUser() && !Cbx::get(AccessCheck::class)->may(ConfigboxApiTokenHelper::scope('connections', $level))) {
			throw new Exception('Keys need the permission Connections, and you do not have it - so I cannot work on them for you either.');
		}
	}

	/**
	 * The PunchOut accounts, by the same rule: their screen is for those who may change the settings.
	 *
	 * @throws Exception
	 */
	protected static function assertMayManageAccess($level = ConfigboxApiTokenHelper::LEVEL_MANAGE) {
		if (ConfigboxMcpBackOfficeHelper::forCurrentUser() && !Cbx::get(AccessCheck::class)->may(ConfigboxApiTokenHelper::scope('connections', $level))) {
			throw new Exception('PunchOut accounts need the permission Connections, and you do not have it - so I cannot work on them for you either.');
		}
	}

	/**
	 * A credential that shops as a customer - a PunchOut account or its new secret, a customer-bound
	 * key - is customer business on top of access: without this an `connections:manage` connection could make
	 * itself a way into any customer's prices and purchase orders. The same rule createApiKey() applies.
	 *
	 * @param string $what For the refusal: "A PunchOut account"
	 * @throws Exception
	 */
	protected static function assertMayActAsCustomer($what) {
		$customersWrite = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_CUSTOMERS, ConfigboxApiTokenHelper::LEVEL_MANAGE);
		if (!ConfigboxMcpHelper::hasGrant($customersWrite)) {
			throw new Exception($what.' shops as a customer, so making one needs '.$customersWrite.' on this connection as well, and it lacks it.');
		}
	}

	/**
	 * A PunchOut account for one customer - ConfigboxPunchoutHelper::createAccount(), what the back
	 * office's New PunchOut account and `configbox:punchout:account` run. The secret is in this answer
	 * once, with the hand-off table.
	 *
	 * @param array $params customer_id, protocol, identity, [title]
	 * @return array
	 * @throws Exception
	 */
	protected static function createPunchoutAccount(array $params) {
		return self::refuseAsMessage(function () use ($params) {
			$account = ConfigboxPunchoutHelper::createAccount(
				isset($params['title']) ? (string) $params['title'] : '',
				(string) $params['protocol'],
				(string) $params['identity'],
				(int) $params['customer_id']
			);
			return array(
				'id'        => (int) $account['id'],
				'protocol'  => $account['protocol'],
				'identity'  => $account['identity'],
				'secret'    => $account['secret'],
				'shownOnce' => true,
				'handOff'   => ConfigboxPunchoutHelper::getHandOff($account['protocol'], $account['identity']),
				'next'      => 'Show the secret and the handOff table to the person once. The account\'s other settings (addresses carts may go to, where documents go) are in the back office under Commerce > PunchOut and purchase orders.',
			);
		});
	}

	/**
	 * The store's API keys, as the back office's API keys screen lists them - never the key.
	 *
	 * @param string $status active|expired|revoked|all
	 * @return array
	 */
	protected static function listApiKeys($status) {

		$db = KenedoPlatform::getDb();
		$hasMaker = ConfigboxUpdateHelper::tableFieldExists('#__cbx_api_tokens', 'created_via');
		// The keys, as the overview lists them: not the hourly sign-ins of OAuth connections, but the
		// key of a system access (ConfigboxModelApiTokens listWhere).
		$db->setQuery("SELECT t.`id`, t.`name`, t.`scopes`, t.`cb_user_id`, t.`created`, t.`expires`, t.`last_used`, t.`revoked`".($hasMaker ? ", t.`created_via`" : "").", m.`id` AS `access_id`
			FROM `#__cbx_api_tokens` AS t
			LEFT JOIN `#__cbx_machine_access` AS m ON m.`api_key_token_id` = t.`id`
			WHERE t.`client_id` = '' OR t.`client_id` IS NULL OR m.`id` IS NOT NULL
			ORDER BY t.`id` DESC");
		$rows = (array) $db->loadObjectList();

		$keys = array();

		foreach ($rows as $row) {
			$state = ((int) $row->revoked === 1) ? 'revoked' : (ConfigboxApiTokenHelper::hasExpired($row) ? 'expired' : 'active');
			if ($status !== 'all' && $state !== (($status === '') ? 'active' : $status)) {
				continue;
			}
			$keys[] = array(
				'id'         => (int) $row->id,
				'name'       => (string) $row->name,
				'scopes'     => array_values(array_filter(array_map('trim', explode(',', (string) $row->scopes)))),
				'status'     => $state,
				'customerId' => ((int) $row->cb_user_id > 0) ? (int) $row->cb_user_id : null,
				'created'    => $row->created ? (string) $row->created : null,
				'expires'    => ($row->expires && $row->expires !== '0000-00-00 00:00:00') ? (string) $row->expires : null,
				'lastUsed'   => $row->last_used ? (string) $row->last_used : null,
				'madeVia'    => ($hasMaker && (string) $row->created_via !== '') ? (string) $row->created_via : null,
				'systemAccessId' => $row->access_id ? (int) $row->access_id : null,
			);
		}

		return array('count' => count($keys), 'keys' => $keys);
	}

	/**
	 * An API key - ConfigboxApiTokenHelper::mint(), what the back office's API keys screen and
	 * `cbx:key:create` run.
	 *
	 * NO KEY WIDER THAN ITS MAKER. A connection that may make keys could otherwise make itself any key:
	 * the back-office assistant (which never holds code:manage) a code:manage key, an `connections:manage`
	 * integration an `everything` key. So every scope asked for must be one this connection holds itself
	 * (ConfigboxMcpHelper::hasGrant(), with write covering read). A key that acts as one customer holds
	 * storefront/account/partner scopes, which a back-office grant never carries by the isolation rule;
	 * acting as a customer is customer business, so it needs customers:manage here.
	 *
	 * @param array $params name, [scopes], [preset], [expires], [customer_id], [order_limit]
	 * @return array id, name, scopes, expires, customerId, token (shown once)
	 * @throws Exception
	 */
	public static function createApiKey(array $params) {

		$scopes = isset($params['scopes']) && is_array($params['scopes']) ? array_map('strval', $params['scopes']) : array();

		if (!empty($params['preset'])) {
			try {
				$scopes = array_merge(ConfigboxApiTokenHelper::expandPreset((string) $params['preset']), $scopes);
			}
			catch (KenedoValidationException $e) {
				throw new Exception($e->getMessage());
			}
		}

		if (!$scopes) {
			throw new Exception('Name the scopes the key may hold (`scopes`, e.g. ["catalog:view"]) or a `preset`.');
		}

		$customerId = isset($params['customer_id']) ? (int) $params['customer_id'] : 0;
		$customersWrite = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_CUSTOMERS, ConfigboxApiTokenHelper::LEVEL_MANAGE);
		$wider = array();

		foreach (array_unique($scopes) as $scope) {
			if (ConfigboxApiTokenHelper::isStorefrontScope($scope)) {
				if (!ConfigboxMcpHelper::hasGrant($customersWrite)) {
					$wider[] = $scope.' (acting as a customer needs '.$customersWrite.' on this connection)';
				}
				continue;
			}
			if (!ConfigboxMcpHelper::hasGrant($scope)) {
				$wider[] = $scope;
			}
		}

		if ($wider) {
			throw new Exception('A key can hold only what this connection holds itself, and it lacks: '.implode(', ', $wider).'. Make the key in the back office (Keys) or on the command line instead, or ask for fewer permissions.');
		}

		try {
			if ($customerId <= 0) {
				$minted = Cbx::get(StaffKeys::class)->makeForStore(
					(string) $params['name'],
					array_values($scopes),
					self::getKeyContact(isset($params['contact']) ? trim((string) $params['contact']) : ''),
					isset($params['expires']) && $params['expires'] !== '' ? (string) $params['expires'] : null,
					ConfigboxApiTokenHelper::CREATED_VIA_AGENT,
					ConfigboxMcpBackOfficeHelper::getActingUserId()
				);
			}
			else {
				$minted = ConfigboxApiTokenHelper::mint(
					(string) $params['name'],
					$scopes,
					isset($params['expires']) && $params['expires'] !== '' ? (string) $params['expires'] : null,
					$customerId,
					isset($params['order_limit']) ? $params['order_limit'] : null
				);
				ConfigboxApiTokenHelper::recordMaker($minted['id'], ConfigboxApiTokenHelper::CREATED_VIA_AGENT);
			}
		}
		catch (KenedoValidationException $e) {
			throw new Exception($e->getMessage());
		}

		return array(
			'id'         => (int) $minted['id'],
			'name'       => (string) $minted['name'],
			'scopes'     => $minted['scopes'],
			'expires'    => $minted['expires'],
			'customerId' => $customerId ? $customerId : null,
			'token'      => $minted['token'],
			'shownOnce'  => true,
			'next'       => 'Show the key to the person once; it cannot be read again. It is sent as "Authorization: Bearer <key>". It is listed under Keys in the back office, made by "AI agent".',
		);
	}

	/**
	 * @param string $username '' for whoever this connection works for
	 * @return int The account of the person to ask about a new key
	 * @throws Exception
	 */
	protected static function getKeyContact($username) {

		if ($username !== '') {
			return Cbx::get(\Rovexo\CbxCore\Access\Staff\StaffFinder::class)->getId($username);
		}

		$id = Cbx::get(ActingPerson::class)->getAccountId();
		if ($id === 0) {
			throw new Exception('Say who is to be asked about this key: `contact`, the user name of a member of staff.');
		}
		return $id;
	}

	/**
	 * Sets an order's status, with the two things the model itself does not do.
	 *
	 * IT DOES NOT CHECK THE ORDER EXISTS. ConfigboxModelOrderRecord::setStatus() hands the id straight
	 * to the `onConfigBoxSetStatus` observers and returns true if none of them refused - so a typo'd
	 * id reports success on an install whose plugin does not check either. A caller that cannot see
	 * the store has no way to notice. So the record is read first, and an unknown id is a refusal that
	 * names it.
	 *
	 * IT DELEGATES ENTIRELY TO PLUGINS, which is invisible in the failure. With no status-update
	 * plugin installed the model raises a logged system exception, and the generic handling turns that
	 * into "a system error occurred, see identifier ..." - true, useless, and pointing an API client at
	 * a log file it cannot read. The exception's own sentence ("No status update plugins are
	 * installed") is the actionable one and is what travels instead: this is a misconfigured store, not
	 * a malformed request, and the caller should be told which.
	 *
	 * @param int $orderId
	 * @param int $status
	 * @return array
	 * @throws Exception
	 */
	protected static function setOrderStatus($orderId, $status) {

		/** @var ConfigboxModelOrderRecord $model */
		$model = KenedoModel::getModel('ConfigboxModelOrderRecord');

		// getOrderRecord(), not getRecord(): an order is not a standard CRUD row. It lives in the frozen
		// #__cbcheckout_* tables and this model declares no table name or key, so the generic reader
		// builds `SELECT ... FROM `` ` and dies of a SQL syntax error.
		$order = $model->getOrderRecord($orderId);

		if (!$order) {
			throw new Exception('There is no order with id '.$orderId.' in the older checkout. A Commerce order (entity "sales-order") is not one of these: its status changes with cbx_change_commerce_record, type "order".');
		}

		Cbx::get(\Rovexo\CbxCore\Sales\Orders\ClassicStatusRules::class)->assertMaySet((int) $order->status, (int) $status);

		try {
			$model->setStatus($status, $orderId);
		}
		catch (KenedoException $e) {
			// The contextual sentence, not the bare identifier - see the docblock.
			throw new Exception('The order status could not be changed: '.$e->getContextualMessage());
		}

		return array(
			'orderId'        => $orderId,
			'status'         => $status,
			'previousStatus' => isset($order->status) ? $order->status : null,
		);

	}

	/**
	 * Re-asks the payment providers about what is still pending here.
	 *
	 * ONE CALL INTO ConfigboxPaymentService::pollPending() - the same function
	 * `configbox:payments:poll` runs from cron, so a poll's outcome is identical whichever door it
	 * came through: the same verified amounts, the same choke point, the same timeline entries.
	 *
	 * WHAT THE CALLER GETS THAT THE CLI PRINTS. The console command writes one line per row and
	 * highlights the ones that moved; a tool result has to carry that distinction as data, because
	 * "12 polled" and "12 polled, 3 settled" are different news and an assistant reading only a row
	 * count would report the wrong one.
	 *
	 * A provider that cannot be polled is skipped by the service and never appears in the rows - its
	 * webhook or the admin ledger stays its path - and a payment that errors is logged rather than
	 * returned. So the count is what was ASKED about, not what was due.
	 *
	 * @param array $params
	 * @return array
	 */
	protected static function pollPayments(array $params) {

		$minutes = isset($params['minutes']) ? max(0, (int) $params['minutes']) : 30;
		$limit   = isset($params['limit']) ? max(1, (int) $params['limit']) : 50;

		// An agent's call is not the scheduled job, even when the server runs on the command line (stdio).
		$polled = ConfigboxPaymentService::pollPending($minutes, $limit, ConfigboxScheduledJobsHelper::TRIGGER_MANUAL);

		$changed = array();

		foreach ($polled as $row) {
			if ($row['from'] !== $row['to']) {
				$changed[] = $row;
			}
		}

		return array(
			'minutes'      => $minutes,
			'limit'        => $limit,
			'polledCount'  => count($polled),
			'changedCount' => count($changed),
			'payments'     => $polled,
		);

	}

	/**
	 * Writes the lessons-learned reviews for conversations that have gone quiet.
	 *
	 * ONE CALL INTO ConfigboxChatAdvisorHelper::analyzeIdleConversations() - what
	 * `configbox:chatadvisor:analyze` runs, including the retention prune it does first and the
	 * backlog reconciliation it does after.
	 *
	 * THE UNCONFIGURED CASE IS REPORTED, NOT THROWN. With no API key there is nothing to analyse
	 * with, and letting the sweep run anyway would put every due conversation in `failed` with an
	 * error about the store's own settings. The console command warns and exits successfully; this
	 * returns the same news as data, because nothing is wrong with the REQUEST - the store simply
	 * has the feature off, which the caller can neither see nor fix from here and therefore has to
	 * be told.
	 *
	 * THE OPT-OUT TRAVELS FOR THE SAME REASON. With auto-analysis switched off the sweep prunes and
	 * returns nothing, which is indistinguishable from "nothing was due" unless the setting comes
	 * back with the result.
	 *
	 * @param array $params
	 * @return array
	 */
	protected static function analyzeConversations(array $params) {

		$idleMinutes = isset($params['idle_minutes']) ? max(0, (int) $params['idle_minutes']) : 30;
		$max         = isset($params['max']) ? max(1, (int) $params['max']) : 20;

		// Visitor conversations need the store's assistant to be on, agent sessions only the key.
		$source = ConfigboxAgentJournalHelper::resolveAnalysisSource(isset($params['source']) ? $params['source'] : 'both');

		if ($source === null) {
			return array(
				'configured' => false,
				'analyzed'   => array(),
				'failed'     => array(),
				'message'    => 'The AI assistant is not configured on this store - there is no API key, or it is switched off - so there is nothing to analyse conversations with. It is set up in the store settings, under "AI Configurator Assistant". (Sessions of customers\' AI agents need only the API key.)',
			);
		}

		$result = ConfigboxChatAdvisorHelper::analyzeIdleConversations($idleMinutes, $max, null, $source);

		$settings = ConfigboxChatAdvisorHelper::getSettings();

		return array(
			'configured'  => true,
			'autoAnalyze' => !empty($settings['autoAnalyze']),
			'idleMinutes' => $idleMinutes,
			'max'         => $max,
			'source'      => $source,
			'analyzed'    => $result['analyzed'],
			'failed'      => $result['failed'],
		);

	}

	/**
	 * What this install IS: versions, platform, languages, and the operational state an admin would
	 * check before doing anything - pending migrations, the charset conformance the whole codebase
	 * depends on, orphaned translation rows, and the internal bookkeeping vars.
	 *
	 * Read-only, and read-only ON PURPOSE: it is the call an assistant should make before proposing
	 * any operation, so the proposal is about this install rather than about ConfigBox in general.
	 *
	 * @return array
	 */
	public static function describeInstall() {

		$migrations = ConfigboxCliHelper::getMigrationStatus();
		$charset    = ConfigboxCliHelper::getCharsetStatus();
		$strings    = ConfigboxCliHelper::getOrphanedStringStatus();

		return array(

			'version'  => ConfigboxVersionHelper::getConfigBoxVersion(),
			// The host's name, for whoever reads it
			'platform' => KenedoPlatform::getName(),

			'languages' => array(
				'active'  => KenedoLanguageHelper::getActiveLanguageTags(),
				'current' => KenedoPlatform::p()->getLanguageTag(),
				'note'    => 'Translatable fields are one field per ACTIVE language, keyed like "title_en_GB". Never hard-code this list - it is a property of the store. "current" is the language this request resolved to, which is what a tool call falls back to when no language argument is given.',
			),

			'migrations' => $migrations,

			'charset' => array_merge($charset, array(
				'conforming' => empty($charset['nonConforming']),
				'note'       => 'Every CBX table must be utf8mb4/utf8mb4_unicode_ci. A table that is not will fail with "Illegal mix of collations" on the first query that joins across it - which can be months after it was created. Fix with the convert_charset operation.',
			)),

			'orphanedStrings' => $strings,

			'systemVars' => ConfigboxCliHelper::listSystemVars(),

			'customization' => self::summariseCustomization(),

		);

	}

	// ------------------------------------------------------------------------------------------------
	// The customization layer
	// ------------------------------------------------------------------------------------------------

	/**
	 * Where each kind of customization lives, relative to the customization directory, and what it
	 * means. ONE table, so a seam added to the product is added here and every consumer below sees it.
	 *
	 * @return array<string, array{label: string, means: string}>
	 */
	public static function getCustomizationSeams() {

		return array(
			'question_types'               => array('label' => 'Question types',           'means' => 'Custom question types. A type decides what a question stores and how it renders. A custom one may store a JSON object rather than an answer id - see questionTypes.selfDescribing before setting one.'),
			'rule_condition_types'         => array('label' => 'Rule condition types',     'means' => 'Custom conditions that are NOT about a question (a question type declares its own rule fields instead). Write one by name with {"condition": "<Name>", ...}; the extra keys it declares travel verbatim.'),
			'calc_term_types'              => array('label' => 'Calculation term types',   'means' => 'Custom terms usable in formula calculations.'),
			'bom_row_kinds'                => array('label' => 'Materials row kinds',      'means' => 'Custom kinds of materials-list row - an algorithm deciding which parts a row needs. Each is a value of a materials-row\'s "kind"; its settings are written as fields ksetting_<kind>_<setting>. materialsRowKinds lists them WITH their settings.'),
			'configuration_code_generators' => array('label' => 'Configuration code generators', 'means' => 'Custom ways to make a product\'s configuration code. Each is a value of a product\'s "configuration_code_generator"; its settings are written as fields csetting_<generator>_<setting>. configurationCodeGenerators lists them WITH their settings.'),
			'visualization_renderers'      => array('label' => 'Visualization renderers',  'means' => 'Custom ways to make an image or a 3D model of a configuration. Each is a value of "visualization_renderer" on a product and on the settings; its settings are written as fields vsetting_<renderer>_<setting>. visualizationRenderers lists them WITH their settings.'),
			'geolocation_providers'        => array('label' => 'Geolocation providers',    'means' => 'Custom services that locate a visitor by IP address. Each is a value of the settings\' "geolocation_type"; its settings are written as fields gsetting_<service>_<setting>.'),
			'properties'                   => array('label' => 'Property types',           'means' => 'Custom Kenedo property types. A field using one is likely reported under unsupportedFields by cbx_describe_entity.'),
			'model_property_customization' => array('label' => 'Model property changes',   'means' => 'Fields ADDED TO or changed on stock models. These become real fields on the stock entities - cbx_describe_entity reports them like any other, so nothing extra is needed to read or write them.'),
			'models'                       => array('label' => 'Custom models',            'means' => 'Whole models added by this store. One with an entity name appears in the entity list like a stock one.'),
			'controllers'                  => array('label' => 'Custom controllers',       'means' => 'Endpoints this store added. Not reachable through MCP tools.'),
			'views'                        => array('label' => 'View overrides',           'means' => 'Replaced or added views. Presentation only - no effect on what the tools read or write.'),
			'templates'                    => array('label' => 'Template overrides',       'means' => 'Alternative page layouts, chosen per page or product in the admin.'),
			'system_overrides'             => array('label' => 'System overrides',         'means' => 'PHP loaded on every boot - it can redefine almost anything. If behaviour here contradicts the documentation, look at these first.'),
			'custom_observers'             => array('label' => 'Observers',                'means' => 'Event hooks. They run on writes made through these tools too, so a create can have effects beyond the record itself.'),
			'language_overrides'           => array('label' => 'Language overrides',       'means' => 'Replaced UI strings. Changes wording only.'),
			'payments/providers'           => array('label' => 'Payment providers',        'means' => 'Payment integrations added by this store.'),
			'updates'                      => array('label' => 'Customization migrations', 'means' => 'This store\'s OWN migration track, versioned separately from ConfigBox\'s. cbx_describe_install reports both.'),
			'cli'                          => array('label' => 'Custom CLI commands',      'means' => 'Console commands this store declared.'),
			'assets'                       => array('label' => 'Assets',                   'means' => 'Custom CSS and JavaScript.'),
		);

	}

	/**
	 * A short customization summary for cbx_describe_install - which seams are populated, and how
	 * heavily. The FULL picture, with names, is cbx_describe_customization.
	 *
	 * @return array
	 */
	public static function summariseCustomization() {

		$dir     = KenedoPlatform::p()->getDirCustomization();
		$present = array();

		foreach (self::getCustomizationSeams() as $path => $seam) {

			$count = count(self::listSeamFiles($dir . '/' . $path));

			if ($count > 0) {
				$present[$path] = $count;
			}

		}

		return array(
			'directory'      => $dir,
			'isCustomized'   => (bool) $present,
			'populatedSeams' => $present,
			'note'           => $present
				? 'This store is customized. Call cbx_describe_customization before assuming stock behaviour.'
				: 'No customization files found. Stock behaviour throughout.',
		);

	}

	/**
	 * Everything this store has customized, with names.
	 *
	 * TWO HALVES, and they are not equally strong - which is stated in the payload rather than
	 * glossed over:
	 *
	 * DETECTED is reliable. The files exist or they do not, and the class names follow the
	 * framework's own naming, so what is listed is what this install actually loads.
	 *
	 * UNDERSTOOD is partial, and how partial depends on the seam. Question types implement the AI
	 * self-description contract (selection format hint, selection schema), so a client can drive a
	 * custom one as fluently as a stock one - and `selfDescribing` says which of them actually do.
	 * Custom conditions and calc terms have NO such contract: the framework's discovery reports names
	 * only, and the fields a custom class declares are its own business. Saying so is the honest
	 * answer; inventing a schema for them would be worse than the silence.
	 *
	 * @return array
	 */
	public static function describeCustomization() {

		$dir   = KenedoPlatform::p()->getDirCustomization();
		$seams = array();

		foreach (self::getCustomizationSeams() as $path => $seam) {

			$entries = self::listSeamFiles($dir . '/' . $path);

			$seams[$path] = array(
				'label'   => $seam['label'],
				'means'   => $seam['means'],
				'present' => (bool) $entries,
				'entries' => $entries,
			);

		}

		$summary = self::summariseCustomization();

		return array(

			'directory'    => $dir,
			'isCustomized' => $summary['isCustomized'],

			'questionTypes'  => self::describeQuestionTypes(),
			'conditionTypes' => self::describeConditionTypes(),
			'calcTermTypes'  => self::describeCalcTermTypes(),
			'materialsRowKinds' => self::describeMaterialsRowKinds(),
			'configurationCodeGenerators' => self::describeConfigurationCodeGenerators(),
			'visualizationRenderers' => self::describeVisualizationRenderers(),

			'seams' => $seams,

			'migrationTrack' => array(
				'note' => 'A customized store has TWO migration tracks. cbx_describe_install reports installed_customization_version and pending_customization alongside the core ones; the customization scripts run after the core ones, against the already-migrated schema.',
			),

			'howToUseThis' => array(
				'detected'   => 'Reliable. These files exist in this install and are loaded by it.',
				'understood' => 'Partial, and per seam. Question types carry a self-description contract, so a custom one can be driven like a stock one - selfDescribing says which do. Custom conditions and calc terms report NAMES ONLY: the framework\'s discovery seam does not describe their fields, and a custom class\'s fields are its own business. Read the class, or an existing record that uses it.',
				'writing'    => 'A condition on a question - stock or custom type - is written with the "question" form and the field the question declares (cbx_describe_rules lists them per question). A custom condition type that is not about a question is written by name: {"condition": "<Name>", ...}; keys beyond "condition" travel verbatim.',
			),

		);

	}

	/**
	 * Question types, stock and custom.
	 *
	 * ROUTED THROUGH THE MODEL'S OWN SEAM, not a scan of its own. The vocabulary is the `question_type`
	 * property's choice list, and ConfigboxModelQuestions::getCustomQuestionTypes() is what adds the
	 * custom ones to it - the same call the admin form's dropdown is built from. A third discovery here
	 * would eventually disagree with that dropdown, and the disagreement would surface as a type an
	 * assistant could name and an admin could not select.
	 *
	 * Every type has a class: the stock ones in the component's classes/question_types/, a site's own
	 * in the customization's question_types/. The class is named, and selfDescribing says whether it
	 * states its own selection format (the stock ones inherit the generic description, which is fine
	 * for an answer id or a plain value).
	 *
	 * @return array
	 */
	protected static function describeQuestionTypes() {

		/** @var ConfigboxModelQuestions $model */
		$model = KenedoModel::getModel('ConfigboxModelQuestions');

		$definitions = $model->getEffectivePropertyDefinitions();
		$choices     = isset($definitions['question_type']['choices']) ? $definitions['question_type']['choices'] : array();
		$custom      = $model->getCustomQuestionTypes();

		$coreDir   = KenedoPlatform::p()->getComponentDir('com_configbox') . '/classes/question_types';
		$customDir = KenedoPlatform::p()->getDirCustomization() . '/question_types';

		$types = array();

		foreach ($choices as $typeName => $label) {

			$className = 'ConfigboxQuestion' . ucfirst($typeName);

			$entry = array(
				'type'   => $typeName,
				'label'  => $label,
				'origin' => isset($custom[$typeName]) ? 'custom' : 'stock',
			);

			if (is_file($customDir . '/' . $className . '.php')) {
				$entry['class']          = $className;
				$entry['selfDescribing'] = self::describesItsSelection($className, $customDir);
			}
			elseif (is_file($coreDir . '/' . $className . '.php')) {
				$entry['class']          = $className;
				$entry['selfDescribing'] = self::describesItsSelection($className, $coreDir);
			}
			else {
				// A type the model lists but no class serves - the base class handles it
				$entry['class']          = null;
				$entry['selfDescribing'] = false;
			}

			$types[] = $entry;

		}

		return array(
			'note'  => 'A question\'s "question_type" field carries one of these names. Every type is a class (the stock ones in the component, custom ones in the customization), which declares the fields a rule or a formula can read off a question of that type - cbx_describe_rules and cbx_describe_calculations list them per question. Where selfDescribing is true, read a real question of that type through the runtime API (or the chat advisor\'s catalog digest) for its live selection format and JSON schema, including current bounds. Where it is false and the type is custom, inspect an existing question of that type before writing one.',
			'types' => $types,
		);

	}

	/**
	 * Whether a question-type class overrides the AI self-description contract.
	 *
	 * Reflection rather than instantiation: constructing one needs a real question id, and this has to
	 * answer for types that no question currently uses.
	 *
	 * @param string $className
	 * @param string $path Directory the class file lives in, for the include.
	 * @return bool|string True/false, or a string when the class could not be examined.
	 */
	protected static function describesItsSelection($className, $path) {

		if (!class_exists($className)) {

			$file = $path . '/' . $className . '.php';

			if (!is_file($file)) {
				return 'unknown - class file not found';
			}

			include_once($file);
		}

		if (!class_exists($className)) {
			return 'unknown - class did not load';
		}

		foreach (array('getSelectionFormatHint', 'getSelectionSchema') as $method) {

			if (!method_exists($className, $method)) {
				continue;
			}

			$reflection = new ReflectionMethod($className, $method);

			// Declared HERE rather than inherited from the base class - i.e. this type says something
			// about its own selection instead of taking the generic answer.
			if ($reflection->getDeclaringClass()->getName() === $className) {
				return true;
			}

		}

		return false;

	}

	/**
	 * Rule condition types, core and custom.
	 *
	 * ORIGIN IS DECIDED BY DIRECTORY, NOT BY CLASS NAME. The obvious-looking test - a `CustomCondition`
	 * prefix means custom - is WRONG, and wrong in a way that mislabels every real customization: the
	 * component ships `CustomConditionExample.php` inside its OWN classes/rule_condition_types as the
	 * worked example that customizations are written from. The prefix describes the authoring style,
	 * not where the file lives. Which directory holds it does.
	 *
	 * Nor can class_exists() decide it: these classes are loaded lazily by ConfigboxCondition, so at
	 * the time this runs a perfectly real custom condition may simply not be loaded yet.
	 *
	 * @return array
	 */
	protected static function describeConditionTypes() {

		$customClasses = self::listClassFiles(KenedoPlatform::p()->getDirCustomization() . '/rule_condition_types');

		$entries = array();

		foreach (ConfigboxCondition::getConditionTypeNames() as $typeName) {

			// The framework strips BOTH prefixes to make the name, so the backing file is found by
			// putting each back on and asking which one the customization directory actually holds.
			$isCustom = in_array('CustomCondition' . $typeName, $customClasses, true)
				|| in_array('ConfigboxCondition' . $typeName, $customClasses, true);

			$entries[] = array(
				'type'   => $typeName,
				'origin' => $isCustom ? 'custom' : 'core',
			);

		}

		return array(
			'note'  => 'Write one in a rule by name: {"condition": "<type>", ...}. Fields beyond the known ones travel verbatim. A custom type\'s own fields are NOT described here - read the class, or an existing rule that uses it. A condition ABOUT A QUESTION (its answer, entry, price, a member of a composite) is not a condition type: it is a field the question type declares, written with the "question" form - a custom class that does the same is the superseded pattern, kept working until the site retires it.',
			'types' => $entries,
		);

	}

	/**
	 * Calc term types, split core/custom by which directory the class file came from - for the reason
	 * describeConditionTypes() gives.
	 *
	 * @return array
	 */
	protected static function describeCalcTermTypes() {

		$customClasses = self::listClassFiles(KenedoPlatform::p()->getDirCustomization() . '/calc_term_types');

		$entries = array();

		foreach (ConfigboxCalcTerm::getTermClassNames() as $className) {

			$entries[] = array(
				'type'   => str_replace(array('ConfigboxCalcTerm', 'CustomCalcTerm'), '', $className),
				'class'  => $className,
				'origin' => in_array($className, $customClasses, true) ? 'custom' : 'core',
			);

		}

		return array(
			'note'  => 'Usable as term entries in a formula calculation. A custom term\'s own parameters are not described here - read the class.',
			'types' => $entries,
		);

	}

	/**
	 * What makes a product's configuration code, the shipped generators and the store's own, with their settings.
	 *
	 * @return array
	 */
	protected static function describeConfigurationCodeGenerators() {

		$customDir = KenedoPlatform::p()->getDirCustomization() . '/configuration_code_generators';
		$entries = array();

		foreach (ConfigboxConfigurationCodeGeneratorRegistry::getGenerators() as $key => $generator) {
			$entries[] = array(
				'generator' => $key,
				'label'     => $generator->getLabel(),
				'class'     => get_class($generator),
				'origin'    => is_file($customDir . '/' . $key . '.php') ? 'custom' : 'core',
				'madeWith'  => $generator->getMoment(),
				'settings'  => self::describeSettingFields('csetting_' . $key . '_', $generator->getConfigFields()),
			);
		}

		return array(
			'note'       => 'Values of a product\'s "configuration_code_generator" besides "none". "pattern" reads the product\'s configuration_code_pattern. madeWith: "cart" - the code is made when the item goes into the cart; "document" - only when it becomes a quote or order.',
			'generators' => $entries,
		);

	}

	/**
	 * What makes generated product images, the shipped renderer and the store's own, with their settings.
	 *
	 * @return array
	 */
	protected static function describeVisualizationRenderers() {

		$customDir = KenedoPlatform::p()->getDirCustomization() . '/visualization_renderers';
		$entries = array();

		foreach (ConfigboxVisualizationRendererRegistry::getRenderers() as $key => $renderer) {
			$entries[] = array(
				'renderer' => $key,
				'label'    => $renderer->getLabel(),
				'class'    => get_class($renderer),
				'origin'   => is_file($customDir . '/' . $key . '.php') ? 'custom' : 'core',
				'settings' => self::describeSettingFields('vsetting_' . $key . '_', $renderer->getConfigFields()),
			);
		}

		return array(
			'note'      => 'Values of "visualization_renderer", for products with visualization_type "generated". A product takes "store" (what the settings record says, the default) or one of these with settings of its own. "endpoint" sends the selections to a program at a web address; that program is the store\'s to provide. An answer\'s SKU and a question\'s internal name are what a renderer reads, so set them.',
			'renderers' => $entries,
		);

	}

	/**
	 * @param string $prefix What the field names start with
	 * @param array[] $fields getConfigFields() of a kind, generator or renderer
	 * @return array[]
	 */
	protected static function describeSettingFields($prefix, array $fields) {

		$settings = array();

		foreach ($fields as $field) {
			if (($field['type'] ?? '') === 'info') {
				continue;
			}
			$settings[] = array(
				'field'    => $prefix . $field['name'],
				'label'    => (string) ($field['label'] ?? $field['name']),
				'type'     => (string) ($field['type'] ?? 'text'),
				'required' => !empty($field['required']),
				'choices'  => isset($field['choices']) ? array_keys((array) $field['choices']) : array(),
				'default'  => (string) ($field['default'] ?? ''),
				'help'     => (string) ($field['helpText'] ?? $field['tooltip'] ?? ''),
			);
		}

		return $settings;

	}

	/**
	 * Materials row kinds beyond the four stock ones, WITH their settings - a kind declares its
	 * fields the way a part source declares its own, so unlike a custom condition or term there is
	 * something to describe.
	 *
	 * @return array
	 */
	protected static function describeMaterialsRowKinds() {

		$customDir = KenedoPlatform::p()->getDirCustomization() . '/bom_row_kinds';
		$entries = array();

		try {
			$kinds = ConfigboxBomRowKindRegistry::getKinds();
		}
		catch (Throwable $e) {
			$kinds = array();
		}

		foreach ($kinds as $key => $kind) {

			$entries[] = array(
				'kind'     => $key,
				'label'    => $kind->getLabel(),
				'class'    => get_class($kind),
				'origin'   => is_file($customDir . '/' . $key . '.php') ? 'custom' : 'core',
				'settings' => self::describeSettingFields('ksetting_' . $key . '_', $kind->getConfigFields()),
			);

		}

		return array(
			'note'  => 'Values of a materials-row\'s "kind" beyond part, choice, pattern and kit. Write a row of one with the listed fields; a missing required setting is refused with the kind\'s own sentence. cbx_resolve_materials shows what the kind yields.',
			'kinds' => $entries,
		);

	}

	// ------------------------------------------------------------------------------------------------
	// Filesystem helpers
	// ------------------------------------------------------------------------------------------------

	/**
	 * Entry names directly under a seam directory - file basenames and subdirectory names.
	 *
	 * Deliberately ONE level deep. A seam's unit is its top-level entry (one question type is one
	 * class file, one view override is one directory), so recursing would report a view override's
	 * four template files as four customizations.
	 *
	 * @param string $path
	 * @return string[]
	 */
	protected static function listSeamFiles($path) {

		if (!is_dir($path)) {
			return array();
		}

		$entries = @scandir($path);

		if ($entries === false) {
			return array();
		}

		$found = array();

		foreach ($entries as $entry) {

			// Dot entries, and the housekeeping files a web-exposed data directory carries.
			if ($entry === '.' || $entry === '..' || $entry === '.htaccess' || $entry === 'index.html') {
				continue;
			}

			$found[] = $entry;

		}

		sort($found);

		return $found;

	}

	/**
	 * Class names from the .php files directly under a directory, by the framework's convention that
	 * a class file is named for its class.
	 *
	 * @param string $path
	 * @return string[]
	 */
	protected static function listClassFiles($path) {

		$classes = array();

		foreach (self::listSeamFiles($path) as $entry) {

			if (substr($entry, -4) === '.php') {
				$classes[] = substr($entry, 0, -4);
			}

		}

		return $classes;

	}

}
