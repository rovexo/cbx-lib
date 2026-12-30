<?php

namespace Rovexo\CbxCore\Store\Views;

use ConfigboxLegalTextVersions;
use ConfigboxStoreHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Models\ShopDataModel as ConfigboxModelShopData;
use Rovexo\CbxCore\Store\Views\TermsView as ConfigboxViewTerms;

#[LegacyName('ConfigboxViewTerms')]
class TermsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'terms';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var string Terms and Conditions from store information (see backend: Store information)
	 * @see ConfigboxModelShopData::getShopdata
	 */
	public $terms;

	/** @var string The heading */
	public $heading = '';

	/** @var string "Last updated …": the date of the text's latest version, '' while it has none (part legalpage/head) */
	public $updatedDate = '';

	/** @var bool Opened with ?print=1: the page prints itself (part legalpage/head) */
	public $autoPrint = false;

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		return $urls;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/legalpages::initPrintButtons';
		return $calls;
	}

	function prepareTemplateVars() {
		$shopData = ConfigboxStoreHelper::getStoreRecord();
		$this->terms = $shopData->tac;
		$this->heading = KText::_('Terms and conditions');
		// The page's name ends the site's breadcrumb trail (a menu item for the page has put it there already)
		KenedoPlatform::p()->addToHostBreadcrumb((string) $this->heading);
		$this->updatedDate = ConfigboxLegalTextVersions::getCurrentVersionDate('terms');
		$this->autoPrint = (KRequest::getInt('print') === 1);
		KenedoPlatform::p()->setDocumentTitle($this->heading);
	}

}
