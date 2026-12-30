<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The MCP tools for the back-office screens whose work is neither a record nor a Commerce action:
 *
 *   cbx_get_store_health         the dashboard's warnings and the setup assistant's steps - what this
 *                                store still needs, and how to fix it
 *   cbx_get_customer_fields, cbx_set_customer_fields
 *                                which customer fields each form shows and requires (Customer Fields)
 *   cbx_list_customer_webhooks, cbx_change_customer_webhook
 *                                the webhooks customers set up for themselves: look, pause, switch on,
 *                                delete (Customer webhooks)
 *   cbx_run_part_source          test a part source's connection, or import from it now (Part sources)
 *
 * Customer groups are records like any other since December 2026 (entity "customer-group").
 *
 * Each tool calls what its screen calls - the model's own store(), ConfigboxCustomerWebhooks,
 * ConfigboxPartSyncHelper - so the screen and the assistant cannot disagree.
 *
 * @see ConfigboxMcpBackOfficeHelper which merges this catalogue into its own
 */
class ConfigboxMcpStoreSetupHelper {

	/** The forms a customer field is shown on, as the columns of the Customer Fields screen. */
	const FIELD_FORMS = array('checkout', 'quotation', 'saveorder', 'profile');

	/**
	 * @return array<string, array>
	 */
	public static function getTools() {

		$read = array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false);
		$scope = function ($area, $level) {
			return ConfigboxApiTokenHelper::scope($area, $level);
		};

		return array(

			'cbx_get_store_health' => array(
				'description' => 'Everything the back-office dashboard warns about, each with a stable key and its fix: critical issues and warnings (the server, the licence key, the store\'s country, a failed upgrade, folders, URL rewriting, the character set, materials lists, part sources, scheduled jobs ...), the setup checklist (ignored items flagged), the licence\'s notices and performance tips. Each item\'s fix says how: "here" (cbx_fix_store_issue makes it), "tool" (the tool and arguments that do it), "setting" (a setting or record to change, with the link to point the administrator at), "host", "server" or "developer" (who can, and exactly what - paths, the scheduler line per job). Also the setup assistant\'s steps for the features this store uses, with what is open in each and the settings a step asks for, and the scheduled jobs. Start here for "is everything set up", "what is wrong" and "what is left to do".',
				'parameters'  => array(),
				'required'    => array(),
				'scope'       => self::getStoreHealthScope(),
				'annotations' => $read,
				'run'         => array(__CLASS__, 'runStoreHealth'),
			),

			'cbx_fix_store_issue' => array(
				'description' => 'Acts on one item of cbx_get_store_health, by its key. action "fix" makes a fix of kind "here" (creates a missing log or temp folder, creates the missing user groups or menu items, switches flagged sales partners to automatic pricing, puts accounts that are in no group into one, checks the licence again, removes a handled notice); "run-job" (item scheduled-jobs, arguments.job) runs a scheduled job once while the server\'s scheduler is missing - the warning stays until the scheduler runs it; ask first for vendor_relay (sends recommendations to the software vendor), chat_analysis (paid AI calls) and recommendation_reminders (e-mails colleagues); "ignore" / "unignore" hides or shows a setup checklist item for everybody - only on the administrator\'s explicit request: ignoring is not fixing. Answers with the item as it is afterwards: resolved, or still there and why. Say what you are about to change first.',
				'parameters'  => array(
					'key'       => array('type' => 'string', 'description' => 'The item\'s key from cbx_get_store_health.'),
					'action'    => array('type' => 'string', 'enum' => array('fix', 'run-job', 'ignore', 'unignore')),
					'arguments' => array('type' => 'object', 'description' => 'What the fix takes: groups-backfill {ids, website_group_id, customer_group_id?}; partner-order-pricing {ids?}; run-job {job}.'),
				),
				'required'    => array('key', 'action'),
				'scope'       => $scope(ConfigboxApiTokenHelper::AREA_SYSTEM, ConfigboxApiTokenHelper::LEVEL_MANAGE),
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true),
				'run'         => array(__CLASS__, 'runFixStoreIssue'),
			),

			'cbx_change_setup_step' => array(
				'description' => 'The setup assistant\'s steps, as on its screen. action "choose-features" (features: which of shop, quotes, partners, companies, assistant, agents, procurement the store uses - switches on what they need, Commerce at most to evaluation, never anything off); "confirm" a step (after its settings were set with the entity tools, its action ran, or the administrator looked at its links); "skip" a step (its checklist items stay on the dashboard); "finish". cbx_get_store_health lists the steps with their state and the settings each asks for.',
				'parameters'  => array(
					'action'   => array('type' => 'string', 'enum' => array('choose-features', 'confirm', 'skip', 'finish')),
					'step'     => array('type' => 'string', 'description' => 'For confirm and skip: the step\'s key.'),
					'features' => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'For choose-features.'),
				),
				'required'    => array('action'),
				'scope'       => $scope(ConfigboxApiTokenHelper::AREA_SETTINGS, ConfigboxApiTokenHelper::LEVEL_MANAGE),
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
				'run'         => array(__CLASS__, 'runChangeSetupStep'),
			),

			'cbx_get_customer_fields' => array(
				'description' => 'Which fields of a customer (name, company, address lines, phone, VAT number ...) each form shows and requires: checkout, quote request ("quotation"), saving an order ("saveorder") and the customer\'s profile.',
				'parameters'  => array(),
				'required'    => array(),
				'scope'       => $scope(ConfigboxApiTokenHelper::AREA_SETTINGS, ConfigboxApiTokenHelper::LEVEL_VIEW),
				'annotations' => $read,
				'run'         => array(__CLASS__, 'runGetCustomerFields'),
			),

			'cbx_set_customer_fields' => array(
				'description' => 'Changes which customer fields the forms show and require. Send only the fields and switches to change, e.g. {"billingphone": {"show_checkout": true, "require_checkout": true}}; everything else stays. A required field is always shown. The field names are those cbx_get_customer_fields lists.',
				'parameters'  => array(
					'fields' => array('type' => 'object', 'description' => 'Field name => switches: show_checkout, require_checkout, show_quotation, require_quotation, show_saveorder, require_saveorder, show_profile, require_profile (true/false).'),
				),
				'required'    => array('fields'),
				'scope'       => $scope(ConfigboxApiTokenHelper::AREA_SETTINGS, ConfigboxApiTokenHelper::LEVEL_MANAGE),
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
				'run'         => array(__CLASS__, 'runSetCustomerFields'),
			),

			'cbx_list_customer_webhooks' => array(
				'description' => 'The webhooks customers and sales partner people set up for themselves: whose, where they send, for which events, on or paused (and by whom), and how their deliveries went. The store watches them; their owners make and change them.',
				'parameters'  => array(
					'id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'One webhook, with its recent deliveries.'),
				),
				'required'    => array(),
				'scope'       => $scope(ConfigboxApiTokenHelper::AREA_CUSTOMERS, ConfigboxApiTokenHelper::LEVEL_VIEW),
				'annotations' => $read,
				'run'         => array(__CLASS__, 'runListCustomerWebhooks'),
			),

			'cbx_change_customer_webhook' => array(
				'description' => 'Pause a customer\'s webhook (the store\'s pause: its owner cannot switch it on again), switch it on again, or delete it with its delivery log. Deleting cannot be undone and the owner is not asked - get the administrator\'s yes first.',
				'parameters'  => array(
					'id'     => array('type' => 'integer', 'minimum' => 1),
					'action' => array('type' => 'string', 'enum' => array('pause', 'resume', 'delete')),
				),
				'required'    => array('id', 'action'),
				'scope'       => $scope(ConfigboxApiTokenHelper::AREA_CUSTOMERS, ConfigboxApiTokenHelper::LEVEL_MANAGE),
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false),
				'run'         => array(__CLASS__, 'runChangeCustomerWebhook'),
			),

			'cbx_run_part_source' => array(
				'description' => 'A part source (entity "part-source": an ERP, a feed, a drop folder): "test" asks whether it answers with its settings; "sync" imports its parts now - "full" reads everything, "incremental" only what changed. The import updates the parts catalogue the materials lists use; the run is recorded (entity "part-sync-run").',
				'parameters'  => array(
					'id'     => array('type' => 'integer', 'minimum' => 1),
					'action' => array('type' => 'string', 'enum' => array('test', 'sync')),
					'mode'   => array('type' => 'string', 'enum' => array('full', 'incremental'), 'description' => 'For "sync". Default full.'),
				),
				'required'    => array('id', 'action'),
				'scope'       => $scope(ConfigboxApiTokenHelper::AREA_MATERIALS, ConfigboxApiTokenHelper::LEVEL_MANAGE),
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true),
				'run'         => array(__CLASS__, 'runPartSource'),
			),

		);
	}

	// ------------------------------------------------------------------------------------------------

	/**
	 * In the back-office panel: never more than the administrator at it may do by hand. The screen
	 * behind the tool has to be one they may open (customers' webhooks and the setup assistant need
	 * the settings permission). MCP keys have no acting person; their scope is the gate.
	 *
	 * @param string $controller
	 * @param string $what       For the refusal
	 * @throws Exception
	 */
	protected static function assertMayOpen($controller, $what) {
		if (ConfigboxMcpBackOfficeHelper::forCurrentUser() && !ConfigboxBackOfficePermissions::mayOpenController($controller)) {
			throw new Exception('You may not open '.$what.' in the back office, so I cannot work on it for you either.');
		}
	}

	/**
	 * What cbx_get_store_health needs: system:view. In the back office's assistant, changing the store's settings is
	 * enough too - whoever may change the legal and tax switches gets the figures to decide them by, and only those
	 * (runStoreHealth()). An API key needs system:view as before.
	 *
	 * @return string|string[] Several mean any of them
	 */
	protected static function getStoreHealthScope() {

		$systemRead = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SYSTEM, ConfigboxApiTokenHelper::LEVEL_VIEW);

		if (!ConfigboxMcpBackOfficeHelper::forCurrentUser()) {
			return $systemRead;
		}

		return array($systemRead, ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SETTINGS, ConfigboxApiTokenHelper::LEVEL_MANAGE));

	}

	/**
	 * @param array $args
	 * @return array Everything the dashboard warns about; without system:view the law and tax figures alone
	 */
	public static function runStoreHealth(array $args) {

		if (!ConfigboxMcpHelper::hasGrant(ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SYSTEM, ConfigboxApiTokenHelper::LEVEL_VIEW))) {
			return array(
				'legalAndTax' => self::getLegalAndTaxFacts(),
				'leftOut'     => 'The dashboard\'s warnings, the setup checklist and the scheduled jobs belong to the area System, and they were left out. The back-office assistant never gets that area; somebody else needs the right to view System. The person can see them on the dashboard.',
			);
		}

		$items = ConfigboxStoreHealth::getItems();

		$steps = array();
		$mayOpenSetup = !ConfigboxMcpBackOfficeHelper::forCurrentUser() || ConfigboxBackOfficePermissions::mayOpenController('adminsetupassistant');
		$entities = array('ConfigboxModelConfig' => 'settings', 'ConfigboxModelShopData' => 'store');

		foreach (($mayOpenSetup ? ConfigboxSetupAssistant::getStepsForStore() : array()) as $key => $step) {
			$state = ConfigboxSetupAssistant::getStepState($key);
			$open = array();
			foreach ($state['items'] as $item) {
				$open[] = array_filter(array(
					'key'     => isset($item['key']) ? (string) $item['key'] : '',
					'title'   => strip_tags((string) $item['title']),
					'problem' => strip_tags((string) $item['problem']),
				), 'strlen');
			}
			$entry = array(
				'step'   => $key,
				'type'   => (string) $step['type'],
				'title'  => (string) $step['title'],
				'state'  => $state['state'],
				'label'  => ConfigboxSetupAssistant::getStateLabel($state['state']),
				'open'   => $open,
				'link'   => ConfigboxApprovals::getBackOfficeUrl('index.php?option=com_configbox&controller=adminsetupassistant&step='.urlencode($key)),
			);
			if ($step['type'] === 'fields' && !empty($step['fields'])) {
				$entry['settings'] = array(
					'entity' => isset($entities[$step['model']]) ? $entities[$step['model']] : '',
					'id'     => (int) $step['recordId'],
					'fields' => array_values($step['fields']),
				);
			}
			if (!empty($step['roles'])) {
				$entry['roles'] = 'This step also names people for roles (who decides requests, who prices quotes) - that is done on its screen.';
			}
			if ($step['task'] !== '') {
				$entry['action'] = (string) $step['taskLabel'];
			}
			$steps[] = $entry;
		}

		$jobs = array();

		foreach (ConfigboxSetupAssistant::getJobs() as $job) {
			$jobs[] = array(
				'job'     => (string) $job['key'],
				'name'    => (string) $job['name'],
				'state'   => (string) $job['state'],
				'warning' => (bool) $job['warning'],
				'text'    => strip_tags((string) $job['text']),
			);
		}

		return array(
			'warnings'  => $items,
			'counts'    => (object) array_count_values(array_column(array_filter($items, function ($item) { return !$item['ignored']; }), 'source')),
			'setup'     => array(
				'features'  => ConfigboxSetupAssistant::getChosenFeatures(),
				'available' => array_keys(ConfigboxSetupAssistant::getFeatures()),
				'steps'     => $steps,
			),
			'jobs'      => $jobs,
			'legalAndTax' => self::getLegalAndTaxFacts(),
			'dashboard' => ConfigboxApprovals::getBackOfficeUrl('index.php?option=com_configbox&controller=admindashboard'),
			'howToFix'  => 'Each warning carries its fix. Kind "here": cbx_fix_store_issue. Kind "tool": the tool and arguments named. Kind "setting": the entity tools, and cbx_backoffice_link to point the administrator at it. Host, server and developer items: say who can and exactly what - you cannot change them.',
		);
	}

	/**
	 * The figures an assistant answers a law or tax question with (briefing "LAW AND TAX"): the store's country and its
	 * answers to the setup assistant's country step, the legal and tax switches (on, required by law), the One-Stop
	 * Shop threshold, and this year's checkout orders by kind of buyer.
	 *
	 * @return array
	 */
	protected static function getLegalAndTaxFacts() {

		$settings = CbSettings::getInstance();
		$facts = ConfigboxComplianceGate::getSwitchesForAgent();
		$facts['buyerTypes'] = (string) $settings->get('buyer_types', '');
		$facts['deliveryAreas'] = (string) $settings->get('delivery_areas', '');

		if (ConfigboxTaxReport::isOffered() && ConfigboxTaxTreatment::isEuCountry($facts['country'])) {
			$status = ConfigboxOss::thresholdStatus();
			$facts['ossThreshold'] = array(
				'year'          => (int) $status->year,
				'thisYearEur'   => (float) $status->current,
				'lastYearEur'   => (float) $status->previous,
				'thresholdEur'  => (float) $status->threshold,
				'exceeded'      => (bool) $status->exceeded,
				'mode'          => ConfigboxOss::getMode(),
				'what'          => 'Net sales to consumers in other EU countries, in EUR. Past the threshold in this or last year, the customer\'s country\'s VAT applies.',
			);
		}

		$facts['ordersThisYear'] = self::countOrdersByBuyer();
		$facts['guide'] = 'guide/legal-and-tax/README.md';
		$facts['howToChange'] = 'A switch changes with cbx_update_entity (entity settings, id 1) and confirm_compliance_change: true - only after the administrator\'s explicit yes, and never off where requiredByLaw is true: link the switch instead.';

		return $facts;

	}

	/**
	 * This calendar year's checkout orders, as consumers' and businesses' - the same test as the withdrawal button
	 * (ConfigboxWithdrawal::isConsumerOrder()). The newest 2,000 at most, so a big store's health call stays quick.
	 *
	 * @return array{consumer: int, business: int, counted: int, capped: bool}
	 */
	protected static function countOrdersByBuyer() {

		$counts = array('consumer' => 0, 'business' => 0, 'counted' => 0, 'capped' => false);

		if (!ConfigboxUpdateHelper::tableExists('#__cbx_order')) {
			return $counts;
		}

		$limit = 2000;
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `created_at` >= :from AND `status` <> 'cancelled' ORDER BY `id` DESC LIMIT ".($limit + 1),
			array('from' => gmdate('Y').'-01-01 00:00:00'));
		$orders = (array) $db->loadObjectList();

		if (count($orders) > $limit) {
			$orders = array_slice($orders, 0, $limit);
			$counts['capped'] = true;
		}

		foreach ($orders as $order) {
			$counts[ConfigboxWithdrawal::isConsumerOrder($order) ? 'consumer' : 'business']++;
		}

		$counts['counted'] = count($orders);

		return $counts;

	}

	/**
	 * @param array $args
	 * @return array
	 * @throws Exception
	 */
	public static function runFixStoreIssue(array $args) {
		return ConfigboxStoreHealth::act(
			isset($args['key']) ? (string) $args['key'] : '',
			isset($args['action']) ? (string) $args['action'] : '',
			(isset($args['arguments']) && is_array($args['arguments'])) ? $args['arguments'] : array()
		);
	}

	/**
	 * @param array $args
	 * @return array
	 * @throws Exception
	 */
	public static function runChangeSetupStep(array $args) {

		if (ConfigboxMcpBackOfficeHelper::forCurrentUser() && !ConfigboxBackOfficePermissions::canEditSettings()) {
			throw new Exception(KText::_('SETUP_CHECK_NOT_PERMITTED', 'Only somebody who may change the settings can do this.'));
		}

		$action = isset($args['action']) ? (string) $args['action'] : '';
		$stepKey = isset($args['step']) ? (string) $args['step'] : '';

		switch ($action) {

			case 'choose-features':
				$wanted = isset($args['features']) ? (array) $args['features'] : array();
				$unknown = array_diff(array_map('strval', $wanted), array_keys(ConfigboxSetupAssistant::getFeatures()));
				if ($unknown) {
					throw new KenedoValidationException('Unknown features: '.implode(', ', $unknown).'. They are: '.implode(', ', array_keys(ConfigboxSetupAssistant::getFeatures())).'.');
				}
				$features = ConfigboxSetupAssistant::chooseFeatures($wanted);
				ConfigboxSetupAssistant::markDone('features');
				return array('action' => $action, 'features' => $features, 'steps' => array_keys(ConfigboxSetupAssistant::getStepsForStore()));

			case 'confirm':
			case 'skip':
				$steps = ConfigboxSetupAssistant::getStepsForStore();
				// Keys of earlier versions (groups, approvals ...) name the step that took them in.
				$stepKey = ConfigboxSetupAssistant::resolveKey($stepKey);
				if (!isset($steps[$stepKey])) {
					throw new KenedoValidationException('There is no step "'.$stepKey.'" for this store. Its steps: '.implode(', ', array_keys($steps)).'.');
				}
				if ($action === 'skip' && !empty($steps[$stepKey]['required'])) {
					throw new KenedoValidationException('The step "'.$stepKey.'" is required: the store cannot sell without it, so it cannot be set up later.');
				}
				if ($action === 'confirm') {
					ConfigboxSetupAssistant::markDone($stepKey);
				}
				else {
					ConfigboxSetupAssistant::markSkipped($stepKey);
				}
				$state = ConfigboxSetupAssistant::getStepState($stepKey);
				return array(
					'action' => $action,
					'step'   => $stepKey,
					'state'  => $state['state'],
					'label'  => ConfigboxSetupAssistant::getStateLabel($state['state']),
					'open'   => array_map(function ($item) { return strip_tags((string) $item['title']); }, $state['items']),
				);

			case 'finish':
				ConfigboxSetupAssistant::markFinished();
				return array('action' => $action);
		}

		throw new KenedoValidationException('action is "choose-features", "confirm", "skip" or "finish".');
	}

	/**
	 * @return array
	 */
	public static function runGetCustomerFields(array $args) {
		return array('fields' => self::readCustomerFields(), 'forms' => self::FIELD_FORMS);
	}

	/**
	 * @param array $args
	 * @return array
	 * @throws KenedoValidationException
	 */
	public static function runSetCustomerFields(array $args) {

		self::assertMayOpen('adminuserfields', 'the customer fields');

		$changes = (isset($args['fields']) && is_array($args['fields'])) ? $args['fields'] : array();

		if (!$changes) {
			throw new KenedoValidationException('Name the fields to change: {"field_name": {"show_checkout": true, ...}}.');
		}

		$current = self::readCustomerFields();
		$switches = array();

		foreach (self::FIELD_FORMS as $form) {
			$switches[] = 'show_'.$form;
			$switches[] = 'require_'.$form;
		}

		foreach ($changes as $name => $change) {

			if (!isset($current[$name])) {
				throw new KenedoValidationException('There is no customer field "'.$name.'". cbx_get_customer_fields lists them.');
			}

			if (!is_array($change)) {
				throw new KenedoValidationException('"'.$name.'" takes an object of switches, e.g. {"show_checkout": true}.');
			}

			foreach ($change as $switch => $on) {

				if (!in_array($switch, $switches, true)) {
					throw new KenedoValidationException('"'.$switch.'" is not a switch. They are: '.implode(', ', $switches).'.');
				}

				$current[$name][$switch] = (bool) $on;

				// Required means shown, and hidden means not required.
				$form = substr($switch, strpos($switch, '_') + 1);
				if ($on && strpos($switch, 'require_') === 0) {
					$current[$name]['show_'.$form] = true;
				}
				if (!$on && strpos($switch, 'show_') === 0) {
					$current[$name]['require_'.$form] = false;
				}
			}
		}

		$cells = array();

		foreach ($current as $name => $values) {
			$row = array('field_name' => $name);
			foreach ($switches as $switch) {
				$row[$switch] = $values[$switch] ? 1 : 0;
			}
			$cells[] = $row;
		}

		$data = new stdClass();
		$data->tableCells = $cells;

		// The screen's own save path (KenedoController::store() runs the same pipeline): prepare, validate,
		// store, and the cache purge the screen's save does.
		$model = KenedoModel::getModel('ConfigboxModelUserFields');
		ConfigboxEntityApiHelper::runStorePipeline($model, $data);
		$model->forgetRecords();

		$after = self::readCustomerFields();

		return array('fields' => array_intersect_key($after, $changes), 'changed' => array_keys($changes));
	}

	/**
	 * @return array[] field name => switches
	 */
	protected static function readCustomerFields() {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_user_field_definitions` ORDER BY `id`");
		$rows = (array) $db->loadObjectList();
		$out = array();

		foreach ($rows as $row) {
			$fields = array();
			foreach (self::FIELD_FORMS as $form) {
				$fields['show_'.$form] = ((string) $row->{'show_'.$form} === '1');
				$fields['require_'.$form] = ((string) $row->{'require_'.$form} === '1');
			}
			$out[(string) $row->field_name] = $fields;
		}

		return $out;
	}

	/**
	 * @param array $args
	 * @return array
	 * @throws Exception
	 */
	public static function runListCustomerWebhooks(array $args) {

		self::assertMayOpen('admincustomerwebhooks', 'the customers\' webhooks');

		if (!empty($args['id'])) {
			$row = ConfigboxCustomerWebhooks::getOne((int) $args['id']);
			if (!$row) {
				throw new Exception('There is no customer webhook '.(int) $args['id'].'.');
			}
			return array('webhook' => ConfigboxCustomerWebhooks::represent($row, true));
		}

		$out = array();

		foreach ((array) ConfigboxCustomerWebhooks::getAll() as $row) {
			$out[] = ConfigboxCustomerWebhooks::represent($row);
		}

		return array(
			'switchedOn' => ConfigboxCustomerWebhooks::isEnabled(),
			'total'      => count($out),
			'webhooks'   => $out,
			'screen'     => ConfigboxApprovals::getBackOfficeUrl('index.php?option=com_configbox&controller=admincustomerwebhooks'),
		);
	}

	/**
	 * @param array $args
	 * @return array
	 * @throws Exception
	 */
	public static function runChangeCustomerWebhook(array $args) {

		self::assertMayOpen('admincustomerwebhooks', 'the customers\' webhooks');

		$id = isset($args['id']) ? (int) $args['id'] : 0;
		$action = isset($args['action']) ? (string) $args['action'] : '';

		switch ($action) {
			case 'pause':
				$done = ConfigboxCustomerWebhooks::setActiveByStore($id, false);
				break;
			case 'resume':
				$done = ConfigboxCustomerWebhooks::setActiveByStore($id, true);
				break;
			case 'delete':
				$done = ConfigboxCustomerWebhooks::delete($id);
				break;
			default:
				throw new KenedoValidationException('action is "pause", "resume" or "delete".');
		}

		if (!$done) {
			throw new Exception('There is no customer webhook '.$id.'.');
		}

		$row = ConfigboxCustomerWebhooks::getOne($id);

		return array('id' => $id, 'action' => $action, 'webhook' => $row ? ConfigboxCustomerWebhooks::represent($row) : null);
	}

	/**
	 * @param array $args
	 * @return array
	 * @throws Exception
	 */
	public static function runPartSource(array $args) {

		self::assertMayOpen('adminpartsources', 'the part sources');

		$id = isset($args['id']) ? (int) $args['id'] : 0;
		$action = isset($args['action']) ? (string) $args['action'] : '';
		$source = KenedoModel::getModel('ConfigboxModelPartSources')->getRecord($id);

		if (!$source) {
			throw new Exception('There is no part source '.$id.'.');
		}

		if ($action === 'test') {

			$adapter = ConfigboxPartSourceRegistry::getSource((string) $source->source_key);
			$settings = ConfigboxProviderSettings::readBlob((string) $source->settings);
			$problem = $adapter->getConfigurationProblem($settings);

			if ($problem !== '') {
				return array('id' => $id, 'action' => 'test', 'answers' => false, 'message' => $problem);
			}

			try {
				$verdict = $adapter->testConnection($settings);
			}
			catch (Throwable $e) {
				return array('id' => $id, 'action' => 'test', 'answers' => false, 'message' => 'The source could not be reached - '.$e->getMessage());
			}

			return array('id' => $id, 'action' => 'test', 'answers' => true, 'message' => (string) $verdict);
		}

		if ($action !== 'sync') {
			throw new KenedoValidationException('action is "test" or "sync".');
		}

		$mode = (isset($args['mode']) && $args['mode'] === 'incremental') ? ConfigboxPartSyncHelper::MODE_INCREMENTAL : ConfigboxPartSyncHelper::MODE_FULL;

		@set_time_limit(0);
		$run = ConfigboxPartSyncHelper::run($id, $mode);

		return array(
			'id'      => $id,
			'action'  => 'sync',
			'status'  => (string) $run['status'],
			'run'     => isset($run['id']) ? (int) $run['id'] : 0,
			'message' => (string) $run['message'],
		);
	}

}
