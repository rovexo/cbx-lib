<?php

namespace Rovexo\CbxCore\Store\Views;

use ConfigboxLegalAcceptance;
use ConfigboxLegalTextVersions;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\NotFoundException as KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Views\ImprintView as ConfigboxViewImprint;

/**
 * The store's imprint (legal notice, "Impressum" - Store information, `imprint`) on a page of its own. Optional: most
 * websites keep their imprint in their own content. While the store has written none in the current language, the
 * page does not exist (404) and nothing links to it; once written, the checkout and the e-mails link it
 * (ConfigboxLegalAcceptance::getPageUrls()).
 *
 * Joomla: the menu item type "Imprint Page". WordPress and Magento: the address getPageUrls()['imprint'] gives.
 * Template 'default' with the legal pages' head (part legalpage/head); override either in the customization folder.
 */
#[LegacyName('ConfigboxViewImprint')]
class ImprintView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'imprint';

	public $component = 'com_configbox';
	public $controllerName = '';

	/** @var string The heading */
	public $heading = '';

	/** @var string The imprint, HTML, from Store information */
	public $imprint = '';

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
		$texts = ConfigboxLegalAcceptance::getTexts();
		// Not written (in this language): there is no imprint page
		if (!isset($texts['imprint'])) {
			throw new KenedoNotFoundException(KText::_('LEGAL_PAGE_IMPRINT_NONE', 'This shop has no imprint page.'), 404);
		}
		$this->imprint = (string) $texts['imprint'];
		$this->heading = KText::_('LEGAL_PAGE_IMPRINT', 'Imprint');
		// The page's name ends the site's breadcrumb trail (a menu item for the page has put it there already)
		KenedoPlatform::p()->addToHostBreadcrumb((string) $this->heading);
		$this->updatedDate = ConfigboxLegalTextVersions::getCurrentVersionDate('imprint');
		$this->autoPrint = (KRequest::getInt('print') === 1);
		KenedoPlatform::p()->setDocumentTitle($this->heading);
	}

}
