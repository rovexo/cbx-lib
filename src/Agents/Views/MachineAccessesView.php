<?php

namespace Rovexo\CbxCore\Agents\Views;

use ConfigboxMachineAccess;
use KRequest;
use Rovexo\CbxCore\Agents\Controllers\MachineAccessesController as ConfigboxControllerMachineaccesses;
use Rovexo\CbxCore\Agents\Views\MachineAccessesView as ConfigboxViewMachineaccesses;
use Rovexo\CbxCore\Customer\Views\CompaniesView as ConfigboxViewCompanies;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * ConfigboxViewMachineaccesses - the back office's list of system accesses: every request and every
 * access, newest first, narrowed by status and words. Requests are decided under Account requests;
 * an active access can be ended here.
 *
 * @see ConfigboxControllerMachineaccesses
 */
#[LegacyName('ConfigboxViewMachineaccesses')]
class MachineAccessesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'machineaccesses';

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'machineaccesses';

	/** @var object[] */
	public $rows = array();

	/** @var string */
	public $status = '';

	/** @var string */
	public $search = '';

	public $statuses = array();
	public $kinds = array();
	public $powers = array();

	public $urlSelf = '';
	public $urlRevoke = '';
	public $urlRequests = '';

	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('MACHINE_ACCESS_ADMIN_TITLE', 'System accesses');
	}

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'cb-machine-access-view';
		return $classes;
	}

	function prepareTemplateVars() {

		$this->addViewCssClasses();

		$this->status = KRequest::getKeyword('status', '');
		$this->search = KRequest::getString('q', '');

		$this->rows = ConfigboxMachineAccess::getAll($this->status, $this->search);

		foreach ($this->rows as $row) {
			$row->last_used = ConfigboxMachineAccess::getLastUsed($row);
		}

		$this->statuses = ConfigboxMachineAccess::getStatuses();
		$this->kinds = ConfigboxMachineAccess::getKinds();
		$this->powers = ConfigboxMachineAccess::getPowers();

		$this->urlSelf = KLink::getRoute('index.php?option=com_configbox&controller=machineaccesses', false);
		$this->urlRevoke = KLink::getRoute('index.php?option=com_configbox&controller=machineaccesses&task=revoke', false);
		$this->urlRequests = KLink::getRoute(ConfigboxViewCompanies::getRequestsLink().'&request_type='.ConfigboxMachineAccess::REQUEST_TYPE, false);
	}

}
