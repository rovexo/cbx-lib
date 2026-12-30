<?php

namespace Rovexo\CbxCore\Store\Views;

use ConfigboxAccountSecurity;
use ConfigboxLegalAcceptance;
use ConfigboxLegalTextVersions;
use ConfigboxStoreHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Views\PrivacyPolicyView as ConfigboxViewPrivacypolicy;

/**
 * The store's privacy notice (Store information, `privacypolicy`) on a page of its own. The checkout links to it
 * (ConfigboxLegalAcceptance::getPageUrls()). Template 'default'; override it in the customization folder.
 */
#[LegacyName('ConfigboxViewPrivacypolicy')]
class PrivacyPolicyView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'privacypolicy';

	public $component = 'com_configbox';
	public $controllerName = '';

	/** @var string The heading */
	public $heading = '';

	/** @var string The text, HTML, from Store information - its headings carry ids for "On this page" */
	public $privacyPolicy = '';

	/** @var array[] "On this page": each array('id', 'title') of the text's headings (ConfigboxLegalAcceptance::addHeadingIds()) */
	public $toc = array();

	/** @var string Where a customer downloads their data ("Your data", ConfigboxAccountSecurity::getPageUrl()) */
	public $urlYourData = '';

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
		$this->privacyPolicy = ConfigboxLegalAcceptance::addHeadingIds((string) ($shopData->privacypolicy ?? ''), $this->toc);
		$this->heading = KText::_('LEGAL_PAGE_PRIVACY_POLICY', 'Privacy policy');
		// The page's name ends the site's breadcrumb trail (a menu item for the page has put it there already)
		KenedoPlatform::p()->addToHostBreadcrumb((string) $this->heading);
		$this->updatedDate = ConfigboxLegalTextVersions::getCurrentVersionDate('privacy');
		$this->autoPrint = (KRequest::getInt('print') === 1);
		$this->urlYourData = ConfigboxAccountSecurity::getPageUrl();
		KenedoPlatform::p()->setDocumentTitle($this->heading);
	}

}
