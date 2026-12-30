<?php

namespace Rovexo\CbxCore\Assistant\Views\Admin;

use ConfigboxAdminAssistantHelper;
use ConfigboxAgentAccess;
use ConfigboxAgentJournalHelper;
use ConfigboxAiGateway;
use ConfigboxBackOfficeAccounts;
use ConfigboxBackOfficePermissions;
use ConfigboxChatAdvisorHelper;
use ConfigboxChatAnalysisScheduleHelper;
use ConfigboxChatReconcilerHelper;
use ConfigboxChatVendorRelayHelper;
use ConfigboxRecommendationWorkflow;
use ConfigboxSystemVars;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Assistant\Views\Admin\ChatRecommendationsView as ConfigboxViewAdminchatrecommendations;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Throwable;

use function abs;
use function array_diff;
use function array_filter;
use function array_flip;
use function array_intersect_key;
use function array_search;
use function array_slice;
use function array_unshift;
use function array_values;
use function count;
use function in_array;
use function is_string;
use function ltrim;
use function mb_strtoupper;
use function mb_substr;
use function parse_str;
use function preg_split;
use function rawurlencode;
use function sprintf;
use function str_replace;
use function strcmp;
use function strtotime;
use function substr;
use function trim;
use function usort;

/**
 * The Recommendations page (3.8.290, drawn anew 2026-12): what the conversations with the AI assistant
 * say the store should do, as WORK for people.
 *
 *   The list     a tab each for what is to do, what is for the software vendor, what visitors asked for and
 *                how the assistant is doing (getTabs()); the recommendations in groups by what they are worth
 *                (getGroups()), shortcuts with their numbers (getPills()) and the filters.
 *   One of them  a page of its own (&rec=): where it stands, what to do about it, the visitors' words, what
 *                happened so far, who has it - and for the software vendor's the text before it is sent.
 *
 * Who sees what is ConfigboxRecommendationWorkflow's: the supervisor everything, each group's people
 * theirs (without a supervisor), assignees what is handed to them, Super Users and holders of "See all
 * recommendations" everything. The journal's own figures and tools (the last two tabs, bringing analysed
 * conversations in, the preview of what the vendor gets) are shown to who may read the journal.
 *
 * Every part is a template of its own (tmpl/, see docs/customization/com_configbox_back_office_screens.md).
 *
 * @see ConfigboxRecommendationWorkflow
 * @see ConfigboxChatReconcilerHelper
 */
#[LegacyName('ConfigboxViewAdminchatrecommendations')]
class ChatRecommendationsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminchatrecommendations';

	public $component = 'com_configbox';
	public $controllerName = 'adminchatrecommendations';

	/** @var object[] The rows of the list */
	public $items = array();

	/** @var array The filters in use: status, audience, assignee, overdue, source, vendor */
	public $filters = array();

	/** @var array ConfigboxRecommendationWorkflow::getSummary() for the current user */
	public $summary = array();

	/** @var array<string, string> audience => label */
	public $audienceLabels = array();

	/** @var array<string, string> status => label */
	public $statusLabels = array();

	/** @var array<string, string> value => label of the assignee filter */
	public $assigneeChoices = array();

	/** @var bool May read the journal - sees its figures and tools */
	public $isJournalUser = false;

	/** @var bool Whether the person may have analysed conversations brought in: Conversations on manage */
	public $mayFoldIn = false;

	/** @var bool May add recommendations */
	public $mayCreate = false;

	/** @var bool May change the settings (the mode line links there) */
	public $canEditSettings = false;

	/** @var int The current user */
	public $currentUserId = 0;

	/** @var int A recommendation to open at once (the e-mails link with &rec=) */
	public $openRecId = 0;

	/** @var bool Whether everything goes through the supervisor */
	public $supervised = false;

	/** @var string The supervisor's name */
	public $supervisorName = '';

	/** @var bool Whether the back office's AI assistant is there for this user (part `agent`) */
	public $assistantAvailable = false;

	/** @var string The MCP server's address, '' for who is not shown it (part `agent`) */
	public $mcpUrl = '';

	/** @var bool Whether the automatic vendor relay is on */
	public $relayOn = false;

	/** @var object|null The recommendation the page of one (part `page`) shows */
	public $detail = null;

	/** @var object|null The row the row template renders */
	public $rowItem = null;

	/** @var bool Whether an API key is set - without one nothing can be composed or reconciled */
	public $canCompose;

	/** @var int Analysed conversations the reconciler has not folded in yet */
	public $pendingCount = 0;

	/** @var array{newCount: int, doneCount: int, regressedCount: int} */
	public $digest = array();

	/** @var array{days: int, total: int, conversationCount: int, categories: array} The live demand ledger */
	public $demand;

	/** @var array{enabled: bool, url: string, lastAt: string, lastCount: string, lastError: string, pending: int} */
	public $relay;

	/** @var array[] How the ASSISTANT is doing, per 30-day window - see the model */
	public $scorecard;

	/** @var array[] The model's read of the visitor's mood against whether they reached the cart */
	public $satisfactionOutcomes;

	/** @var int Recommendations still waiting for someone to act (that the user sees) */
	public $waitingCount = 0;

	/** @var string The open tab: todo, vendor, demand (what visitors asked for) or assistant (how it is doing) */
	public $section = 'todo';

	/** @var array[] The tabs, see getTabs() */
	public $tabs = array();

	/** @var array[] The shortcuts over the list, see getPills() */
	public $pills = array();

	/** @var array[] The list in its groups, see getGroups() */
	public $groups = array();

	/** @var array The group the part `group` renders */
	public $group = array();

	/** @var array[] The filters in use that no shortcut stands for: label and url (without it) */
	public $chips = array();

	/** @var bool Whether what is ready for review is this user's to check */
	public $mayReview = false;

	/** @var bool Whether the notice of the scheduled analysis is a warning (then it stands on top) */
	public $scheduleWarning = false;

	/** @var array{position: int, total: int, previous: string, next: string} The page's neighbours in the list */
	public $neighbours = array();

	/** @var string Said over the list when the address asks for a recommendation that cannot be shown */
	public $notice = '';

	/** @var object The recommendation whose meters the part `meters` renders */
	public $meterItem = null;

	/** @var KenedoProperty[] The fields the store added to recommendations */
	public $storeFields = array();

	/** Rows a group shows before "Show the other N" */
	protected $groupPreview = 8;

	/** Up to this many recommendations every group is open and complete */
	protected $smallList = 12;

	/** @var string The status line of the scheduled analysis */
	public $scheduleStatusHtml = '';

	/** @var string human, agent or both - what the Humans / Agents / Both switch is set to */
	public $source = 'both';

	/** @var string The switch */
	public $sourceSwitchHtml = '';

	/**
	 * This screen's address with the filters given (and the source switch kept).
	 *
	 * @param array $filters f_status, f_audience ... ('' leaves one out)
	 * @param string|null $source '' for both; null keeps the current one
	 * @return string
	 */
	public function getScreenUrl($filters = array(), $source = null) {

		if (is_string($filters)) {
			parse_str(ltrim($filters, '&'), $filters);
		}

		if ($source === null) {
			$source = ($this->source === ConfigboxAgentJournalHelper::SOURCE_BOTH) ? '' : $this->source;
		}

		$query = '';
		foreach ((array) $filters as $key => $value) {
			if ((string) $value !== '') {
				$query .= '&'.rawurlencode($key).'='.rawurlencode((string) $value);
			}
		}

		return KLink::getRoute('index.php?option=com_configbox&controller=adminchatrecommendations'
			.($source !== '' ? '&filter_source='.rawurlencode($source) : '').$query, false);
	}

	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelChatRecommendations');
	}

	/**
	 * @return string[]
	 */
	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'cadv-journal';
		$classes[] = 'cadv-recommendations';
		return $classes;
	}

	/**
	 * @return string[]
	 */
	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/adminChatRecommendations::initRecommendationsOnce';
		// The Copy buttons of the part `agent`.
		$calls[] = 'configbox/apiUsage::initApiUsageOnce';
		return $calls;
	}

	/**
	 * @return string[]
	 */
	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminChatRecommendations::initRecommendationsEach';
		$calls[] = 'configbox/formissues::initEach';
		return $calls;
	}

	function getPageTitle() {
		return KText::_('Recommendations');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/chatadvisorjournal.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/recommendations.css';
		return $urls;
	}

	/**
	 * Labels and who-is-who - what the list, a row and the detail all need, also for a row rendered on
	 * its own (the AJAX answers).
	 */
	protected function prepareCommon() {

		if ($this->statusLabels) {
			return;
		}

		$this->statusLabels = ConfigboxRecommendationWorkflow::getStatusLabels();
		$this->audienceLabels = ConfigboxRecommendationWorkflow::getAudienceLabels();
		$this->currentUserId = ConfigboxRecommendationWorkflow::getCurrentUserId();
		$this->isJournalUser = ConfigboxChatAdvisorHelper::currentUserMayViewJournal();
		$this->mayFoldIn = $this->isJournalUser && ConfigboxRecommendationWorkflow::isAdmin();
		$this->mayReview = ConfigboxRecommendationWorkflow::isAdmin() || ConfigboxRecommendationWorkflow::isSupervisor();
		$this->supervised = ConfigboxRecommendationWorkflow::isSupervised();
		$this->supervisorName = $this->supervised ? ConfigboxRecommendationWorkflow::getUserName(ConfigboxRecommendationWorkflow::getSupervisorId()) : '';
		$this->relayOn = ConfigboxChatVendorRelayHelper::isEnabled();
	}

	function prepareTemplateVars() {

		$this->addViewCssClasses();
		$this->pageTitle = $this->getPageTitle();
		$this->prepareCommon();

		ConfigboxRecommendationWorkflow::markVendorReviewDue();

		$this->prepareFilters();
		$this->mayCreate = ConfigboxRecommendationWorkflow::mayCreate();
		$this->openRecId = KRequest::getInt('rec', 0);

		if ($this->openRecId) {

			$this->detail = ConfigboxRecommendationWorkflow::getDetail($this->openRecId);

			if ($this->detail && ConfigboxRecommendationWorkflow::maySee($this->detail)) {
				$this->pageTitle = $this->detail->title;
				$this->prepareNeighbours();
				return;
			}

			$this->detail = null;
			$this->notice = KText::_('RECOMMENDATION_NOT_THERE', 'That recommendation does not exist any more, or it is not yours to see.');
		}

		$this->prepareContent();
	}

	/**
	 * The open tab and the filters, from the address (or, for listAjax, from the request).
	 */
	protected function prepareFilters() {

		// Humans / Agents / Both: the journal's switch - for who reads the journal.
		$this->source = ConfigboxAgentJournalHelper::cleanSource(KRequest::getString('filter_source', ''));

		$status = KRequest::getKeyword('f_status', '');
		$vendor = KRequest::getKeyword('f_vendor', '');
		$vendorStates = array(ConfigboxRecommendationWorkflow::VENDOR_PENDING, ConfigboxRecommendationWorkflow::VENDOR_SENT, ConfigboxRecommendationWorkflow::VENDOR_DISMISSED);

		$this->filters = array(
			'status'   => ($status === 'all' || in_array($status, ConfigboxRecommendationWorkflow::STATUSES, true)) ? $status : 'active',
			'audience' => KRequest::getKeyword('f_audience', ''),
			'assignee' => KRequest::getString('f_assignee', ''),
			'overdue'  => KRequest::getInt('f_overdue', 0) ? 1 : 0,
			'source'   => in_array(KRequest::getKeyword('f_source', ''), array('ai', 'person'), true) ? KRequest::getKeyword('f_source', '') : '',
			'vendor'   => 'none',
		);

		$section = KRequest::getKeyword('section', '');

		// Older addresses: the vendor's as a filter of the one list, and what is shared as a section under it.
		if ($section === 'relay' || $vendor !== '' || $this->filters['audience'] === ConfigboxRecommendationWorkflow::AUDIENCE_VENDOR) {
			$section = 'vendor';
		}

		$this->section = in_array($section, array('vendor', 'demand', 'assistant'), true) ? $section : 'todo';

		if (!$this->isJournalUser && in_array($this->section, array('demand', 'assistant'), true)) {
			$this->section = 'todo';
		}

		if (!isset($this->audienceLabels[$this->filters['audience']]) || $this->filters['audience'] === ConfigboxRecommendationWorkflow::AUDIENCE_VENDOR) {
			$this->filters['audience'] = '';
		}

		if ($this->section === 'vendor') {
			// By where they stand with the vendor; a status chosen in the filters goes over all of them.
			if ($vendor === '' && $status !== '') {
				$this->filters['vendor'] = 'all';
			}
			else {
				$this->filters['vendor'] = in_array($vendor, $vendorStates, true) ? $vendor : ConfigboxRecommendationWorkflow::VENDOR_PENDING;
				$this->filters['status'] = 'all';
			}
		}
	}

	/**
	 * The tabs and what the open one shows.
	 */
	protected function prepareContent() {

		$this->summary = ConfigboxRecommendationWorkflow::getSummary();
		$this->canEditSettings = ConfigboxBackOfficePermissions::canEditSettings();
		$this->mayCreate = ConfigboxRecommendationWorkflow::mayCreate();

		$this->assistantAvailable = ConfigboxAdminAssistantHelper::isConfigured();
		// An API key reads every conversation and recommendation, so the way to connect an agent is
		// shown to who may read all of that here.
		$this->mcpUrl = $this->isJournalUser ? ConfigboxAgentAccess::getMcpUrl() : '';

		if ($this->isJournalUser) {
			$this->demand = $this->getDemand();
		}

		$this->tabs = $this->getTabs();
		$this->waitingCount = $this->tabs['todo']['count'];
		$this->storeFields = $this->getDefaultModel()->getStoreProperties();

		if ($this->section === 'todo' || $this->section === 'vendor') {
			$this->items = $this->getItems();
			$this->groups = $this->getGroups($this->items);
			$this->selectableIds = $this->getSelectableIds();
			$this->selectionActions = $this->getSelectionActions();
			$this->pills = $this->getPills();
			$this->chips = $this->getChips();
			$this->assigneeChoices = $this->getAssigneeChoices();
		}

		if (!$this->isJournalUser) {
			return;
		}

		// After the filters: the switch keeps them in its addresses.
		$view = $this;
		$this->sourceSwitchHtml = ConfigboxAgentJournalHelper::renderSourceSwitch($this->source, function($source) use ($view) {
			return $view->getScreenUrl($view->getFilterQuery(), $source);
		});

		$settings = ConfigboxChatAdvisorHelper::getSettings();
		$this->canCompose = ConfigboxAiGateway::isUsable($settings['analysisModel']);

		// What the scheduled run has not brought in yet - the honest freshness statement.
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_chat_conversations`
			WHERE `lessons_learned` IS NOT NULL
			AND (`reconciled_at` IS NULL OR `reconciled_at` < `lessons_learned_at`)");
		$this->pendingCount = (int) $db->loadResult();

		$schedule = ConfigboxChatAnalysisScheduleHelper::getStatus();
		$this->scheduleWarning = (bool) $schedule['warning'];
		$this->scheduleStatusHtml = ConfigboxChatAnalysisScheduleHelper::renderStatusBar(false);

		if ($this->section === 'vendor') {
			$this->prepareRelay();
		}

		if ($this->section === 'assistant') {
			$this->prepareFigures();
		}
	}

	/**
	 * The tabs and the open tab, for an answer that puts them in place (listAjax).
	 *
	 * @return string HTML
	 */
	public function renderContent() {
		$this->prepareCommon();
		$this->prepareFilters();
		$this->prepareContent();
		return $this->getViewOutput('content');
	}

	/**
	 * The tabs in their order. A store adds one through the event onConfigboxGetRecommendationTabs: its part
	 * (`template`) is rendered while the address says &section=<key>.
	 *
	 * @return array[] key => {label, count (null for none), url, template}
	 */
	protected function getTabs() {

		$count = function(array $filters) {
			return count(ConfigboxRecommendationWorkflow::getList($filters + array('evidenceSource' => $this->source)));
		};

		$tabs = array(
			'todo' => array(
				'label' => KText::_('RECOMMENDATIONS_TAB_TODO', 'To do'),
				'count' => $count(array('status' => 'active', 'vendor' => 'none')),
				'url' => $this->getScreenUrl(array()),
				'template' => 'todo',
			),
		);

		$vendorCount = $count(array('status' => 'all', 'vendor' => ConfigboxRecommendationWorkflow::VENDOR_PENDING));
		$reviewsVendor = $this->mayReview || ConfigboxRecommendationWorkflow::isVendorReviewer();

		if ($reviewsVendor || $vendorCount || $this->section === 'vendor') {
			$tabs['vendor'] = array(
				'label' => KText::_('RECOMMENDATIONS_TAB_VENDOR', 'For the software vendor'),
				'count' => $vendorCount,
				'url' => $this->getScreenUrl(array('section' => 'vendor')),
				'template' => 'vendor',
			);
		}

		if ($this->isJournalUser) {
			$tabs['demand'] = array(
				'label' => KText::_('RECOMMENDATIONS_TAB_DEMAND', 'What visitors asked for'),
				'count' => (int) $this->demand['total'],
				'url' => $this->getScreenUrl(array('section' => 'demand')),
				'template' => 'demand',
			);
			$tabs['assistant'] = array(
				'label' => KText::_('How the assistant is doing'),
				'count' => null,
				'url' => $this->getScreenUrl(array('section' => 'assistant')),
				'template' => 'assistant',
			);
		}

		KenedoObserver::triggerEvent('onConfigboxGetRecommendationTabs', array(&$tabs, $this));

		// A tab of the store's own.
		$section = KRequest::getKeyword('section', '');
		if ($section !== '' && isset($tabs[$section])) {
			$this->section = $section;
		}

		return $tabs;
	}

	/**
	 * @return object[] What the open list holds with the filters in use
	 */
	protected function getItems() {
		return ConfigboxRecommendationWorkflow::getList($this->filters + array('evidenceSource' => $this->source));
	}

	/**
	 * The group a recommendation stands in: first what is ready for review, then by what it is worth - how
	 * much it helps for the work it takes - and behind them what is done.
	 *
	 * @param object $item
	 * @return string A key of getGroupTexts()
	 */
	protected function getGroupKey($item) {

		$vendorState = ConfigboxRecommendationWorkflow::getVendorState($item);

		if ($vendorState === ConfigboxRecommendationWorkflow::VENDOR_SENT) {
			return 'sent';
		}
		if ($vendorState === ConfigboxRecommendationWorkflow::VENDOR_DISMISSED) {
			return 'kept';
		}

		switch ($item->status) {
			case ConfigboxRecommendationWorkflow::STATUS_REVIEW:
				return 'review';
			case ConfigboxRecommendationWorkflow::STATUS_COMPLETED:
				return 'completed';
			case ConfigboxRecommendationWorkflow::STATUS_DISMISSED:
				return 'dismissed';
		}

		return $this->getWorthKey($item);
	}

	/**
	 * @param object $item
	 * @return string first, worth or later
	 */
	public function getWorthKey($item) {

		if ($item->ratio >= 2) {
			return 'first';
		}

		return ($item->ratio >= 1) ? 'worth' : 'later';
	}

	/**
	 * @return array<string, array{title: string, hint: string}> In the order of the list
	 */
	public function getGroupTexts() {

		return array(
			'review' => array(
				'title' => $this->mayReview ? KText::_('RECOMMENDATIONS_GROUP_REVIEW', 'Ready for your review') : KText::_('RECOMMENDATION_STATUS_READY_FOR_REVIEW', 'Ready for review'),
				'hint' => $this->mayReview ? KText::_('RECOMMENDATIONS_GROUP_REVIEW_HINT', 'Done by the person who had it. Check it and complete it.') : '',
			),
			'first' => array(
				'title' => KText::_('RECOMMENDATIONS_GROUP_FIRST', 'Do first'),
				'hint' => KText::_('RECOMMENDATIONS_GROUP_FIRST_HINT', 'Helps a lot for the work it takes'),
			),
			'worth' => array(
				'title' => KText::_('RECOMMENDATIONS_GROUP_WORTH', 'Worth doing'),
				'hint' => KText::_('RECOMMENDATIONS_GROUP_WORTH_HINT', 'Helps about as much as it costs'),
			),
			'later' => array(
				'title' => KText::_('RECOMMENDATIONS_GROUP_LATER', 'Later'),
				'hint' => KText::_('RECOMMENDATIONS_GROUP_LATER_HINT', 'More work than it helps'),
			),
			'completed' => array('title' => KText::_('RECOMMENDATION_STATUS_COMPLETED', 'Completed'), 'hint' => ''),
			'dismissed' => array('title' => KText::_('RECOMMENDATION_STATUS_DISMISSED', 'Dismissed'), 'hint' => ''),
			'sent' => array('title' => KText::_('RECOMMENDATIONS_GROUP_SENT', 'Sent'), 'hint' => ''),
			'kept' => array('title' => KText::_('RECOMMENDATIONS_GROUP_KEPT', 'Kept back'), 'hint' => ''),
		);
	}

	/**
	 * The list in its groups. A long list opens with what is ready for review and the best group; a short one
	 * shows everything. A store changes them through the event onConfigboxGetRecommendationGroups.
	 *
	 * @param object[] $items
	 * @return array[] key => {key, title, hint, items, open, preview (rows shown at first)}
	 */
	protected function getGroups(array $items) {

		$sorted = array();
		foreach ($items as $item) {
			$sorted[$this->getGroupKey($item)][] = $item;
		}

		// The best first, whether somebody has started on it or not.
		foreach (array_intersect_key($sorted, array('first' => 1, 'worth' => 1, 'later' => 1)) as $key => $group) {
			usort($sorted[$key], function($a, $b) {
				return array((float) $b->ratio, (int) $b->effect) <=> array((float) $a->ratio, (int) $a->effect);
			});
		}

		$small = (count($items) <= $this->smallList);
		$groups = array();
		$opened = false;

		foreach ($this->getGroupTexts() as $key => $texts) {

			if (empty($sorted[$key])) {
				continue;
			}

			$total = count($sorted[$key]);
			$groups[$key] = $texts + array(
				'key' => $key,
				'items' => $sorted[$key],
				'open' => $small || !$opened,
				// Two or three left over are shown, too: a button for them saves nothing.
				'preview' => ($small || $total <= $this->groupPreview + 3) ? $total : $this->groupPreview,
			);

			if ($key !== 'review') {
				$opened = true;
			}
		}

		KenedoObserver::triggerEvent('onConfigboxGetRecommendationGroups', array(&$groups, $items, $this));

		return $groups;
	}

	/** @var array<int, bool> The recommendations of the list that can be ticked, by id: whether the user may dismiss it */
	public $selectableIds = array();

	/** @var array[] What can be done with the ticked ones, see getSelectionActions() */
	public $selectionActions = array();

	/**
	 * @return array<int, bool>
	 */
	protected function getSelectableIds() {

		$ids = array();

		foreach ($this->items as $item) {
			if ($this->section === 'vendor') {
				if (!$this->relayOn && ConfigboxRecommendationWorkflow::awaitsVendorReview($item) && ConfigboxRecommendationWorkflow::mayManage($item)) {
					$ids[(int) $item->id] = true;
				}
			}
			elseif ($this->isActive($item)) {
				$mayDismiss = in_array(ConfigboxRecommendationWorkflow::STATUS_DISMISSED, ConfigboxRecommendationWorkflow::getAllowedStatuses($item), true);
				if ($mayDismiss || $this->assistantAvailable) {
					$ids[(int) $item->id] = $mayDismiss;
				}
			}
		}

		return $ids;
	}

	/**
	 * What can be done with the ticked recommendations, in the order of the buttons. An action has
	 * - label, icon (fa-…), class (of the button), and
	 * - either `prompt`: what the back office's assistant is asked, with {numbers} for the ticked ones,
	 * - or `dialog`: the question asked first - task (of the controller; it gets `recommendation_ids`, comma
	 *   separated, and `note`), titleOne, titleMany (%s: how many), text, label ('' for no text field),
	 *   placeholder, hint, required, button, busy, danger.
	 * A store changes them through the event onConfigboxGetRecommendationSelectionActions.
	 *
	 * @return array[] key => action
	 */
	protected function getSelectionActions() {

		$actions = array();
		$reason = array(
			'label' => KText::_('RECOMMENDATION_WHY', 'Why?'),
			'required' => KText::_('RECOMMENDATION_REASON_MISSING', 'Write a short reason first.'),
			'text' => '', 'placeholder' => '', 'busy' => '',
		);

		if ($this->selectableIds && $this->section === 'vendor') {

			$actions['send'] = array(
				'label' => KText::_('RECOMMENDATIONS_SELECTION_SEND', 'Send to the software vendor…'),
				'icon' => 'fa-paper-plane',
				'class' => 'btn-primary',
				'dialog' => array(
					'task' => 'vendorSendSelectedAjax',
					'titleOne' => KText::_('RECOMMENDATIONS_SEND_ONE', 'Send 1 recommendation to the software vendor?'),
					'titleMany' => KText::_('RECOMMENDATIONS_SEND_MANY', 'Send %s recommendations to the software vendor?'),
					'text' => ConfigboxChatVendorRelayHelper::sendsVerbatim()
						? KText::_('RECOMMENDATIONS_SEND_TEXT', 'They go as they stand, with what visitors said. If one may hold a name or anything private, open it first and take that out.')
						: KText::_('RECOMMENDATIONS_SEND_TEXT_NO_QUOTES', 'They go as they stand, without what visitors said. If one may hold a name or anything private, open it first and take that out.'),
					'label' => '', 'placeholder' => '', 'hint' => '', 'required' => '',
					'button' => KText::_('RECOMMENDATIONS_SEND_NOW', 'Send now'),
					'busy' => KText::_('RECOMMENDATIONS_SENDING', 'Sending…'),
					'danger' => false,
				),
			);

			$actions['keep'] = array(
				'label' => KText::_('RECOMMENDATIONS_SELECTION_KEEP', 'Keep back…'),
				'icon' => '',
				'class' => 'btn-outline-secondary',
				'dialog' => array(
					'task' => 'vendorKeepSelectedAjax',
					'titleOne' => KText::_('RECOMMENDATIONS_KEEP_ONE', 'Keep 1 recommendation back from the vendor?'),
					'titleMany' => KText::_('RECOMMENDATIONS_KEEP_MANY', 'Keep %s recommendations back from the vendor?'),
					'hint' => KText::_('RECOMMENDATION_KEEP_HINT', 'Only your team sees this.'),
					'button' => KText::_('RECOMMENDATIONS_KEEP_NOW', 'Keep back'),
					'danger' => false,
				) + $reason,
			);
		}

		if ($this->selectableIds && $this->section === 'todo') {

			if ($this->assistantAvailable) {
				$actions['assistant'] = array(
					'label' => KText::_('RECOMMENDATIONS_SELECTION_ASSISTANT', 'Let the assistant work on these'),
					'icon' => 'fa-magic',
					'class' => 'btn-primary',
					'prompt' => $this->getAgentPromptFor('{numbers}'),
				);
			}

			if (in_array(true, $this->selectableIds, true)) {
				$actions['dismiss'] = array(
					'label' => KText::_('RECOMMENDATIONS_SELECTION_DISMISS', 'Dismiss…'),
					'icon' => '',
					'class' => 'btn-outline-secondary',
					'dialog' => array(
						'task' => 'dismissSelectedAjax',
						'titleOne' => KText::_('RECOMMENDATIONS_DISMISS_ONE', 'Dismiss 1 recommendation?'),
						'titleMany' => KText::_('RECOMMENDATIONS_DISMISS_MANY', 'Dismiss %s recommendations?'),
						'hint' => KText::_('RECOMMENDATIONS_DISMISS_HINT', 'They stay findable under Dismissed, each with this reason.'),
						'button' => KText::_('RECOMMENDATIONS_DISMISS_NOW', 'Dismiss'),
						'danger' => true,
					) + $reason,
				);
			}
		}

		KenedoObserver::triggerEvent('onConfigboxGetRecommendationSelectionActions', array(&$actions, $this));

		return $actions;
	}

	/**
	 * The shortcuts over the list, each with its number. The other filters in use stay.
	 *
	 * @return array[] key, label, count, url, active
	 */
	protected function getPills() {

		$pills = array();

		if ($this->section === 'vendor') {

			$states = array(
				ConfigboxRecommendationWorkflow::VENDOR_PENDING => $this->relayOn ? KText::_('RECOMMENDATIONS_PILL_VENDOR_NEXT', 'Goes out next') : KText::_('RECOMMENDATION_VENDOR_STEP_REVIEW', 'Waits for your review'),
				ConfigboxRecommendationWorkflow::VENDOR_SENT => KText::_('RECOMMENDATIONS_GROUP_SENT', 'Sent'),
				ConfigboxRecommendationWorkflow::VENDOR_DISMISSED => KText::_('RECOMMENDATIONS_GROUP_KEPT', 'Kept back'),
			);

			foreach ($states as $state => $label) {
				$filters = array('vendor' => $state, 'status' => 'all') + $this->filters + array('evidenceSource' => $this->source);
				$pills[] = array(
					'key' => 'vendor-'.$state,
					'label' => $label,
					'count' => count(ConfigboxRecommendationWorkflow::getList($filters)),
					'url' => $this->getScreenUrl($this->getFilterQuery(array('f_vendor' => ($state === ConfigboxRecommendationWorkflow::VENDOR_PENDING) ? '' : $state, 'f_status' => ''))),
					'active' => ($this->filters['vendor'] === $state),
				);
			}

			return $pills;
		}

		$active = ConfigboxRecommendationWorkflow::getList(array('status' => 'active', 'assignee' => '', 'overdue' => 0) + $this->filters + array('evidenceSource' => $this->source));
		$user = $this->currentUserId;

		$choices = array(
			array('active', KText::_('RECOMMENDATIONS_FILTER_ACTIVE', 'Needs action'), array('active', '', 0), function() { return true; }),
			array('mine', KText::_('RECOMMENDATIONS_PILL_MINE', 'For you'), array('active', 'me', 0), function($item) use ($user) {
				return $user && (int) $item->assigned_to_id === $user;
			}),
			array('review', $this->mayReview ? KText::_('RECOMMENDATIONS_GROUP_REVIEW', 'Ready for your review') : KText::_('RECOMMENDATION_STATUS_READY_FOR_REVIEW', 'Ready for review'), array(ConfigboxRecommendationWorkflow::STATUS_REVIEW, '', 0), function($item) {
				return $item->status === ConfigboxRecommendationWorkflow::STATUS_REVIEW;
			}),
			array('new', KText::_('RECOMMENDATIONS_PILL_NOBODY', 'Nobody has it yet'), array(ConfigboxRecommendationWorkflow::STATUS_OPEN, 'none', 0), function($item) {
				return $item->status === ConfigboxRecommendationWorkflow::STATUS_OPEN && $item->assigned_to_id === null;
			}),
			array('overdue', KText::_('RECOMMENDATION_PAST_DEADLINE', 'Past the deadline'), array('active', '', 1), function($item) {
				return ConfigboxRecommendationWorkflow::isOverdue($item);
			}),
		);

		foreach ($choices as $choice) {

			list($key, $label, $filter, $matches) = $choice;
			$count = count(array_filter($active, $matches));
			$isActive = ($this->filters['status'] === $filter[0] && $this->filters['assignee'] === $filter[1] && $this->filters['overdue'] === $filter[2]);

			// Zero is no news - unless it is what is shown.
			if ($count === 0 && $key !== 'active' && !$isActive) {
				continue;
			}

			$pills[] = array(
				'key' => $key,
				'label' => $label,
				'count' => $count,
				'url' => $this->getScreenUrl($this->getFilterQuery(array('f_status' => ($filter[0] === 'active') ? '' : $filter[0], 'f_assignee' => $filter[1], 'f_overdue' => $filter[2] ? '1' : ''))),
				'active' => $isActive,
			);
		}

		return $pills;
	}

	/**
	 * The filters in use that no shortcut stands for, each with the address without it.
	 *
	 * @return array[] label, url
	 */
	protected function getChips() {

		$chips = array();
		$add = function($label, array $change) use (&$chips) {
			$chips[] = array('label' => $label, 'url' => $this->getScreenUrl($this->getFilterQuery($change)));
		};

		$hasPill = (bool) array_filter($this->pills, function($pill) {
			return $pill['active'];
		});

		if (!$hasPill) {
			if ($this->section === 'vendor' || $this->filters['status'] !== 'active') {
				$add(($this->filters['status'] === 'all') ? KText::_('RECOMMENDATIONS_CHIP_ALL', 'Every status') : $this->statusLabels[$this->filters['status']], array('f_status' => ''));
			}
			if ($this->filters['assignee'] !== '') {
				$choices = $this->getAssigneeChoices();
				$add(isset($choices[$this->filters['assignee']]) ? $choices[$this->filters['assignee']] : '#'.(int) $this->filters['assignee'], array('f_assignee' => ''));
			}
			if ($this->filters['overdue']) {
				$add(KText::_('RECOMMENDATION_PAST_DEADLINE', 'Past the deadline'), array('f_overdue' => ''));
			}
		}

		if ($this->filters['audience'] !== '') {
			$add($this->audienceLabels[$this->filters['audience']], array('f_audience' => ''));
		}

		if ($this->filters['source'] !== '') {
			$add(($this->filters['source'] === 'person') ? KText::_('RECOMMENDATIONS_CHIP_PERSON', 'Written by a person') : KText::_('RECOMMENDATIONS_CHIP_ANALYSIS', 'Written by the analysis'), array('f_source' => ''));
		}

		if ($this->source !== ConfigboxAgentJournalHelper::SOURCE_BOTH) {
			$chips[] = array(
				'label' => $this->getSourceChoices()[$this->source],
				'url' => $this->getScreenUrl($this->getFilterQuery(), ''),
			);
		}

		return $chips;
	}

	/**
	 * @return array<string, string> The filter "Came from"
	 */
	public function getSourceChoices() {
		return array(
			ConfigboxAgentJournalHelper::SOURCE_BOTH  => KText::_('RECOMMENDATIONS_FROM_BOTH', 'Visitors and AI agents'),
			ConfigboxAgentJournalHelper::SOURCE_HUMAN => KText::_('RECOMMENDATIONS_FROM_VISITORS', 'Visitors'),
			ConfigboxAgentJournalHelper::SOURCE_AGENT => KText::_('RECOMMENDATIONS_FROM_AGENTS', 'Customers\' AI agents'),
		);
	}

	/**
	 * Where the shown recommendation stands in the list it was opened from (its filters are in the address).
	 */
	protected function prepareNeighbours() {

		$isVendor = ($this->detail->stakeholder === ConfigboxRecommendationWorkflow::AUDIENCE_VENDOR);

		if ($isVendor !== ($this->section === 'vendor')) {
			$this->section = $isVendor ? 'vendor' : 'todo';
			$this->filters['vendor'] = $isVendor ? ConfigboxRecommendationWorkflow::VENDOR_PENDING : 'none';
			$this->filters['status'] = $isVendor ? 'all' : $this->filters['status'];
		}

		// In the order of the groups, which is the order somebody saw.
		$ids = array();
		foreach ($this->getGroups($this->getItems()) as $group) {
			foreach ($group['items'] as $item) {
				$ids[] = (int) $item->id;
			}
		}

		$index = array_search((int) $this->detail->id, $ids, true);

		$this->neighbours = array(
			'position' => ($index === false) ? 0 : $index + 1,
			'total' => count($ids),
			'previous' => ($index !== false && $index > 0) ? $this->getRecommendationUrl($ids[$index - 1]) : '',
			'next' => ($index !== false && $index < count($ids) - 1) ? $this->getRecommendationUrl($ids[$index + 1]) : '',
		);
	}

	/**
	 * @param int $id
	 * @return string The recommendation's page; with the list's filters, for its neighbours and the way back
	 */
	public function getRecommendationUrl($id) {
		return $this->getScreenUrl(($this->filters ? $this->getFilterQuery() : array()) + array('rec' => (int) $id));
	}

	/**
	 * What an assistant is asked to do with the list - the button for the back office's assistant and
	 * the text to copy for an agent of one's own.
	 *
	 * @return string
	 */
	public function getAgentPrompt() {
		return KText::_('RECOMMENDATIONS_AGENT_PROMPT', 'Go through the open recommendations of this store. Read the conversations behind each one, look at the catalogue and the settings it is about, and tell me what you would change. When I agree, make the changes, check them and update the recommendations.');
	}

	/**
	 * What the assistant is asked to do with chosen recommendations.
	 *
	 * @param string $numbers "#12" or "#12, #14"; the script fills {numbers} in for the ticked ones
	 * @return string
	 */
	public function getAgentPromptFor($numbers) {
		return str_replace('{numbers}', $numbers, KText::_('RECOMMENDATIONS_AGENT_PROMPT_SELECTED', 'Work on these recommendations of this store: {numbers}. Read each one and the conversations behind it, look at the catalogue and the settings it is about, and tell me what you would change. When I agree, make the changes, check them and update the recommendations.'));
	}

	/**
	 * @return string The command that adds the store's MCP server to Claude Code
	 */
	public function getAgentConnectCommand() {
		return 'claude mcp add --transport http my-store '.$this->mcpUrl.' --header "Authorization: Bearer '.KText::_('API_USAGE_KEY_PLACEHOLDER', 'YOUR-API-KEY').'"';
	}

	/**
	 * @return string A new personal key with the preset for this work ticked
	 */
	public function getAgentKeyUrl() {
		return KLink::getRoute('index.php?option=com_configbox&controller=adminmykeys&task=edit&id=0&preset=improve', false);
	}

	/**
	 * The filters in use, as the address carries them.
	 *
	 * @param array $change Filters to set ('' removes one)
	 * @return array
	 */
	public function getFilterQuery(array $change = array()) {

		$isVendor = ($this->section === 'vendor');
		$byVendorState = $isVendor && $this->filters['vendor'] !== 'all';

		$query = array(
			'section'    => ($this->section !== 'todo') ? $this->section : '',
			'f_status'   => ($this->filters['status'] !== 'active' && !$byVendorState) ? $this->filters['status'] : '',
			'f_audience' => $this->filters['audience'],
			'f_assignee' => $this->filters['assignee'],
			'f_overdue'  => $this->filters['overdue'] ? '1' : '',
			'f_source'   => $this->filters['source'],
			'f_vendor'   => ($byVendorState && $this->filters['vendor'] !== ConfigboxRecommendationWorkflow::VENDOR_PENDING) ? $this->filters['vendor'] : '',
		);

		foreach ($change as $key => $value) {
			$query[$key] = $value;
		}

		return $query;
	}

	/**
	 * The assignee filter's choices: anybody, you, nobody, and everybody who has something assigned.
	 *
	 * @return array<string, string>
	 */
	protected function getAssigneeChoices() {

		$choices = array(
			''     => KText::_('RECOMMENDATIONS_FILTER_ASSIGNEE_ANY', 'Anybody'),
			'me'   => KText::_('RECOMMENDATIONS_FILTER_ASSIGNEE_ME', 'You'),
			'none' => KText::_('RECOMMENDATIONS_FILTER_ASSIGNEE_NONE', 'Nobody yet'),
		);

		list($condition, $params) = ConfigboxRecommendationWorkflow::getVisibilityCondition();

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
		SELECT r.`assigned_to_id`, MAX(r.`assigned_to_name`) AS name FROM `#__cbx_chat_recommendations` r
		WHERE r.`assigned_to_id` IS NOT NULL AND ".$condition."
		GROUP BY r.`assigned_to_id` ORDER BY name", $params);

		foreach ((array) $db->loadObjectList() as $row) {
			if ((int) $row->assigned_to_id !== $this->currentUserId) {
				$choices[(string) (int) $row->assigned_to_id] = ($row->name !== '') ? $row->name : '#'.(int) $row->assigned_to_id;
			}
		}

		return $choices;
	}

	/**
	 * What the page of one recommendation shows and changes with every save (the part `detail`).
	 *
	 * @param int $id
	 * @return string HTML, '' when the user does not see it (any more)
	 */
	public function renderDetail($id) {

		$this->prepareCommon();

		if (!$this->filters) {
			$this->prepareFilters();
		}

		$this->detail = ConfigboxRecommendationWorkflow::getDetail((int) $id);

		if (!$this->detail || !ConfigboxRecommendationWorkflow::maySee($this->detail)) {
			return '';
		}

		$this->prepareDetail();

		return $this->getViewOutput('detail');
	}

	/** @var bool May hand the shown one out, complete, dismiss it */
	public $mayManage = false;

	/** @var bool May work on the shown one: start it, hand it in, write notes */
	public $mayWork = false;

	/** @var bool May take the shown one (a group's person, without a supervisor) */
	public $canTake = false;

	/** @var string[] The statuses the user may set on the shown one now */
	public $allowedStatuses = array();

	/** @var bool Whether the shown one waits for its review before it goes to the software vendor */
	public $vendorPending = false;

	/** @var array[] What happened to the shown one, oldest first, see getActivity() */
	public $activity = array();

	/** Entries of "What happened so far" shown before "Show earlier entries" */
	protected $activityPreview = 5;

	/** Visitor quotes shown before "Show N more" */
	protected $quotePreview = 5;

	/**
	 * What the parts of the page need, from $this->detail.
	 */
	protected function prepareDetail() {

		$rec = $this->detail;

		$this->mayManage = ConfigboxRecommendationWorkflow::mayManage($rec);
		$this->mayWork = ConfigboxRecommendationWorkflow::mayWork($rec);
		$this->allowedStatuses = ConfigboxRecommendationWorkflow::getAllowedStatuses($rec);

		// Who checks them has nobody to hand it in to: they complete it.
		if ($this->mayReview) {
			$this->allowedStatuses = array_values(array_diff($this->allowedStatuses, array(ConfigboxRecommendationWorkflow::STATUS_REVIEW)));
		}

		$this->vendorPending = ConfigboxRecommendationWorkflow::awaitsVendorReview($rec) && !$this->relayOn;
		$this->assistantAvailable = ConfigboxAdminAssistantHelper::isConfigured();
		$this->activity = $this->getActivity($rec);
		$this->storeFields = $this->getDefaultModel()->getStoreProperties();

		$this->canTake = !ConfigboxRecommendationWorkflow::isSupervised() && $this->currentUserId > 0 && (int) $rec->assigned_to_id !== $this->currentUserId
			&& $this->isActive($rec)
			&& in_array((string) $rec->stakeholder, ConfigboxRecommendationWorkflow::getAudiencesOf($this->currentUserId), true);
	}

	/**
	 * A button that shows it is at work: the script sets .cbr-running on it, which swaps the two labels.
	 *
	 * @param string $label
	 * @param array<string, string> $attributes
	 * @param string $icon Font Awesome class
	 * @param string $busyLabel "Saving…" by default
	 * @return string HTML
	 */
	public function getBusyButton($label, array $attributes, $icon = '', $busyLabel = '') {

		$html = '<button';
		foreach ($attributes as $name => $value) {
			$html .= ' '.$name.'="'.hsc($value).'"';
		}

		return $html.'><span class="cbr-idle">'.($icon !== '' ? '<span class="fa '.hsc($icon).'" aria-hidden="true"></span> ' : '').hsc($label).'</span>'
			.'<span class="cbr-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> '.hsc($busyLabel !== '' ? $busyLabel : KText::_('RECOMMENDATIONS_SAVING', 'Saving…')).'</span></button>';
	}

	/**
	 * @return bool Whether there is any recommendation the user sees, whatever its status
	 */
	public function hasAny() {
		return count(ConfigboxRecommendationWorkflow::getList(array('status' => 'all'))) > 0;
	}

	/**
	 * @param object $rec
	 * @return bool Whether it still wants somebody to act
	 */
	public function isActive($rec) {
		return in_array((string) $rec->status, ConfigboxRecommendationWorkflow::ACTIVE_STATUSES, true);
	}

	/**
	 * What stands out about a recommendation, for its row and its page.
	 *
	 * @param object $rec
	 * @return array[] key, label, icon (Font Awesome), kind: danger, warning or info
	 */
	public function getFlags($rec) {

		$flags = array();

		if (ConfigboxRecommendationWorkflow::isOverdue($rec)) {
			$flags[] = array('key' => 'overdue', 'label' => KText::_('RECOMMENDATION_PAST_DEADLINE', 'Past the deadline'), 'icon' => 'fa-clock', 'kind' => 'danger');
		}
		if (!empty($rec->reopened_at) && $this->isActive($rec)) {
			$flags[] = array('key' => 'back', 'label' => KText::_('RECOMMENDATION_CAME_BACK', 'Came back'), 'icon' => 'fa-undo', 'kind' => 'warning');
		}
		if ($rec->blocks_purchase == '1') {
			$flags[] = array('key' => 'blocks', 'label' => KText::_('RECOMMENDATION_BLOCKS', 'Keeps people from buying'), 'icon' => 'fa-ban', 'kind' => 'danger');
		}
		if ($rec->status === ConfigboxRecommendationWorkflow::STATUS_IN_PROGRESS) {
			$flags[] = array('key' => 'progress', 'label' => KText::_('RECOMMENDATION_STATUS_IN_PROGRESS', 'In progress'), 'icon' => 'fa-spinner', 'kind' => 'info');
		}

		KenedoObserver::triggerEvent('onConfigboxGetRecommendationFlags', array(&$flags, $rec));

		return $flags;
	}

	/**
	 * How much it helps and how much work it is, as two meters (the part `meters`).
	 *
	 * @param object $rec
	 */
	public function renderMeters($rec) {
		$this->meterItem = $rec;
		$this->renderView('meters');
	}

	/**
	 * @param string $name
	 * @return string The first letters of the first two words
	 */
	public function getInitials($name) {

		$initials = '';

		foreach (array_slice(preg_split('/\s+/u', trim((string) $name)), 0, 2) as $part) {
			$initials .= mb_strtoupper(mb_substr($part, 0, 1));
		}

		return $initials;
	}

	/**
	 * Where a recommendation is on its way, for the page's head.
	 *
	 * @param object $rec
	 * @return array[] label, hint, state: done, now or next
	 */
	public function getSteps($rec) {

		if ($rec->stakeholder === ConfigboxRecommendationWorkflow::AUDIENCE_VENDOR) {
			return $this->getVendorSteps($rec);
		}

		$order = array(ConfigboxRecommendationWorkflow::STATUS_OPEN, ConfigboxRecommendationWorkflow::STATUS_IN_PROGRESS, ConfigboxRecommendationWorkflow::STATUS_REVIEW, ConfigboxRecommendationWorkflow::STATUS_COMPLETED);

		// When it reached each status, since it was last opened.
		$opened = !empty($rec->reopened_at) ? $rec->reopened_at : ($rec->first_seen_at ?: $rec->created_at);
		$reached = array(ConfigboxRecommendationWorkflow::STATUS_OPEN => $opened);
		foreach ($rec->history as $entry) {
			if ($entry->event !== 'status') {
				continue;
			}
			if ($entry->to_value === ConfigboxRecommendationWorkflow::STATUS_OPEN) {
				$reached = array(ConfigboxRecommendationWorkflow::STATUS_OPEN => $entry->created_at);
			}
			else {
				$reached[(string) $entry->to_value] = $entry->created_at;
			}
		}

		if ($rec->status === ConfigboxRecommendationWorkflow::STATUS_DISMISSED) {
			return array(
				array('label' => $this->statusLabels[ConfigboxRecommendationWorkflow::STATUS_OPEN], 'hint' => $this->formatDate($reached[ConfigboxRecommendationWorkflow::STATUS_OPEN]), 'state' => 'done'),
				array('label' => $this->statusLabels[ConfigboxRecommendationWorkflow::STATUS_DISMISSED], 'hint' => $this->formatDate($rec->status_changed_at), 'state' => 'now'),
			);
		}

		$current = array_search($rec->status, $order, true);
		$steps = array();

		foreach ($order as $index => $status) {

			$isLast = ($index === count($order) - 1);
			$hint = '';
			$state = 'next';

			if ($index === $current) {
				$state = $isLast ? 'done' : 'now';
				$hint = isset($reached[$status]) ? $this->formatDate($reached[$status]) : $this->formatDate($rec->status_changed_at);
				if ($status === ConfigboxRecommendationWorkflow::STATUS_OPEN && !empty($rec->reopened_at)) {
					$hint = sprintf(KText::_('RECOMMENDATION_CAME_BACK_ON', 'Came back %s'), $this->formatDate($rec->reopened_at));
				}
			}
			elseif ($index < $current) {
				$state = isset($reached[$status]) ? 'done' : 'next';
				$hint = isset($reached[$status]) ? $this->formatDate($reached[$status]) : KText::_('RECOMMENDATION_STEP_SKIPPED', 'Skipped');
			}

			$steps[] = array('label' => $this->statusLabels[$status], 'hint' => $hint, 'state' => $state, 'current' => ($index === $current));
		}

		return $steps;
	}

	/**
	 * @param object $rec One for the software vendor
	 * @return array[] As getSteps()
	 */
	protected function getVendorSteps($rec) {

		$state = ConfigboxRecommendationWorkflow::getVendorState($rec);
		$settled = $this->formatDate($rec->vendor_reviewed_at ?: $rec->status_changed_at);

		if ($state === ConfigboxRecommendationWorkflow::VENDOR_DISMISSED || $rec->status === ConfigboxRecommendationWorkflow::STATUS_DISMISSED) {
			return array(array('label' => KText::_('RECOMMENDATION_VENDOR_REVIEW_DISMISSED', 'Kept from the vendor'), 'hint' => $settled, 'state' => 'now', 'current' => true));
		}

		$sent = ($state === ConfigboxRecommendationWorkflow::VENDOR_SENT);
		$sentAt = ($rec->relay && $rec->relay->sent_at) ? $rec->relay->sent_at : $rec->vendor_reviewed_at;

		return array(
			array(
				'label' => $this->relayOn ? KText::_('RECOMMENDATIONS_PILL_VENDOR_NEXT', 'Goes out next') : KText::_('RECOMMENDATION_VENDOR_STEP_REVIEW', 'Waits for your review'),
				'hint' => $sent ? '' : KText::_('RECOMMENDATION_VENDOR_NOTHING_SENT', 'Nothing has been sent'),
				'state' => $sent ? 'done' : 'now',
				'current' => !$sent,
			),
			array(
				'label' => KText::_('RECOMMENDATION_VENDOR_STEP_SENT', 'Sent to the vendor'),
				'hint' => $sent ? $this->formatDate($sentAt) : '',
				'state' => $sent ? 'done' : 'next',
				'current' => $sent,
			),
		);
	}

	/**
	 * The question a change of status asks first, null for one that needs none. A store changes them through
	 * the event onConfigboxGetRecommendationStatusDialog.
	 *
	 * @param string $status
	 * @param object $rec
	 * @return array|null title, label, placeholder, hint, required (the sentence said without a text, '' for
	 *                    optional), button, danger
	 */
	public function getStatusDialog($status, $rec) {

		$dialog = null;

		switch ($status) {

			case ConfigboxRecommendationWorkflow::STATUS_COMPLETED:
				$dialog = array(
					'title' => KText::_('RECOMMENDATION_ACTION_COMPLETE', 'Mark as completed'),
					'label' => KText::_('RECOMMENDATION_COMPLETE_LABEL', 'What was done?'),
					'placeholder' => '',
					'hint' => KText::_('RECOMMENDATION_COMPLETE_HINT', 'Optional. Whoever opens it later reads this first.'),
					'required' => '',
					'button' => KText::_('RECOMMENDATION_ACTION_COMPLETE', 'Mark as completed'),
					'danger' => false,
				);
				break;

			case ConfigboxRecommendationWorkflow::STATUS_REVIEW:
				$dialog = array(
					'title' => KText::_('RECOMMENDATION_ACTION_READY', 'Hand it in for review'),
					'label' => KText::_('RECOMMENDATION_READY_LABEL', 'What did you do?'),
					'placeholder' => '',
					'hint' => KText::_('RECOMMENDATION_READY_HINT', 'Optional. Goes into the e-mail to the person who checks it.'),
					'required' => '',
					'button' => KText::_('RECOMMENDATION_ACTION_READY', 'Hand it in for review'),
					'danger' => false,
				);
				break;

			case ConfigboxRecommendationWorkflow::STATUS_DISMISSED:
				$dialog = array(
					'title' => KText::_('RECOMMENDATION_DISMISS_TITLE', 'Dismiss this recommendation?'),
					'label' => KText::_('RECOMMENDATION_WHY', 'Why?'),
					'placeholder' => KText::_('RECOMMENDATION_DISMISS_PLACEHOLDER', 'For example: we do not sell this product any more'),
					'hint' => KText::_('RECOMMENDATION_DISMISS_HINT', 'It stays findable under Dismissed, with your reason.'),
					'required' => KText::_('RECOMMENDATION_REASON_MISSING', 'Write a short reason first.'),
					'button' => KText::_('RECOMMENDATION_DISMISS_BUTTON', 'Dismiss it'),
					'danger' => true,
				);
				break;

			case ConfigboxRecommendationWorkflow::STATUS_IN_PROGRESS:
				if ($rec->status === ConfigboxRecommendationWorkflow::STATUS_REVIEW) {
					$dialog = array(
						'title' => KText::_('RECOMMENDATION_ACTION_SEND_BACK', 'Send it back'),
						'label' => KText::_('RECOMMENDATION_SEND_BACK_LABEL', 'What is still missing?'),
						'placeholder' => '',
						'hint' => KText::_('RECOMMENDATION_SEND_BACK_HINT', 'Optional. Goes into the e-mail to the person who had it.'),
						'required' => '',
						'button' => KText::_('RECOMMENDATION_ACTION_SEND_BACK', 'Send it back'),
						'danger' => false,
					);
				}
				break;
		}

		KenedoObserver::triggerEvent('onConfigboxGetRecommendationStatusDialog', array(&$dialog, $status, $rec));

		return $dialog;
	}

	/**
	 * What happened to a recommendation, oldest first: the changes and the notes in one line of time.
	 *
	 * @param object $rec
	 * @return array[] kind (note or the history's event), who, title (HTML), text, when
	 */
	public function getActivity($rec) {

		$entries = array();
		$settled = array();

		// Sending or keeping back also sets the status in the same moment - one line tells it.
		foreach ($rec->history as $entry) {
			if (in_array($entry->event, array('vendor_sent', 'vendor_dismissed'), true)) {
				$settled[] = strtotime($entry->created_at);
			}
		}

		foreach ($rec->history as $entry) {

			if ($entry->event === 'status') {
				$at = strtotime($entry->created_at);
				foreach ($settled as $time) {
					if (abs($time - $at) <= 3) {
						continue 2;
					}
				}
			}

			$entries[] = array(
				'kind' => (string) $entry->event,
				'who' => (string) $entry->user_name,
				'title' => $this->describeHistoryHtml($entry),
				'text' => (string) $entry->note,
				'when' => (string) $entry->created_at,
				'order' => count($entries),
			);
		}

		foreach ($rec->notes as $note) {
			$entries[] = array(
				'kind' => 'note',
				'who' => (string) $note->user_name,
				'title' => $this->putNameIn(KText::_('RECOMMENDATION_HISTORY_NOTE', '%s wrote a note'), (string) $note->user_name),
				'text' => (string) $note->note,
				'when' => (string) $note->created_at,
				'order' => count($entries),
			);
		}

		// The analysis' own have no history of being written: the page says when it was first seen.
		if ($rec->created_by_id === null) {
			$entries[] = array(
				'kind' => 'created',
				'who' => '',
				'title' => $this->putNameIn(KText::_('RECOMMENDATION_HISTORY_WRITTEN', '%s wrote this recommendation'), $this->getAnalysisName()),
				'text' => '',
				'when' => (string) ($rec->first_seen_at ?: $rec->created_at),
				'order' => -1,
			);
		}

		usort($entries, function($a, $b) {
			return strcmp($a['when'], $b['when']) ?: $a['order'] - $b['order'];
		});

		return $entries;
	}

	/**
	 * @return string What the conversation analysis is called where a person's name would stand
	 */
	public function getAnalysisName() {
		return KText::_('RECOMMENDATION_HISTORY_SYSTEM', 'The conversation analysis');
	}

	/**
	 * @param string $sentence With %s for the name
	 * @param string $name
	 * @return string HTML with the name in bold
	 */
	protected function putNameIn($sentence, $name) {
		return str_replace('%s', '<strong>'.hsc($name).'</strong>', hsc($sentence));
	}

	/**
	 * A history entry in words, with the name in bold.
	 *
	 * @param object $entry
	 * @return string HTML
	 */
	protected function describeHistoryHtml($entry) {

		$copy = clone $entry;
		$copy->user_name = '{{who}}';
		$name = ($entry->user_name !== '') ? $entry->user_name : $this->getAnalysisName();

		return str_replace('{{who}}', '<strong>'.hsc($name).'</strong>', hsc($this->describeHistory($copy, $entry->user_name === '')));
	}

	/** @var object[] The items the dashboard panel lists */
	public $panelItems = array();

	/**
	 * The dashboard panel (3.8.290): for an account with recommendations to act on - assigned to them,
	 * ready for their review, new for the supervisor or the group, waiting for the vendor review. ''
	 * for everybody else.
	 *
	 * @return string HTML
	 */
	public function renderPanel() {

		try {

			if (!ConfigboxRecommendationWorkflow::maySeeList()) {
				return '';
			}

			$this->prepareCommon();
			$this->summary = ConfigboxRecommendationWorkflow::getSummary();

			if ($this->summary['total'] === 0 && !$this->summary['supervisor']) {
				return '';
			}

			$this->panelItems = ConfigboxRecommendationWorkflow::getPanelItems();

			return $this->getViewOutput('panel');
		}
		catch (Throwable $e) {
			KLog::log('The recommendations panel could not be shown: '.$e->getMessage(), 'error');
			return '';
		}
	}

	/**
	 * What a button that sets a status says.
	 *
	 * @param string $status
	 * @param object $rec
	 * @return string
	 */
	public function getStatusActionLabel($status, $rec) {

		switch ($status) {
			case ConfigboxRecommendationWorkflow::STATUS_OPEN:
				return in_array($rec->status, ConfigboxRecommendationWorkflow::ACTIVE_STATUSES, true)
					? KText::_('RECOMMENDATION_ACTION_BACK_TO_OPEN', 'Back to open')
					: KText::_('RECOMMENDATION_ACTION_REOPEN', 'Open it again');
			case ConfigboxRecommendationWorkflow::STATUS_IN_PROGRESS:
				return ($rec->status === ConfigboxRecommendationWorkflow::STATUS_REVIEW)
					? KText::_('RECOMMENDATION_ACTION_SEND_BACK', 'Send it back')
					: KText::_('RECOMMENDATION_ACTION_START', 'Start working on it');
			case ConfigboxRecommendationWorkflow::STATUS_REVIEW:
				return KText::_('RECOMMENDATION_ACTION_READY', 'Hand it in for review');
			case ConfigboxRecommendationWorkflow::STATUS_COMPLETED:
				return KText::_('RECOMMENDATION_ACTION_COMPLETE', 'Mark as completed');
			case ConfigboxRecommendationWorkflow::STATUS_DISMISSED:
				return KText::_('RECOMMENDATION_ACTION_DISMISS', 'Dismiss…');
		}

		return $status;
	}

	/**
	 * The people a recommendation is easily handed to: its group's people, the supervisor and you.
	 *
	 * @param object $rec
	 * @return array<string, string> account id => name
	 */
	public function getQuickAssignees($rec) {

		$ids = ConfigboxRecommendationWorkflow::getRecipientIds((string) $rec->stakeholder);

		if (ConfigboxRecommendationWorkflow::isSupervised()) {
			$ids[] = ConfigboxRecommendationWorkflow::getSupervisorId();
		}

		if ($this->currentUserId) {
			array_unshift($ids, $this->currentUserId);
		}

		$out = array();

		foreach ($ids as $id) {
			$key = (string) (int) $id;
			if ($id && !isset($out[$key])) {
				$account = ConfigboxBackOfficeAccounts::getAccount($id);
				if ($account && !$account->blocked) {
					$out[$key] = (($account->name !== '') ? $account->name : $account->email).(((int) $id === $this->currentUserId) ? ' '.KText::_('(you)') : '');
				}
			}
		}

		return $out;
	}

	/**
	 * A history row in words.
	 *
	 * @param object $entry
	 * @param bool $byAnalysis Written by the conversation analysis, not by a person
	 * @return string
	 */
	public function describeHistory($entry, $byAnalysis = false) {

		$who = ($entry->user_name !== '') ? $entry->user_name : $this->getAnalysisName();

		switch ($entry->event) {
			case 'created':
				return sprintf(KText::_('RECOMMENDATION_HISTORY_CREATED', '%s added it'), $who);
			case 'status':
				$sentences = array(
					ConfigboxRecommendationWorkflow::STATUS_IN_PROGRESS => ((string) $entry->from_value === ConfigboxRecommendationWorkflow::STATUS_REVIEW) ? KText::_('RECOMMENDATION_HISTORY_SENT_BACK', '%s sent it back') : KText::_('RECOMMENDATION_HISTORY_STARTED', '%s started working on it'),
					ConfigboxRecommendationWorkflow::STATUS_REVIEW => KText::_('RECOMMENDATION_HISTORY_HANDED_IN', '%s handed it in for review'),
					ConfigboxRecommendationWorkflow::STATUS_COMPLETED => KText::_('RECOMMENDATION_HISTORY_COMPLETED', '%s completed it'),
					ConfigboxRecommendationWorkflow::STATUS_DISMISSED => KText::_('RECOMMENDATION_HISTORY_DISMISSED', '%s dismissed it'),
				);
				if ((string) $entry->to_value === ConfigboxRecommendationWorkflow::STATUS_OPEN && in_array((string) $entry->from_value, array(ConfigboxRecommendationWorkflow::STATUS_COMPLETED, ConfigboxRecommendationWorkflow::STATUS_DISMISSED), true)) {
					return sprintf($byAnalysis ? KText::_('RECOMMENDATION_HISTORY_CAME_BACK', '%s opened it again, because a visitor ran into it') : KText::_('RECOMMENDATION_HISTORY_REOPENED', '%s opened it again'), $who);
				}
				if (isset($sentences[(string) $entry->to_value])) {
					return sprintf($sentences[(string) $entry->to_value], $who);
				}
				return sprintf(KText::_('RECOMMENDATION_HISTORY_STATUS', '%1$s set it to %2$s'), $who, ConfigboxRecommendationWorkflow::getStatusLabel((string) $entry->to_value));
			case 'assigned':
				return ((string) $entry->to_value !== '')
					? sprintf(KText::_('RECOMMENDATION_HISTORY_ASSIGNED', '%1$s handed it to %2$s'), $who, $entry->to_value)
					: sprintf(KText::_('RECOMMENDATION_HISTORY_UNASSIGNED', '%s took the assignment away'), $who);
			case 'deadline':
				return ((string) $entry->to_value !== '')
					? sprintf(KText::_('RECOMMENDATION_HISTORY_DEADLINE', '%1$s set the deadline to %2$s'), $who, $this->formatDate($entry->to_value))
					: sprintf(KText::_('RECOMMENDATION_HISTORY_DEADLINE_CLEARED', '%s removed the deadline'), $who);
			case 'vendor_sent':
				return sprintf(KText::_('RECOMMENDATION_HISTORY_VENDOR_SENT', '%s sent it to the software vendor'), $who);
			case 'vendor_dismissed':
				return sprintf(KText::_('RECOMMENDATION_HISTORY_VENDOR_KEPT', '%s kept it from the software vendor'), $who);
			case 'edited':
				return sprintf(KText::_('RECOMMENDATION_HISTORY_EDITED', '%s edited it for the software vendor'), $who);
			case 'emailed':
				return sprintf(KText::_('RECOMMENDATION_HISTORY_EMAILED', '%1$s e-mailed it to %2$s'), $who, $entry->to_value);
		}

		return $who.': '.$entry->event;
	}

	/**
	 * @param string $date Y-m-d
	 * @return string In the reader's date format
	 */
	public function formatDate($date) {
		if (!$date) {
			return '';
		}
		return KenedoTimeHelper::getFormattedOnly(substr((string) $date, 0, 10).' 12:00:00', 'date');
	}

	/**
	 * @param string $datetime UTC
	 * @return string Day and time in the reader's zone and format
	 */
	public function formatTime($datetime) {
		if (!$datetime) {
			return '';
		}
		return KenedoTimeHelper::getFormatted($datetime, 'date').', '.KenedoTimeHelper::getFormatted($datetime, 'H:i');
	}

	/**
	 * The tab "How the assistant is doing": the assistant's own figures and how the list moved.
	 */
	protected function prepareFigures() {

		$conversations = KenedoModel::getModel('ConfigboxModelChatConversations');

		// The list says what the TEAM should act on. These two say how the ASSISTANT is doing.
		$this->scorecard = $conversations->getAdvisorScorecard(30, 3, $this->source);
		$this->satisfactionOutcomes = $conversations->getSatisfactionOutcomes(90, $this->source);

		// From good to bad, whatever the numbers are.
		$order = array_flip(array('positive', 'neutral', 'mixed', 'negative', 'no-indication'));
		usort($this->satisfactionOutcomes, function($a, $b) use ($order) {
			return (isset($order[$a['satisfaction']]) ? $order[$a['satisfaction']] : 9) - (isset($order[$b['satisfaction']]) ? $order[$b['satisfaction']] : 9);
		});

		$movement = array(
			'newCount'       => "`created_at` >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
			'doneCount'      => "`status` = 'completed' AND `status_changed_at` >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
			'regressedCount' => "`reopened_at` IS NOT NULL AND `reopened_at` >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
		);

		$db = KenedoPlatform::getDb();
		$this->digest = array();

		foreach ($movement as $digestKey => $where) {
			$db->setQuery("SELECT COUNT(*) FROM `#__cbx_chat_recommendations` WHERE ".$where
				." AND ".ConfigboxAgentJournalHelper::getRecommendationCondition($this->source));
			$this->digest[$digestKey] = (int) $db->loadResult();
		}
	}

	/**
	 * The figures of the assistant in words: what each share means, and whether more of it is good.
	 *
	 * @return array[] scorecard key => {label, hint, column (its name in the table)}
	 */
	public function getFigureTexts() {
		return array(
			'cartRate'    => array('label' => KText::_('ASSISTANT_FIGURE_CART', 'reached the cart'), 'hint' => KText::_('ASSISTANT_FIGURE_CART_HINT', 'Higher is better'), 'column' => KText::_('Reached cart')),
			'refusalRate' => array('label' => KText::_('ASSISTANT_FIGURE_REFUSED', 'got a refusal'), 'hint' => KText::_('ASSISTANT_FIGURE_REFUSED_HINT', 'The assistant said it cannot'), 'column' => KText::_('Refused')),
			'unhappyRate' => array('label' => KText::_('ASSISTANT_FIGURE_UNHAPPY', 'were unhappy'), 'hint' => KText::_('ASSISTANT_FIGURE_UNHAPPY_HINT', 'By the tone of the conversation'), 'column' => KText::_('Unhappy')),
			'stuckRate'   => array('label' => KText::_('ASSISTANT_FIGURE_STUCK', 'choice did not stick'), 'hint' => KText::_('ASSISTANT_FIGURE_STUCK_HINT', 'Chosen, but not in the configuration'), 'column' => KText::_('Did not stick')),
			'cueMissRate' => array('label' => KText::_('ASSISTANT_FIGURE_CUE', 'missed a cue'), 'hint' => KText::_('ASSISTANT_FIGURE_CUE_HINT', 'Ignored what the shop told it'), 'column' => KText::_('Ignored a cue')),
			'errorRate'   => array('label' => KText::_('ASSISTANT_FIGURE_ERROR', 'ran into an error'), 'hint' => '', 'column' => KText::_('Errored')),
		);
	}

	/**
	 * @param string $tone The analysis' word for it
	 * @return string
	 */
	public function getToneLabel($tone) {

		$labels = array(
			'positive'      => KText::_('ASSISTANT_TONE_POSITIVE', 'Positive'),
			'neutral'       => KText::_('ASSISTANT_TONE_NEUTRAL', 'Neutral'),
			'mixed'         => KText::_('ASSISTANT_TONE_MIXED', 'Mixed'),
			'negative'      => KText::_('ASSISTANT_TONE_NEGATIVE', 'Negative'),
			'no-indication' => KText::_('ASSISTANT_TONE_NONE', 'No sign either way'),
		);

		return isset($labels[$tone]) ? $labels[$tone] : $tone;
	}

	/**
	 * Where sending to the software vendor stands.
	 */
	protected function prepareRelay() {

		$config = ConfigboxChatAdvisorHelper::getConfigRow();

		// Loaded BEFORE the sysvar reads: getVar() runs its own query, and a query between
		// setQuery and loadResult replaces the pending one (the classic Kenedo clobber).
		$pendingRelay = ConfigboxChatVendorRelayHelper::countDue();
		$rejectedRelay = ConfigboxChatVendorRelayHelper::countRejected();

		$this->relay = array(
			'enabled' => (!empty($config->ai_vendor_relay) && $config->ai_vendor_relay == '1'),
			'url' => isset($config->ai_vendor_relay_url) ? (string) $config->ai_vendor_relay_url : '',
			'lastAt' => (string) ConfigboxSystemVars::getVar('vendor_relay_last_at'),
			'lastCount' => (string) ConfigboxSystemVars::getVar('vendor_relay_last_count'),
			'lastError' => (string) ConfigboxSystemVars::getVar('vendor_relay_last_error'),
			'pending' => $pendingRelay,
			'rejected' => $rejectedRelay,
			'retryAfter' => (string) ConfigboxSystemVars::getVar('vendor_relay_retry_after'),
		);
	}

	/** The demand windows the switcher offers, in days (0 = all time). */
	const DEMAND_WINDOWS = array(30, 90, 0);

	/**
	 * The live demand ledger: what visitors ASKED FOR and did not get, straight from the wish
	 * events the assistant filed during the conversations - no analysis run, no reconciler cron,
	 * no token spent. A wish event whose `outcome` carries the visitor's request is a measured
	 * demand signal (the assistant is instructed to quote the visitor there; a wish without one
	 * is a gap the assistant noticed itself and stays out of this ledger).
	 *
	 * Grouped by category, then by the wish title the assistant wrote (case-normalized): the
	 * same gap filed across conversations stacks up to "asked N times" instead of reading as N
	 * unrelated lines. The curated, deduplicated version of the same signal is the
	 * Recommendations backlog - this ledger is the raw, always-current feed under it.
	 *
	 * The query is ConfigboxModelChatConversations::getDemandLedger(), which the MCP tool
	 * cbx_get_insights reads too; this only takes the window from the request.
	 *
	 * @return array{days: int, total: int, conversationCount: int, categories: array}
	 */
	protected function getDemand() {

		$days = (int) KRequest::getInt('days', 30);

		if (!in_array($days, self::DEMAND_WINDOWS, true)) {
			$days = 30;
		}

		return KenedoModel::getModel('ConfigboxModelChatConversations')->getDemandLedger($days, $this->source);

	}

	/**
	 * What a demand category is called on screen. The keys are the wishlist tool's category enum;
	 * unknown values fall through as-is rather than hiding.
	 *
	 * @param string $category
	 * @return string
	 */
	public function getDemandCategoryLabel($category) {

		$labels = array(
			'content'         => KText::_('Missing product information'),
			'feature-request' => KText::_('RECOMMENDATIONS_DEMAND_FEATURE', 'Things the assistant could not do'),
			'bug-report'      => KText::_('Things that behaved wrongly'),
			'translation'     => KText::_('Language & wording'),
			'ux-friction'     => KText::_('Confusing to use'),
			'other'           => KText::_('Everything else'),
		);

		return isset($labels[$category]) ? $labels[$category] : $category;

	}

	/**
	 * The analysis fills these in with words of its own list; here they are in the reader's.
	 *
	 * @param string $severity low|medium|high
	 * @return string
	 */
	public function getSeverityLabel($severity) {

		$labels = array(
			'high'   => KText::_('RECOMMENDATION_SEVERITY_HIGH', 'High'),
			'medium' => KText::_('RECOMMENDATION_SEVERITY_MEDIUM', 'Medium'),
			'low'    => KText::_('RECOMMENDATION_SEVERITY_LOW', 'Low'),
		);

		return isset($labels[$severity]) ? $labels[$severity] : $severity;
	}

	/**
	 * @param string $fixComplexity config|catalog-content|prompt|tool|api|major
	 * @return string What it needs
	 */
	public function getFixLabel($fixComplexity) {

		$labels = array(
			'config'          => KText::_('RECOMMENDATION_NEEDS_SETTING', 'A setting'),
			'catalog-content' => KText::_('RECOMMENDATION_NEEDS_CONTENT', 'Catalog content'),
			'prompt'          => KText::_('RECOMMENDATION_NEEDS_PROMPT', 'Other instructions for the assistant'),
			'tool'            => KText::_('RECOMMENDATION_NEEDS_TOOL', 'A change to the assistant'),
			'api'             => KText::_('RECOMMENDATION_NEEDS_API', 'A change to the API'),
			'major'           => KText::_('RECOMMENDATION_NEEDS_MAJOR', 'Major work'),
		);

		return isset($labels[$fixComplexity]) ? $labels[$fixComplexity] : $fixComplexity;
	}

	/**
	 * The list "Details" on the page of one, the store's own fields included.
	 *
	 * @param object $rec
	 * @return array<string, string> label => HTML
	 */
	public function getFacts($rec) {

		$facts = array(
			KText::_('RECOMMENDATION_FIELD_AUDIENCE', 'For') => hsc(isset($this->audienceLabels[$rec->stakeholder]) ? $this->audienceLabels[$rec->stakeholder] : $rec->stakeholder),
		);

		if ($rec->severity) {
			$facts[KText::_('RECOMMENDATION_FIELD_SEVERITY', 'How serious')] = hsc($this->getSeverityLabel($rec->severity));
		}
		if ($rec->fix_complexity) {
			$facts[KText::_('RECOMMENDATION_FIELD_NEEDS', 'Needs')] = hsc($this->getFixLabel($rec->fix_complexity));
		}

		$facts[KText::_('RECOMMENDATION_FIELD_FIRST_SEEN', 'First seen')] = hsc($this->formatDate($rec->first_seen_at ?: $rec->created_at));
		$facts[KText::_('RECOMMENDATIONS_FILTER_SOURCE', 'Written by')] = hsc(($rec->created_by_id !== null) ? $rec->created_by_name : $this->getAnalysisName());

		foreach ($this->storeFields as $name => $property) {
			if (isset($rec->$name) && (string) $rec->$name !== '') {
				$facts[(string) $property->getPropertyDefinition('label', $name)] = $property->getCellContentInListingTable($rec);
			}
		}

		KenedoObserver::triggerEvent('onConfigboxGetRecommendationFacts', array(&$facts, $rec));

		return $facts;
	}

	/**
	 * Where the settings screen puts this stakeholder's contact fields, so the "nobody configured"
	 * state can link straight at them instead of describing where to look.
	 *
	 * Two traps this already fell into: the controller is `adminconfig` (SINGULAR - the plural
	 * routed nowhere), and getRoute() must be called with $xhtml = false because the template
	 * escapes the href itself - the default xhtml escaping plus hsc() double-encoded the
	 * ampersands into literal "&amp;" in the URL.
	 *
	 * @return string
	 */
	public function getSettingsUrl() {
		// The fragment scrolls to the AI group's header (the group itself starts collapsed).
		return KLink::getRoute('index.php?option=com_configbox&controller=adminconfig', false).'#property-name-ai_start';
	}

}
