<?php

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxApprovals;
use ConfigboxCompanyFromRequest;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Views\CompanyRequestFormView as ConfigboxViewCompanyrequestform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function in_array;
use function method_exists;
use function strip_tags;
use function trim;

/**
 * ConfigboxViewCompanyrequestform — the whole form of a company, filled in from an account request. The dialog
 * behind "A new company" shows it, on the back office's Account requests and on the storefront page Approvals;
 * sending it creates the company and approves the person in one go (ConfigboxCompanyFromRequest).
 *
 * No page of its own: a controller that has checked who is asking calls prepareFor() and display(). Asked for by
 * its address it answers with nothing.
 *
 * The fields are those of the company model, a store's own included. To change one, use the model customization
 * (model_property_customization/company.php) - it then changes on the company's record as well; to change the
 * dialog's selection alone, the event onConfigBoxCompanyFromRequestFields.
 */
#[LegacyName('ConfigboxViewCompanyrequestform')]
class CompanyRequestFormView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'companyrequestform';

	public $component = 'com_configbox';
	public $controllerName = '';

	/** @var string ConfigboxApprovals::TYPE_SALES_PARTNER | TYPE_DIRECT_CUSTOMER */
	public $type = '';

	/** @var object|null The account request */
	public $request;

	/** @var KenedoProperty[] The fields, with their groups */
	public $properties = array();

	/** @var array[] The same by group: title, notes, fields (KenedoProperty[]) */
	public $groups = array();

	/** @var object The company as the form starts */
	public $record;

	/** @var string Where the form is sent */
	public $urlSubmit = '';

	/** @var array name => value: what tells the controller which request is decided, and how */
	public $hiddenFields = array();

	/** @var KenedoProperty The field being rendered (tmpl/field.php) */
	public $field;

	/** @var bool Set once a controller has prepared the view */
	protected $isPrepared = false;

	/**
	 * @param string $type         The kind of request
	 * @param object $request      The account request, checked by the caller
	 * @param string $urlSubmit    Routed
	 * @param array  $hiddenFields name => value
	 * @param string[] $taskUrls   Addresses of the territories field, where they are not the back office's ('regions', 'overlaps')
	 * @throws KenedoValidationException When there is no such request, or it is decided already
	 */
	public function prepareFor($type, $request, $urlSubmit, array $hiddenFields, array $taskUrls = array()) {

		if (!$request || !ConfigboxCompanyFromRequest::isCompanyRequestType($type)) {
			throw new KenedoValidationException(KText::_('APPROVALS_NOT_FOUND', 'This approval is not there any more.'));
		}

		$blocker = ConfigboxApprovals::getBlocker($type, $request);

		if ($blocker !== '') {
			throw new KenedoValidationException($blocker);
		}

		$state = ConfigboxApprovals::getState($type, $request);

		if ($state->pending == false) {
			throw new KenedoValidationException(ConfigboxApprovals::describeDecided($state));
		}

		$this->type = $type;
		$this->request = $request;
		$this->urlSubmit = $urlSubmit;
		$this->hiddenFields = $hiddenFields + array('company_form' => 1, 'ajax' => 1, 'company_type' => ConfigboxCompanyFromRequest::getCompanyType($type));
		$this->properties = ConfigboxCompanyFromRequest::getFormProperties($type);
		$this->record = ConfigboxCompanyFromRequest::getDraft($type, $request);

		foreach ($this->properties as $property) {
			if ($taskUrls && method_exists($property, 'setTaskUrls')) {
				$property->setTaskUrls($taskUrls);
			}
		}

		$this->groups = $this->getGroups();
		$this->isPrepared = true;
	}

	/**
	 * @return array[] title, notes, fields - in the form's order
	 */
	protected function getGroups() {

		// The record's group "Status" holds only who looks after the company here.
		$titles = array('decision_start' => KText::_('COMPANY_REQUEST_FORM_GROUP_MANAGER', 'Who looks after them'));
		$groups = array();
		$current = null;

		foreach ($this->properties as $name => $property) {

			if ($property->getType() === 'groupstart') {
				$groups[$name] = array(
					'title'  => isset($titles[$name]) ? $titles[$name] : (string) $property->getPropertyDefinition('title', ''),
					'notes'  => (string) $property->getPropertyDefinition('notes', ''),
					'fields' => array(),
				);
				$current = $name;
			}
			elseif ($property->getType() === 'groupend') {
				$current = null;
			}
			else {
				$key = ($current === null) ? 'other' : $current;
				if (!isset($groups[$key])) {
					$groups[$key] = array('title' => '', 'notes' => '', 'fields' => array());
				}
				$groups[$key]['fields'][$name] = $property;
			}
		}

		return $groups;
	}

	function display() {
		if ($this->isPrepared) {
			parent::display();
		}
	}

	function prepareTemplateVars() {
		$this->addViewCssClasses();
	}

	/**
	 * @param KenedoProperty $property
	 * @return bool Shown as text: the person may see it and not change it
	 */
	public function isLocked($property) {
		return ConfigboxCompanyFromRequest::isLocked($property);
	}

	/**
	 * @param KenedoProperty $property
	 * @return bool Marked as needed
	 */
	public function isRequired($property) {
		return (bool) $property->getPropertyDefinition('required')
			|| $property->getPropertyDefinition('requiredForCompanyType') === $this->record->company_type;
	}

	/**
	 * @param KenedoProperty $property
	 * @return bool Takes the form's whole width
	 */
	public function isWide($property) {
		return in_array($property->getType(), array('salesterritories', 'image', 'file'), true) || $property->getPropertyDefinition('options') === 'USE_TEXTAREA';
	}

	/**
	 * @param KenedoProperty $property
	 * @return string A locked field's value in words
	 */
	public function getLockedText($property) {

		$name = $property->propertyName;
		$value = isset($this->record->$name) ? $this->record->$name : null;

		if ($property->getType() === 'join' && !empty($value)) {
			$model = KenedoModel::getModel($property->getPropertyDefinition('modelClass'));
			$parent = $model->getRecord((int) $value);
			$display = $property->getPropertyDefinition('propNameDisplay');
			return ($parent && isset($parent->$display)) ? (string) $parent->$display : '';
		}

		return trim(strip_tags((string) $property->getCellContentInListingTable($this->record)));
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/company-request-form.css';
		return $urls;
	}

	function getJsInitCallsOnce() {
		return array(
			// The country chooses the states.
			'configbox/customerform::initCustomerForm',
		);
	}

	function getJsInitCallsEach() {
		return array('configbox/companyRequestForm::initEach');
	}

}
