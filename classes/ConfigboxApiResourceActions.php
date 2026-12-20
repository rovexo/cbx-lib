<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The writes of the commerce resources - each one a call into the service the back office and the
 * storefront already use, so there is one rule set: what the admin screen refuses, the API refuses
 * with the same words. A plain field change goes through ConfigboxEntityApiHelper, which is the
 * admin form's own pipeline.
 *
 * Every method takes the resource id (0 for a create) and the arguments as sent (camelCase, as the
 * resource declares them), and returns array(type, id) of the resource to answer with - or
 * array(type, null, before) for a removal.
 *
 * The REST surface calls these through run(); Stage 2's back-office assistant tools call the same
 * run() - the declarations in ConfigboxApiResources say what exists.
 *
 * @see ConfigboxApiResources
 */
class ConfigboxApiResourceActions {

	/**
	 * Runs a declared action, a create, a field update or a delete.
	 *
	 * @param string $type
	 * @param string $action An action name, or the reserved 'create' | 'update' | 'delete'
	 * @param int    $id     0 for a create
	 * @param array  $args
	 * @param int    $byUserId The back-office user (0 for a token or the CLI)
	 * @return array{0: string, 1: int|null, 2?: array|null}
	 * @throws KenedoValidationException|KenedoNotFoundException
	 */
	public static function run($type, $action, $id, array $args, $byUserId = 0) {

		$resource = ConfigboxApiResources::getResource($type);

		if (!$resource) {
			throw new KenedoNotFoundException('There is no commerce resource "'.$type.'".');
		}

		if ($action !== 'create' && !ConfigboxApiResources::exists($type, $id)) {
			throw new KenedoNotFoundException('There is no '.strtolower($resource['label']).' with ID '.(int) $id.'.');
		}

		if ($action === 'create' || $action === 'update' || $action === 'delete') {
			return self::runWrite($type, $resource, $action, (int) $id, $args, (int) $byUserId);
		}

		if (!isset($resource['actions'][$action])) {
			$actions = isset($resource['actions']) ? array_keys($resource['actions']) : array();
			throw new KenedoNotFoundException('The resource '.$resource['path'].' has no action "'.$action.'".'.($actions ? ' Actions: '.implode(', ', $actions).'.' : ''));
		}

		$declared = $resource['actions'][$action];
		self::assertArguments($declared['arguments'], $args);

		return call_user_func(array(__CLASS__, $declared['run']), (int) $id, $args, (int) $byUserId);

	}

	/**
	 * Which writes a resource takes: create / update / delete.
	 *
	 * @param array $resource
	 * @return string[]
	 */
	public static function getWriteOperations(array $resource) {

		$operations = array();

		if (!empty($resource['create']) || !empty($resource['write']['create'])) {
			$operations[] = 'create';
		}
		if (!empty($resource['write']['update'])) {
			$operations[] = 'update';
		}
		if (!empty($resource['delete']) || !empty($resource['write']['delete'])) {
			$operations[] = 'delete';
		}

		return $operations;

	}

	/**
	 * @param string $type
	 * @param array  $resource
	 * @param string $operation
	 * @param int    $id
	 * @param array  $args
	 * @param int    $byUserId The back-office user (0 for a token or the CLI), handed to a resource's own create
	 * @return array
	 */
	protected static function runWrite($type, array $resource, $operation, $id, array $args, $byUserId = 0) {

		if (!in_array($operation, self::getWriteOperations($resource), true)) {
			throw new KenedoValidationException(ucfirst($resource['path']).' cannot be '.array('create' => 'created', 'update' => 'changed', 'delete' => 'deleted')[$operation].' through the API.'
				.(!empty($resource['actions']) ? ' What can be done: '.implode(', ', array_keys($resource['actions'])).'.' : ''));
		}

		// A resource with its own create (an invitation goes out by e-mail, a territory through the
		// territory service) never takes the generic one.
		if ($operation === 'create' && !empty($resource['create'])) {
			self::assertArguments($resource['create']['arguments'], $args);
			return call_user_func(array(__CLASS__, $resource['create']['run']), 0, $args, (int) $byUserId);
		}

		if ($operation === 'delete' && !empty($resource['delete'])) {
			$before = ConfigboxApiRepresentation::get($type, $id);
			call_user_func(array(__CLASS__, $resource['delete']), $id, $before);
			return array($type, null, $before);
		}

		$write = $resource['write'];

		if ($operation === 'delete') {
			$before = ConfigboxApiRepresentation::get($type, $id);
			ConfigboxEntityApiHelper::writeForResource(function () use ($write, $id) {
				ConfigboxEntityApiHelper::delete($write['entity'], $id);
			});
			return array($type, null, $before);
		}

		$fields = array();
		$unknown = array();

		foreach ($args as $key => $value) {
			if (!isset($write['fields'][$key])) {
				$unknown[] = $key;
				continue;
			}
			if (is_bool($value)) {
				$value = $value ? 1 : 0;
			}
			// A preferred currency comes as an id or an ISO code; only an enabled one is taken (else 422).
			if ($write['fields'][$key] === 'preferred_currency_id') {
				$value = ConfigboxDocumentCurrency::normalizeKeptPreference(is_string($value) && !is_numeric($value) ? strtoupper(trim($value)) : $value, ($write['entity'] === 'company') ? '#__cbx_company' : '#__cbx_party', (int) $id);
			}
			$fields[$write['fields'][$key]] = $value;
		}

		if ($unknown) {
			throw new KenedoValidationException('Unknown or read-only field'.(count($unknown) > 1 ? 's' : '').' for '.$resource['path'].': '.implode(', ', $unknown).'. Writable: '.implode(', ', array_keys($write['fields'])).'.');
		}

		if (!$fields) {
			throw new KenedoValidationException('Nothing to write: send at least one of '.implode(', ', array_keys($write['fields'])).'.');
		}

		if ($operation === 'create') {
			$model = ConfigboxEntityApiHelper::getModelForEntity($write['entity']);
			$record = ConfigboxEntityApiHelper::writeForResource(function () use ($write, $fields) {
				return ConfigboxEntityApiHelper::create($write['entity'], $fields);
			});
			return array($type, (int) $record[$model->getTableKey()]);
		}

		ConfigboxEntityApiHelper::writeForResource(function () use ($write, $id, $fields) {
			ConfigboxEntityApiHelper::update($write['entity'], $id, $fields);
		});

		return array($type, $id);

	}

	/**
	 * Refuses unknown arguments and missing required ones - a silently ignored argument is the
	 * worst answer: the caller believes it set something.
	 *
	 * @param array $declared
	 * @param array $args
	 * @throws KenedoValidationException
	 */
	protected static function assertArguments(array $declared, array $args) {

		$unknown = array_diff(array_keys($args), array_keys($declared));

		if ($unknown) {
			throw new KenedoValidationException('Unknown argument'.(count($unknown) > 1 ? 's' : '').': '.implode(', ', $unknown).'.'.($declared ? ' Arguments: '.implode(', ', array_keys($declared)).'.' : ' This takes none.'));
		}

		foreach ($declared as $name => $argument) {

			if (!empty($argument['required']) && (!isset($args[$name]) || $args[$name] === '')) {
				throw new KenedoValidationException('The argument '.$name.' is required.');
			}

			if (isset($args[$name]) && isset($argument['enum']) && !in_array($args[$name], $argument['enum'], true)) {
				throw new KenedoValidationException('The argument '.$name.' takes one of: '.implode(', ', $argument['enum']).'.');
			}
		}

	}

	// =============================================================================================
	// Quotes
	// =============================================================================================

	protected static function quoteRelease($id, array $args, $byUserId) {

		$unitPrices = array();

		if (isset($args['unitPrices'])) {
			if (!is_array($args['unitPrices'])) {
				throw new KenedoValidationException('unitPrices is an object of line id => unit net price.');
			}
			foreach ($args['unitPrices'] as $lineId => $price) {
				$unitPrices[(int) $lineId] = $price;
			}
		}

		// Through the approvals model, under its lock: of two answers at once exactly one wins.
		self::decideQuote($id, true, '', array(
			'unit_prices' => $unitPrices,
			'valid_until' => isset($args['validUntil']) ? (string) $args['validUntil'] : '',
			'reason'      => isset($args['reason']) ? (string) $args['reason'] : 'api',
		), $byUserId);

		return array('quote', $id);

	}

	protected static function quoteDecline($id, array $args, $byUserId) {

		$outcome = (isset($args['outcome']) && $args['outcome'] === Commerce2QuoteService::DECLINE_RETURN) ? Commerce2QuoteService::DECLINE_RETURN : Commerce2QuoteService::DECLINE_FINAL;
		self::decideQuote($id, false, isset($args['message']) ? (string) $args['message'] : '', array('outcome' => $outcome, 'reason' => 'api'), $byUserId);

		return array('quote', $id);
	}

	/**
	 * A quote request answered over the API: ConfigboxApprovals' lock and state check, so a second
	 * answer (from any surface) is refused instead of overwriting the first.
	 *
	 * @param int    $id
	 * @param bool   $approve
	 * @param string $note
	 * @param array  $options
	 * @throws KenedoValidationException
	 */
	protected static function decideQuote($id, $approve, $note, array $options, $byUserId) {

		if (!ConfigboxQuotePricing::getQuoteRow($id)) {
			throw new KenedoNotFoundException('There is no quote with ID '.(int) $id.'.');
		}

		self::decideApproval(ConfigboxApprovals::TYPE_PRICE_RELEASE, $id, $approve, $note, $options, $byUserId);

	}

	/**
	 * Every approval-type action goes through ConfigboxApprovals - the screens' own way to decide: its
	 * lock (of two answers at once exactly one wins), its "still pending" check, and the kind's own
	 * consequences (runDecision()). Nothing here calls a decision service directly, so an action
	 * cannot decide something twice or behind the approvals model's back.
	 *
	 * A person acting (the back-office assistant, $byUserId > 0) is asked the same as on the screen -
	 * decide(), with the person's permission for the kind (getBlocker(): approvals, or pricing quotes,
	 * a regional manager's own partners). A token or the console has no person: its scope was checked
	 * before the action ran, so decideAsAuthorisedCaller().
	 *
	 * @param string $type    ConfigboxApprovals::TYPE_*
	 * @param int    $id
	 * @param bool   $approve
	 * @param string $note
	 * @param array  $options What the kind takes (ConfigboxApprovals::decide())
	 * @param int    $byUserId
	 * @return array As ConfigboxApprovals::decide()
	 * @throws KenedoValidationException
	 */
	protected static function decideApproval($type, $id, $approve, $note, array $options, $byUserId) {

		try {
			return ((int) $byUserId > 0)
				? ConfigboxApprovals::decide($type, $id, $approve, $note, $options)
				: ConfigboxApprovals::decideAsAuthorisedCaller($type, $id, $approve, $note, $options);
		}
		catch (ConfigboxApprovalDecidedException $e) {
			// Its message already says it all: who decided, and when.
			throw new KenedoValidationException($e->getMessage());
		}

	}

	protected static function quoteLinePrices($id, array $args, $byUserId) {

		$unitPrices = array();

		if (isset($args['unitPrices'])) {
			if (!is_array($args['unitPrices'])) {
				throw new KenedoValidationException('unitPrices is an object of line id => unit net price.');
			}
			foreach ($args['unitPrices'] as $lineId => $price) {
				$unitPrices[(int) $lineId] = $price;
			}
		}

		ConfigboxLinePrices::setStorePrices($id, $unitPrices, $byUserId, array_key_exists('discountPercent', $args) ? $args['discountPercent'] : false, isset($args['reason']) ? (string) $args['reason'] : 'api');

		return array('quote', $id);

	}

	protected static function quoteInternalNote($id, array $args, $byUserId) {

		if (!ConfigboxQuotePricing::getQuoteRow($id)) {
			throw new KenedoNotFoundException('There is no quote with ID '.(int) $id.'.');
		}

		ConfigboxQuotePricing::setInternalNote($id, isset($args['note']) ? (string) $args['note'] : '', $byUserId);

		return array('quote', $id);

	}

	protected static function quoteDeal($id, array $args, $byUserId) {

		Commerce2DealService::update($id, array_intersect_key($args, array_flip(array('stageKey', 'stageId', 'status', 'lostReason', 'expectedCloseDate', 'probability'))));

		return array('quote', $id);

	}

	protected static function quoteStoreApproval($id, array $args, $byUserId) {

		self::decideApproval(ConfigboxApprovals::TYPE_AGENT_ORDER, $id, ($args['decision'] === 'approve'), isset($args['note']) ? (string) $args['note'] : '', array(), $byUserId);

		return array('quote', $id);

	}

	// =============================================================================================
	// Companies and requests
	// =============================================================================================

	protected static function companyStatus($id, array $args, $byUserId) {

		ConfigboxCommerce2Partner::setStatus($id, (string) $args['status'], isset($args['note']) ? (string) $args['note'] : '', $byUserId);

		return array('company', $id);

	}

	protected static function accountRequestDecision($id, array $args, $byUserId) {

		$request = ConfigboxApiRepresentation::get('account-request', $id);
		$type = ($request['requestType'] === ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER) ? ConfigboxApprovals::TYPE_DIRECT_CUSTOMER : ConfigboxApprovals::TYPE_SALES_PARTNER;
		$companyId = isset($args['companyId']) ? (int) $args['companyId'] : 0;

		// With companyId the person joins it; without, a company is made from what they told.
		$options = $companyId ? array('mode' => 'existing', 'existing_partner_id' => $companyId) : array('mode' => 'new');

		self::decideApproval($type, $id, ($args['decision'] === 'approve'), isset($args['note']) ? (string) $args['note'] : '', $options, $byUserId);

		return array('account-request', $id);

	}

	protected static function agentRequestDecision($id, array $args, $byUserId) {

		self::decideApproval(ConfigboxApprovals::TYPE_AGENT_USE, $id, ($args['decision'] === 'approve'), isset($args['note']) ? (string) $args['note'] : '', array(), $byUserId);

		return array('agent-request', $id);

	}

	// =============================================================================================
	// Invitations
	// =============================================================================================

	protected static function invitationCreate($id, array $args, $byUserId) {

		$input = array();

		foreach (array('email' => 'email', 'firstName' => 'first_name', 'lastName' => 'last_name', 'language' => 'language_tag', 'kind' => 'kind', 'companyId' => 'company_id', 'role' => 'role', 'note' => 'note') as $key => $name) {
			if (isset($args[$key])) {
				$input[$name] = $args[$key];
			}
		}

		$result = ConfigboxInvitationHelper::invite($input, $byUserId, $byUserId ? trim((string) KenedoPlatform::p()->getUserFullName($byUserId)) : '');

		return array('invitation', (int) $result['invitation']->id);

	}

	protected static function invitationResend($id, array $args, $byUserId) {
		ConfigboxInvitationHelper::resend($id);
		return array('invitation', $id);
	}

	protected static function invitationWithdraw($id, array $args, $byUserId) {
		ConfigboxInvitationHelper::withdraw($id);
		return array('invitation', $id);
	}

	// =============================================================================================
	// Territories
	// =============================================================================================

	protected static function territoryAssign($id, array $args, $byUserId) {

		$territoryId = ConfigboxCommerce2Territory::assign((int) $args['salesPartnerId'], (string) $args['countryCode'], isset($args['regionCode']) ? (string) $args['regionCode'] : '');

		return array('territory', (int) $territoryId);

	}

	protected static function territoryUnassign($id, $before) {
		ConfigboxCommerce2Territory::unassign((int) $before['salesPartnerId'], $id);
	}

}
