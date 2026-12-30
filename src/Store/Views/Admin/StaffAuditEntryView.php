<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Models\StaffAuditModel as ConfigboxModelStaffaudit;
use Rovexo\CbxCore\Store\Views\Admin\StaffAuditEntryView as ConfigboxViewAdminstaffauditentry;

/**
 * One entry of the staff activity log, read-only.
 */
#[LegacyName('ConfigboxViewAdminstaffauditentry')]
class StaffAuditEntryView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminstaffauditentry';

	public $component = 'com_configbox';
	public $controllerName = 'adminstaffaudit';

	/**
	 * @return ConfigboxModelStaffaudit
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelStaffaudit');
	}

	function getPageTitle() {
		return KText::_('STAFF_AUDIT_ENTRY_TITLE', 'Staff activity entry');
	}

}
