<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The remote picker's search: the options of a join property that declares `pickerSearch`,
 * matching a typed term. One endpoint for every such join - the model and the property name
 * the select carries, the property's own search. Admin-gated like every admin controller, and
 * refusing any property that did not opt in, so this is never a way to read a table.
 *
 * @see KenedoPropertyJoin::searchPickerOptions
 * @see assets/javascript/tomselect.js
 */
class ConfigboxControllerAdminpicker extends KenedoController {

	protected function getDefaultModel() {
		return NULL;
	}

	protected function getDefaultView() {
		return NULL;
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	function search() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$modelClass = KRequest::getString('model', '');
		$propertyName = KRequest::getString('property', '');
		$term = KRequest::getString('term', '');

		if (!preg_match('/^[A-Za-z0-9_]+$/', $modelClass) || !preg_match('/^[A-Za-z0-9_]+$/', $propertyName) || !class_exists($modelClass) || !is_subclass_of($modelClass, 'KenedoModel')) {
			ConfigboxApiResponse::badRequest('BAD_PICKER', 'The picker names no model.')->send();
			return;
		}

		$properties = KenedoModel::getModel($modelClass)->getProperties();
		$property = isset($properties[$propertyName]) ? $properties[$propertyName] : null;

		if (!($property instanceof KenedoPropertyJoin) || $property->getPickerSearch() === null) {
			ConfigboxApiResponse::badRequest('BAD_PICKER', 'The property is not a searchable join.')->send();
			return;
		}

		ConfigboxApiResponse::ok(array('options' => $property->searchPickerOptions($term)))->send();

	}

	/**
	 * The site's user accounts matching `term` (name, user name or e-mail address) - the pickers of
	 * Settings › Approvals and › Quotes and of the setup assistant's role step. Admin-gated as the
	 * controller is.
	 *
	 * @see ConfigboxApprovalRecipients::searchAccounts()
	 */
	function accounts() {

		$this->isAuthorized() or $this->abortUnauthorized();

		ConfigboxApiResponse::ok(array('options' => ConfigboxApprovalRecipients::searchAccounts(KRequest::getString('term', ''))))->send();

	}

	/**
	 * The shop's customers matching `term` (name, e-mail, company, city), value = the customer ID -
	 * the API key form's "Acts as a customer" and the like.
	 *
	 * @see ConfigboxPunchoutHelper::searchCustomers()
	 */
	function customers() {

		$this->isAuthorized() or $this->abortUnauthorized();

		ConfigboxApiResponse::ok(array('options' => ConfigboxPunchoutHelper::searchCustomers(KRequest::getString('term', ''))))->send();

	}

	/**
	 * The same for people who work in the back office (the recommendations): where it has users of its
	 * own (Magento), those and no customers.
	 *
	 * @see ConfigboxBackOfficeAccounts::searchAccounts()
	 */
	function staffaccounts() {

		$this->isAuthorized() or $this->abortUnauthorized();

		ConfigboxApiResponse::ok(array('options' => ConfigboxBackOfficeAccounts::searchAccounts(KRequest::getString('term', ''))))->send();

	}

}
