<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminpartsources extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminpartsources';

	/**
	 * @return ConfigboxModelPartSources
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPartSources');
	}

	function getPageTitle() {
		return KText::_('Part sources');
	}

	/**
	 * Points a first-time user at the getting-started article, under the title - and says so when
	 * the import is not on a schedule on this site.
	 */
	protected function prepareTemplateVarsList() {
		parent::prepareTemplateVarsList();
		$this->contentAfterTitle = ConfigboxBomHelper::getGettingStartedHint()
			.ConfigboxScheduledJobsHelper::renderNotice(ConfigboxScheduledJobsHelper::JOB_MATERIALS_SYNC);
	}

}
