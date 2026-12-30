<?php

namespace Rovexo\CbxCore\Store\Views;

use ConfigboxCommerce2CustomerArea;
use ConfigboxLegalTextVersions;
use ConfigboxStoreHelper;
use ConfigboxWithdrawal;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Views\RefundPolicyView as ConfigboxViewRefundpolicy;

#[LegacyName('ConfigboxViewRefundpolicy')]
class RefundPolicyView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'refundpolicy';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var string Refund Policy HTML. Comes from shop data settings.
	 */
	public $refundPolicy;

	/** @var string The heading */
	public $heading = '';

	/** @var string "Withdraw online in your customer area": the orders of the signed-in customer's area, '' for anybody else */
	public $urlWithdrawOnline = '';

	/** @var string The printable model withdrawal form */
	public $urlWithdrawalForm = '';

	/** @var string Where a withdrawal can be sent by e-mail: the store's address, '' for none */
	public $storeEmail = '';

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

	function prepareTemplateVars(){
		
		$shopData = ConfigboxStoreHelper::getStoreRecord();
		$this->refundPolicy = $shopData->refundpolicy;
		$this->heading = KText::_('LABEL_SHOPDATA_WITHDRAWALPOLICY', 'Withdrawal policy');
		// The page's name ends the site's breadcrumb trail (a menu item for the page has put it there already)
		KenedoPlatform::p()->addToHostBreadcrumb((string) $this->heading);
		$this->updatedDate = ConfigboxLegalTextVersions::getCurrentVersionDate('withdrawal');
		$this->autoPrint = (KRequest::getInt('print') === 1);
		KenedoPlatform::p()->setDocumentTitle($this->heading);
		$this->urlWithdrawOnline = (ConfigboxWithdrawal::isEnabled() && ConfigboxCommerce2CustomerArea::isCurrentUserInArea())
			? KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('orders'), false) : '';
		$this->urlWithdrawalForm = KLink::getRoute('index.php?option=com_configbox&view=withdrawalform', false);
		$this->storeEmail = (string) ($shopData->shopemailsupport ?: $shopData->shopemailsales);

	}
}