<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Conversion tracking > Events: the read-only list of the store's own record, one event of it, and another attempt at
 * an event the server could not deliver.
 *
 * @see ConfigboxTracking
 */
class ConfigboxControllerAdmintrackingevents extends KenedoController {

	protected function getTaskGuards() {
		return array('sendAgain' => KenedoController::GUARD_FORM);
	}

	/** @return ConfigboxModelTrackingevents */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelTrackingevents');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/** @return ConfigboxViewAdmintrackingevents */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdmintrackingevents');
	}

	/** @return ConfigboxViewAdmintrackingevent */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdmintrackingevent');
	}

	/** One more attempt at the event `id`. */
	public function sendAgain() {
		$this->isAuthorized() or $this->abortUnauthorized();
		$error = ConfigboxTracking::sendAgain(KRequest::getInt('id', 0));
		if ($error !== '') {
			ConfigboxApiResponse::conflict('SEND_FAILED', $error)->send();
			return;
		}
		ConfigboxApiResponse::ok(array('sent' => true))->send();
	}

	/** A record is not edited: every task KenedoController brings for changing records is refused. */
	protected function refuseChange() {
		ConfigboxApiResponse::forbidden('TRACKING_EVENTS_READ_ONLY', KText::_('TRACKING_EVENTS_READ_ONLY', 'Events are a record of what happened and cannot be changed or deleted.'))->send();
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
