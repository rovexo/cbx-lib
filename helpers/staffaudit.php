<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxStaffAudit - who in the back office looked at, changed, downloaded or anonymised a customer's data.
 *
 * GDPR Art. 5(2) and 32 ask a store to be able to show who had access to personal data. This is the lightweight
 * record of it: one row in #__cbx_staff_audit per back-office action on a customer record (or an order or a
 * quote, which carry the same data). The row names the person in the team and the record by its id only - the log
 * holds no customer data itself, so it can be kept after a customer was anonymised.
 *
 * WHERE IT IS WRITTEN. KenedoController::execute() calls recordTask() for every back-office task, at the one place
 * every task passes (like the permission and licence gates next to it). Which controllers concern customer data,
 * and what kind of record each shows, is declared once in CONTROLLERS; which task counts as what in TASKS. The
 * privacy actions (download, anonymise) write their own rows with record() - they know better what happened.
 *
 * Opening a record and saving it are written BEFORE the task runs, so a save that the form then refuses still shows
 * as an attempt to change - which is what an audit wants to see.
 *
 * Switched off with the setting staff_audit_enabled. Rows older than staff_audit_retention_days are removed by the
 * daily clean-up (0, the default, keeps them).
 *
 * CUSTOMIZATION
 * - onConfigboxGetStaffAuditControllers(&$controllers): add a store's own screens (controller => subject type), or
 *   remove one.
 * - onConfigboxStaffAuditRecord(&$entry): change an entry before it is written; set $entry['skip'] = true to drop it.
 *
 * @see ConfigboxModelStaffaudit the list (admin screen "Staff activity", controller adminstaffaudit)
 * @see docs/customization/com_configbox_privacy_tools.md
 */
class ConfigboxStaffAudit {

	const ACTION_VIEW = 'view';
	const ACTION_EDIT = 'edit';
	const ACTION_DELETE = 'delete';
	const ACTION_EXPORT = 'export';
	const ACTION_ANONYMISE = 'anonymise';
	const ACTION_DOWNLOAD = 'download';

	/** Controllers whose records are customer data => the kind of record (subject_type). */
	const CONTROLLERS = array(
		'admincustomers' => 'customer',
		'parties'        => 'party',
		'companies'      => 'company',
		'adminorders'    => 'order',
		'salesorders'    => 'salesorder',
		'quotes'         => 'quote',
	);

	/** Task => action. Tasks not named here (lists, look-ups, bulk group changes) are not recorded. */
	const TASKS = array(
		'edit'        => self::ACTION_VIEW,
		'apply'       => self::ACTION_EDIT,
		'store'       => self::ACTION_EDIT,
		'update'      => self::ACTION_EDIT,
		'delete'      => self::ACTION_DELETE,
		'remove'      => self::ACTION_DELETE,
		'downloadPdf' => self::ACTION_DOWNLOAD,
	);

	/** @var array|null Memo of getControllers() for the request */
	protected static $controllers = null;

	/**
	 * @return bool
	 */
	public static function isEnabled() {
		return CbSettings::getInstance()->get('staff_audit_enabled', '1') !== '0';
	}

	/**
	 * @return string[] controller => subject type, the store's additions included
	 */
	public static function getControllers() {

		if (self::$controllers === null) {
			$controllers = self::CONTROLLERS;
			KenedoObserver::triggerEvent('onConfigboxGetStaffAuditControllers', array(&$controllers));
			self::$controllers = $controllers;
		}

		return self::$controllers;
	}

	/**
	 * The back-office screen of a logged record: the controller that wrote it (getControllers(), a store's own
	 * included), task edit.
	 *
	 * @param string $subjectType
	 * @param int    $subjectId
	 * @return string URL, '' when the kind has no screen or there is no id
	 */
	public static function getSubjectUrl($subjectType, $subjectId) {
		$controller = array_search((string) $subjectType, self::getControllers(), true);
		if ($controller === false || (int) $subjectId <= 0) {
			return '';
		}
		return KLink::getRoute('index.php?option=com_configbox&controller='.rawurlencode((string) $controller).'&task=edit&id='.(int) $subjectId, false);
	}

	/**
	 * The list's record cell (model staffaudit, `listValue` of subject_type): the kind and the id in one link,
	 * "Customer (Commerce) 837". A store changes it through its property customization of subject_type.
	 *
	 * @param object $record A row of the log
	 * @return string HTML
	 */
	public static function getRecordCellHtml($record) {
		$labels = self::getSubjectLabels();
		$type = (string) $record->subject_type;
		$id = (int) $record->subject_id;
		$text = trim((isset($labels[$type]) ? $labels[$type] : $type).($id ? ' '.$id : ''));
		$url = self::getSubjectUrl($type, $id);
		if ($url === '') {
			return hsc($text);
		}
		return '<a class="cb-staff-audit-record" href="'.hsc($url).'">'.hsc($text).'</a>';
	}

	/**
	 * @return string[] action => label, as the list shows it
	 */
	public static function getActionLabels() {
		return array(
			self::ACTION_VIEW      => KText::_('STAFF_AUDIT_ACTION_VIEW', 'Opened'),
			self::ACTION_EDIT      => KText::_('STAFF_AUDIT_ACTION_EDIT', 'Saved'),
			self::ACTION_DELETE    => KText::_('STAFF_AUDIT_ACTION_DELETE', 'Deleted'),
			self::ACTION_DOWNLOAD  => KText::_('STAFF_AUDIT_ACTION_DOWNLOAD', 'Downloaded a document'),
			self::ACTION_EXPORT    => KText::_('STAFF_AUDIT_ACTION_EXPORT', 'Downloaded all data'),
			self::ACTION_ANONYMISE => KText::_('STAFF_AUDIT_ACTION_ANONYMISE', 'Anonymised'),
		);
	}

	/**
	 * Where an entry came from. A store that records its own surface adds its label through model_property_customization/staffaudit.php (choices of 'surface').
	 * @return string[] surface => label
	 */
	public static function getSurfaceLabels() {
		return array(
			'backoffice'     => KText::_('STAFF_AUDIT_SURFACE_BACKOFFICE', 'Back office'),
			'joomla-privacy' => KText::_('STAFF_AUDIT_SURFACE_JOOMLA_PRIVACY', 'Website privacy requests'),
			'cli'            => KText::_('STAFF_AUDIT_SURFACE_CLI', 'Command line'),
		);
	}

	/**
	 * @return string[] subject type => label
	 */
	public static function getSubjectLabels() {
		$labels = array(
			'customer'   => KText::_('STAFF_AUDIT_SUBJECT_CUSTOMER', 'Customer'),
			'party'      => KText::_('STAFF_AUDIT_SUBJECT_PARTY', 'Customer (Commerce)'),
			'company'    => KText::_('STAFF_AUDIT_SUBJECT_COMPANY', 'Company'),
			'order'      => KText::_('STAFF_AUDIT_SUBJECT_ORDER', 'Order (classic checkout)'),
			'salesorder' => KText::_('STAFF_AUDIT_SUBJECT_SALESORDER', 'Order'),
			'quote'      => KText::_('STAFF_AUDIT_SUBJECT_QUOTE', 'Quote'),
			// Written by the Permissions screen (Access\Staff\RoleChanges)
			'role'       => KText::_('STAFF_AUDIT_SUBJECT_ROLE', 'Role'),
			'staff'      => KText::_('STAFF_AUDIT_SUBJECT_STAFF', 'Roles of a person'),
		);
		foreach (self::getControllers() as $type) {
			if (!isset($labels[$type])) {
				$labels[$type] = $type;
			}
		}
		return $labels;
	}

	/**
	 * Called by KenedoController::execute() for every back-office task: writes a row when the controller concerns
	 * customer data and the task is one that opens, changes or removes a record. Never throws.
	 *
	 * @param string $controllerName
	 * @param string $task
	 */
	public static function recordTask($controllerName, $task) {

		try {

			if (!self::isEnabled()) {
				return;
			}

			$controllers = self::getControllers();

			if (!isset($controllers[$controllerName]) || !isset(self::TASKS[$task])) {
				return;
			}

			$ids = self::getRequestedIds();

			// Opening the form for a new record is no access to anybody's data.
			if (!$ids) {
				return;
			}

			foreach ($ids as $id) {
				self::record(self::TASKS[$task], $controllers[$controllerName], $id, 'backoffice');
			}

		}
		catch (Throwable $e) {
			KLog::log('Staff activity could not be recorded: '.$e->getMessage(), 'error');
		}

	}

	/**
	 * Writes one row. Never throws.
	 *
	 * @param string   $action      One of the ACTION_ constants (or a store's own word)
	 * @param string   $subjectType customer, party, company, order, salesorder, quote or a store's own
	 * @param int|null $subjectId
	 * @param string   $surface     backoffice, cli, privacy-request, ...
	 * @param string   $note        A word on what happened - never customer data
	 */
	public static function record($action, $subjectType, $subjectId, $surface = 'backoffice', $note = '') {

		try {

			if (!self::isEnabled()) {
				return;
			}

			// The team member: the back-office user (on Magento the admin user, not the storefront customer)
			$staffUserId = ConfigboxBackOfficeAccounts::getCurrentUserId();

			$entry = array(
				'created_at'    => gmdate('Y-m-d H:i:s'),
				'staff_user_id' => $staffUserId ?: null,
				'staff_name'    => $staffUserId ? mb_substr(ConfigboxBackOfficeAccounts::getFullName($staffUserId), 0, 190) : null,
				'action'        => mb_substr((string) $action, 0, 24),
				'subject_type'  => mb_substr((string) $subjectType, 0, 24),
				'subject_id'    => ($subjectId !== null) ? (int) $subjectId : null,
				'surface'       => mb_substr((string) $surface, 0, 24),
				'note'          => ($note !== '') ? mb_substr((string) $note, 0, 500) : null,
				'skip'          => false,
			);

			KenedoObserver::triggerEvent('onConfigboxStaffAuditRecord', array(&$entry));

			if (!empty($entry['skip'])) {
				return;
			}

			unset($entry['skip']);

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("INSERT INTO `#__cbx_staff_audit` (`created_at`, `staff_user_id`, `staff_name`, `action`, `subject_type`, `subject_id`, `surface`, `note`)
				VALUES (:created_at, :staff_user_id, :staff_name, :action, :subject_type, :subject_id, :surface, :note)", $entry);
			$db->query();

		}
		catch (Throwable $e) {
			KLog::log('Staff activity could not be recorded: '.$e->getMessage(), 'error');
		}

	}

	/**
	 * Removes rows older than the setting says. Called by the daily clean-up; does nothing while the setting is 0.
	 *
	 * @return int rows removed
	 */
	public static function prune() {

		$days = (int) CbSettings::getInstance()->get('staff_audit_retention_days', 0);

		if ($days <= 0 || ConfigboxUpdateHelper::tableExists('#__cbx_staff_audit') == false) {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("DELETE FROM `#__cbx_staff_audit` WHERE `created_at` < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ".$days." DAY)");
		$db->query();

		return (int) $db->getAffectedRows();
	}

	/**
	 * @return int[] The record ids the request names (id, or the cid[] of a list action)
	 */
	protected static function getRequestedIds() {

		$ids = array();

		$id = KRequest::getInt('id', 0);
		if ($id) {
			$ids[] = $id;
		}

		$cid = KRequest::getVar('cid', array());
		if (is_array($cid)) {
			foreach ($cid as $value) {
				if ((int) $value) {
					$ids[] = (int) $value;
				}
			}
		}
		elseif ((int) $cid) {
			$ids[] = (int) $cid;
		}

		$ids = array_merge($ids, self::getExtraIds());

		return array_values(array_unique($ids));
	}

	/**
	 * The ids some screens pass under another name (a customer's id on the customer screen's own tasks).
	 *
	 * @return int[]
	 */
	protected static function getExtraIds() {
		$ids = array();
		foreach (array('customer_id', 'order_id', 'quote_id') as $name) {
			$value = KRequest::getInt($name, 0);
			if ($value) {
				$ids[] = $value;
			}
		}
		return $ids;
	}

}
