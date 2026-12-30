<?php

namespace Rovexo\CbxCore\Customer\Views\Admin;

use KRequest;
use Rovexo\CbxCore\Customer\Models\CustomersModel as ConfigboxModelCustomers;
use Rovexo\CbxCore\Customer\Views\Admin\CustomersView as ConfigboxViewAdmincustomers;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Mvc\ViewTools as KenedoViewHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_merge;
use function count;

#[LegacyName('ConfigboxViewAdmincustomers')]
class CustomersView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincustomers';

	public $component = 'com_configbox';
	public $controllerName = 'admincustomers';

	/**
	 * @return ConfigboxModelCustomers
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCustomers');
	}

	function getPageTitle() {
		return KText::_('Customers');
	}

	protected function prepareTemplateVarsList() {

		$this->formAction = KLink::getRoute('index.php?option='.$this->component.'&controller='.$this->controllerName.'&output_mode=view_only', false);

		$model = $this->getDefaultModel();

		$this->pageTitle = $this->getPageTitle();

		$this->filters = array_merge($this->filters, $this->getFiltersFromUpdatedState());

		$this->filters['customers.is_temporary'] = '0';

		$this->paginationInfo = $this->getPaginationFromUpdatedState();
		$this->orderingInfo = $this->getOrderingFromUpdatedState();

		// Counted first, so a remembered page the list no longer reaches is corrected before the fetch
		$totalCount = $model->getRecords($this->filters, array(), array(), NULL, true);
		$this->paginationInfo = $this->getPaginationWithinTotal($this->paginationInfo, $totalCount);

		$this->records = $model->getRecords($this->filters, $this->paginationInfo, $this->orderingInfo);
		$this->properties = $model->getPropertiesForListing();

		$this->filterInputs = $this->getFilterInputs($this->filters);

		// Add pagination HTML
		$this->pagination = KenedoViewHelper::getListingPagination($totalCount, $this->paginationInfo);

		$this->pageTasks = $this->filterPageTasks($model->getListingTasks());

		$listingData = array(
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

		// START - Prepare the href for for the add button
		$addLink = 'index.php?option='.hsc($this->component).'&controller='.hsc($this->controllerName).'&task=edit&id=0';

		if (!empty($this->foreignKeyField)) {
			$addLink .= '&prefill_'.$this->foreignKeyField.'='.$this->foreignKeyPresetValue;
		}
		if (KRequest::getKeyword('foreignKeyField')) {
			$addLink .= '&prefill_'.KRequest::getKeyword('foreignKeyField').'='.KRequest::getInt('foreignKeyPresetValue', '0');
		}
		$addLink .= '&return='.$listingData['return'];

		$listingData['add-link'] = KLink::base64UrlEncode( KLink::getRoute($addLink, false) );
		// END - Prepare the href for for the add button

		$this->listingData = $listingData;

	}

}
