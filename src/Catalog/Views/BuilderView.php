<?php

namespace Rovexo\CbxCore\Catalog\Views;

use ConfigboxChatAdvisorHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Catalog\Views\BuilderView as ConfigboxViewBuilder;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * Where the builder goes on a page of the shop, in place of the visitors' assistant. It only says which page this is
 * and brings the styles and the script; the bar and the panel come by request (ConfigboxControllerAdminbuilder),
 * because their texts are the back office's.
 *
 * @see ConfigboxChatAdvisorHelper::getPanelHtml()
 */
#[LegacyName('ConfigboxViewBuilder')]
class BuilderView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'builder';

	public $component = 'com_configbox';
	public $controllerName = 'builder';

	/** @var int */
	public $productId = 0;

	/** @var int The configurator page */
	public $pageId = 0;

	/** @var int The product list */
	public $listId = 0;

	/** @var string 'configurator', 'product', 'list' or 'other' */
	public $pageType = 'other';

	function getDefaultModel() {
		return NULL;
	}

	/**
	 * @param string $kind As ConfigboxChatAdvisorHelper::getPanelHtml()
	 * @return $this
	 */
	function setKind($kind) {

		$types = array('configurator' => 'configurator', 'configuratorpage' => 'configurator', 'product' => 'product', 'productlist' => 'list');
		$this->pageType = isset($types[$kind]) ? $types[$kind] : 'other';

		if ($this->pageType === 'list') {
			$this->listId = KRequest::getInt('list_id', 0);
		}
		elseif ($this->pageType !== 'other') {
			$this->productId = KRequest::getInt('prod_id', 0);
			$this->pageId = KRequest::getInt('page_id', 0);
		}

		return $this;
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		// The panel's colours: the back office's tokens in the administrator's scheme (generated from admin-theme.css)
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/builder-panel-scheme.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/adminassistant.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/assistantapp.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/builder.css';
		return $urls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/builder::init';
		return $calls;
	}

}
