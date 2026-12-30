<?php

namespace Rovexo\CbxCore\Configurator\Views;

use ConfigboxSelectionList;
use Rovexo\CbxCore\Configurator\Views\SelectionListView as ConfigboxViewSelectionlist;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function count;
use function sprintf;

/**
 * A line's selections on a quote or order page: the first few, then "Show all 23 selections".
 *
 * Rendered inside other views through ConfigboxSelectionList::renderList() (template default - the
 * whole list), ::renderToggle() (template toggle - only the button, for pages whose selections are
 * table rows) and ::renderLineDetails() (template line - a Commerce 2 line's one-line summary and the
 * disclosure "Your Selections" with every question and answer; parts line_summary and line_details). Its wrapper carries the init call that loads configbox/selectionlist, which unfolds and
 * folds the list; without JavaScript the <noscript> style shows every selection and hides the button.
 *
 * @see ConfigboxSelectionList
 */
#[LegacyName('ConfigboxViewSelectionlist')]
class SelectionListView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'selectionlist';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var array[] Template default: each array('label' => plain text or '', 'valueHtml' => HTML-safe)
	 */
	public $items = array();

	/**
	 * @var string Template default: extra classes for the <ul>
	 */
	public $listClass = '';

	/**
	 * @var string Template default: extra classes for each <li>
	 */
	public $itemClass = '';

	/**
	 * @var string Template line: the disclosure's text ("Your Selections" for customers, "Selections" in the back office)
	 */
	public $heading = '';

	/**
	 * @var string Template toggle: the id of the folded table or list
	 */
	public $targetId = '';

	/**
	 * @var int Template toggle: how many selections the line has
	 */
	public $total = 0;

	/**
	 * @var array[] Template line: the line's selections by the product's pages, each array('pageId' => int,
	 *              'title' => text or '' (selections of questions without a page since), 'items' => array of
	 *              array('questionId', 'answerId', 'pageId', 'question' => text, 'answer' => text, 'priceNet' => float,
	 *              'downloadUrl' => the address of the customer's file, null for none))
	 * @see ConfigboxSelectionList::groupByPage()
	 */
	public $groups = array();

	/**
	 * @var string Template line: the line's configuration code, '' for none (or when the store does not show it)
	 */
	public $configurationCode = '';

	/**
	 * @var bool Template line: whether each answer names its price (ConfigboxSelectionList::linePricesShown())
	 */
	public $showPrices = false;

	/**
	 * @var object|null Template line: the quote or order row - the currency the prices are in
	 */
	public $doc = null;

	/**
	 * @var bool Whether this request printed the <noscript> style yet (once per page is enough)
	 */
	protected static $noScriptPrinted = false;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	/**
	 * Only its own module - the wrapper sits inside another view, whose own init calls already ran.
	 * @return string[]
	 */
	function getJsInitCallsOnce() {
		return array('configbox/selectionlist::init', 'configbox/disclosure::initOnce');
	}

	/**
	 * @return string[]
	 */
	function getJsInitCallsEach() {
		return array();
	}

	/**
	 * @return string The style that unfolds every list for a browser without JavaScript - once per page.
	 */
	function getNoScriptStyle() {
		if (self::$noScriptPrinted) {
			return '';
		}
		self::$noScriptPrinted = true;
		return '<noscript><style>.cb-selections-collapsed .cb-selection-extra{display:revert !important}.cb-selections-toggle,.cb-line-selections-toggle{display:none !important}.cb-line-selections-panel[hidden]{display:block !important}</style></noscript>';
	}

	/**
	 * @return string "Show all 23 selections"
	 */
	function getShowAllLabel() {
		return sprintf(KText::_('SELECTIONS_SHOW_ALL', 'Show all %s selections'), (int) $this->total);
	}

	/**
	 * @param float $priceNet
	 * @return string An answer's price in the document's currency, '' for none
	 */
	function getPriceHtml($priceNet) {
		if (!$this->showPrices || (float) $priceNet == 0.0) {
			return '';
		}
		return cbdocprice($priceNet, $this->doc);
	}

	/**
	 * @return bool Whether the list names its pages - only when there is more than one group
	 */
	function showsGroupTitles() {
		return count($this->groups) > 1;
	}

	/**
	 * @return string "Show fewer"
	 */
	function getShowFewerLabel() {
		return KText::_('SELECTIONS_SHOW_FEWER', 'Show fewer');
	}

}
