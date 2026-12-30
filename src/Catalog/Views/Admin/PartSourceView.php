<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use ConfigboxBomHelper;
use ConfigboxScheduledJobsHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Catalog\Models\PartSourcesModel as ConfigboxModelPartSources;
use Rovexo\CbxCore\Catalog\Views\Admin\PartSourceView as ConfigboxViewAdminpartsource;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminpartsource')]
class PartSourceView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminpartsource';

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
