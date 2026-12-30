<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use CbSettings;
use ConfigboxStaffAudit;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Mvc\ViewTools as KenedoViewHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Models\StaffAuditModel as ConfigboxModelStaffaudit;
use Rovexo\CbxCore\Store\Views\Admin\StaffAuditView as ConfigboxViewAdminstaffaudit;

use function is_array;
use function trim;

/**
 * "Staff activity": who in the back office opened, changed, downloaded or anonymised customer data (ConfigboxStaffAudit).
 * Parts: default (the list), notice (recording off, in the list's card under its title), filters (the panel behind the
 * Filters button: who, what, record, record ID, from, to), listempty (in place of the table without entries), listfooter
 * (showing x–y of z, and how long entries are kept). JS: configbox/staffAuditList (the panel's pickers and busy state).
 */
#[LegacyName('ConfigboxViewAdminstaffaudit')]
class StaffAuditView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminstaffaudit';

	public $component = 'com_configbox';
	public $controllerName = 'adminstaffaudit';

	/**
	 * @return ConfigboxModelStaffaudit
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelStaffaudit');
	}

	/** @var bool Whether the store records staff activity (Settings > Data protection) - part 'notice' */
	public $recordingEnabled = true;

	/** @var int The entries in the log, unfiltered - part 'notice' says so when there are none */
	public $entryCount = 0;

	/** @var string The Data protection settings, where recording is switched on */
	public $urlSettings = '';

	/** @var int How many days entries are kept, 0 for good (Settings > Data protection) - part 'listfooter' */
	public $retentionDays = 0;

	/** The session key the filter panel's values live under (they outlast paging and sorting) */
	const FILTER_SESSION_KEY = 'cbx_staff_audit_list_filters';

	/** @var array The filter panel's values (ConfigboxModelStaffaudit::cleanListFilters()) - part 'filters' */
	public $auditFilters = array();

	/** @var int How many of them are set */
	public $activeFilterCount = 0;

	/** @var array The panel's choices: who (user id => name), action, subject (value => label) - part 'filters' */
	public $filterChoices = array('who' => array(), 'action' => array(), 'subject' => array());

	/** @var string The list's own address, for the panel's form */
	public $urlList = '';

	/** @var string The list's address with every filter lifted */
	public $urlReset = '';

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/staffAuditList::initOnce';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/staffAuditList::initEach';
		return $calls;
	}

	/**
	 * Without entries and without filters the empty state (part 'listempty') stands in place of the table.
	 * @param bool $isFiltered
	 * @return bool
	 */
	function hideListTableWhenEmpty($isFiltered) {
		return !$isFiltered;
	}

	function getPageTitle() {
		return KText::_('STAFF_AUDIT_TITLE', 'Staff activity');
	}

	/**
	 * The filter panel: `sa[...]` with `sa_apply` sets it, `sa_reset` clears it; otherwise the values stay from before,
	 * so the list's own reloads (paging, sorting) keep them.
	 */
	protected function prepareTemplateVarsList() {

		if (KRequest::getInt('sa_reset', 0) || KRequest::getInt('sa_apply', 0)) {
			KenedoViewHelper::setState($this->getListInstanceKey().'.listing_start', 0);
		}
		if (KRequest::getInt('sa_reset', 0)) {
			KSession::delete(self::FILTER_SESSION_KEY, 'com_configbox');
		}
		elseif (KRequest::getInt('sa_apply', 0)) {
			KSession::set(self::FILTER_SESSION_KEY, ConfigboxModelStaffaudit::cleanListFilters((array) KRequest::getArray('sa', array())), 'com_configbox');
		}

		$stored = KSession::get(self::FILTER_SESSION_KEY, array(), 'com_configbox');
		$this->auditFilters = ConfigboxModelStaffaudit::cleanListFilters(is_array($stored) ? $stored : array());
		$this->activeFilterCount = ConfigboxModelStaffaudit::countActiveListFilters($this->auditFilters);

		$this->urlList = KLink::getRoute('index.php?option=com_configbox&controller=adminstaffaudit', false);
		$this->urlReset = KLink::getRoute('index.php?option=com_configbox&controller=adminstaffaudit&sa_reset=1', false);
		$this->listFilterResetUrl = $this->activeFilterCount ? $this->urlReset : '';

		// Only this list's reads are filtered - opening an entry never is.
		ConfigboxModelStaffaudit::$listFilters = $this->activeFilterCount ? $this->auditFilters : null;
		try {
			parent::prepareTemplateVarsList();
		}
		finally {
			ConfigboxModelStaffaudit::$listFilters = null;
		}

		$this->filterChoices = $this->getFilterChoices();

		// Folds behind the list's Filters button (default-table.php); open while a filter is in use
		$this->listFiltersHtml = $this->getViewOutput('filters');
		$this->listFiltersInUse = ($this->activeFilterCount > 0);
	}

	/**
	 * The panel's choices, from the properties as the store has them (model_property_customization/staffaudit.php can
	 * add an action or a kind of record of its own).
	 *
	 * @return array who, action, subject: value => label
	 */
	protected function getFilterChoices() {
		$properties = $this->getDefaultModel()->getProperties();
		$choices = function($name) use ($properties) {
			return isset($properties[$name]) ? (array) $properties[$name]->getPropertyDefinition('choices') : array();
		};
		return array(
			'who' => ConfigboxModelStaffaudit::getStaffChoices(),
			'action' => $choices('action'),
			'subject' => $choices('subject_type'),
		);
	}

	function prepareTemplateVars() {
		parent::prepareTemplateVars();
		$this->recordingEnabled = ConfigboxStaffAudit::isEnabled();
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_staff_audit`");
		$this->entryCount = (int) $db->loadResult();
		$this->retentionDays = (int) CbSettings::getInstance()->get('staff_audit_retention_days');
		$this->urlSettings = KLink::getRoute('index.php?option=com_configbox&controller=adminconfig&open=privacy_start', false);
		// Inside the list's card, under the title (board AdminStaff) - also after a filter re-renders the list
		$notice = $this->getListPartHtml('notice');
		$this->contentAfterTitle = trim((string) $notice);
	}

}
