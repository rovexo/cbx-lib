<?php

namespace Rovexo\CbxCore\Configurator\Views\Admin;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Access\PhpCode;
use Exception;
use KRequest;
use Rovexo\CbxCore\Configurator\Models\CalcCodesModel as ConfigboxModelCalcCodes;
use Rovexo\CbxCore\Configurator\Views\Admin\CalcCodeView as ConfigboxViewAdmincalccode;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxViewAdmincalccode')]
class CalcCodeView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincalccode';

	public $component = 'com_configbox';
	public $controllerName = 'admincalccodes';

	/**
	 * @var int
	 */
	public $productId;

	/**
	 * @return ConfigboxModelCalcCodes
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCalcCodes');
	}

    /**
     * @inheritDoc
     */
	function getJsInitCallsEach() {
        $calls = parent::getJsInitCallsEach();
        $calls[] = 'configbox/calcCode::initCalcCodeViewEach';
        return $calls;
    }

    /** @var string Why this person cannot change the code; empty when they can */
    public $lockedNote = '';

    function prepareTemplateVars() {

		$phpCode = Cbx::get(PhpCode::class);
		$this->lockedNote = $phpCode->mayWrite() ? '' : $phpCode->getRefusal();
		
		$model 	= KenedoModel::getModel('ConfigboxModelCalcCodes');
		$id = KRequest::getInt('id');
		$this->record = $model->getRecord($id);
		$this->properties = $model->getProperties();

		$this->addViewCssClasses();
		
	}

	function setProductId($productId) {
		$this->productId = $productId;
		return $this;
	}
	
}
