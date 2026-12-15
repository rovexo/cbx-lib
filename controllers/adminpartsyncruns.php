<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The runs of a part source's sync: a read-only list under the source. Storing is refused - the
 * sync writes these rows, nobody edits them.
 */
class ConfigboxControllerAdminpartsyncruns extends KenedoController {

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
