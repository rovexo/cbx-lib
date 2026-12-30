<?php

namespace Rovexo\CbxCore\Sales\Views;

use ConfigboxLegalTextVersions;
use ConfigboxStoreHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Views\DeliveryInfoView as ConfigboxViewDeliveryinfo;

/**
 * The store's delivery information (Store information, `deliveryinfo`) on a page of its own. The checkout links to it
 * (ConfigboxLegalAcceptance::getPageUrls()). Template 'default'; override it in the customization folder.
 */
#[LegacyName('ConfigboxViewDeliveryinfo')]
class DeliveryInfoView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'deliveryinfo';

	public $component = 'com_configbox';
	public $controllerName = '';

	/** @var string The heading */
	public $heading = '';

	/** @var string The text, HTML, from Store information */
	public $deliveryInfo = '';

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
		$this->deliveryInfo = (string) ($shopData->deliveryinfo ?? '');
		$this->heading = KText::_('LEGAL_PAGE_DELIVERY', 'Delivery information');
		// The page's name ends the site's breadcrumb trail (a menu item for the page has put it there already)
		KenedoPlatform::p()->addToHostBreadcrumb((string) $this->heading);
		$this->updatedDate = ConfigboxLegalTextVersions::getCurrentVersionDate('deliveryinfo');
		$this->autoPrint = (KRequest::getInt('print') === 1);
		KenedoPlatform::p()->setDocumentTitle($this->heading);
	}

}
