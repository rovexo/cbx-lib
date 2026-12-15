<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminpartsource extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminpartsources';

	/**
	 * @return ConfigboxModelPartSources
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPartSources');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/bom.css';
		return $urls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminPartSources::initFormEach';
		return $calls;
	}

	function getPageTitle() {
		return KText::_('Part source');
	}

	/**
	 * Points a first-time user at the getting-started article, under the title - and says so when
	 * the import is not on a schedule on this site.
	 */
	protected function prepareTemplateVarsForm() {
		parent::prepareTemplateVarsForm();
		$this->contentAfterTitle = ConfigboxBomHelper::getGettingStartedHint()
			.ConfigboxScheduledJobsHelper::renderNotice(ConfigboxScheduledJobsHelper::JOB_MATERIALS_SYNC);
	}

}
