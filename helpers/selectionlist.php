<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxSelectionList - how many of a line's selections a quote or order page shows before
 * "Show all 23 selections".
 *
 * A configured line can carry dozens of selections; every page that lists them (the quote and order
 * pages of the store and of the customer and partner areas, the back office's quote, the classic
 * cart, checkout and order details) shows the first few and folds the rest away behind one button.
 * The rest is in the page all along - folded by a class, unfolded by configbox/selectionlist - so a
 * browser without JavaScript shows everything (the view prints a <noscript> style for that).
 *
 * Mails cannot unfold anything: they print the first few and "and 17 more selections". Documents
 * (the quote PDFs, the quotation, the order slip, the invoice) never fold - they stay complete.
 *
 * The number is the store's setting 'selections_shown_limit' (Settings, "Quote and order pages"),
 * kept in the Commerce settings store; 0 shows every selection.
 *
 * Markup: the view ConfigboxViewSelectionlist renders a whole list (template default) or, for a
 * page whose selections are table rows, only the button (template toggle). A table page marks its
 * folded rows itself with self::extraClass() and gives the table self::collapsedClass().
 *
 * @see ConfigboxViewSelectionlist, assets/javascript/selectionlist.js
 */
class ConfigboxSelectionList {

	/** The setting's key in the Commerce settings store */
	const SETTING_KEY = 'selections_shown_limit';

	/** Shown before "Show all" on an install that never set it */
	const DEFAULT_LIMIT = 6;

	/** Upper end of what the setting takes */
	const MAX_LIMIT = 999;

	/**
	 * @return int How many selections show before the rest is folded away; 0 = all of them.
	 */
	public static function getLimit() {
		$value = ConfigboxCommerce2Settings::get(self::SETTING_KEY, null);
		if ($value === null || trim((string) $value) === '') {
			return self::DEFAULT_LIMIT;
		}
		return self::normalizeLimit($value);
	}

	/**
	 * @param mixed $value What was submitted or stored
	 * @return int 0 to MAX_LIMIT
	 */
	public static function normalizeLimit($value) {
		return max(0, min(self::MAX_LIMIT, (int) $value));
	}

	/**
	 * Splits a line's selections (already filtered to the ones shown in summaries) into the ones shown
	 * at once and the folded rest.
	 *
	 * @param array $items
	 * @param int|null $limit null = the store's setting
	 * @return array{shown: array, more: array, total: int}
	 */
	public static function split($items, $limit = null) {
		$items = array_values((array) $items);
		$limit = ($limit === null) ? self::getLimit() : self::normalizeLimit($limit);
		if ($limit === 0 || count($items) <= $limit) {
			return array('shown' => $items, 'more' => array(), 'total' => count($items));
		}
		return array(
			'shown' => array_slice($items, 0, $limit),
			'more'  => array_slice($items, $limit),
			'total' => count($items),
		);
	}

	/**
	 * @return string An id for a folded list, unique also among lists injected later by XHR
	 */
	public static function newId() {
		return 'cb-selections-'.bin2hex(random_bytes(5));
	}

	/** @return string The class a folded list (or table) carries while it is folded */
	public static function collapsedClass() {
		return 'cb-selections-collapsed';
	}

	/** @return string The class of each selection that is folded away */
	public static function extraClass() {
		return 'cb-selection-extra';
	}

	/**
	 * The button that unfolds a list - for a page whose selections are table rows (the list template
	 * brings its own).
	 *
	 * @param string $targetId The id of the table (or list) that is folded
	 * @param int $total How many selections the line has
	 * @return string HTML
	 */
	public static function renderToggle($targetId, $total) {
		$view = KenedoView::getView('ConfigboxViewSelectionlist');
		$view->targetId = (string) $targetId;
		$view->total = (int) $total;
		return $view->getViewOutput('toggle');
	}

	/**
	 * A whole list of a line's selections, folded after the store's number.
	 *
	 * @param array $items Each array('label' => plain text or '', 'valueHtml' => HTML-safe value)
	 * @param array $options listClass (classes for the <ul>), itemClass (classes for each <li>)
	 * @return string HTML ('' for no items)
	 */
	public static function renderList($items, $options = array()) {
		if (count($items) === 0) {
			return '';
		}
		$view = KenedoView::getView('ConfigboxViewSelectionlist');
		$view->items = array_values($items);
		$view->listClass = isset($options['listClass']) ? (string) $options['listClass'] : '';
		$view->itemClass = isset($options['itemClass']) ? (string) $options['itemClass'] : '';
		return $view->getViewOutput('default');
	}

	/**
	 * A Commerce 2 line's frozen selections (quote-line-config / order-line-config rows) as list
	 * items: the ones shown in summaries, their output value (else the raw value).
	 *
	 * @param object[] $configs
	 * @return array[]
	 */
	public static function fromLineConfigs($configs) {
		$items = array();
		foreach ((array) $configs as $config) {
			if (!$config->show_in_overviews) {
				continue;
			}
			$value = ($config->output_value !== null && $config->output_value !== '') ? $config->output_value : $config->value;
			$items[] = array('label' => '', 'valueHtml' => hsc($value));
		}
		return $items;
	}

	/**
	 * What a mail prints after the selections it shows.
	 *
	 * @param int $count How many it leaves out
	 * @return string Plain text
	 */
	public static function getMoreText($count) {
		return ((int) $count === 1)
			? KText::_('SELECTIONS_MAIL_ONE_MORE', 'and 1 more selection')
			: sprintf(KText::_('SELECTIONS_MAIL_MORE', 'and %s more selections'), (int) $count);
	}

}
