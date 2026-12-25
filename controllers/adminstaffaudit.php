<?php
defined('CB_VALID_ENTRY') or die();

/**
 * "Staff activity": the read-only list of who in the back office opened, changed, downloaded or anonymised customer
 * data, and one entry of it. Nothing here changes anything.
 *
 * @see ConfigboxStaffAudit
 */
class ConfigboxControllerAdminstaffaudit extends KenedoController {

	/**
	 * @return ConfigboxModelStaffaudit
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelStaffaudit');
	}

	/**
	 * @return ConfigboxViewAdminstaffaudit
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminstaffaudit
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminstaffaudit');
	}

	/**
	 * @return ConfigboxViewAdminstaffauditentry
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminstaffauditentry');
	}

	/**
	 * An audit log is not edited and not thinned out by hand: every task KenedoController brings for changing
	 * records (save, copy, delete, publish, ordering) is refused here with 403, before it reaches the model - which
	 * refuses storing and deleting as well (ConfigboxModelStaffaudit::store(), ::delete()). Entries go only by the
	 * store's retention setting (ConfigboxStaffAudit::prune()).
	 *
	 * @return void
	 */
	protected function refuseChange() {
		ConfigboxApiResponse::forbidden('STAFF_AUDIT_READ_ONLY', KText::_('STAFF_AUDIT_READ_ONLY', 'Staff activity is a record of what happened and cannot be changed or deleted.'))->send();
	}

	public function store() { $this->refuseChange(); }
	public function apply() { $this->refuseChange(); }
	public function save() { $this->refuseChange(); }
	public function storeAndNew() { $this->refuseChange(); }
	public function copy() { $this->refuseChange(); }
	public function delete() { $this->refuseChange(); }
	public function remove() { $this->refuseChange(); }
	public function ajaxDelete() { $this->refuseChange(); }
	public function ajaxRemove() { $this->refuseChange(); }
	public function publish($publish = true) { $this->refuseChange(); }
	public function unpublish() { $this->refuseChange(); }
	public function ajaxPublish($publish = true) { $this->refuseChange(); }
	public function ajaxUnpublish() { $this->refuseChange(); }
	public function storeOrdering() { $this->refuseChange(); }

}
