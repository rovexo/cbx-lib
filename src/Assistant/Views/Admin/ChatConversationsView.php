<?php

namespace Rovexo\CbxCore\Assistant\Views\Admin;

use ConfigboxAgentJournalHelper;
use ConfigboxChatAdvisorHelper;
use ConfigboxChatAnalysisScheduleHelper;
use ConfigboxChatJournalHelper;
use ConfigboxChatOutcomeHelper;
use ConfigboxChatReviewAttemptsHelper;
use ConfigboxPeriodPickerHelper;
use ConfigboxScheduledJobsHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Assistant\Controllers\Admin\ChatConversationsController as ConfigboxControllerAdminchatconversations;
use Rovexo\CbxCore\Assistant\Models\ChatConversationsModel as ConfigboxModelChatConversations;
use Rovexo\CbxCore\Assistant\Views\Admin\ChatConversationsView as ConfigboxViewAdminchatconversations;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;

use function array_column;
use function array_filter;
use function array_flip;
use function array_intersect_key;
use function array_keys;
use function array_merge;
use function gmdate;
use function implode;
use function in_array;
use function is_array;
use function max;
use function min;
use function preg_quote;
use function preg_split;
use function round;
use function sprintf;

/**
 * Every conversation with the assistant, the latest first: what the visitor asked first, about which product, how far
 * they got and what stands out. A second tab holds the sessions of customers' own AI agents.
 *
 * WHY THIS IS NOT A STOCK KENEDO LIST. Its rows do not come from KenedoModel::getRecords(): what it filters by is not a
 * property but a condition ("left after something was not possible", a search that reaches into every message), and the
 * figures need the same conditions as an aggregate. So the model has queries of its own
 * (ConfigboxModelChatConversations::getJournalList()), and the filters are a plain GET form - a filtered list is a link
 * one can send. The script loads every change in place (configbox/adminChatConversation).
 *
 * CUSTOMIZING IT. Each part is a template of its own (tmpl/), loaded with renderView(). What can be ticked under "What
 * happened" goes through onConfigboxChatJournalSignals(&$groups, $source), the flags of a row through
 * onConfigboxChatJournalFlags(&$flags, $conversation).
 *
 * @see ConfigboxControllerAdminchatconversations
 */
#[LegacyName('ConfigboxViewAdminchatconversations')]
class ChatConversationsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminchatconversations';

	public $component = 'com_configbox';
	public $controllerName = 'adminchatconversations';

	/** @var array The filters in use - ConfigboxChatJournalHelper::readFilters() */
	public $filters = array();

	/** @var string human or agent: the open tab */
	public $source;

	/** @var array[] The tabs: key, label, count, url, active */
	public $tabs = array();

	/** @var object[] The conversations on show, with title, flags, stageLabel, url - for sessions actor, agent, outcome */
	public $conversations = array();

	/** @var array[] The same by day: title, items */
	public $days = array();

	/** @var object The conversation the part `row` or `agentrow` draws */
	public $rowItem;

	/** @var int How many match the filters */
	public $total = 0;

	/** @var int How many there are in the tab with the period and product chosen, whatever was ticked or searched for */
	public $totalUnfiltered = 0;

	/** @var int How many there are at all in the tab */
	public $totalEver = 0;

	/** @var int How many are on show at most */
	public $limit = ConfigboxChatJournalHelper::STEP;

	/** @var array[] The four figures: stage, number, percent, label, short, url, active */
	public $figures = array();

	/** @var array[] "What happened": title, options (key, label, count, checked) */
	public $signalGroups = array();

	/** @var int How many of them are ticked */
	public $signalsActive = 0;

	/** @var array[] What narrows the list: label, url without it */
	public $chips = array();

	/** @var string[] The periods to choose from */
	public $periods = array();

	/** @var string[] The first and the last day of a period of one's own, '' without one */
	public $periodRange = array('', '');

	/** @var object[] id, title - the products (or, for the agents' tab, the customers) to choose from */
	public $choices = array();

	/** @var array How the learning stands - prepareLearning() */
	public $learning = array();

	/** @var array|null What to offer when nothing matches: heading, elsewhere (number), url */
	public $empty = null;

	/**
	 * @return ConfigboxModelChatConversations
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelChatConversations');
	}

	/**
	 * @return string[]
	 */
	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'cadv-conversations';
		return $classes;
	}

	/**
	 * @return string[]
	 */
	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/adminChatConversation::initJournalListOnce';
		return $calls;
	}

	function getPageTitle() {
		return KText::_('CHAT_JOURNAL_TITLE', 'Conversations');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/conversations.css';
		return $urls;
	}

	/**
	 * @param array    $change filter => value, '' takes one out
	 * @param int|null $limit
	 * @return string The address of the list with the filters in use, changed as asked
	 */
	public function getListUrl(array $change = array(), $limit = null) {
		return ConfigboxChatJournalHelper::getListUrl($this->filters, $change, ($limit === null) ? ConfigboxChatJournalHelper::STEP : $limit);
	}

	/**
	 * @return bool Whether this is the tab of the customers' AI agents
	 */
	public function isAgents() {
		return ($this->source === ConfigboxAgentJournalHelper::SOURCE_AGENT);
	}

	function prepareTemplateVars() {

		$this->addViewCssClasses();
		$this->pageTitle = $this->getPageTitle();

		$query = array('search' => KRequest::getString('search', ''));
		foreach (array_merge(array('source', 'period', 'product_id', 'customer_id', 'stage'), array_keys($this->getDefaultModel()->getJournalSignals())) as $name) {
			$query['filter_'.$name] = KRequest::getString('filter_'.$name, '');
		}

		$this->filters = ConfigboxChatJournalHelper::readFilters($query);
		$this->source = $this->filters['source'];
		$this->limit = max(ConfigboxChatJournalHelper::STEP, min(ConfigboxChatJournalHelper::MOST, KRequest::getInt('limit', ConfigboxChatJournalHelper::STEP)));

		$this->prepareCounts();
		$this->prepareSignals();
		$this->prepareChoices();
		$this->prepareChips();
		$this->prepareConversations();
		$this->prepareLearning();

		if (!$this->conversations) {
			$this->prepareEmpty();
		}
	}

	/**
	 * The filters without what was ticked and searched for: what the figures count.
	 *
	 * @return array
	 */
	protected function getBaseFilters() {
		return array_intersect_key($this->filters, array_flip(array('source', 'period', 'product_id', 'customer_id', 'match')));
	}

	protected function prepareCounts() {

		$model = $this->getDefaultModel();

		$labels = array(
			ConfigboxAgentJournalHelper::SOURCE_HUMAN => KText::_('CHAT_JOURNAL_TAB_VISITORS', 'Visitors'),
			ConfigboxAgentJournalHelper::SOURCE_AGENT => KText::_('CHAT_JOURNAL_TAB_AGENTS', 'Customers\' AI agents'),
		);

		foreach ($labels as $source => $label) {
			$count = $model->getJournalList(array('source' => $source), 0, 0, true);
			$this->tabs[] = array(
				'key'    => $source,
				'label'  => $label,
				'count'  => $count,
				'active' => ($source === $this->source),
				// The period stays when changing tabs; what was asked of the other one does not
				'url'    => ConfigboxChatJournalHelper::getListUrl(array('source' => $source, 'period' => $this->filters['period'])),
			);
			if ($source === $this->source) {
				$this->totalEver = $count;
			}
		}

		if ($this->isAgents()) {
			$this->totalUnfiltered = $model->getJournalList($this->getBaseFilters(), 0, 0, true);
			return;
		}

		$funnel = $model->getJournalFunnel($this->getBaseFilters());
		$this->totalUnfiltered = $funnel[ConfigboxChatOutcomeHelper::STAGE_ASKED];

		$labels = $this->getFigureLabels();
		$short = $this->getFigureLabels(true);

		foreach ($funnel as $stage => $number) {
			$active = ((int) $this->filters['stage'] === $stage);
			$this->figures[] = array(
				'stage'   => $stage,
				'number'  => $number,
				'percent' => $this->totalUnfiltered ? (int) round($number / $this->totalUnfiltered * 100) : 0,
				'label'   => $labels[$stage],
				'short'   => $short[$stage],
				'active'  => $active,
				// Pressed again, it shows everything again
				'url'     => $this->getListUrl(array('stage' => ($active || $stage === ConfigboxChatOutcomeHelper::STAGE_ASKED) ? '' : $stage)),
			);
		}
	}

	/**
	 * @param bool $short For a phone
	 * @return string[] stage => what the figure counts
	 */
	public function getFigureLabels($short = false) {

		if ($short) {
			return array(
				ConfigboxChatOutcomeHelper::STAGE_ASKED      => KText::_('CHAT_STAGE_ASKED', 'Asked'),
				ConfigboxChatOutcomeHelper::STAGE_CONFIGURED => KText::_('CHAT_STAGE_CONFIGURED', 'Configured'),
				ConfigboxChatOutcomeHelper::STAGE_CART       => KText::_('CHAT_FIGURE_SHORT_CART', 'Cart'),
				ConfigboxChatOutcomeHelper::STAGE_ONWARD     => KText::_('CHAT_FIGURE_SHORT_ONWARD', 'Checkout'),
			);
		}

		return array(
			ConfigboxChatOutcomeHelper::STAGE_ASKED      => KText::_('CHAT_JOURNAL_TITLE', 'Conversations'),
			ConfigboxChatOutcomeHelper::STAGE_CONFIGURED => KText::_('CHAT_FIGURE_CONFIGURED', 'Configured something'),
			ConfigboxChatOutcomeHelper::STAGE_CART       => KText::_('CHAT_FIGURE_CART', 'Put it in the cart'),
			ConfigboxChatOutcomeHelper::STAGE_ONWARD     => KText::_('CHAT_STAGE_ONWARD', 'On to checkout or quote'),
		);
	}

	/**
	 * What can be ticked under "What happened". Keys are those of ConfigboxModelChatConversations::getJournalSignals().
	 *
	 * @return array[] title, options (key => label)
	 */
	protected function getSignalGroups() {

		if ($this->isAgents()) {
			$groups = array(
				array('title' => KText::_('CHAT_SIGNALS_WRONG', 'Went wrong'), 'options' => array(
					'with_errors'   => KText::_('CHAT_SIGNAL_AGENT_ERROR', 'A request failed'),
					'with_refusals' => KText::_('CHAT_SIGNAL_AGENT_REFUSED', 'Your store refused something'),
					'with_stuck'    => KText::_('CHAT_SIGNAL_CIRCLES', 'Went in circles'),
				)),
				array('title' => KText::_('CHAT_SIGNALS_KNOW', 'Worth knowing'), 'options' => array(
					'with_wishes'        => KText::_('CHAT_AGENT_ENDED_REPORT', 'Told you about a problem'),
					'with_findings'      => KText::_('CHAT_SIGNAL_AGENT_FINDINGS', 'Your store noticed something odd'),
					'has_recommendation' => KText::_('CHAT_SIGNAL_RECOMMENDATION', 'Led to a recommendation'),
					'in_cart'            => KText::_('CHAT_SIGNAL_AGENT_CART', 'Put something in the cart'),
				)),
			);
		}
		else {
			$groups = array(
				array('title' => KText::_('CHAT_SIGNALS_WRONG', 'Went wrong'), 'options' => array(
					'with_errors'       => KText::_('CHAT_SIGNAL_NO_ANSWER', 'The assistant did not answer'),
					'left_refused'      => KText::_('CHAT_SIGNAL_LEFT_REFUSED', 'Left after something was not possible'),
					'with_circles'      => KText::_('CHAT_SIGNAL_CIRCLES', 'Went in circles'),
					'unhappy'           => KText::_('CHAT_SIGNAL_UNHAPPY', 'Visitor was unhappy'),
					'with_unacted_cues' => KText::_('CHAT_SIGNAL_MISSED_HINT', 'The assistant missed a hint'),
				)),
				array('title' => KText::_('CHAT_SIGNALS_KNOW', 'Worth knowing'), 'options' => array(
					'with_unfulfilled'   => KText::_('CHAT_SIGNAL_ASKED_MISSING', 'Asked for something you do not have'),
					'has_recommendation' => KText::_('CHAT_SIGNAL_RECOMMENDATION', 'Led to a recommendation'),
					'configured_left'    => KText::_('CHAT_SIGNAL_CONFIGURED_LEFT', 'Configured and left'),
				)),
			);
		}

		$groups[] = array('title' => KText::_('CHAT_SIGNALS_LEARNING', 'Learning from it'), 'options' => array(
			'unanalyzed'      => KText::_('CHAT_SIGNAL_NOT_LEARNED', 'Not learned from yet'),
			'review_given_up' => KText::_('CHAT_SIGNAL_NOT_READABLE', 'Could not be read by the AI'),
		));

		KenedoObserver::triggerEvent('onConfigboxChatJournalSignals', array(&$groups, $this->source));

		return $groups;
	}

	protected function prepareSignals() {

		$groups = $this->getSignalGroups();

		$offered = array();
		foreach ($groups as $group) {
			$offered += $group['options'];
		}

		// A link from elsewhere may ask for a flag that is not offered here: it is, then, so that it can be taken off
		$other = array();
		foreach ($this->getOtherSignalLabels() as $key => $label) {
			if (!empty($this->filters[$key]) && !isset($offered[$key])) {
				$other[$key] = $label;
			}
		}
		if ($other) {
			$groups[] = array('title' => KText::_('CHAT_SIGNALS_OTHER', 'Also filtered by'), 'options' => $other);
			$offered += $other;
		}

		$counts = $this->getDefaultModel()->getJournalSignalCounts($this->filters, array_keys($offered));

		foreach ($groups as $group) {
			$options = array();
			foreach ($group['options'] as $key => $label) {
				$checked = !empty($this->filters[$key]);
				$this->signalsActive += $checked ? 1 : 0;
				$options[] = array('key' => $key, 'label' => $label, 'count' => isset($counts[$key]) ? $counts[$key] : 0, 'checked' => $checked);
			}
			$this->signalGroups[] = array('title' => $group['title'], 'options' => $options);
		}
	}

	/**
	 * Flags older links and other screens ask for.
	 *
	 * @return string[] key => label
	 */
	protected function getOtherSignalLabels() {
		return array(
			'with_errors'     => KText::_('CHAT_SIGNAL_NO_ANSWER', 'The assistant did not answer'),
			'with_wishes'     => KText::_('CHAT_SIGNAL_WISHES', 'Something was missing'),
			'with_refusals'   => KText::_('CHAT_SIGNAL_REFUSED', 'Something was not possible'),
			'with_stuck'      => KText::_('CHAT_SIGNAL_STUCK', 'A change did not hold'),
			'with_findings'   => KText::_('CHAT_SIGNAL_AGENT_FINDINGS', 'Your store noticed something odd'),
			'with_selections' => KText::_('CHAT_SIGNAL_ASSISTANT_CHOSE', 'The assistant chose something'),
			'in_cart'         => KText::_('CHAT_STAGE_CART', 'In the cart'),
		);
	}

	protected function prepareChoices() {

		$this->periods = array(
			''    => KText::_('CHAT_JOURNAL_PERIOD_ALL', 'Any time'),
			'1d'  => KText::_('CHAT_JOURNAL_PERIOD_DAY', 'Last 24 hours'),
			'7d'  => KText::_('CHAT_JOURNAL_PERIOD_WEEK', 'Last 7 days'),
			'30d' => KText::_('CHAT_JOURNAL_PERIOD_MONTH', 'Last 30 days'),
		);

		$range = ConfigboxPeriodPickerHelper::parseRange($this->filters['period']);
		if ($range) {
			$this->periodRange = $range;
		}

		$db = KenedoPlatform::getDb();

		if ($this->isAgents()) {
			$db->setPreparedQuery("
				SELECT c.`user_id` AS `id`, MAX(c.`actor_name`) AS `actor_name`, MAX(c.`actor_company`) AS `actor_company`
				FROM `#__cbx_chat_conversations` AS c
				WHERE c.`persona` = :persona AND c.`user_id` > 0
				GROUP BY c.`user_id`
				ORDER BY `actor_name`", array('persona' => ConfigboxAgentJournalHelper::PERSONA));
			foreach ((array) $db->loadObjectList() as $row) {
				$row->user_id = $row->id;
				$this->choices[] = (object) array('id' => (int) $row->id, 'title' => implode(', ', array_filter(ConfigboxChatJournalHelper::getActor($row))));
			}
			return;
		}

		$db->setPreparedQuery("
			SELECT DISTINCT c.`product_id` AS `id`, s.`text` AS `title`
			FROM `#__cbx_chat_conversations` AS c
			LEFT JOIN `#__cbx_strings` AS s ON s.`type` = 1 AND s.`key` = c.`product_id` AND s.`language_tag` = :language
			WHERE c.`product_id` > 0 AND c.`persona` NOT IN (:others)
			ORDER BY s.`text`", array('language' => KText::getLanguageTag(), 'others' => array(ConfigboxChatAdvisorHelper::PERSONA_AUTHOR, ConfigboxAgentJournalHelper::PERSONA)));

		foreach ((array) $db->loadObjectList() as $row) {
			$this->choices[] = (object) array('id' => (int) $row->id, 'title' => $this->getProductTitle($row->id, $row->title));
		}
	}

	/**
	 * @param int         $id
	 * @param string|null $title
	 * @return string
	 */
	public function getProductTitle($id, $title) {

		if ((string) $title !== '') {
			return (string) $title;
		}

		return (int) $id ? sprintf(KText::_('CHAT_JOURNAL_PRODUCT_DELETED', 'Deleted product %s'), (int) $id) : KText::_('CHAT_JOURNAL_PRODUCT_NONE', 'No product yet');
	}

	/**
	 * What narrows the list down, each with the address without it. The period and the product show in their own fields.
	 */
	protected function prepareChips() {

		foreach ($this->figures as $figure) {
			if ($figure['active']) {
				$this->chips[] = array('label' => $figure['label'], 'url' => $this->getListUrl(array('stage' => '')));
			}
		}

		foreach ($this->signalGroups as $group) {
			foreach ($group['options'] as $option) {
				if ($option['checked']) {
					$this->chips[] = array('label' => $option['label'], 'url' => $this->getListUrl(array($option['key'] => '')));
				}
			}
		}

		if ($this->filters['search'] !== '') {
			$this->chips[] = array('label' => sprintf(KText::_('CHAT_JOURNAL_QUOTED', '“%s”'), $this->filters['search']), 'url' => $this->getListUrl(array('search' => '')));
		}
	}

	protected function prepareConversations() {

		$model = $this->getDefaultModel();

		$this->total = $model->getJournalList($this->filters, 0, 0, true);
		$this->conversations = (array) $model->getJournalList($this->filters, $this->limit, 0);

		$ids = array();
		foreach ($this->conversations as $conversation) {
			$ids[] = (int) $conversation->id;
		}

		$messages = $this->isAgents() ? array() : $model->getFirstMessages($ids);
		$outcomes = $this->isAgents() ? ConfigboxChatJournalHelper::getAgentOutcomes($this->conversations) : array();
		$stages = ConfigboxChatOutcomeHelper::getStageLabels();
		$documents = ConfigboxChatOutcomeHelper::getDocuments($ids);
		$listUrl = $this->getListUrl(array(), $this->limit);

		foreach ($this->conversations as $conversation) {

			$id = (int) $conversation->id;

			$conversation->url = ConfigboxChatJournalHelper::getConversationUrl($id, $listUrl);
			$conversation->time = ConfigboxChatJournalHelper::formatTime($conversation->updated_at);
			$conversation->productTitle = $this->getProductTitle($conversation->product_id, $conversation->product_title);

			if ($this->isAgents()) {
				$conversation->actor = ConfigboxChatJournalHelper::getActor($conversation);
				$conversation->agentName = ConfigboxChatJournalHelper::getAgentName($conversation);
				$conversation->outcome = $outcomes[$id];
			}
			else {
				$conversation->title = ConfigboxChatJournalHelper::getTitle(isset($messages[$id]) ? $messages[$id] : '');
				$conversation->flags = ConfigboxChatJournalHelper::getFlags($conversation);
				$conversation->stageLabel = $this->getStageLabel((int) $conversation->stage, isset($documents[$id]) ? $documents[$id] : array(), $stages);
				KenedoObserver::triggerEvent('onConfigboxChatJournalFlags', array(&$conversation->flags, $conversation));
			}

			$day = KenedoTimeHelper::getFormatted($conversation->updated_at, 'Y-m-d');

			if (!isset($this->days[$day])) {
				$this->days[$day] = array('title' => ConfigboxChatJournalHelper::formatDayTitle($conversation->updated_at), 'items' => array());
			}
			$this->days[$day]['items'][] = $conversation;
		}
	}

	/**
	 * How far a conversation got - in the words of what came out of it, where that is known.
	 *
	 * @param int      $stage
	 * @param array[]  $documents ConfigboxChatOutcomeHelper::getDocuments()
	 * @param string[] $labels
	 * @return string
	 */
	protected function getStageLabel($stage, array $documents, array $labels) {

		$types = array_column($documents, 'type');

		if (in_array(ConfigboxChatOutcomeHelper::ORDER, $types, true)) {
			return KText::_('CHAT_AGENT_ENDED_ORDER', 'Ordered');
		}
		if (in_array(ConfigboxChatOutcomeHelper::QUOTE, $types, true)) {
			return KText::_('CHAT_AGENT_ENDED_QUOTE', 'Asked for a quote');
		}

		return $labels[$stage];
	}

	/**
	 * How the learning from conversations stands: a word at the top when all is well, a notice above the list otherwise.
	 */
	protected function prepareLearning() {

		$status = ConfigboxChatAnalysisScheduleHelper::getStatus();
		$waiting = ConfigboxChatAdvisorHelper::countIdleConversationsDue(ConfigboxChatAnalysisScheduleHelper::IDLE_MINUTES);
		$givenUp = ConfigboxChatReviewAttemptsHelper::countGivenUp();
		$batch = ConfigboxChatAnalysisScheduleHelper::MANUAL_BATCH;

		$this->learning = array(
			'state'     => $status['state'],
			'kind'      => '',
			'title'     => '',
			'text'      => '',
			'done'      => '',
			'button'    => '',
			'help'      => '',
			'settings'  => '',
			'givenUp'   => $givenUp,
			'givenUpUrl' => $givenUp ? ConfigboxChatJournalHelper::getListUrl(array('source' => $this->source, 'review_given_up' => 1)) : '',
		);

		if ($status['state'] === 'not-configured') {
			$this->learning['kind'] = 'warning';
			$this->learning['title'] = KText::_('CHAT_LEARNING_OFF', 'The assistant is switched off.');
			$this->learning['text'] = KText::_('CHAT_LEARNING_OFF_TEXT', 'Nothing new comes in. What is here stays.');
			$this->learning['settings'] = KLink::getRoute('index.php?option=com_configbox&controller=adminconfig', false).'#property-name-ai_start';
			return;
		}

		if ($waiting > 0) {
			$this->learning['title'] = ($waiting === 1)
				? KText::_('CHAT_LEARNING_WAITING_ONE', '1 conversation is not learned from yet.')
				: sprintf(KText::_('CHAT_LEARNING_WAITING', '%s conversations are not learned from yet.'), $waiting);
			// One press takes a few at a time, and says so
			$this->learning['button'] = ($waiting > $batch)
				? sprintf(KText::_('CHAT_LEARNING_READ_SOME', 'Read %s of them now'), $batch)
				: KText::_('CHAT_LEARNING_READ', 'Read them now');
		}

		if ($status['warning']) {
			$this->learning['kind'] = 'warning';
			$this->learning['text'] = $status['text'];
			$this->learning['help'] = ConfigboxScheduledJobsHelper::getHelpLinkHtml(ConfigboxScheduledJobsHelper::JOB_CHAT_ANALYSIS, KText::_('CHAT_ANALYSIS_HELP_LINK_SETUP', 'How to set up the scheduled job'));
		}
		elseif ($status['state'] === 'running') {
			$this->learning['kind'] = 'info';
			$this->learning['text'] = KText::_('CHAT_LEARNING_RUNNING', 'The AI is reading them right now.');
			$this->learning['button'] = '';
		}
		elseif ($waiting > 0) {
			$this->learning['kind'] = 'info';
			$this->learning['text'] = KText::_('CHAT_LEARNING_NEXT_RUN', 'The next scheduled run reads them.');
		}
		else {
			$run = ConfigboxChatAnalysisScheduleHelper::getLastRun(ConfigboxChatAnalysisScheduleHelper::TRIGGER_SCHEDULE);
			$this->learning['done'] = sprintf(KText::_('CHAT_LEARNING_DONE', 'All learned from, last on %s'), ConfigboxChatJournalHelper::formatMoment(gmdate('Y-m-d H:i:s', (int) $run['started_at'])));
		}
	}

	/**
	 * Nothing to show: because nothing was ever said, or because nothing matches - then with what there is without the period.
	 */
	protected function prepareEmpty() {

		if ($this->totalEver === 0) {
			return;
		}

		$quoted = sprintf(KText::_('CHAT_JOURNAL_QUOTED', '“%s”'), $this->filters['search']);

		$this->empty = array(
			'heading'   => ($this->filters['search'] !== '') ? sprintf(KText::_('CHAT_JOURNAL_NONE_WITH', 'Nothing with %s'), $quoted) : KText::_('CHAT_JOURNAL_NONE_MATCH', 'No conversation matches'),
			'elsewhere' => 0,
			'url'       => $this->getListUrl(array('period' => '')),
		);

		if ($this->filters['period'] !== '') {
			$this->empty['elsewhere'] = $this->getDefaultModel()->getJournalList(array('period' => '') + $this->filters, 0, 0, true);
		}
	}

	/**
	 * A title with what was searched for marked in it.
	 *
	 * @param string $text
	 * @return string HTML
	 */
	public function markSearch($text) {

		$search = $this->filters['search'];

		if ($search === '') {
			return hsc($text);
		}

		$parts = preg_split('/('.preg_quote($search, '/').')/iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE);

		if (!is_array($parts)) {
			return hsc($text);
		}

		$html = '';
		foreach ($parts as $i => $part) {
			$html .= ($i % 2) ? '<mark class="cbc-mark">'.hsc($part).'</mark>' : hsc($part);
		}

		return $html;
	}

}
