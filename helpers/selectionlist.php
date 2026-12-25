<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxSelectionList - how many of a line's selections a quote or order page shows before
 * "Show all 23 selections".
 *
 * A configured line can carry dozens of selections; every page that lists them (the back office's
 * quote, the classic cart, checkout and order details) shows the first few and folds the rest away
 * behind one button. The Commerce 2 quote and order pages of the customer and partner areas show the
 * first few as a one-line summary instead, with "Your Selections" opening every question and answer by
 * the product's pages (renderLineDetails(), in the reader's language - resolveLineConfigs()).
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

	/** configbox_strings types of the titles a line's selections are named with (`key` is unique only within a type) */
	const STRING_TYPE_PAGE = 3;
	const STRING_TYPE_QUESTION = 4;
	const STRING_TYPE_ANSWER = 5;

	/**
	 * @var array[] language tag => type => key => text, the titles read so far in this request
	 */
	protected static $titles = array();

	/**
	 * A Commerce 2 document's frozen selections (quote-line-config / order-line-config rows), as the reader
	 * reads them: the ones shown in summaries, each named in the reader's language where the question and
	 * the answer still exist, else as frozen with the line (the language the document was made in).
	 *
	 * What shows for a question or an answer deleted since: the frozen text - the line was agreed with it,
	 * and a document never loses a selection because the catalogue changed. A value typed by the customer
	 * (no answer) is always the frozen one. A question whose page is gone joins the last group, which has
	 * no title.
	 *
	 * @param array $configsByLine line id => config rows, in their frozen order
	 * @return array[] line id => items, each array('questionId' => int|null, 'answerId' => int|null,
	 *                 'pageId' => int (0: none), 'question' => text, 'answer' => text, 'priceNet' => float,
	 *                 'downloadUrl' => the address of the customer's file, null for none)
	 */
	public static function resolveLineConfigs($configsByLine) {

		$questionIds = array();
		$answerIds = array();
		foreach ((array) $configsByLine as $configs) {
			foreach ((array) $configs as $config) {
				if ($config->question_id) { $questionIds[] = (int) $config->question_id; }
				if ($config->answer_id) { $answerIds[] = (int) $config->answer_id; }
			}
		}

		$pageOfQuestion = self::getPageIds($questionIds);
		$questionOfAnswer = self::getQuestionIdsOfAnswers($answerIds);
		$questionTitles = self::getTitles(self::STRING_TYPE_QUESTION, array_keys($pageOfQuestion));
		$answerTitles = self::getTitles(self::STRING_TYPE_ANSWER, array_keys($questionOfAnswer));

		$out = array();

		foreach ((array) $configsByLine as $lineId => $configs) {
			$items = array();
			foreach ((array) $configs as $config) {
				if (!$config->show_in_overviews) {
					continue;
				}
				$questionId = $config->question_id ? (int) $config->question_id : null;
				$answerId = $config->answer_id ? (int) $config->answer_id : null;
				// A number the customer typed, stored as if it were an answer (until 4.0.1): another question's answer
				if ($answerId && isset($questionOfAnswer[$answerId]) && $questionOfAnswer[$answerId] !== $questionId) {
					$answerId = null;
				}
				$snapshot = json_decode((string) $config->question_snapshot, true);
				$frozenQuestion = (is_array($snapshot) && isset($snapshot['question_title'])) ? (string) $snapshot['question_title'] : '';
				$frozenAnswer = ($config->output_value !== null && $config->output_value !== '') ? (string) $config->output_value : (string) $config->value;

				$questionType = (is_array($snapshot) && isset($snapshot['question_type'])) ? (string) $snapshot['question_type'] : '';

				$items[] = array(
					'questionId' => $questionId,
					'answerId'   => $answerId,
					'pageId'     => ($questionId && isset($pageOfQuestion[$questionId])) ? $pageOfQuestion[$questionId] : 0,
					'question'   => ($questionId && !empty($questionTitles[$questionId])) ? $questionTitles[$questionId] : $frozenQuestion,
					'answer'     => ($answerId && !empty($answerTitles[$answerId])) ? $answerTitles[$answerId] : $frozenAnswer,
					'priceNet'   => (float) $config->price_net,
					'downloadUrl' => ConfigboxQuestion::getDownloadUrlOf($questionType, $config->value),
				);
			}
			$out[$lineId] = $items;
		}

		return $out;
	}

	/**
	 * A line's selections grouped by the product's pages, in the pages' order (the selections keep their
	 * frozen order within a page); the selections of questions without a page since come last, in a group
	 * without a title.
	 *
	 * @param array[] $items One line's items from resolveLineConfigs()
	 * @return array[] Each array('pageId' => int, 'title' => text or '', 'items' => array[])
	 */
	public static function groupByPage($items) {

		$byPage = array();
		foreach ((array) $items as $item) {
			$byPage[(int) $item['pageId']][] = $item;
		}

		$pageIds = array_filter(array_keys($byPage));
		$order = self::getPageOrdering($pageIds);
		$titles = self::getTitles(self::STRING_TYPE_PAGE, $pageIds);

		usort($pageIds, function($a, $b) use ($order) {
			return array($order[$a] ?? PHP_INT_MAX, $a) <=> array($order[$b] ?? PHP_INT_MAX, $b);
		});

		$groups = array();
		foreach ($pageIds as $pageId) {
			$groups[] = array('pageId' => $pageId, 'title' => isset($titles[$pageId]) ? $titles[$pageId] : '', 'items' => $byPage[$pageId]);
		}
		if (isset($byPage[0])) {
			$groups[] = array('pageId' => 0, 'title' => '', 'items' => $byPage[0]);
		}

		return $groups;
	}

	/**
	 * Whether a line's selections may name their prices - every gate a price passes elsewhere: the page
	 * shows money at all ($pricesShown: a released quote, an order, not the customer of a sales partner, a
	 * customer group that sees prices), the product shows what an answer costs (both its switches,
	 * ConfigboxConfiguratorApiHelper::productPriceVisibility(), which fails closed), and the line has no price of
	 * its own - beside a special price what a single choice costs does not add up (as in the quote's
	 * projection, Commerce2QuoteService).
	 *
	 * @param object $line A quote or order line row
	 * @param bool $pricesShown
	 * @return bool
	 */
	public static function linePricesShown($line, $pricesShown) {
		if (!$pricesShown) {
			return false;
		}
		if (isset($line->price_override_net) && $line->price_override_net !== null && $line->price_override_net !== '') {
			return false;
		}
		if (empty($line->product_id)) {
			return false;
		}
		$visibility = ConfigboxConfiguratorApiHelper::productPriceVisibility((int) $line->product_id);
		return !empty($visibility['questionPrices']);
	}

	/**
	 * A Commerce 2 line's selections: the one-line summary (the store's number of answers, then "and 5
	 * more selections") and a disclosure "Your Selections" that opens the whole list - question and answer
	 * by the product's pages, each answer's price where it may be shown, the configuration code at the end.
	 * Closed to begin with. The quote and order pages of the customer and partner areas use it.
	 *
	 * @param array[] $items The line's items from resolveLineConfigs()
	 * @param array $options configurationCode (string, '' for none), showPrices (bool, see linePricesShown()),
	 *                       doc (the quote or order row: the currency of the prices), listClass (classes
	 *                       for the summary's <ul>), heading (the disclosure's text; default "Your Selections",
	 *                       the back office passes its own "Selections")
	 * @return string HTML ('' for no items)
	 */
	public static function renderLineDetails($items, $options = array()) {
		if (count($items) === 0) {
			return '';
		}
		$view = KenedoView::getView('ConfigboxViewSelectionlist');
		$view->items = array();
		foreach ($items as $item) {
			$view->items[] = array('label' => '', 'valueHtml' => hsc($item['answer']));
		}
		$view->groups = self::groupByPage($items);
		$view->configurationCode = isset($options['configurationCode']) ? (string) $options['configurationCode'] : '';
		$view->showPrices = !empty($options['showPrices']);
		$view->doc = isset($options['doc']) ? $options['doc'] : null;
		$view->listClass = isset($options['listClass']) ? (string) $options['listClass'] : '';
		$view->heading = isset($options['heading']) ? (string) $options['heading'] : KText::_('Your Selections');
		$view->targetId = self::newId();
		return $view->getViewOutput('line');
	}

	/**
	 * A line's configuration code as customers see it, under the product title in the cart and on quote and order pages
	 * (view selectionlist, template code).
	 *
	 * @param string|null $code
	 * @return string HTML; '' without a code, or while the setting `show_configuration_code` is off
	 */
	public static function renderCode($code) {

		if ((string) $code === '' || CbSettings::getInstance()->get('show_configuration_code') != '1') {
			return '';
		}

		$view = KenedoView::getView('ConfigboxViewSelectionlist');
		$view->configurationCode = (string) $code;
		return $view->getViewOutput('code');
	}

	/**
	 * @param int[] $questionIds
	 * @return int[] question id => page id, for the questions that still exist (page id 0 when the page is gone)
	 */
	protected static function getPageIds($questionIds) {
		$questionIds = array_values(array_unique(array_filter(array_map('intval', (array) $questionIds))));
		if (!$questionIds) {
			return array();
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT q.`id`, IF(p.`id` IS NULL, 0, p.`id`) AS `page_id`
			FROM `#__configbox_questions` AS q
			LEFT JOIN `#__configbox_pages` AS p ON p.`id` = q.`page_id`
			WHERE q.`id` IN (:ids)", array('ids' => $questionIds));
		$out = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$out[(int) $row->id] = (int) $row->page_id;
		}
		return $out;
	}

	/**
	 * @param int[] $answerIds
	 * @return int[] answer id => the question it belongs to, of the ones that still exist
	 */
	protected static function getQuestionIdsOfAnswers($answerIds) {
		$answerIds = array_values(array_unique(array_filter(array_map('intval', (array) $answerIds))));
		if (!$answerIds) {
			return array();
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `question_id` FROM `#__configbox_answers` WHERE `id` IN (:ids)", array('ids' => $answerIds));
		return array_map('intval', (array) $db->loadResultList('id', 'question_id'));
	}

	/**
	 * @param int[] $pageIds
	 * @return int[] page id => its position among its product's pages
	 */
	protected static function getPageOrdering($pageIds) {
		$pageIds = array_values(array_unique(array_filter(array_map('intval', (array) $pageIds))));
		if (!$pageIds) {
			return array();
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `ordering` FROM `#__configbox_pages` WHERE `id` IN (:ids)", array('ids' => $pageIds));
		$out = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$out[(int) $row->id] = (int) $row->ordering;
		}
		return $out;
	}

	/**
	 * Titles in the reader's language, else in the store's main language; remembered for the request.
	 *
	 * @param int $type self::STRING_TYPE_*
	 * @param int[] $keys
	 * @return string[] key => title, empty titles left out
	 */
	protected static function getTitles($type, $keys) {

		// The language being written in: a document's or a mail's is its customer's, not the page's
		$tag = (string) KText::getLanguageTag();
		$keys = array_values(array_unique(array_filter(array_map('intval', (array) $keys))));
		if (!isset(self::$titles[$tag][$type])) {
			self::$titles[$tag][$type] = array();
		}
		$known =& self::$titles[$tag][$type];

		$missing = array_values(array_diff($keys, array_keys($known)));
		if ($missing) {
			$found = self::readStrings($type, $missing, $tag);
			$fallbackTag = KenedoLanguageHelper::getFallbackLanguageTag($type, $tag);
			$notFound = array_values(array_diff($missing, array_keys($found)));
			if ($fallbackTag !== NULL && $notFound) {
				$found += self::readStrings($type, $notFound, $fallbackTag);
			}
			foreach ($missing as $key) {
				$known[$key] = isset($found[$key]) ? $found[$key] : '';
			}
		}

		$out = array();
		foreach ($keys as $key) {
			if ($known[$key] !== '') {
				$out[$key] = $known[$key];
			}
		}
		return $out;
	}

	/**
	 * @param int $type
	 * @param int[] $keys
	 * @param string $languageTag
	 * @return string[] key => text, empty texts left out
	 */
	protected static function readStrings($type, $keys, $languageTag) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT `key`, `text` FROM `#__configbox_strings`
			WHERE `type` = :type AND `language_tag` = :tag AND `key` IN (:keys)",
			array('type' => (int) $type, 'tag' => (string) $languageTag, 'keys' => array_values($keys)));
		$out = array();
		foreach ((array) $db->loadObjectList() as $row) {
			if (trim((string) $row->text) !== '') {
				$out[(int) $row->key] = (string) $row->text;
			}
		}
		return $out;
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
