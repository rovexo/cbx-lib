<?php

namespace Rovexo\CbxCore\Configurator\Views;

use KenedoPlatform;
use Rovexo\CbxCore\Configurator\Views\ConfiguratorPageView as ConfigboxViewConfiguratorpage;
use Rovexo\CbxCore\Configurator\Views\WpConfiguratorView as ConfigboxViewWpconfigurator;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

use function count;

#[LegacyName('ConfigboxViewWpconfigurator')]
class WpConfiguratorView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'wpconfigurator';

	/**
	 * @var int Configurator page to use
	 */
	public $pageId;

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/configurator.css';
		return $urls;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		// We preload configurator and server for a slight speed boost
		$calls[] = 'configbox/configurator';
		$calls[] = 'configbox/server';
		$calls[] = 'configbox/wp::loadConfigurator';

		return $calls;
	}

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {

		// Notes what a visitor answers before the questions are bound. Has to be in the page: what the
		// configurator's own view declares is lost in the XHR that brings it.
		KenedoPlatform::p()->addScriptDeclaration(ConfigboxViewConfiguratorpage::getEarlyEntriesJs(), true, true);

		// The configurator itself comes by XHR, after the page has its <title>: set the same title here,
		// so the tab names product and page (and configurator.js finds the part it exchanges on a switch).
		$pageModel = KenedoModel::getModel('ConfigboxModelConfiguratorpage');
		$page = $this->pageId ? $pageModel->getPage((int) $this->pageId) : null;
		if ($page && !empty($page->product_id)) {
			$product = KenedoModel::getModel('ConfigboxModelProduct')->getProduct((int) $page->product_id);
			if ($product) {
				KenedoPlatform::p()->setDocumentTitle(ConfigboxViewConfiguratorpage::getDocumentTitleFor($product, $page, count($pageModel->getPages((int) $page->product_id))));
			}
		}
	}

	/**
	 * @param int $pageId
	 * @return $this
	 */
	function setPageId($pageId) {
		$this->pageId = $pageId;
		return $this;
	}

}