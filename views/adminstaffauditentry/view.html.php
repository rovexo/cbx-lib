<?php
defined('CB_VALID_ENTRY') or die();

/**
 * One entry of the staff activity log, read-only.
 */
class ConfigboxViewAdminstaffauditentry extends KenedoView {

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
