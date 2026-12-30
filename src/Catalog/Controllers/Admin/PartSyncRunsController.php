<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Rovexo\CbxCore\Catalog\Controllers\Admin\PartSyncRunsController as ConfigboxControllerAdminpartsyncruns;
use Rovexo\CbxCore\Catalog\Models\PartSyncRunsModel as ConfigboxModelPartSyncRuns;
use Rovexo\CbxCore\Catalog\Views\Admin\PartSyncRunsView as ConfigboxViewAdminpartsyncruns;
use Rovexo\CbxCore\Catalog\Views\Admin\PartSyncRunView as ConfigboxViewAdminpartsyncrun;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * The runs of a part source's sync: a read-only list under the source. Storing is refused - the
 * sync writes these rows, nobody edits them.
 */
#[LegacyName('ConfigboxControllerAdminpartsyncruns')]
class PartSyncRunsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminpartsyncruns';

	/**
	 * @return ConfigboxModelPartSyncRuns
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPartSyncRuns');
	}

	/**
	 * @return ConfigboxViewAdminpartsyncruns
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminpartsyncruns
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminpartsyncruns');
	}

	/**
	 * @return ConfigboxViewAdminpartsyncrun
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminpartsyncrun');
	}

}
