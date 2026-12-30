<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use Rovexo\CbxCore\Framework\Compat\OldNames;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Access\TaskPermissionGate;
use ConfigboxApiResponse;
use ConfigboxApprovalRecipients;
use ConfigboxBackOfficeAccounts;
use ConfigboxPunchoutHelper;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Properties\Types\JoinProperty as KenedoPropertyJoin;
use Rovexo\CbxCore\Store\Controllers\Admin\PickerController as ConfigboxControllerAdminpicker;

use function class_exists;
use function is_subclass_of;
use function preg_match;

/**
 * The remote picker's search: the options of a join property that declares `pickerSearch`,
 * matching a typed term. One endpoint for every such join - the model and the property name
 * the select carries, the property's own search. Admin-gated like every admin controller, and
 * refusing any property that did not opt in, so this is never a way to read a table.
 *
 * @see KenedoPropertyJoin::searchPickerOptions
 * @see assets/javascript/tomselect.js
 */
#[LegacyName('ConfigboxControllerAdminpicker')]
class PickerController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminpicker';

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

		// The model in either form: the address a join writes carries the name from before the namespaces (an
		// address cannot carry a backslash on every platform, @see KenedoPropertyJoin::getPickerSearchUrl()),
		// a caller of its own may send the class under the namespace.
		if (!preg_match('/^[A-Za-z0-9_\\\\]+$/', $modelClass) || !preg_match('/^[A-Za-z0-9_]+$/', $propertyName) || !class_exists($modelClass) || !is_subclass_of($modelClass, 'KenedoModel')) {
			ConfigboxApiResponse::badRequest('BAD_PICKER', 'The picker names no model.')->send();
			return;
		}

		if ($this->maySearchModel($modelClass) == false) {
			$this->abortUnauthorized();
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
	 * Whether the screen of the model's records is open to whoever asks: a picker finds nothing they could not open.
	 *
	 * @param string $modelClass
	 * @return bool
	 */
	protected function maySearchModel($modelClass) {

		$name = strtolower((string) preg_replace('/^.*Model/', '', OldNames::ofCore($modelClass)));
		$gate = Cbx::get(TaskPermissionGate::class);

		return $gate->mayOpen('admin'.$name) || $gate->mayOpen($name);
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
