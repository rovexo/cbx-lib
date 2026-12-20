<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The chat advisor journal's conversation list: filterable by the attention signals (errors,
 * wishes, refusals, cart success, unanalyzed), by product, by period of last activity and by a
 * search, newest activity first.
 *
 * WHY THIS IS NOT A STOCK KENEDO LIST. It looks and folds like one - same toolbar, Filters button,
 * filter row, table and pagination classes (external/kenedo/tmpl/default-table.php) - but its rows
 * do not come from KenedoModel::getRecords(). That query is assembled from the properties'
 * getWheres(), and what this list filters by is not a property: "has at least one refusal", a
 * search that reaches into the turns and events of each conversation, never the back-office
 * assistant's own conversations, a period of last activity. The stat cards need the same
 * conditions as an aggregate, and the Signals column is eight counters in one cell. So the model
 * has its own query (ConfigboxModelChatConversations::getJournalList()), the filters are a plain
 * GET form - a filtered journal is a link one can send - and the markup is the stock list's.
 *
 * @see ConfigboxControllerAdminchatconversations
 */
class ConfigboxViewAdminchatconversations extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminchatconversations';

	/** The page sizes the stock list offers (KenedoViewHelper::getListPagination()), without "All". */
	const PAGE_SIZES = array(5, 10, 15, 20, 25, 30, 50, 100);

	/**
	 * @return string[]
	 */
	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'cadv-journal';
		return $classes;
	}

	/** @var object[] Conversation rows incl. product_title */
	public $conversations;

	/** @var array The active filters, as handed back to the filter form */
	public $filters;

	/** @var int Total rows matching the filters */
	public $total;

	/** @var int */
	public $limit = 50;

	/** @var int */
	public $offset;

	/** @var object[] id + title of every product that appears in the journal, for the filter */
	public $productOptions;

	/** @var object Aggregates over the filtered set, for the header cards */
	public $stats;

	/** @var bool Whether any filter or search narrows the list (the stat cards say so) */
	public $isFiltered;

	/** @var string The period picker of the filter row */
	public $periodPickerHtml;

	/** @var string The status line of the scheduled analysis, with the button that runs it once */
	public $scheduleStatusHtml;

	/** @var string The Humans / Agents / Both switch */
	public $sourceSwitchHtml;

	/** @var string human, agent or both */
	public $source;

	/**
	 * @return ConfigboxModelChatConversations
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelChatConversations');
	}

	/**
	 * @return string[]
	 */
	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/adminChatConversation::initJournalListOnce';
		return $calls;
	}

	/**
	 * The list is swapped in place on every filter change (see the module), so what is bound to
	 * elements of the view rather than delegated has to be bound again on each new copy.
	 *
	 * @return string[]
	 */
	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminChatConversation::initJournalList';
		return $calls;
	}

	/**
	 * The info icon that explains a filter: Kenedo's tooltip (hover and keyboard focus open it), its
	 * trigger named for screen readers after the control it explains.
	 *
	 * @param string $controlLabel What the control is called on screen
	 * @param string $text The explanation, plain text
	 * @return string HTML
	 */
	public static function getHelpIcon($controlLabel, $text) {
		$trigger = '<span class="fa fa-info-circle" aria-hidden="true"></span>'
			.'<span class="visually-hidden">'.hsc(sprintf(KText::_('CHAT_JOURNAL_FILTER_TIP_ABOUT', 'What %s means'), $controlLabel)).'</span>';
		return '<span class="cadv-filter-help">'.KenedoHtml::getTooltip($trigger, hsc($text)).'</span>';
	}

	function getPageTitle() {
		return KText::_('Conversation Journal');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/chatadvisorjournal.css';
		$urls[] = ConfigboxPeriodPickerHelper::getStyleSheetUrl();
		return $urls;
	}

	/**
	 * The list's address with the filters in use - what the pagination and the page size link to.
	 *
	 * @param array $overrides request parameters to set on top (limitstart, limit)
	 * @return string
	 */
	function getListUrl(array $overrides = array()) {

		$query = array();

		foreach ($this->filters as $key => $value) {
			if ($value === '' || $value === 0) {
				continue;
			}
			// The switch is not one of the filters that fold: both is the absence of the parameter.
			if ($key === 'source' && $value === ConfigboxAgentJournalHelper::SOURCE_BOTH) {
				continue;
			}
			$query[($key === 'search') ? 'search' : 'filter_'.$key] = $value;
		}

		if ($this->limit !== 50) {
			$query['limit'] = $this->limit;
		}

		foreach ($overrides as $key => $value) {
			if ($value === '') {
				unset($query[$key]);
				continue;
			}
			$query[$key] = $value;
		}

		$url = 'index.php?option=com_configbox&controller=adminchatconversations';

		foreach ($query as $key => $value) {
			$url .= '&'.$key.'='.rawurlencode((string) $value);
		}

		return KLink::getRoute($url, false);

	}

	function prepareTemplateVars() {

		$this->addViewCssClasses();

		$this->pageTitle = $this->getPageTitle();

		$model = $this->getDefaultModel();

		// A period nobody offers reads as no period, so a mistyped link shows the whole journal
		// instead of an unexplained empty list.
		$period = KRequest::getString('filter_period', '');
		if ($model->resolveJournalPeriod($period) === null) {
			$period = '';
		}

		$this->source = ConfigboxAgentJournalHelper::cleanSource(KRequest::getString('filter_source', ''));

		$this->filters = array(
			'source'          => $this->source,
			'search'          => trim(KRequest::getString('search', '')),
			'product_id'      => KRequest::getInt('filter_product_id', 0),
			'period'          => $period,
			'with_errors'     => KRequest::getInt('filter_with_errors', 0),
			'with_wishes'     => KRequest::getInt('filter_with_wishes', 0),
			'with_unfulfilled'=> KRequest::getInt('filter_with_unfulfilled', 0),
			'with_refusals'   => KRequest::getInt('filter_with_refusals', 0),
			'with_stuck'      => KRequest::getInt('filter_with_stuck', 0),
			'with_findings'   => KRequest::getInt('filter_with_findings', 0),
			'with_unacted_cues' => KRequest::getInt('filter_with_unacted_cues', 0),
			'with_selections' => KRequest::getInt('filter_with_selections', 0),
			'in_cart'         => KRequest::getInt('filter_in_cart', 0),
			'unanalyzed'      => KRequest::getInt('filter_unanalyzed', 0),
			'review_given_up' => KRequest::getInt('filter_review_given_up', 0),
			'unhappy'         => KRequest::getInt('filter_unhappy', 0),
		);

		$limit = KRequest::getInt('limit', 50);
		$this->limit = in_array($limit, self::PAGE_SIZES, true) ? $limit : 50;

		$this->offset = max(0, KRequest::getInt('limitstart', 0));

		$this->total = $model->getJournalList($this->filters, 0, 0, true);

		// A page past the end (a filter narrowed the list since the link was made) is the last one.
		if ($this->offset >= $this->total) {
			$this->offset = ($this->total > 0) ? (int) (floor(($this->total - 1) / $this->limit) * $this->limit) : 0;
		}

		$this->conversations = $model->getJournalList($this->filters, $this->limit, $this->offset);

		$db = KenedoPlatform::getDb();

		$db->setQuery("
		SELECT DISTINCT c.`product_id` AS id, s.`text` AS title
		FROM `#__configbox_chat_conversations` AS c
		LEFT JOIN `#__configbox_strings` AS s
			ON s.`type` = 1 AND s.`key` = c.`product_id` AND s.`language_tag` = '".$db->getEscaped(KText::getLanguageTag())."'
		WHERE c.`product_id` > 0 AND c.`persona` <> '".ConfigboxChatAdvisorHelper::PERSONA_AUTHOR."'
		ORDER BY s.`text`");
		$this->productOptions = $db->loadObjectList();

		// Over the FILTERED set, so the cards describe the list under them - whole-journal
		// numbers over a filtered list read as if the filter had failed.
		$this->stats = $model->getJournalStats($this->filters);

		$view = $this;
		$this->sourceSwitchHtml = ConfigboxAgentJournalHelper::renderSourceSwitch($this->source, function($source) use ($view) {
			return $view->getListUrl(array('filter_source' => $source, 'limitstart' => 0));
		}, self::getHelpIcon(
			KText::_('AGENTJOURNAL_SOURCE_LABEL', 'Show what came from'),
			KText::_('CHAT_JOURNAL_SOURCE_TIP', 'Humans shows the conversations visitors had with your own assistant. Agents shows the sessions of your customers\' own AI assistants in your store, one per connected assistant and day. Both shows all of them.')
		));

		$this->isFiltered = false;
		foreach ($this->filters as $key => $value) {
			// The switch sits above the filters and is not one of them.
			if ($key === 'source') {
				continue;
			}
			if (!empty($value)) {
				$this->isFiltered = true;
				break;
			}
		}

		// The map's shortcuts and their wording, for the spans the journal offers; "All" is no filter.
		$shortcuts = ConfigboxCommerce2Territory::getPeriodShortcuts();
		$titles = ConfigboxCommerce2Territory::getPeriods();
		$offered = array_merge(array('all'), array_keys($model->getJournalPeriods()));

		$this->periodPickerHtml = ConfigboxPeriodPickerHelper::render(array(
			'id'        => 'cadv-period',
			'class'     => 'cadv-period',
			'label'     => KText::_('CHAT_JOURNAL_PERIOD_LABEL', 'Last activity'),
			'shortcuts' => array_intersect_key($shortcuts, array_flip($offered)),
			'titles'    => array_intersect_key($titles, array_flip($offered)),
			'active'    => ($this->filters['period'] === '') ? 'all' : $this->filters['period'],
			'help'      => self::getHelpIcon(
				KText::_('CHAT_JOURNAL_PERIOD_LABEL', 'Last activity'),
				KText::_('CHAT_JOURNAL_PERIOD_TIP', 'Counts the day of a conversation\'s latest message. A conversation that started earlier is included when it went on within the period.')
			),
		));

		$this->scheduleStatusHtml = ConfigboxChatAnalysisScheduleHelper::renderStatusBar(true);

	}

}
