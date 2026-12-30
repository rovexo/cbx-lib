<?php

namespace Rovexo\CbxCore\Pricing\Views\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Pricing\Models\TaxExemptionsModel as ConfigboxModelTaxExemptions;
use Rovexo\CbxCore\Pricing\Views\Admin\TaxExemptionsView as ConfigboxViewAdmintaxexemptions;

#[LegacyName('ConfigboxViewAdmintaxexemptions')]
class TaxExemptionsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admintaxexemptions';

	public $component = 'com_configbox';
	public $controllerName = 'admintaxexemptions';

	/**
	 * @return ConfigboxModelTaxExemptions
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelTaxExemptions');
	}

	/**
	 * The exemptions of one customer or one customer group, as a list embedded in its form (as a childentries field
	 * renders it) - Add fills in the customer or the group.
	 *
	 * @param string $foreignKey customer_id | group_id
	 * @param int    $id
	 * @return string HTML
	 */
	public static function getEmbeddedList($foreignKey, $id) {
		$view = KenedoView::getView('ConfigboxViewAdmintaxexemptions');
		$view->listing = true;
		$view->listInstanceKey = 'admintaxexemptions-'.$foreignKey;
		$view->filters['taxexemptions.'.$foreignKey] = (int) $id;
		$view->foreignKeyField = $foreignKey;
		$view->foreignKeyPresetValue = (int) $id;
		$view->prepareTemplateVars();
		return $view->getViewOutput();
	}

	function getPageTitle() {
		return KText::_('TAX_EXEMPTIONS_TITLE', 'Tax exemptions');
	}

}
