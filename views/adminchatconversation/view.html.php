<?php
defined('CB_VALID_ENTRY') or die();

/**
 * One chat advisor conversation: the color-coded timeline (visitor and assistant bubbles, the
 * model's reasoning, every tool call with its outcome), the selections before/after each turn,
 * and the lessons-learned panel with its analysis trigger.
 *
 * @see ConfigboxControllerAdminchatconversations
 */
class ConfigboxViewAdminchatconversation extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminchatconversations';

	/**
	 * @return string[]
	 */
	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'cadv-journal';
		return $classes;
	}

	/** @var object The conversation row incl. product_title */
	public $conversation;

	/** @var object[] Turn rows, JSON columns decoded into ->roundsData, ->actionsData, ->wishesData, ->before, ->after */
	public $turns;

	/** @var string Who the visitor was, resolved for display */
	public $userDisplay;

	/** @var array{questions: array<int,string>, answers: array<int,string>} Labels for the ids events carry */
	public $labels = array('questions' => array(), 'answers' => array());

	/** @var string Where the Close button goes: the journal list the reader came from, or the plain list */
	public $closeUrl;

	/** @var string The same destination as it arrived in the address, to hand on (the analysis form keeps it) */
	public $returnParam = '';

	/**
	 * The review by category, ready for the lessons panel - null for a conversation that was
	 * reviewed before reviews had categories (its text is shown as it is) or not reviewed at all.
	 *
	 * @var null|array{summary: string, count: int, categories: array<string, array{title: string, findings: array[], recommendations: array[]}>}
	 */
	public $lessons;

	/**
	 * Every tool the assistant can call that ALSO writes a semantic event, as tool name => that
	 * event type. The two rows describe one action from two angles - the raw call and what it
	 * meant - and the timeline shows them as one card, so this table is what pairs them.
	 */
	const TOOL_EVENT_PAIRS = array(
		'set_selection'       => 'set_selection',
		'add_to_cart'         => 'cart',
		'show_page'           => 'show_page',
		'scroll_to_question'  => 'scroll_to_question',
		'edit_configuration'  => 'edit_configuration',
		'add_wishlist_item'   => 'wish',
		// THE CART OPERATIONS WERE MISSING AND EACH RENDERED TWICE - once as a blue "lookup" card
		// carrying the raw call, once as an unstyled card carrying the reason. Every one of them
		// writes both rows exactly like the tools above; they were simply never added here when
		// they landed. Caught by looking at a real conversation, not by the one-card spec, which
		// counts cards against the event kinds it already knew about.
		'set_cart_quantity'   => 'set_cart_quantity',
		'remove_cart_line'    => 'remove_cart_line',
		'copy_cart_line'      => 'copy_cart_line',
		'ask_which_cart_line' => 'ask_which_cart_line',
		// The product finder's two acting tools write their own rows too (ConfigboxChatAdvisorHelper::executeTool)
		'open_configurator'   => 'open_configurator',
		'add_product_to_cart' => 'add_product_to_cart',
	);

	/**
	 * Where Close leads. The journal list hands its own address along (&return=) so the reader
	 * lands on the list they left - same filters, same page. Anything that is not an address of
	 * that list is ignored: the parameter comes from the address bar, and a link that sends an
	 * administrator somewhere else on a click labelled Close is not something to offer.
	 *
	 * @return string
	 */
	protected function getCloseUrl() {

		$plain = KLink::getRoute('index.php?option=com_configbox&controller=adminchatconversations', false);

		$param = KRequest::getString('return', '');

		if ($param === '') {
			return $plain;
		}

		$url = (string) KLink::base64UrlDecode($param);
		$parts = parse_url($url);

		if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || empty($parts['query']) || strpos($url, '//') === 0) {
			return $plain;
		}

		parse_str($parts['query'], $query);

		$isJournalList = (isset($query['option'], $query['controller'])
			&& $query['option'] === 'com_configbox'
			&& $query['controller'] === 'adminchatconversations'
			&& !isset($query['id']) && !isset($query['task']));

		if (!$isJournalList) {
			return $plain;
		}

		$this->returnParam = $param;

		return $url;

	}

	/**
	 * The stored review, sorted for reading: one entry per category that has findings, in the
	 * order of the Recommendations tabs, each with the recommendations this conversation fed in
	 * that category. A finding whose visitor quote is the quote a recommendation holds as evidence
	 * carries that recommendation itself; the rest of a category's recommendations are listed
	 * under the category.
	 *
	 * @return null|array{summary: string, count: int, categories: array}
	 * @see ConfigboxChatAdvisorHelper::normalizeStructuredLessons()
	 */
	protected function getLessonsByCategory() {

		$conversation = $this->conversation;

		if (empty($conversation->lessons_structured)) {
			return null;
		}

		$lessons = ConfigboxChatAdvisorHelper::normalizeStructuredLessons(json_decode((string) $conversation->lessons_structured, true));

		if ($lessons === null) {
			return null;
		}

		// What this conversation is evidence for. Joined through the reference as well as the id:
		// the reference is what the evidence row keeps when a conversation is pruned and re-read.
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT r.`id`, r.`title`, r.`stakeholder`, r.`status`, e.`quote`
			FROM `#__configbox_chat_recommendation_evidence` AS e
			INNER JOIN `#__configbox_chat_recommendations` AS r ON r.`id` = e.`recommendation_id`
			WHERE e.`conversation_ref` = :reference
			ORDER BY r.`id`", array('reference' => (string) $conversation->reference));
		$evidence = (array) $db->loadObjectList();

		$stakeholders = ConfigboxChatOutreachHelper::getStakeholders();

		$result = array('summary' => $lessons['summary'], 'count' => 0, 'categories' => array());

		foreach ($stakeholders as $key => $stakeholder) {

			if (empty($lessons['findings'][$key])) {
				continue;
			}

			$recommendations = array();
			$byQuote = array();

			foreach ($evidence as $row) {
				if ($row->stakeholder !== $key) {
					continue;
				}
				$recommendations[(int) $row->id] = array(
					'id' => (int) $row->id,
					'title' => (string) $row->title,
					'url' => $this->getRecommendationUrl($row),
				);
				$quoteKey = $this->getQuoteKey($row->quote);
				if ($quoteKey !== '') {
					$byQuote[$quoteKey] = (int) $row->id;
				}
			}

			$findings = array();

			foreach ($lessons['findings'][$key] as $finding) {

				$finding['recommendation'] = null;
				$quoteKey = $this->getQuoteKey(isset($finding['quote']) ? $finding['quote'] : '');

				if ($quoteKey !== '' && isset($byQuote[$quoteKey])) {
					$finding['recommendation'] = $recommendations[$byQuote[$quoteKey]];
					$recommendations[$byQuote[$quoteKey]]['shown'] = true;
				}

				$findings[] = $finding;

			}

			$result['count'] += count($findings);

			$result['categories'][$key] = array(
				'title' => $stakeholder['title'],
				'findings' => $findings,
				// Those no finding already links to.
				'recommendations' => array_values(array_filter($recommendations, function($recommendation) {
					return empty($recommendation['shown']);
				})),
			);

		}

		return $result;

	}

	/**
	 * @param object $recommendation needs id
	 * @return string The Recommendations screen opened at that entry (the screen has no group tabs any more;
	 *                `rec` is what it reads to open one - the same address the workflow's e-mails use)
	 */
	protected function getRecommendationUrl($recommendation) {
		return KLink::getRoute('index.php?option=com_configbox&controller=adminchatrecommendations&rec='.(int) $recommendation->id, false)
			.'#cadv-rec-'.(int) $recommendation->id;
	}

	/**
	 * A visitor quote reduced to what makes two copies of it the same quote: the review and the
	 * recommendation's evidence are written by two different model calls, which agree on the words
	 * and not on the quotation marks, the case or the full stop.
	 *
	 * @param string|null $quote
	 * @return string
	 */
	protected function getQuoteKey($quote) {
		$key = mb_strtolower((string) $quote);
		$key = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $key);
		return trim((string) $key);
	}

	/**
	 * @return ConfigboxModelChatConversations
	 */
	/** @var bool Whether this is a session of a customer's AI agent */
	public $isAgentSession = false;

	/** @var array[] The steps of an agent session - ConfigboxAgentJournalHelper::getSteps() */
	public $steps = array();

	/** @var string The agent activity log, narrowed to this session's connection and day */
	public $activityUrl = '';

	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelChatConversations');
	}

	function getPageTitle() {
		return ($this->conversation) ? $this->conversation->reference : KText::_('Conversation Journal');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/chatadvisorjournal.css';
		return $urls;
	}

	/**
	 * @return string[]
	 */
	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/adminChatConversation::initConversationOnce';
		return $calls;
	}

	function prepareTemplateVars() {

		$this->addViewCssClasses();

		$id = KRequest::getInt('id', 0);

		$this->closeUrl = $this->getCloseUrl();

		$this->conversation = $this->getDefaultModel()->getJournalConversation($id);

		if (!$this->conversation) {
			$this->turns = array();
			$this->pageTitle = KText::_('Conversation Journal');
			return;
		}

		$this->pageTitle = $this->getPageTitle();

		// A session of a customer's AI agent reads differently: steps, not messages. See tmpl/agent.php.
		if ((string) $this->conversation->persona === ConfigboxAgentJournalHelper::PERSONA) {

			$this->isAgentSession = true;
			$this->turns = array();
			$this->steps = ConfigboxAgentJournalHelper::getSteps($this->conversation);
			$this->lessons = $this->getLessonsByCategory();
			$this->activityUrl = KLink::getRoute(ConfigboxAgentLogHelper::getAdminLink(array(
				'connection' => (string) $this->conversation->connection_key,
				'period'     => $this->conversation->session_day.'..'.$this->conversation->session_day,
			)), false);

			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__configbox_chat_turns` WHERE `conversation_id` = ".(int) $id." ORDER BY `ordering` ASC, `id` ASC");
		$this->turns = $db->loadObjectList();

		// The turn's events, in order - one query for the whole conversation, grouped per turn.
		$db->setQuery("SELECT * FROM `#__configbox_chat_events` WHERE `conversation_id` = ".(int) $id." ORDER BY `turn_id`, `ordering`, `id`");
		$events = $db->loadObjectList();

		$eventsByTurn = array();
		foreach ((array) $events as $event) {
			$eventsByTurn[(int) $event->turn_id][] = $event;
		}

		// Question and answer labels for every id the events mention, so a selection reads
		// "Battery capacity: 625 Wh → 750 Wh" instead of three raw ids.
		$this->labels = $this->loadEventLabels((array) $events);

		foreach ($this->turns as $turn) {
			$turn->events = isset($eventsByTurn[(int) $turn->id]) ? $eventsByTurn[(int) $turn->id] : array();
			$turn->timeline = $this->buildTimeline($turn->events);
			$turn->before = is_array($decoded = json_decode((string) $turn->selections_before, true)) ? $decoded : array();
			$turn->after  = is_array($decoded = json_decode((string) $turn->selections_after, true)) ? $decoded : array();
			$this->stampPreviousLabels($turn);
		}

		$this->lessons = $this->getLessonsByCategory();

		$this->userDisplay = '#'.(int) $this->conversation->user_id;

		$user = ConfigboxUserHelper::getUser((int) $this->conversation->user_id, NULL, false);

		if ($user && !empty($user->billing_email)) {
			$this->userDisplay .= ' — '.trim(($user->billing_first_name ?? '').' '.($user->billing_last_name ?? '')).' <'.$user->billing_email.'>';
		}
		elseif ($user && !empty($user->is_temporary)) {
			$this->userDisplay .= ' — '.KText::_('anonymous visitor');
		}

	}

	/**
	 * Resolves the question and answer ids the events mention into their labels, in two queries.
	 *
	 * @param object[] $events
	 * @return array{questions: array<int,string>, answers: array<int,string>}
	 */
	protected function loadEventLabels(array $events) {

		$questionIds = array();
		$answerIds = array();

		foreach ($events as $event) {

			if ($event->question_id) {
				$questionIds[(int) $event->question_id] = true;
			}

			// A choice question stores the ANSWER id in selection/previous_selection; a text or
			// number question stores the typed value. Numeric-looking values are looked up and
			// simply fall back to themselves when they are not answer ids.
			foreach (array($event->selection, $event->previous_selection) as $value) {
				if ($value !== null && $value !== '' && ctype_digit((string) $value)) {
					$answerIds[(int) $value] = true;
				}
			}

		}

		$db = KenedoPlatform::getDb();
		$labels = array('questions' => array(), 'answers' => array());

		foreach (array('questions' => array(4, $questionIds), 'answers' => array(5, $answerIds)) as $key => $spec) {

			if (!count($spec[1])) {
				continue;
			}

			// String types: 4 = question, 5 = answer. `key` is unique only WITHIN a type, so the
			// type is not optional here - joining on the key alone returns another record's text.
			$db->setPreparedQuery("SELECT `key`, `text` FROM `#__configbox_strings`
				WHERE `type` = :type AND `key` IN (:keys) AND `language_tag` = :languageTag", array(
				'type' => $spec[0],
				'keys' => array_keys($spec[1]),
				'languageTag' => KText::getLanguageTag(),
			));

			foreach ((array) $db->loadObjectList() as $row) {
				$labels[$key][(int) $row->key] = (string) $row->text;
			}

		}

		return $labels;

	}

	/**
	 * Turns one turn's raw events into the timeline the template renders: ONE entry per thing that
	 * happened, never two.
	 *
	 * The journal writes a tool call and what it MEANT as separate rows on purpose - the raw call
	 * is what a developer debugs with, the semantic row is what the analysis queries. Rendering
	 * both put every wishlist item and every selection on screen twice, once as unreadable JSON
	 * and once as a card. Here they are paired back together: the semantic row supplies the human
	 * reading, the tool row supplies the raw input behind the expander. Tool calls with no
	 * semantic sibling (lookups like get_configuration) stand alone; so does a semantic row whose
	 * tool row is missing, which is what pre-pairing history and any future writer both produce.
	 *
	 * @param object[] $events One turn's rows, in order
	 * @return array[] Timeline entries: {kind, event, tool}
	 */
	protected function buildTimeline(array $events) {

		// Semantic rows queued per event type, so the Nth call of a tool pairs with the Nth
		// outcome of that type - both lists are written in execution order.
		$pending = array();

		foreach ($events as $event) {
			if (in_array((string) $event->event_type, self::TOOL_EVENT_PAIRS, true)) {
				$pending[(string) $event->event_type][] = $event;
			}
		}

		$timeline = array();
		$consumed = array();

		foreach ($events as $event) {

			$type = (string) $event->event_type;

			if ($type === 'tool_call') {

				$paired = null;
				$tool = (string) $event->tool_name;

				if (isset(self::TOOL_EVENT_PAIRS[$tool]) && !empty($pending[self::TOOL_EVENT_PAIRS[$tool]])) {
					$paired = array_shift($pending[self::TOOL_EVENT_PAIRS[$tool]]);
					$consumed[spl_object_hash($paired)] = true;
				}

				$timeline[] = array(
					'kind'  => 'action',
					'event' => ($paired !== null) ? $paired : $event,
					'tool'  => $event,
				);

				continue;

			}

			// A semantic row already folded into its tool card must not appear again.
			if (in_array($type, self::TOOL_EVENT_PAIRS, true) && isset($consumed[spl_object_hash($event)])) {
				continue;
			}

			$timeline[] = array(
				'kind'  => ($type === 'reasoning') ? 'reasoning' : (in_array($type, array('error', 'dropped_confirmation'), true) ? 'banner' : 'action'),
				'event' => $event,
				'tool'  => null,
			);

		}

		return $timeline;

	}

	/**
	 * Stamps every set_selection entry of one turn with the READABLE value it replaced.
	 *
	 * The event stores what was set twice over - `outcome` carries the engine's own output value
	 * (a label: "500 × 1000 mm, quantity 2"), `selection` the machine value behind it. What it
	 * replaced is stored ONCE, raw, in `previous_selection`. For a choice question that raw value
	 * is an answer id and loadEventLabels() rescues it; for everything else it is the value the
	 * browser sent, which for a composite question is a JSON document - so the card read
	 * "Size: 200 × 200, quantity 6 (was {"w":"1000","h":"1000","q":"2"})". Same fact, one side of
	 * it in the shop's language and the other in the wire's.
	 *
	 * The label exists already: the turn's own before-snapshot is a line per answered question,
	 * written by ConfigboxChatAdvisorHelper::getSelectionsSummary() as
	 * "<title> [#<id>]: <output value>  (<price>)" - the state as it stood when the turn began.
	 * That is precisely "was", and it covers historical rows too, which no change to the writer
	 * could. A question set TWICE in one turn is the one case the snapshot cannot answer (it
	 * predates both changes), so the running value from the earlier event wins for the later one.
	 *
	 * @param object $turn A turn row with ->timeline and ->before already set
	 */
	protected function stampPreviousLabels($turn) {

		$snapshot = $this->getSnapshotValues($turn->before);
		$running = array();

		foreach ($turn->timeline as $index => $entry) {

			$event = $entry['event'];

			if ((string) $event->event_type !== 'set_selection') {
				continue;
			}

			$questionId = (int) $event->question_id;
			$previous = (string) $event->previous_selection;

			if (isset($running[$questionId])) {
				$label = $running[$questionId];
			}
			elseif (trim((string) $event->previous_output_value) !== '') {
				// THE ENGINE'S OWN WORDS FOR IT, where the row has them. Recorded since 3.8.15; every
				// branch below is what the view had to reconstruct before that, kept for older rows.
				$label = trim((string) $event->previous_output_value);
			}
			elseif (ctype_digit($previous) && isset($this->labels['answers'][(int) $previous])) {
				// ENGINE TRUTH WINS WHEREVER IT IS ALREADY READABLE. A choice question's raw previous
				// value is an answer id, and the engine reported it for THIS change - so it is right
				// even when the snapshot is not, which happens when a rules cascade moved the
				// question earlier in the same turn and the model then set it explicitly. The
				// snapshot is for the values that have no label of their own.
				$label = $this->labels['answers'][(int) $previous];
			}
			elseif (isset($snapshot[$questionId])) {
				$label = $snapshot[$questionId];
			}
			else {
				// No snapshot line means nothing was selected on that question when the turn began -
				// the raw value stays the last resort, for rows written before snapshots existed.
				$label = $this->getSelectionLabel(null, $previous);
			}

			$turn->timeline[$index]['previousLabel'] = $label;

			// Only an ACCEPTED change moves the running value on - a refusal left the question
			// where it was, so the next attempt on it replaced the same thing.
			if ($event->accepted == '1' && trim((string) $event->outcome) !== '') {
				$running[$questionId] = trim((string) $event->outcome);
			}

		}

	}

	/**
	 * The output value per question id out of one selections snapshot.
	 *
	 * @param string[] $lines The turn's before/after lines, "<title> [#<id>]: <value>  (<price>)"
	 * @return array<int,string> questionId => output value
	 * @see ConfigboxChatAdvisorHelper::getSelectionsSummary() the writer of that format
	 */
	protected function getSnapshotValues(array $lines) {

		$values = array();

		foreach ($lines as $line) {

			// The last "[#<id>]:" is the writer's, whatever a question title contains before it.
			// The trailing summary line carries no marker at all and drops out here.
			if (!preg_match('/^.*\[#(\d+)\]:\s*(.*)$/', (string) $line, $matches)) {
				continue;
			}

			// The price and the "matches the preset default" marker are appended after two spaces.
			$value = $matches[2];
			$cut = strpos($value, '  ');

			if ($cut !== false) {
				$value = substr($value, 0, $cut);
			}

			$values[(int) $matches[1]] = trim($value);

		}

		return $values;

	}

	/**
	 * The stored tool input, formatted to be read: indented, with the escaping json_encode() put
	 * in taken back out, and any value that is ITSELF a JSON document decoded in place.
	 *
	 * The nested case is the one that hurt. A composite question's selection travels as a JSON
	 * string INSIDE the tool input, so the raw call rendered
	 * {"question_id":622992,"selection":"{\"w\":\"200\",\"h\":\"200\",\"q\":\"6\"}"} - the value the
	 * model sent, spelled unreadably. Decoding it hides nothing: the string prints as the structure
	 * it is. JSON_UNESCAPED_SLASHES does the same for the "\/" in every url of an older row (the
	 * writer passes the flag now, this covers what is already stored).
	 *
	 * A payload that does not parse prints exactly as stored - a payload the view cannot read is
	 * still the best evidence there is about what happened.
	 *
	 * @param string|null $payload
	 * @return string
	 */
	public function formatPayload($payload) {

		$payload = (string) $payload;

		if (trim($payload) === '') {
			return '';
		}

		$decoded = json_decode($payload, true);

		if ($decoded === null) {
			return $payload;
		}

		$encoded = json_encode($this->decodeNestedJson($decoded), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		return ($encoded === false) ? $payload : $encoded;

	}

	/**
	 * Replaces every string that is a JSON object or array with what it decodes to, recursively.
	 *
	 * Objects and arrays only: decoding "123" or "true" would change the value's TYPE, and the
	 * card would show something the model did not send.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	protected function decodeNestedJson($value) {

		if (is_array($value)) {

			foreach ($value as $key => $item) {
				$value[$key] = $this->decodeNestedJson($item);
			}

			return $value;

		}

		if (!is_string($value)) {
			return $value;
		}

		$trimmed = trim($value);

		if ($trimmed === '' || ($trimmed[0] !== '{' && $trimmed[0] !== '[')) {
			return $value;
		}

		$nested = json_decode($trimmed, true);

		return is_array($nested) ? $this->decodeNestedJson($nested) : $value;

	}

	/**
	 * Everything the template needs to draw one action card: its hue, the pill naming what kind of
	 * action it was, a human title, an optional outcome, and the parts that belong in the expander.
	 *
	 * @param array $entry A timeline entry from buildTimeline()
	 * @return array{hue: string, icon: string, pill: string, title: string, outcome: string, details: string, quote: string, payload: string, toolName: string}
	 */
	public function getActionCard(array $entry) {

		$event = $entry['event'];
		$tool = $entry['tool'];
		$type = (string) $event->event_type;

		$card = array(
			'hue'      => 'cadv-hue-neutral',
			'icon'     => '&#9679;',
			'pill'     => $type,
			'title'    => (string) $event->detail,
			'outcome'  => '',
			'details'  => '',
			'quote'    => '',
			'payload'  => $this->formatPayload(($tool !== null) ? $tool->payload : $event->payload),
			'toolName' => ($tool !== null) ? (string) $tool->tool_name : '',
		);

		switch ($type) {

			case 'wish':

				$payload = json_decode((string) $event->payload, true);
				$category = ($event->category !== null && $event->category !== '') ? (string) $event->category : 'other';

				$card['hue'] = 'cadv-hue-wish';
				$card['icon'] = '&#9998;';
				// Naming the mechanism, not just the category: a bare "content" pill said nothing
				// about WHAT the row was.
				$card['pill'] = KText::_('wishlist').' · '.$category;
				$card['pillModifier'] = 'cadv-wishcat-'.preg_replace('/[^a-z0-9\-]/', '', strtolower($category));
				$card['details'] = (is_array($payload) && !empty($payload['details'])) ? (string) $payload['details'] : '';
				$card['quote'] = (is_array($payload) && !empty($payload['visitorRequest'])) ? (string) $payload['visitorRequest'] : '';

				// Pre-unification rows kept the purpose in outcome and carried no category.
				if ($card['details'] === '' && $event->outcome !== null && $event->outcome !== '') {
					$card['details'] = (string) $event->outcome;
				}

				break;

			case 'set_selection':

				$question = $this->getQuestionLabel($event->question_id);

				// `outcome` is the engine's output value only when the change WAS accepted; a
				// refusal puts its code there instead, which read as the value it set - titles
				// like "Frame colour: refused", with the same word again in the outcome slot.
				$to = $this->getSelectionLabel(($event->accepted == '1') ? $event->outcome : null, $event->selection);

				// The readable form of what it replaced, resolved per turn - see stampPreviousLabels().
				$from = isset($entry['previousLabel'])
					? $entry['previousLabel']
					: $this->getSelectionLabel(null, $event->previous_selection);

				$card['icon'] = '&#10003;';
				$card['pill'] = KText::_('configuration');
				$card['title'] = $question.($to !== '' ? ': '.$to : '');

				if ($from !== '' && $from !== $to) {
					$card['title'] .= ' ('.KText::_('was').' '.$from.')';
				}

				if ($event->accepted == '1') {
					$card['hue'] = 'cadv-hue-selection';
				}
				elseif ($tool !== null && strpos((string) $tool->outcome, 'needs confirmation') === 0) {
					$card['hue'] = 'cadv-hue-confirm';
					$card['outcome'] = KText::_('needs the visitor\'s confirmation');
				}
				else {
					$card['hue'] = 'cadv-hue-refusal';
					$card['outcome'] = ($tool !== null && $tool->outcome !== '') ? (string) $tool->outcome : KText::_('refused');
				}

				break;

			case 'cart':

				$card['hue'] = ($event->accepted == '1') ? 'cadv-hue-cart' : 'cadv-hue-refusal';
				$card['icon'] = '&#128722;';
				$card['pill'] = KText::_('cart');
				$card['title'] = $this->getActionLabel($event);
				$card['details'] = (string) $event->detail;
				break;

			case 'show_page':
			case 'scroll_to_question':
			case 'edit_configuration':

				$card['hue'] = 'cadv-hue-explain';
				$card['icon'] = '&#8594;';
				$card['pill'] = KText::_('navigation');
				$card['title'] = $this->getActionLabel($event);
				$card['details'] = (string) $event->detail;
				break;

			case 'set_cart_quantity':
			case 'remove_cart_line':
			case 'copy_cart_line':
			case 'ask_which_cart_line':

				// The basket operations. Filed by their EFFECT like the taxonomy in persistEvents()
				// does - what makes them worth finding is that they change what the visitor pays for.
				$card['hue'] = ($event->accepted == '1') ? 'cadv-hue-cart' : 'cadv-hue-refusal';
				$card['icon'] = '&#128722;';
				$card['pill'] = KText::_('cart');
				$card['title'] = $this->getActionLabel($event);
				$card['details'] = (string) $event->detail;
				// Always shown: for these it is the RESULT ("quantity 3", "removed"), which is the
				// half the title deliberately leaves out.
				$card['outcome'] = (string) $event->outcome;
				break;

			case 'unacted_cue':

				// THE ANSWER THE SERVER HAD ALREADY WORKED OUT, AND THE TURN THAT DID NOTHING WITH IT.
				// Only written when the turn called no tool at all - see persistEvents() - so this card
				// never appears beside an action, and the visitor's own words are what it points at.
				$card['hue'] = 'cadv-hue-unfulfilled';
				$card['icon'] = '&#9888;';
				$card['pill'] = KText::_('ignored cue');
				$card['title'] = $this->getCueLabel((string) $event->category, $event->selection);
				$card['details'] = (string) $event->detail;
				break;

			case 'tool_call':

				// A tool with no semantic sibling: a lookup, a preview, a reply suggestion. The
				// name IS the human reading here, so it leads.
				$card['hue'] = $this->getToolHue($event);
				$card['icon'] = '&#9906;';
				$card['pill'] = KText::_('lookup');
				$card['title'] = $this->getToolLabel((string) $event->tool_name);
				$card['outcome'] = (string) $event->outcome;
				break;

		}

		return $card;

	}

	/**
	 * @param int|null $questionId
	 * @return string The question's title, or a readable fallback naming the id
	 */
	public function getQuestionLabel($questionId) {

		$questionId = (int) $questionId;

		if (!$questionId) {
			return KText::_('Selection');
		}

		return isset($this->labels['questions'][$questionId])
			? $this->labels['questions'][$questionId]
			: KText::_('Question').' #'.$questionId;

	}

	/**
	 * The human reading of a stored selection: the outcome the engine reported when there is one
	 * (already a label), else the answer's title, else the raw value - which for a text or number
	 * question IS what the visitor entered.
	 *
	 * @param string|null $outcome
	 * @param string|null $rawValue
	 * @return string
	 */
	public function getSelectionLabel($outcome, $rawValue) {

		if ($outcome !== null && trim((string) $outcome) !== '') {
			return trim((string) $outcome);
		}

		$rawValue = (string) $rawValue;

		if ($rawValue === '') {
			return '';
		}

		if (ctype_digit($rawValue) && isset($this->labels['answers'][(int) $rawValue])) {
			return $this->labels['answers'][(int) $rawValue];
		}

		return $rawValue;

	}

	/**
	 * The whole conversation as Markdown - the hand-over format.
	 *
	 * Everything the screen shows and nothing it does not: the meta, the review, and every turn with
	 * its surface, its cards and its state note. A screenshot loses the tool calls, which are the
	 * half that says what actually happened, and the screen itself is behind an admin login - so
	 * this is what a shop team can put in a mail or a ticket.
	 *
	 * @return string
	 */
	public function renderMarkdown() {

		$conversation = $this->conversation;
		$out = array();

		$out[] = '# '.$conversation->reference;
		$out[] = '';
		$out[] = '| | |';
		$out[] = '|---|---|';
		$out[] = '| Product | '.$this->markdownCell($conversation->product_title).' (#'.(int) $conversation->product_id.') |';
		$out[] = '| Cart position | #'.(int) $conversation->cart_position_id.' |';
		$out[] = '| Visitor | '.$this->markdownCell($this->userDisplay).' |';
		$out[] = '| Started | '.$this->markdownCell($conversation->created_at).' |';
		$out[] = '| Last activity | '.$this->markdownCell($conversation->updated_at).' |';
		$out[] = '| Model | '.$this->markdownCell($conversation->model).' ('.$this->markdownCell($conversation->persona).') |';
		$out[] = '| Tokens in/out | '.(int) $conversation->tokens_in.' / '.(int) $conversation->tokens_out.' |';
		$out[] = '| Page | '.$this->markdownCell($conversation->page_url).' |';
		$out[] = '';

		if ($conversation->lessons_learned) {
			$out[] = '## Lessons learned';
			$out[] = '';
			if ($conversation->satisfaction) {
				$out[] = '**Visitor tone:** '.$conversation->satisfaction
					.($conversation->satisfaction_note ? ' — '.$conversation->satisfaction_note : '');
				$out[] = '';
			}
			// The stored text IS markdown - it goes in as it is, not through the HTML renderer.
			$out[] = trim((string) $conversation->lessons_learned);
			$out[] = '';
			$out[] = '_Analyzed '.$conversation->lessons_learned_at.'._';
			$out[] = '';
		}

		foreach ($this->turns as $turn) {

			$out[] = '## Turn '.(int) $turn->ordering
				.($turn->surface ? ' — '.$turn->surface : '')
				.' ('.$turn->created_at.', '.(int) $turn->tokens_in.'/'.(int) $turn->tokens_out.' tok, '
				.number_format($turn->duration_ms / 1000, 1).'s)';
			$out[] = '';
			$out[] = '**Visitor:** '.trim((string) $turn->visitor_message);
			$out[] = '';

			foreach ($turn->timeline as $entry) {

				if ($entry['kind'] === 'reasoning') {
					$out[] = '- _thinking:_ '.trim((string) $entry['event']->detail);
					continue;
				}

				if ($entry['kind'] === 'banner') {
					$out[] = '- **'.(($entry['event']->event_type === 'dropped_confirmation') ? 'Confirmation flag dropped' : 'Error').':** '
						.trim((string) $entry['event']->detail);
					continue;
				}

				$card = $this->getActionCard($entry);

				$line = '- **['.$card['pill'].']** '.$card['title'];

				if ($card['outcome'] !== '') {
					$line .= ' — '.$card['outcome'];
				}

				$out[] = $line;

				if ($card['details'] !== '') {
					$out[] = '  - '.str_replace("\n", "\n    ", trim($card['details']));
				}

				if ($card['quote'] !== '') {
					$out[] = '  - visitor asked: "'.trim($card['quote']).'"';
				}

				if ($card['payload'] !== '') {
					$out[] = '  - raw call'.($card['toolName'] !== '' ? ' `'.$card['toolName'].'`' : '').':';
					$out[] = '';
					$out[] = '    ```json';
					foreach (explode("\n", $card['payload']) as $payloadLine) {
						$out[] = '    '.$payloadLine;
					}
					$out[] = '    ```';
				}

			}

			if ($turn->error) {
				$out[] = '- **Error:** '.trim((string) $turn->error);
			}

			$out[] = '';

			if ($turn->reply) {
				$out[] = '**Assistant:** '.trim((string) $turn->reply);
				$out[] = '';
			}

			if ($turn->before !== $turn->after) {
				$out[] = '<details><summary>Selections changed in this turn</summary>';
				$out[] = '';
				$out[] = 'Before:';
				foreach ($turn->before as $bLine) {
					$out[] = '- '.$bLine;
				}
				$out[] = '';
				$out[] = 'After:';
				foreach ($turn->after as $aLine) {
					$out[] = '- '.$aLine;
				}
				$out[] = '';
				$out[] = '</details>';
				$out[] = '';
			}

			if ($turn->prompt_note) {
				$out[] = '<details><summary>State note the server put in front of the model</summary>';
				$out[] = '';
				$out[] = '```';
				$out[] = trim((string) $turn->prompt_note);
				$out[] = '```';
				$out[] = '';
				$out[] = '</details>';
				$out[] = '';
			}

		}

		return implode("\n", $out)."\n";

	}

	/**
	 * One value, safe inside a Markdown table cell - a pipe would end the column early.
	 *
	 * @param string|null $value
	 * @return string
	 */
	protected function markdownCell($value) {
		return str_replace(array('|', "\r", "\n"), array('\\|', '', ' '), trim((string) $value));
	}

	/**
	 * " (cart line #N)", or nothing when the action named no line.
	 *
	 * @param object $event A cart-operation event row
	 * @return string
	 */
	protected function getLineSuffix($event) {

		$line = (int) $event->selection;

		return $line ? ' ('.KText::_('cart line').' #'.$line.')' : '';

	}

	/**
	 * What the server had already settled for the assistant, named.
	 *
	 * @param string $cue A cue category as persistEvents() writes it
	 * @param string|null $cartPositionId The line the cue was about
	 * @return string
	 */
	public function getCueLabel($cue, $cartPositionId) {

		$line = ((string) $cartPositionId !== '') ? ' #'.(int) $cartPositionId : '';

		switch ($cue) {

			case 'named_line':
				return KText::_('Their words named cart line').$line.' — '.KText::_('nothing was called');

			case 'answered_chooser':
				return KText::_('They picked cart line').$line.' — '.KText::_('nothing was called');

			case 'pending_removal':
				return KText::_('A removal of cart line').$line.' '.KText::_('was awaiting their yes').' — '.KText::_('nothing was called');

		}

		return KText::_('A resolved cue went unused');

	}

	/**
	 * @param string $toolName
	 * @return string What the tool did, as a sentence
	 */
	public function getToolLabel($toolName) {

		$labels = array(
			'get_configuration' => KText::_('Read the current configuration'),
			'explain_question'  => KText::_('Looked up why something is unavailable'),
			'preview_selection' => KText::_('Previewed a selection without applying it'),
			'suggest_replies'   => KText::_('Offered one-tap replies'),
		);

		return isset($labels[$toolName]) ? $labels[$toolName] : $toolName;

	}

	/**
	 * The chip hue class for one tool-call event's outcome - the colour code of the whole timeline.
	 *
	 * @param object $event A chat event row of type tool_call
	 * @return string
	 */
	public function getToolHue($event) {

		$tool = array('name' => (string) $event->tool_name, 'outcome' => (string) $event->outcome);
		$outcome = (string) $event->outcome;

		if (strpos($outcome, 'ERROR') === 0) {
			return 'cadv-hue-error';
		}

		switch ($tool['name']) {
			case 'set_selection':
				if (strpos($outcome, 'accepted') === 0) {
					return 'cadv-hue-selection';
				}
				if (strpos($outcome, 'needs confirmation') === 0) {
					return 'cadv-hue-confirm';
				}
				return 'cadv-hue-refusal';
			case 'add_to_cart':
				return (strpos($outcome, 'in the cart') === 0) ? 'cadv-hue-cart' : 'cadv-hue-refusal';
			case 'explain_question':
				return 'cadv-hue-explain';
			case 'add_wishlist_item':
				return 'cadv-hue-wish';
		}

		return 'cadv-hue-neutral';

	}

	/**
	 * A human sentence for one ACTION event row (the assistant drove the page, edited, carted) -
	 * the ids stay visible on purpose, this is a developer/shop-team surface.
	 *
	 * @param object $event A chat event row of an action type
	 * @return string
	 */
	public function getActionLabel($event) {

		switch ((string) $event->event_type) {

			case 'show_page':
				$payload = json_decode((string) $event->payload, true);
				$pageId = is_array($payload) && isset($payload['pageId']) ? (int) $payload['pageId'] : 0;
				return KText::_('Switched the visitor to page').($pageId ? ' #'.$pageId : '');

			case 'scroll_to_question':
				return KText::_('Pointed the visitor at question').' #'.(int) $event->question_id;

			case 'edit_configuration':
				return KText::_('Reopened the configuration for editing')
					.($event->question_id ? ', '.KText::_('at question').' #'.(int) $event->question_id : '');

			case 'cart':
				return ($event->accepted == '1')
					? KText::_('Added the configuration to the cart')
					: KText::_('Add to cart refused').': '.(string) $event->outcome;

			// The cart operations name their line only when the model supplied one - with a single
			// line in the basket the tools take no id at all, so "#0" would be an invention. What
			// each of them DID lands in the outcome instead.
			case 'set_cart_quantity':
				return KText::_('Changed the quantity').$this->getLineSuffix($event);

			case 'remove_cart_line':
				return KText::_('Removed a cart line').$this->getLineSuffix($event);

			case 'copy_cart_line':
				return KText::_('Copied a cart line for the visitor to change').$this->getLineSuffix($event);

			case 'ask_which_cart_line':
				return KText::_('Asked the visitor which cart line they meant');

		}

		return (string) $event->event_type;

	}

}
