<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The Recommendations page (3.8.290): what the conversations with the AI assistant say the store
 * should do, as WORK for people - a list with filters (status, group, assignee, overdue, where it came
 * from), the payoff ranking on every row, and a detail dialog with the evidence, the notes thread, the
 * status buttons, assignment and deadline, and for the software vendor's ones the review before they
 * are sent.
 *
 * Who sees what is ConfigboxRecommendationWorkflow's: the supervisor everything, each group's people
 * theirs (without a supervisor), assignees what is handed to them, Super Users and holders of "See all
 * recommendations" everything. The journal's own figures and tools (the band, folding in, how the
 * assistant is doing, the raw demand, the vendor relay) are shown to who may read the journal.
 *
 * @see ConfigboxRecommendationWorkflow
 * @see ConfigboxChatReconcilerHelper
 */
class ConfigboxViewAdminchatrecommendations extends KenedoView {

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

	/** @var bool Whether the automatic vendor relay is on */
	public $relayOn = false;

	/** @var object|null The recommendation the detail template renders */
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

	/** @var string Which of the sections under the list the address asks to be open: assistant, demand, relay or '' */
	public $openSection;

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
		return $calls;
	}

	/**
	 * @return string[]
	 */
	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminChatRecommendations::initRecommendationsEach';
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
		$this->supervised = ConfigboxRecommendationWorkflow::isSupervised();
		$this->supervisorName = $this->supervised ? ConfigboxRecommendationWorkflow::getUserName(ConfigboxRecommendationWorkflow::getSupervisorId()) : '';
		$this->relayOn = ConfigboxChatVendorRelayHelper::isEnabled();
	}

	function prepareTemplateVars() {

		$this->addViewCssClasses();
		$this->pageTitle = $this->getPageTitle();
		$this->prepareCommon();

		ConfigboxRecommendationWorkflow::markVendorReviewDue();

		// Humans / Agents / Both: the journal's switch - for who reads the journal.
		$this->source = ConfigboxAgentJournalHelper::cleanSource(KRequest::getString('filter_source', ''));

		$status = KRequest::getKeyword('f_status', 'active');
		$this->filters = array(
			'status'   => ($status === 'all' || $status === 'active' || in_array($status, ConfigboxRecommendationWorkflow::STATUSES, true)) ? $status : 'active',
			'audience' => KRequest::getKeyword('f_audience', ''),
			'assignee' => KRequest::getString('f_assignee', ''),
			'overdue'  => KRequest::getInt('f_overdue', 0) ? 1 : 0,
			'source'   => in_array(KRequest::getKeyword('f_source', ''), array('ai', 'person'), true) ? KRequest::getKeyword('f_source', '') : '',
			'vendor'   => (KRequest::getKeyword('f_vendor', '') === ConfigboxRecommendationWorkflow::VENDOR_PENDING) ? ConfigboxRecommendationWorkflow::VENDOR_PENDING : '',
		);

		if (!isset($this->audienceLabels[$this->filters['audience']])) {
			$this->filters['audience'] = '';
		}

		// After the filters: the switch keeps them in its addresses.
		$view = $this;
		$this->sourceSwitchHtml = $this->isJournalUser ? ConfigboxAgentJournalHelper::renderSourceSwitch($this->source, function($source) use ($view) {
			return $view->getScreenUrl($view->getFilterQuery(), $source);
		}) : '';

		$this->items = ConfigboxRecommendationWorkflow::getList($this->filters + array('evidenceSource' => $this->source));
		$this->summary = ConfigboxRecommendationWorkflow::getSummary();
		$this->mayCreate = ConfigboxRecommendationWorkflow::mayCreate();
		$this->canEditSettings = ConfigboxBackOfficePermissions::canEditSettings();
		$this->openRecId = KRequest::getInt('rec', 0);
		$this->assigneeChoices = $this->getAssigneeChoices();

		// How many still want somebody, of those the user sees.
		$active = ConfigboxRecommendationWorkflow::getList(array('status' => 'active', 'evidenceSource' => $this->source));
		$this->waitingCount = count($active);

		$settings = ConfigboxChatAdvisorHelper::getSettings();
		$this->canCompose = !empty($settings['apiKey']);

		if ($this->isJournalUser) {

			// What the scheduled run has not folded in yet - the honest freshness statement.
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT COUNT(*) FROM `#__configbox_chat_conversations`
				WHERE `lessons_learned` IS NOT NULL
				AND (`reconciled_at` IS NULL OR `reconciled_at` < `lessons_learned_at`)");
			$this->pendingCount = (int) $db->loadResult();

			$this->prepareOverview();

			$this->scheduleStatusHtml = ConfigboxChatAnalysisScheduleHelper::renderStatusBar(false);
		}

	}

	/**
	 * The filters in use, as the address carries them.
	 *
	 * @param array $change Filters to set ('' removes one)
	 * @return array
	 */
	public function getFilterQuery(array $change = array()) {

		$query = array(
			'f_status'   => ($this->filters['status'] !== 'active') ? $this->filters['status'] : '',
			'f_audience' => $this->filters['audience'],
			'f_assignee' => $this->filters['assignee'],
			'f_overdue'  => $this->filters['overdue'] ? '1' : '',
			'f_source'   => $this->filters['source'],
			'f_vendor'   => $this->filters['vendor'],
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
		SELECT r.`assigned_to_id`, MAX(r.`assigned_to_name`) AS name FROM `#__configbox_chat_recommendations` r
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
	 * One row of the list, on its own (the AJAX answers put it in place of the old one).
	 *
	 * @param int $id
	 * @return string HTML, '' when the user does not see it (any more)
	 */
	public function renderRowFor($id) {

		$this->prepareCommon();
		$rows = ConfigboxRecommendationWorkflow::getList(array('status' => 'all', 'id' => (int) $id));

		if (!$rows) {
			return '';
		}

		$this->rowItem = $rows[0];

		return $this->getViewOutput('row');
	}

	/**
	 * The detail of one recommendation (the dialog's body).
	 *
	 * @param int $id
	 * @return string HTML
	 */
	public function renderDetail($id) {

		$this->prepareCommon();
		$this->detail = ConfigboxRecommendationWorkflow::getDetail((int) $id);

		if (!$this->detail || !ConfigboxRecommendationWorkflow::maySee($this->detail)) {
			return '';
		}

		return $this->getViewOutput('detail');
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
	 * The status pill of a recommendation.
	 *
	 * @param string $status
	 * @return array{label: string, cssClass: string}
	 */
	public function getStatusPill($status) {

		$hues = array(
			ConfigboxRecommendationWorkflow::STATUS_OPEN        => 'cadv-hue-explain',
			ConfigboxRecommendationWorkflow::STATUS_IN_PROGRESS => 'cadv-hue-confirm',
			ConfigboxRecommendationWorkflow::STATUS_REVIEW      => 'cadv-hue-wish',
			ConfigboxRecommendationWorkflow::STATUS_COMPLETED   => 'cadv-hue-selection',
			ConfigboxRecommendationWorkflow::STATUS_DISMISSED   => 'cadv-hue-neutral',
		);

		return array(
			'label' => ConfigboxRecommendationWorkflow::getStatusLabel($status),
			'cssClass' => isset($hues[$status]) ? $hues[$status] : 'cadv-hue-neutral',
		);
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
					: KText::_('RECOMMENDATION_ACTION_REOPEN', 'Reopen');
			case ConfigboxRecommendationWorkflow::STATUS_IN_PROGRESS:
				return ($rec->status === ConfigboxRecommendationWorkflow::STATUS_REVIEW)
					? KText::_('RECOMMENDATION_ACTION_SEND_BACK', 'Send back - needs more work')
					: KText::_('RECOMMENDATION_ACTION_START', 'Start - in progress');
			case ConfigboxRecommendationWorkflow::STATUS_REVIEW:
				return KText::_('RECOMMENDATION_ACTION_READY', 'Ready for review');
			case ConfigboxRecommendationWorkflow::STATUS_COMPLETED:
				return KText::_('RECOMMENDATION_ACTION_COMPLETE', 'Mark completed');
			case ConfigboxRecommendationWorkflow::STATUS_DISMISSED:
				return KText::_('RECOMMENDATION_ACTION_DISMISS', 'Dismiss');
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
	 * @return string
	 */
	public function describeHistory($entry) {

		$who = ($entry->user_name !== '') ? $entry->user_name : KText::_('RECOMMENDATION_HISTORY_SYSTEM', 'The analysis');

		switch ($entry->event) {
			case 'created':
				return sprintf(KText::_('RECOMMENDATION_HISTORY_CREATED', '%s added it'), $who);
			case 'status':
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
	 * @return string In the reader's zone and format
	 */
	public function formatTime($datetime) {
		if (!$datetime) {
			return '';
		}
		return KenedoTimeHelper::getFormatted($datetime, 'datetime');
	}

	/**
	 * What used to be the Conversation Insights screen: the figures of the band on top, and the
	 * three sections under the list. For who may read the journal.
	 */
	protected function prepareOverview() {

		$conversations = KenedoModel::getModel('ConfigboxModelChatConversations');

		$db = KenedoPlatform::getDb();

		$movement = array(
			'newCount'       => "`created_at` >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
			'doneCount'      => "`status` = 'completed' AND `status_changed_at` >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
			'regressedCount' => "`reopened_at` IS NOT NULL AND `reopened_at` >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
		);

		// The list says what the TEAM should act on. These two say how the ASSISTANT is doing.
		$this->scorecard = $conversations->getAdvisorScorecard(30, 3, $this->source);
		$this->satisfactionOutcomes = $conversations->getSatisfactionOutcomes(90, $this->source);

		$this->digest = array();

		foreach ($movement as $digestKey => $where) {
			$db->setQuery("SELECT COUNT(*) FROM `#__configbox_chat_recommendations` WHERE ".$where
				." AND ".ConfigboxAgentJournalHelper::getRecommendationCondition($this->source));
			$this->digest[$digestKey] = (int) $db->loadResult();
		}

		$this->demand = $this->getDemand();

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

		$section = KRequest::getKeyword('section', '');
		$this->openSection = in_array($section, array('assistant', 'demand', 'relay'), true) ? $section : '';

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
	 * @return array{days: int, total: int, conversationCount: int, categories: array}
	 */
	protected function getDemand() {

		$days = (int) KRequest::getInt('days', 30);

		if (!in_array($days, self::DEMAND_WINDOWS, true)) {
			$days = 30;
		}

		$db = KenedoPlatform::getDb();

		// Events carry no timestamp of their own - the turn they belong to does. The product
		// title lives in the strings table (type 1 = product title); LEFT JOIN on the current
		// language so deleted products degrade to a blank title, not a lost row.
		$window = ($days > 0) ? " AND t.`created_at` >= DATE_SUB(NOW(), INTERVAL ".(int) $days." DAY)" : "";

		// What an AI agent reported is demand too: a report of a problem, a bug or a missing feature
		// stands next to a visitor's wish, in the agent's own words. Praise is not demand.
		$db->setQuery("
		SELECT e.`event_type`, e.`payload`, e.`category`, e.`detail`, e.`outcome`, e.`conversation_id`, t.`created_at`,
			c.`reference`, c.`product_id`, s.`text` AS product_title
		FROM `#__configbox_chat_events` AS e
		INNER JOIN `#__configbox_chat_turns` AS t ON t.`id` = e.`turn_id`
		INNER JOIN `#__configbox_chat_conversations` AS c ON c.`id` = e.`conversation_id`
		LEFT JOIN `#__configbox_strings` AS s
			ON s.`type` = 1 AND s.`key` = c.`product_id` AND s.`language_tag` = '".$db->getEscaped(KText::getLanguageTag())."'
		WHERE ((e.`event_type` = 'wish' AND e.`outcome` IS NOT NULL AND e.`outcome` != '')
				OR (e.`event_type` = 'agent_report' AND e.`category` <> 'praise'))
			AND ".ConfigboxAgentJournalHelper::getPersonaCondition($this->source, 'c.').$window."
		ORDER BY t.`created_at` DESC, e.`id` DESC");

		$events = (array) $db->loadObjectList();

		// An agent's report in the ledger's terms: filed under the category its kind matches, titled
		// with what the agent was trying to do, quoted with what happened.
		$reportCategories = array('missing_feature' => 'feature-request', 'bug' => 'bug-report', 'problem' => 'ux-friction');

		foreach ($events as $event) {

			if ($event->event_type !== 'agent_report') {
				continue;
			}

			$report = json_decode((string) $event->payload, true);
			$report = is_array($report) ? $report : array();

			$event->category = isset($reportCategories[(string) $event->category]) ? $reportCategories[(string) $event->category] : 'other';
			$event->detail = isset($report['trying_to']) ? (string) $report['trying_to'] : (string) $event->detail;
			$event->outcome = isset($report['what_happened']) ? (string) $report['what_happened'] : '';
		}

		$categories = array();
		$conversationIds = array();

		foreach ($events as $event) {

			$category = ($event->category !== null && $event->category !== '') ? $event->category : 'other';
			$groupKey = mb_strtolower(trim((string) $event->detail));

			if (!isset($categories[$category])) {
				$categories[$category] = array('key' => $category, 'total' => 0, 'groups' => array());
			}

			if (!isset($categories[$category]['groups'][$groupKey])) {
				$categories[$category]['groups'][$groupKey] = array(
					'title'         => (string) $event->detail,
					'count'         => 0,
					'quotes'        => array(),
					'products'      => array(),
					'conversations' => array(),
					'lastSeen'      => (string) $event->created_at,
				);
			}

			$group =& $categories[$category]['groups'][$groupKey];

			$group['count']++;
			$categories[$category]['total']++;
			$conversationIds[(int) $event->conversation_id] = true;

			// The list is DESC, so the first three quotes seen are the three most recent.
			if (count($group['quotes']) < 3) {
				$group['quotes'][] = array(
					'text'      => (string) $event->outcome,
					'reference' => (string) $event->reference,
				);
			}

			$productTitle = ($event->product_title !== null && $event->product_title !== '') ? $event->product_title : '#'.(int) $event->product_id;
			$group['products'][$productTitle] = true;
			$group['conversations'][(string) $event->reference] = true;

			unset($group);

		}

		// Categories by volume, groups by how often the gap was hit.
		uasort($categories, function($a, $b) {
			return $b['total'] - $a['total'];
		});

		foreach ($categories as &$category) {
			uasort($category['groups'], function($a, $b) {
				return $b['count'] - $a['count'];
			});
		}
		unset($category);

		return array(
			'days'              => $days,
			'total'             => count($events),
			'conversationCount' => count($conversationIds),
			'categories'        => $categories,
		);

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
			'feature-request' => KText::_('Abilities the assistant lacked'),
			'bug-report'      => KText::_('Things that behaved wrongly'),
			'translation'     => KText::_('Language & wording'),
			'ux-friction'     => KText::_('Confusing to use'),
			'other'           => KText::_('Everything else'),
		);

		return isset($labels[$category]) ? $labels[$category] : $category;

	}

	/**
	 * The tags on a finding are enums the analyst fills in - these turn them into phrases a
	 * reader gets without a legend. Unknown values fall through as-is rather than hiding.
	 *
	 * @param string $severity low|medium|high
	 * @return string
	 */
	public function getSeverityLabel($severity) {

		$labels = array(
			'high'   => KText::_('high severity'),
			'medium' => KText::_('medium severity'),
			'low'    => KText::_('low severity'),
		);

		return isset($labels[$severity]) ? $labels[$severity] : $severity;

	}

	/**
	 * @param string $fixComplexity config|catalog-content|prompt|tool|api|major
	 * @return string
	 */
	public function getFixLabel($fixComplexity) {

		$labels = array(
			'config'          => KText::_('fixable with a setting'),
			'catalog-content' => KText::_('fixable with catalog content'),
			'prompt'          => KText::_('fixable in the assistant prompt'),
			'tool'            => KText::_('needs an assistant tool change'),
			'api'             => KText::_('needs an API change'),
			'major'           => KText::_('needs major work'),
		);

		return isset($labels[$fixComplexity]) ? $labels[$fixComplexity] : KText::_('fix').': '.$fixComplexity;

	}

	/**
	 * @param string $tag prompt|tools|api|ui|catalog
	 * @return string
	 */
	public function getAreaLabel($tag) {

		$labels = array(
			'prompt'  => KText::_('area: prompting'),
			'tools'   => KText::_('area: assistant tools'),
			'api'     => KText::_('area: API'),
			'ui'      => KText::_('area: user interface'),
			'catalog' => KText::_('area: catalog'),
		);

		return isset($labels[$tag]) ? $labels[$tag] : KText::_('area').': '.$tag;

	}

	/**
	 * The visual weight of a finding's effect/effort ratio - three buckets, so a glance ranks it.
	 *
	 * @param object $item
	 * @return string
	 */
	public function getRatioClass($item) {

		if ($item->ratio >= 2) {
			return 'cadv-ratio-high';
		}

		if ($item->ratio >= 1) {
			return 'cadv-ratio-medium';
		}

		return 'cadv-ratio-low';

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
