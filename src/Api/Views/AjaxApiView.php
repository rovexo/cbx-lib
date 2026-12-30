<?php

namespace Rovexo\CbxCore\Api\Views;

use ConfigboxCountryHelper;
use KRequest;
use Rovexo\CbxCore\Api\Views\AjaxApiView as ConfigboxViewAjaxapi;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function strtolower;

#[LegacyName('ConfigboxViewAjaxapi')]
class AjaxApiView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'ajaxapi';

	public $component = 'com_configbox';
	public $controllerName = 'ajaxapi';

	/**
	 * @var object[]|array[] For 'getstateselectoptions' and 'getcountyselectoptions' task. Holds the data for the select options.
	 */
	public $data;

	/**
	 * @var int For 'getstateselectoptions' and 'getcountyselectoptions' task. Value of the option that should be marked as selected.
	 */
	public $selectedId;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function display() {
		
		$task = strtolower(KRequest::getKeyword('task',''));

		switch ($task) {
			
			case 'getstateselectoptions':
				$this->selectedId = KRequest::getString('selected_id');
				$this->data = ConfigboxCountryHelper::getStateSelectOptions($this->selectedId);
				$template = 'stateselectoptions';
				$this->renderView($template);
				break;
			
			case 'getcountyselectoptions':
				$this->selectedId = KRequest::getString('selected_id');
				$this->data = ConfigboxCountryHelper::getCountySelectOptions($this->selectedId);
				$template = 'stateselectoptions';
				$this->renderView($template);
				break;
			
			case 'validateregex':
				$this->renderView('validateregex');
				break;

			case 'getcityinput':
				echo ConfigboxCountryHelper::getCityInputField( KRequest::getString('name'), KRequest::getString('selected_id'), KText::_('Select city'), KRequest::getInt('county_id'), KRequest::getString('city_name') );
				break;
			
		}
		
	}
	
}
