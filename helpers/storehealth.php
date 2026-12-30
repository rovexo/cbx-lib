<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Everything the back-office dashboard warns about, in one list with stable keys, each with what
 * fixes it - and the fixes that can be made from inside the back office, made here.
 *
 * WHERE THE ITEMS COME FROM. The dashboard has four sources, and this reads all of them:
 *
 *   critical   ConfigboxModelDashboard::getCriticalIssues()  - the server, the licence key, the
 *              store's country, a failed upgrade, folders
 *   warning    ConfigboxModelDashboard::getIssues()          - URL rewriting, the character set,
 *              materials lists, part sources, scheduled jobs, PHP settings
 *   setup      ConfigboxSetupChecks::getItems()              - the setup checklist (ignorable)
 *   licence    ConfigboxLicense::getNotices()                - the licence's state
 *   tip        ConfigboxModelDashboard::getPerformanceTips() - database and cache tuning
 *
 * WHAT A FIX IS. Each item's `fix` says how it is fixed, by `kind`:
 *
 *   here       fix() makes it right now (create a missing folder, create the missing groups or menu
 *              items, dismiss a handled notice, check the licence again ...)
 *   tool       another tool does it - `tool` and `arguments` name the call
 *   setting    a setting or a record: the entity tools change it, `linkWith` points the admin at it
 *   host       a setting of the website (Joomla's global configuration), not of ConfigBox
 *   server     the web server or the hosting: only `who` can do it; the item says exactly what
 *   developer  a file of this site's customization
 *
 * Every fix() answers with the item as it is AFTER the fix - `resolved` true, or the item still
 * there and why - so nobody has to trust that a click worked.
 *
 * THE SAME RULES AS THE SCREEN. The dashboard lets whoever may change the settings act on these
 * (admindashboard::mayActOnSetupChecks()); in the back-office panel the same is asked here
 * (mayAct()), and creating user groups stays a Super User's. Over an API key the key's scope is
 * the gate (cbx_fix_store_issue needs system:manage).
 *
 * @see ConfigboxMcpStoreSetupHelper::runStoreHealth(), ::runFixStoreIssue()
 */
class ConfigboxStoreHealth {

	const SOURCE_CRITICAL = 'critical';
	const SOURCE_WARNING = 'warning';
	const SOURCE_SETUP = 'setup';
	const SOURCE_LICENCE = 'licence';
	const SOURCE_TIP = 'tip';

	/** Dashboard items fixed from inside: key => what fix() does. */
	const HERE = array(
		'log-folder-missing'  => 'Creates the log folder at the configured path.',
		'tmp-folder-missing'  => 'Creates the temp folder at the configured path.',
		'folder-structure'    => 'Removes the notice - only once the folders it lists were moved by hand.',
		'platform-groups'     => 'Creates the missing user groups and puts the regional sales managers\' logins into theirs (a Super User\'s).',
		'menu-items'          => 'Creates the missing menu items in the main menu of each language.',
		'partner-order-pricing' => 'Switches the flagged sales partners to automatic pricing, so they can order (arguments.ids: which; default all that can be).',
		'groups-backfill'     => 'Puts the listed accounts into a website group (arguments: ids, website_group_id, customer_group_id optional).',
		'licence'             => 'Checks the licence with the licence server now.',
		'private-folders'     => 'Asks the website again whether the private folders can be opened from the web (the web server\'s rule is the real fix).',
	);

	/**
	 * @return array[] Every item the dashboard shows, ignored setup items included (each flagged).
	 *                 Each: key, source, level, title, problem, solution, who, details (label/text
	 *                 pairs), link, ignored, fix (kind, ...)
	 */
	public static function getItems() {

		/** @var ConfigboxModelDashboard $dashboard */
		$dashboard = KenedoModel::getModel('ConfigboxModelDashboard');
		$items = array();

		foreach (array(self::SOURCE_CRITICAL => $dashboard->getCriticalIssues(), self::SOURCE_WARNING => $dashboard->getIssues(), self::SOURCE_TIP => $dashboard->getPerformanceTips()) as $source => $issues) {
			foreach ((array) $issues as $issue) {
				$items[] = self::fromDashboard($issue, $source);
			}
		}

		foreach (ConfigboxSetupChecks::getItems() as $check) {
			$items[] = self::fromSetupCheck($check);
		}

		foreach ((array) ConfigboxLicense::getNotices('dashboard') as $notice) {
			$items[] = array(
				'key'      => 'licence-'.$notice['key'],
				'source'   => self::SOURCE_LICENCE,
				'level'    => (string) $notice['level'],
				'title'    => self::plain($notice['title']),
				'problem'  => self::plain($notice['text']),
				'solution' => '',
				'who'      => '',
				'details'  => array(),
				'link'     => '',
				'ignored'  => false,
				'fix'      => array('kind' => 'here', 'does' => self::HERE['licence']),
			);
		}

		return $items;
	}

	/**
	 * @param string $key
	 * @return array|null The item with that key as it is now, null when the dashboard does not show it
	 */
	public static function getItem($key) {
		foreach (self::getItems() as $item) {
			if ($item['key'] === $key) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Makes a "here" fix, ignores or un-ignores a setup item, or runs a scheduled job once.
	 *
	 * @param string $key    An item's key
	 * @param string $action fix, ignore, unignore, run-job
	 * @param array  $args   What the fix takes (see HERE)
	 * @return array key, action, done (what happened), resolved, item (as it is now, null once resolved)
	 * @throws KenedoValidationException
	 * @throws Exception
	 */
	public static function act($key, $action, array $args = array()) {

		self::assertMayAct();

		$item = self::getItem($key);

		if ($item === null && $action !== 'unignore') {
			throw new KenedoValidationException('The dashboard shows nothing with the key "'.$key.'" - it is in order, or the key is wrong. cbx_get_store_health lists the keys.');
		}

		switch ($action) {

			case 'ignore':
			case 'unignore':
				if (!isset(ConfigboxSetupChecks::CHECKS[$key])) {
					throw new KenedoValidationException('Only the items of the setup checklist can be ignored; "'.$key.'" is not one of them.');
				}
				ConfigboxSetupChecks::setIgnored($key, $action === 'ignore');
				$done = ($action === 'ignore') ? 'Hidden from the dashboard for everybody (behind "Show ignored"). It is not fixed.' : 'Shown on the dashboard again.';
				break;

			case 'run-job':
				$done = self::runJobOnce($key, isset($args['job']) ? (string) $args['job'] : '');
				break;

			case 'fix':
				$done = self::fix($key, $item, $args);
				break;

			default:
				throw new KenedoValidationException('action is "fix", "ignore", "unignore" or "run-job".');
		}

		$after = self::getItem($key);

		return array(
			'key'      => $key,
			'action'   => $action,
			'done'     => $done,
			'resolved' => ($after === null),
			'item'     => $after,
		);
	}

	/**
	 * @param string $key
	 * @param array  $item
	 * @param array  $args
	 * @return string What was done
	 * @throws Exception
	 */
	protected static function fix($key, array $item, array $args) {

		if ($item['fix']['kind'] !== 'here') {
			$how = ($item['fix']['kind'] === 'tool')
				? 'Use '.$item['fix']['tool'].' - '.$item['fix']['does']
				: (isset($item['fix']['does']) ? $item['fix']['does'] : '');
			throw new KenedoValidationException('"'.$key.'" is not fixed from here ('.$item['fix']['kind'].'). '.$how);
		}

		if (strpos($key, 'licence-') === 0) {
			ConfigboxLicense::checkNow('manual');
			return 'Checked the licence with the licence server.';
		}

		switch ($key) {

			case 'log-folder-missing':
			case 'tmp-folder-missing':
				$path = ($key === 'log-folder-missing') ? KenedoPlatform::p()->getLogPath() : KenedoPlatform::p()->getTmpPath();
				if ($path === '' || is_dir($path)) {
					return 'The folder is there already: '.$path;
				}
				if (!@mkdir($path, 0755, true)) {
					throw new Exception('The folder '.$path.' could not be created - the web server may not write to its parent. Whoever runs the server creates it, or the path is changed in the website\'s global configuration.');
				}
				return 'Created '.$path;

			case 'folder-structure':
				$db = KenedoPlatform::getDb();
				$db->setQuery("DELETE FROM `#__cbx_system_vars` WHERE `key` = 'folder_movings'");
				$db->query();
				return 'Removed the notice.';

			case 'platform-groups':
				if (ConfigboxMcpBackOfficeHelper::forCurrentUser() && KenedoPlatform::p()->getBackOfficeAccessLevel(KenedoPlatform::p()->getBackOfficeUserId()) !== 'full') {
					throw new Exception(KText::_('SETUP_CHECK_GROUPS_SUPER_USER', 'Only a Super User can create user groups.'));
				}
				$result = ConfigboxSetupGroups::createMissing();
				if ($result['failed']) {
					throw new Exception(sprintf(KText::_('SETUP_CHECK_GROUPS_FAILED', 'These groups could not be created: %s'), implode(', ', $result['failed'])));
				}
				return 'Created the missing user groups.';

			case 'private-folders':
				$state = ConfigboxPrivateFolders::getOverallState(ConfigboxPrivateFolders::getStatus(true));
				return 'Checked again: '.$state.'.'.($state === ConfigboxPrivateFolders::STATE_PROTECTED ? '' : ' Only a rule of the web server that denies the folders fixes it (help article '.ConfigboxPrivateFolders::ARTICLE.').');

			case 'menu-items':
				$result = ConfigboxSetupMenu::createMissing();
				if ($result['failed']) {
					throw new Exception(sprintf(KText::_('SETUP_CHECK_MENU_FAILED', 'These menu items could not be created: %s'), implode('; ', $result['failed'])));
				}
				return 'Created the missing menu items.';

			case 'partner-order-pricing':
				$ids = !empty($args['ids']) ? array_map('intval', (array) $args['ids']) : array_column(ConfigboxSetupAssistant::getPartnerPricingFixPlan(), 'id');
				$result = ConfigboxSetupAssistant::fixPartnerPricing($ids);
				$skipped = array_map(function ($s) { return $s['name'].': '.$s['reason']; }, $result['skipped']);
				return 'Switched to automatic pricing: '.($result['changed'] ? implode(', ', $result['changed']) : 'none').'.'.($skipped ? ' Left as they are: '.implode('; ', $skipped) : '');

			case 'groups-backfill':
				$ids = isset($args['ids']) ? array_map('strval', (array) $args['ids']) : array();
				$websiteGroupId = isset($args['website_group_id']) ? trim((string) $args['website_group_id']) : '';
				if (!$ids || $websiteGroupId === '') {
					throw new KenedoValidationException('Name the accounts (arguments.ids - the item lists them) and the website group (arguments.website_group_id: '.self::describeChoices(ConfigboxGroupAssignment::getWebsiteGroupChoices()).'). customer_group_id optional: '.self::describeChoices(ConfigboxGroupAssignment::getCustomerGroupChoices()).'.');
				}
				$customerGroupId = isset($args['customer_group_id']) ? (int) $args['customer_group_id'] : 0;
				if ($customerGroupId && !ConfigboxUserHelper::getGroupData($customerGroupId)) {
					throw new KenedoValidationException('There is no customer group '.$customerGroupId.'.');
				}
				$result = ConfigboxSetupAssistant::assignUnplacedAccounts($ids, $websiteGroupId, $customerGroupId);
				if ($result === null) {
					throw new KenedoValidationException('None of these accounts is on the list - they are in a group already.');
				}
				if (!$result['success']) {
					throw new Exception($result['message']);
				}
				return $result['message'].' Still in no group: '.$result['remaining'].'.';
		}

		throw new KenedoValidationException('"'.$key.'" has no fix here.');
	}

	/**
	 * Runs one scheduled job now. A stopgap, not the fix: only runs by the server's scheduler count,
	 * so the warning stays until the scheduler runs the job (ConfigboxScheduledJobsHelper::getStatus()).
	 *
	 * @param string $key
	 * @param string $jobKey
	 * @return string
	 * @throws Exception
	 */
	protected static function runJobOnce($key, $jobKey) {

		if ($key !== 'scheduled-jobs') {
			throw new KenedoValidationException('"run-job" is for the item "scheduled-jobs".');
		}

		if (ConfigboxScheduledJobsHelper::getJob($jobKey) === null) {
			throw new KenedoValidationException('Name the job (arguments.job): '.implode(', ', array_keys(ConfigboxScheduledJobsHelper::getJobs())).'.');
		}

		@set_time_limit(0);
		$result = ConfigboxScheduledJobsHelper::run($jobKey, ConfigboxScheduledJobsHelper::TRIGGER_MANUAL);

		if ($result === null) {
			return 'The job '.$jobKey.' is not needed on this site, so nothing ran.';
		}

		return 'Ran '.$jobKey.' once. The warning stays until the server\'s scheduler runs it - only scheduled runs count.';
	}

	/**
	 * In the panel: whoever may change the settings, as on the dashboard.
	 *
	 * @throws Exception
	 */
	protected static function assertMayAct() {
		if (ConfigboxMcpBackOfficeHelper::forCurrentUser() && !ConfigboxBackOfficePermissions::canEditSettings()) {
			throw new Exception(KText::_('SETUP_CHECK_NOT_PERMITTED', 'Only somebody who may change the settings can do this.'));
		}
	}

	// ------------------------------------------------------------------------------------------------

	/**
	 * @param object $issue  A dashboard issue or tip
	 * @param string $source
	 * @return array
	 */
	protected static function fromDashboard($issue, $source) {

		$key = isset($issue->key) ? (string) $issue->key : 'unkeyed-'.substr(md5((string) $issue->title), 0, 8);

		$details = array();
		if (!empty($issue->problemItems)) {
			foreach ($issue->problemItems as $itemKey => $line) {
				$details[] = array('key' => (string) $itemKey, 'label' => self::plain($line['label']), 'text' => self::plain($line['text']));
			}
		}

		return array(
			'key'      => $key,
			'source'   => $source,
			'level'    => ($source === self::SOURCE_TIP) ? 'tip' : $source,
			'title'    => self::plain($issue->title),
			'problem'  => isset($issue->problem) ? self::plain($issue->problem) : '',
			'solution' => isset($issue->solution) ? self::plain($issue->solution) : '',
			'who'      => isset($issue->access) ? self::plain($issue->access) : '',
			'details'  => $details,
			'link'     => isset($issue->fixLink) ? html_entity_decode((string) $issue->fixLink, ENT_QUOTES) : '',
			'ignored'  => false,
			'fix'      => self::getDashboardFix($key),
		);
	}

	/**
	 * @param object $check A setup checklist item
	 * @return array
	 */
	protected static function fromSetupCheck($check) {

		$details = array();
		foreach ((array) $check->problemItems as $itemKey => $line) {
			$details[] = array('key' => (string) $itemKey, 'label' => self::plain($line['label']), 'text' => self::plain($line['text']));
		}

		$key = (string) $check->key;

		if (isset(self::HERE[$key])) {
			$fix = array('kind' => 'here', 'does' => self::HERE[$key]);
		}
		else {
			$fix = array('kind' => 'setting', 'does' => (string) $check->fixLabel);
		}

		if ($check->step !== '') {
			$fix['setupStep'] = (string) $check->step;
		}

		return array(
			'key'      => $key,
			'source'   => self::SOURCE_SETUP,
			'level'    => (string) $check->level,
			'title'    => self::plain($check->title),
			'problem'  => self::plain($check->problem),
			'solution' => self::plain($check->why),
			'who'      => '',
			'details'  => $details,
			'link'     => (string) $check->fixLink,
			'ignored'  => (bool) $check->ignored,
			'fix'      => $fix,
		);
	}

	/**
	 * @param string $key
	 * @return array kind, does, and per kind tool/arguments, linkWith, path, jobs
	 */
	protected static function getDashboardFix($key) {

		if (isset(self::HERE[$key])) {
			return array('kind' => 'here', 'does' => self::HERE[$key]);
		}

		if (strpos($key, 'language-override-') === 0) {
			return array('kind' => 'developer', 'does' => 'The language override file of this language has a syntax error: whoever made it corrects it (data/customization/language_overrides/'.substr($key, 18).'/overrides.ini).');
		}

		switch ($key) {

			case 'shop-country':
				return array(
					'kind' => 'setting',
					'does' => 'Set the store\'s country.',
					'tool' => 'cbx_update_entity', 'arguments' => array('entity' => 'store', 'id' => 1, 'fields' => array('country_id' => '<a country id: cbx_list_entities entity country>')),
					'linkWith' => array('tool' => 'cbx_backoffice_link', 'arguments' => array('screen' => 'store', 'id' => 1, 'focus' => 'country_id')),
				);

			case 'licence-key':
				return array(
					'kind' => 'setting',
					'does' => 'Enter the licence key the store received. Only the administrator has it - ask, never invent one.',
					'tool' => 'cbx_update_entity', 'arguments' => array('entity' => 'settings', 'id' => 1, 'fields' => array('product_key' => '<the key>')),
					'linkWith' => array('tool' => 'cbx_backoffice_link', 'arguments' => array('screen' => 'settings', 'focus' => 'product_key')),
				);

			case 'upgrade-failure':
				return array(
					'kind' => 'tool',
					'does' => 'Read the upgrade log first (the solution names it). Once its cause is fixed, apply the migrations again with the freeze cleared.',
					'tool' => 'cbx_apply_migrations', 'arguments' => array('clear_failed_flag' => true),
				);

			case 'charset':
				return array('kind' => 'tool', 'does' => 'Converts the tables one at a time; safe to re-run.', 'tool' => 'cbx_convert_charset', 'arguments' => array());

			case 'table-names-mixed':
				return array(
					'kind' => 'tool',
					'does' => 'Applies the migrations again: the script that renames the tables finishes the ones that still have their old name. Safe to re-run.',
					'tool' => 'cbx_apply_migrations', 'arguments' => array('clear_failed_flag' => true),
				);

			case 'table-names-both':
				return array('kind' => 'server', 'does' => 'Tables are in the database under their old and their new name. Which set holds the current data is a decision for whoever administers the database; no tool drops tables.');

			case 'table-names-views':
				return array('kind' => 'server', 'does' => 'Views of the store name renamed tables by their old name. Each has to be made again with the cbx_ names by a database account that may: the upgrade log has the statement for a view the update could not make again, and configbox:migrate --status lists them. No tool changes views.');

			case 'table-names-triggers':
				return array('kind' => 'server', 'does' => 'Triggers of the store name renamed tables by their old name and fail when they fire. Each has to be dropped and made again with the cbx_ names (SHOW CREATE TRIGGER gives the statement). No tool changes triggers.');

			case 'table-names-unlisted':
				return array('kind' => 'developer', 'does' => 'Information only: tables of the store\'s own code keep their names. Whoever maintains the customization may list them in database/table_names.php.');

			case 'materials-lists':
				$ids = ConfigboxBomHelper::isAvailable() ? ConfigboxBomHelper::getProductsInTrouble() : array();
				return array(
					'kind' => 'tool',
					'does' => 'Check each product\'s materials list and read the findings, then fix the rows or accept the new result.',
					'tool' => 'cbx_check_materials', 'arguments' => array('product_id' => $ids ? $ids[0] : 0),
					'products' => $ids,
				);

			case 'part-sources-failed':
				$db = KenedoPlatform::getDb();
				$db->setQuery("SELECT `id` FROM `#__cbx_part_sources` WHERE `is_active` = 1 AND `last_sync_status` = 'failed'");
				$ids = array_map('intval', $db->loadResultList() ?: array());
				return array(
					'kind' => 'tool',
					'does' => 'Test each source\'s connection, fix what it names, and import again.',
					'tool' => 'cbx_run_part_source', 'arguments' => array('id' => $ids ? $ids[0] : 0, 'action' => 'test'),
					'sources' => $ids,
				);

			case 'scheduled-jobs':
				$jobs = array();
				foreach (ConfigboxScheduledJobsHelper::getJobsNeedingAttention() as $jobKey => $job) {
					$jobs[] = array('job' => $jobKey, 'name' => (string) $job['name'], 'state' => (string) $job['state'], 'schedulerLine' => ConfigboxSetupAssistant::getCronLine($jobKey));
				}
				return array(
					'kind' => 'server',
					'does' => 'Add each job\'s line to the server\'s scheduler - whoever runs the server. cbx_fix_store_issue action "run-job" runs one once in the meantime; the warning stays until the scheduler runs it.',
					'jobs' => $jobs,
				);

			case 'url-rewriting':
				return array('kind' => 'host', 'does' => 'Switch on URL rewriting in the website\'s global configuration and make the web server pass requests on - the item\'s link explains both.');

			case 'display-errors':
				return array('kind' => 'host', 'does' => 'Set error reporting to None in the website\'s global configuration (tab Server), or display_errors off in PHP.');

			case 'log-folder-not-writable':
			case 'tmp-folder-not-writable':
			case 'data-not-writable':
				$paths = array('log-folder-not-writable' => KenedoPlatform::p()->getLogPath(), 'tmp-folder-not-writable' => KenedoPlatform::p()->getTmpPath(), 'data-not-writable' => KenedoPlatform::p()->getDirDataStore());
				return array('kind' => 'server', 'does' => 'Make the folder writable for the web server.', 'path' => (string) $paths[$key]);

			case 'confirmation-template':
				return array('kind' => 'developer', 'does' => 'Change attr into prop in the custom order confirmation template, as the solution says.');
		}

		return array('kind' => 'server', 'does' => 'A setting of the server or the hosting - only whoever runs it can change it.');
	}

	/**
	 * @param array $choices id => title, or rows with id and title (website groups)
	 * @return string
	 */
	protected static function describeChoices(array $choices) {
		$out = array();
		foreach ($choices as $id => $choice) {
			if (is_array($choice)) {
				if (isset($choice['available']) && !$choice['available']) {
					continue;
				}
				$out[] = $choice['id'].' = '.$choice['title'];
			}
			else {
				$out[] = $id.' = '.$choice;
			}
		}
		return implode(', ', $out);
	}

	/**
	 * @param mixed $text
	 * @return string
	 */
	protected static function plain($text) {
		return trim(html_entity_decode(strip_tags((string) $text), ENT_QUOTES));
	}

}
