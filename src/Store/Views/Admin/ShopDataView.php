<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Models\ShopDataModel as ConfigboxModelShopData;
use Rovexo\CbxCore\Store\Views\Admin\ShopDataView as ConfigboxViewAdminshopdata;

#[LegacyName('ConfigboxViewAdminshopdata')]
class ShopDataView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminshopdata';

	public $component = 'com_configbox';
	public $controllerName = 'adminshopdata';

	/**
	 * @return ConfigboxModelShopData
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelShopData');
	}

	function getPageTitle() {
		return KText::_('Store Information');
	}

	/**
	 * This adds the customer form module and runs initCustomerForm. For having the country dropdown change states
	 * @return string[]
	 */
	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/customerform::initCustomerForm';
		return $calls;
	}

	protected function prepareTemplateVarsForm() {

		$model = $this->getDefaultModel();
		$this->record = $model->getRecord(1);
		$this->properties = $model->getProperties();
		$this->pageTitle = $this->getPageTitle();
		$this->pageTasks = $this->filterPageTasks($model->getDetailsTasks());
		$this->recordUsage = array();

		$this->formAction = KLink::getRoute('index.php?option='.$this->component.'&controller='.$this->controllerName.'&output_mode=view_only', false);

	}

}
