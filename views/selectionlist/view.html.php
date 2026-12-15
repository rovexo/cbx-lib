<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A line's selections on a quote or order page: the first few, then "Show all 23 selections".
 *
 * Rendered inside other views through ConfigboxSelectionList::renderList() (template default - the
 * whole list) and ::renderToggle() (template toggle - only the button, for pages whose selections are
 * table rows). Its wrapper carries the init call that loads configbox/selectionlist, which unfolds and
 * folds the list; without JavaScript the <noscript> style shows every selection and hides the button.
 *
 * @see ConfigboxSelectionList
 */
class ConfigboxViewSelectionlist extends KenedoView {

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
	 * @var string Template toggle: the id of the folded table or list
	 */
	public $targetId = '';

	/**
	 * @var int Template toggle: how many selections the line has
	 */
	public $total = 0;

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
		return array('configbox/selectionlist::init');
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
		return '<noscript><style>.cb-selections-collapsed .cb-selection-extra{display:revert !important}.cb-selections-toggle{display:none !important}</style></noscript>';
	}

	/**
	 * @return string "Show all 23 selections"
	 */
	function getShowAllLabel() {
		return sprintf(KText::_('SELECTIONS_SHOW_ALL', 'Show all %s selections'), (int) $this->total);
	}

	/**
	 * @return string "Show fewer"
	 */
	function getShowFewerLabel() {
		return KText::_('SELECTIONS_SHOW_FEWER', 'Show fewer');
	}

}
