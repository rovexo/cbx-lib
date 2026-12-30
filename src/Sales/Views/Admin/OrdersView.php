<?php

namespace Rovexo\CbxCore\Sales\Views\Admin;

use ConfigboxCommerce2Settings;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Mvc\ViewTools as KenedoViewHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Models\OrdersModel as ConfigboxModelOrders;
use Rovexo\CbxCore\Sales\Views\Admin\OrdersView as ConfigboxViewAdminorders;

use function array_key_exists;
use function array_merge;
use function count;

#[LegacyName('ConfigboxViewAdminorders')]
class OrdersView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminorders';

	public $component = 'com_configbox';
	public $controllerName = 'adminorders';

	/**
	 * @var object[]
	 * @see ConfigboxModelOrders::getOrders
	 */
	public $orders;

	/**
	 * @var string[] Data about current pagination, sorting and filtering
	 */
	public $lists;

	/**
	 * @var string HTML for the order status filter
	 */
	public $statusDropdown;

	/**
	 * @var array[] The quick row: kind, label, url, active
	 * @see ConfigboxModelOrders::getOrderKinds
	 */
	public $kindLinks = array();

	/**
	 * @var bool Whether a filter narrows the list within the chosen kind
	 */
	public $hasActiveFilter = false;

	/**
	 * @return ConfigboxModelOrders
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelOrders');
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminOrders::initOrdersListEach';
		return $calls;
	}

	/**
	 * With Commerce switched on there are two lists of orders; this one is the older checkout's, as its
	 * menu group says.
	 *
	 * @return string
	 */
	function getPageTitle() {
		if (ConfigboxCommerce2Settings::isEnabled()) {
			return KText::_('Orders').' - '.KText::_('ADMIN_MENU_LEGACY_CHECKOUT', 'Legacy checkout');
		}
		return KText::_('Orders');
	}

	function prepareTemplateVars() {

		$model = KenedoModel::getModel('ConfigboxModelOrders');

		$this->filters = array_merge($this->getFiltersFromUpdatedState(), $this->filters);
		$this->orderingInfo = $this->getOrderingFromUpdatedState('o.created_on', 'DESC');
		$this->paginationInfo = $this->getPaginationFromUpdatedState();
		$this->pageTitle = $this->getPageTitle();
		$this->pageTasks = $this->filterPageTasks($model->getListingTasks());

		// Counted first, so a remembered page the list no longer reaches is corrected before the fetch
		$totalCount = $model->getTotalRecords($this->filters);
		$this->paginationInfo = $this->getPaginationWithinTotal($this->paginationInfo, $totalCount);

		$this->orders =  $model->getOrders($this->filters, $this->paginationInfo, $this->orderingInfo);
		$this->statusDropdown = $model->getStatusDropdown($this->filters);

		foreach ($model->getOrderKinds() as $kind => $label) {
			// Another kind starts with its first page and without a status, the other filters stay
			$this->kindLinks[] = array(
				'kind'   => $kind,
				'label'  => $label,
				'url'    => KLink::getRoute('index.php?option='.hsc($this->component).'&controller='.hsc($this->controllerName).'&filter_kind='.($kind === '' ? 'all' : $kind).'&filter_status=-1&limitstart=0', false),
				'active' => ($this->filters['filter_kind'] === $kind),
			);
		}

		$this->hasActiveFilter = ($this->filters['filter_nameorder'] !== '' || $this->filters['filter_startdate'] !== '' || $this->filters['filter_enddate'] !== ''
			|| !empty($this->filters['filter_user_id'])
			|| ($this->filters['filter_status'] !== '' && (int) $this->filters['filter_status'] !== -1));

		$this->pagination = KenedoViewHelper::getListingPagination($totalCount, $this->paginationInfo);

		$this->listingData = array(
			'base-url'				=> KLink::getRoute('index.php?option='.hsc($this->component).'&controller='.hsc($this->controllerName).'&lang='.hsc(KText::getLanguageCode())),
			'option'				=> hsc($this->component),
			'controller'            => hsc($this->controllerName),
			'task'					=> 'display',
			'output_mode'			=> 'view_only',
			'list_instance_key'		=> hsc($this->getListInstanceKey()),
			'groupKey'				=> hsc(KenedoViewHelper::getGroupingKey($this->properties)),
			'limitstart'			=> hsc($this->paginationInfo['start']),
			'limit'					=> hsc($this->paginationInfo['limit']),
			'listing_order_property_name'	=> hsc(count($this->orderingInfo) ? $this->orderingInfo[0]['propertyName'] : ''),
			'listing_order_dir'				=> hsc(count($this->orderingInfo) ? $this->orderingInfo[0]['direction'] : ''),
			'return'				=> KLink::base64UrlEncode( KLink::getRoute('index.php?option='.hsc($this->component).'&controller='.hsc($this->controllerName).'&lang='.hsc(KText::getLanguageCode()), false) ),
			'ids'					=> '',
			'ordering-items'		=> '',
			'foreignKeyField'		=> KRequest::getKeyword('foreignKeyField', (!empty($this->foreignKeyField)) ? $this->foreignKeyField : ''),
			'foreignKeyPresetValue'	=> KRequest::getKeyword('foreignKeyPresetValue', (!empty($this->foreignKeyPresetValue)) ? $this->foreignKeyPresetValue : ''),
		);

	}

	function getFiltersFromUpdatedState() {
		$filters['filter_nameorder'] = 	KenedoViewHelper::getUpdatedState('com_configbox.admin_orders.filter_nameorder', 'filter_nameorder','','string');
		$filters['filter_startdate'] = 	KenedoViewHelper::getUpdatedState('com_configbox.admin_orders.filter_startdate', 'filter_startdate','','string');
		$filters['filter_enddate'] = 	KenedoViewHelper::getUpdatedState('com_configbox.admin_orders.filter_enddate'	, 'filter_enddate','' ,'string');
		$filters['filter_status'] = 	KenedoViewHelper::getUpdatedState('com_configbox.admin_orders.filter_status'	, 'filter_status','','int');
		$filters['filter_user_id'] = 	KenedoViewHelper::getUpdatedState('com_configbox.admin_orders.filter_user_id'	, 'filter_user_id','','int');

		// 'all' is how a link names the kind that has no name
		$kind = KenedoViewHelper::getUpdatedState('com_configbox.admin_orders.filter_kind', 'filter_kind', '', 'string');
		$model = KenedoModel::getModel('ConfigboxModelOrders');

		if (!array_key_exists($kind, $model->getOrderKinds())) {
			$kind = '';
		}

		// A status narrows within the kind. One from elsewhere (a link to a status) shows its records
		// among everything instead of nothing at all.
		$hasStatus = ($filters['filter_status'] !== '' && $filters['filter_status'] !== null && (int) $filters['filter_status'] !== -1);
		if ($hasStatus && !$model->isStatusOfKind($filters['filter_status'], $kind)) {
			$kind = '';
			KenedoViewHelper::setState('com_configbox.admin_orders.filter_kind', '');
		}

		$filters['filter_kind'] = $kind;

		return $filters;
	}

}
