<?php

namespace Rovexo\CbxCore\Configurator\Views\Admin;

use Exception;
use KRequest;
use Rovexo\CbxCore\Configurator\Models\CalculationsModel as ConfigboxModelCalculations;
use Rovexo\CbxCore\Configurator\Views\Admin\CalculationView as ConfigboxViewAdmincalculation;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdmincalculation')]
class CalculationView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincalculation';

	public $component = 'com_configbox';
	public $controllerName = 'admincalculations';

	/**
	 * @return ConfigboxModelCalculations
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCalculations');
	}

	function getPageTitle() {
		return KText::_('Calculation');
	}

    /**
     * @inheritDoc
     */
	function getJsInitCallsOnce() {
        $calls = parent::getJsInitCallsOnce();
        $calls[] = 'configbox/adminCalculation::initCalcViewOnce';
        return $calls;
    }

	/**
	 * @inheritDoc
	 */
	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminCalculation::initCalcViewEach';
		return $calls;
	}

    function prepareTemplateVars() {
		
		$model = $this->getDefaultModel();
		$id = KRequest::getInt('id');

		if ($id) {
			$record = $model->getRecord($id);
		}
		else {
			$record = $model->initData();
		}

		$this->formAction = KLink::getRoute('index.php?option='.$this->component.'&controller='.$this->controllerName.'&output_mode=view_only', false);
		$this->pageTitle = ($record->name) ? $record->name : $this->getPageTitle();
		$this->pageTasks = $this->filterPageTasks($model->getDetailsTasks());
        $this->record = $record;
        $this->properties = $model->getProperties();
        $this->recordUsage = $model->getRecordUsage($id);

		$this->addViewCssClasses();

	}
	
}
