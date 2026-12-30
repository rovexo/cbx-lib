<?php

namespace Rovexo\CbxCore\Store\Views;

use ConfigboxLegalTextVersions;
use ConfigboxStoreHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\NotFoundException as KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Views\AccessibilityStatementView as ConfigboxViewAccessibilitystatement;

use function strip_tags;
use function trim;

/**
 * The store's accessibility statement (Store information, `accessibilitystatement`; the setup assistant's legal step
 * writes it from a template) on a page of its own. Link to it from the site's footer or menu (the menu step offers it). Template 'default'; override it in the customization folder.
 *
 * Like the imprint: while the store has written none in the current language, the page does not exist (404, and no
 * error is logged for it) - not a card with a heading over nothing.
 */
#[LegacyName('ConfigboxViewAccessibilitystatement')]
class AccessibilityStatementView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'accessibilitystatement';

	public $component = 'com_configbox';
	public $controllerName = '';

	/** @var string The heading */
	public $heading = '';

	/** @var string The statement, HTML, from Store information */
	public $statement = '';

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
		$this->statement = (string) ($shopData->accessibilitystatement ?? '');
		// Not written (in this language): there is no accessibility statement page
		if (trim(strip_tags($this->statement)) === '') {
			throw new KenedoNotFoundException(KText::_('LEGAL_PAGE_ACCESSIBILITY_NONE', 'This shop has no accessibility statement page.'), 404);
		}
		$this->heading = KText::_('LEGAL_PAGE_ACCESSIBILITY', 'Accessibility statement');
		// The page's name ends the site's breadcrumb trail (a menu item for the page has put it there already)
		KenedoPlatform::p()->addToHostBreadcrumb((string) $this->heading);
		$this->updatedDate = ConfigboxLegalTextVersions::getCurrentVersionDate('accessibility');
		$this->autoPrint = (KRequest::getInt('print') === 1);
		KenedoPlatform::p()->setDocumentTitle($this->heading);
	}

}
