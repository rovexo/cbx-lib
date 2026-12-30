<?php

namespace Rovexo\CbxCore\Assistant\Views\Admin;

use ConfigboxAgentCheckHelper;
use ConfigboxAgentJournalHelper;
use ConfigboxAgentLogHelper;
use ConfigboxCacheHelper;
use ConfigboxChatAdvisorHelper;
use ConfigboxChatJournalHelper;
use ConfigboxChatOutcomeHelper;
use ConfigboxChatOutreachHelper;
use ConfigboxCurrencyHelper;
use ConfigboxUserHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Assistant\Controllers\Admin\ChatConversationsController as ConfigboxControllerAdminchatconversations;
use Rovexo\CbxCore\Assistant\Models\ChatConversationsModel as ConfigboxModelChatConversations;
use Rovexo\CbxCore\Assistant\Views\Admin\ChatConversationView as ConfigboxViewAdminchatconversation;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;

use function array_column;
use function array_diff_assoc;
use function array_filter;
use function array_keys;
use function array_map;
use function array_search;
use function array_shift;
use function array_unique;
use function array_unshift;
use function array_values;
use function count;
use function ctype_digit;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function is_numeric;
use function is_scalar;
use function is_string;
use function json_decode;
use function json_encode;
use function max;
use function mb_convert_case;
use function mb_strtolower;
use function mb_substr;
use function method_exists;
use function number_format;
use function parse_str;
use function parse_url;
use function preg_match;
use function preg_replace;
use function reset;
use function spl_object_hash;
use function sprintf;
use function str_replace;
use function strpos;
use function strtolower;
use function substr;
use function trim;
use function ucfirst;

/**
 * One conversation with the assistant, or one session of a customer's own AI agent: what it taught us, what was said
 * and done in the order it happened, and next to it how far it got, what they ended up with and who it was. At the end,
 * folded away, every step word for word (the timeline with the model's reasoning and raw calls).
 *
 * CUSTOMIZING IT. Each part is a template of its own (tmpl/), loaded with renderView(). What the talk shows goes through
 * onConfigboxChatConversationFlow(&$flow, $conversation) as a list of items (see addFlow()); the part `flowitem` draws one.
 *
 * @see ConfigboxControllerAdminchatconversations
 */
#[LegacyName('ConfigboxViewAdminchatconversation')]
class ChatConversationView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminchatconversation';

	public $component = 'com_configbox';
	public $controllerName = 'adminchatconversations';

	/**
	 * @return string[]
	 */
	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'cadv-journal';
		$classes[] = 'cadv-conversations';
		return $classes;
	}

	/** @var object The conversation row incl. product_title */
	public $conversation;

	/** @var object[] Turn rows, JSON columns decoded into ->roundsData, ->actionsData, ->wishesData, ->before, ->after */
	public $turns;

	/** @var string Who the visitor was, resolved for display */
	public $userDisplay;

	/** @var string What the page calls the conversation: the first message, or the agent and its customer */
	public $heading = '';

	/** @var string[] What stands under the heading: product, when, how much */
	public $subline = array();

	/** @var array[] What was said and done, in order - addFlow() */
	public $flow = array();

	/** @var array The item of the flow the part `flowitem` draws */
	public $flowItem = array();

	/** @var array[] How far they got: name, reached, note, documents */
	public $reached = array();

	/** @var array[] What they ended up with: name, value, byVisitor */
	public $result = array();

	/** @var array[] The quotes and orders that came out of it: type, number, at, url */
	public $documents = array();

	/** @var array The customer, when there was one: name, url - and whether it was an anonymous visitor */
	public $who = array('name' => '', 'url' => '', 'startedOn' => '');

	/** @var array[] The technical details: label, value */
	public $details = array();

	/** @var array Where it stands in the list it was opened from: number, total, previous, next (addresses, '' without) */
	public $position = array('number' => 0, 'total' => 0, 'previous' => '', 'next' => '');

	/** @var array For a session: kind, label - how it ended */
	public $outcome = array('kind' => '', 'label' => '');

	/** @var object[] For a session: what the agent told the store (its reports) - words, about */
	public $reports = array();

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
			FROM `#__cbx_chat_recommendation_evidence` AS e
			INNER JOIN `#__cbx_chat_recommendations` AS r ON r.`id` = e.`recommendation_id`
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

	/** @var bool Whether this is a session of a customer's AI agent */
	public $isAgentSession = false;

	/** @var array[] The steps of an agent session - ConfigboxAgentJournalHelper::getSteps() */
	public $steps = array();

	/** @var string The agent activity log, narrowed to this session's connection and day */
	public $activityUrl = '';

	/**
	 * @return ConfigboxModelChatConversations
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelChatConversations');
	}

	function getPageTitle() {
		return ($this->conversation) ? $this->conversation->reference : KText::_('CHAT_JOURNAL_TITLE', 'Conversations');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/chatadvisorjournal.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/conversations.css';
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
			$this->pageTitle = KText::_('CHAT_JOURNAL_TITLE', 'Conversations');
			return;
		}

		$this->pageTitle = $this->getPageTitle();
		$this->preparePosition();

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

			$this->prepareSession();

			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_chat_turns` WHERE `conversation_id` = ".(int) $id." ORDER BY `ordering` ASC, `id` ASC");
		$this->turns = $db->loadObjectList();

		// The turn's events, in order - one query for the whole conversation, grouped per turn.
		$db->setQuery("SELECT * FROM `#__cbx_chat_events` WHERE `conversation_id` = ".(int) $id." ORDER BY `turn_id`, `ordering`, `id`");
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
			// A question deleted since is still named in what was noted down back then
			$this->labels['questions'] += $this->getSnapshotTitles($turn->before) + $this->getSnapshotTitles($turn->after);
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

		$this->prepareConversation($user);

	}

	// ================================================================================================
	// Reading it: heading, flow, side
	// ================================================================================================

	/**
	 * Its place in the list it was opened from, with the way to the ones before and after it.
	 */
	protected function preparePosition() {

		parse_str((string) parse_url($this->closeUrl, PHP_URL_QUERY), $query);

		if ($this->returnParam === '' && (string) $this->conversation->persona === ConfigboxAgentJournalHelper::PERSONA) {
			$query['filter_source'] = ConfigboxAgentJournalHelper::SOURCE_AGENT;
			$this->closeUrl = ConfigboxChatJournalHelper::getListUrl(array('source' => ConfigboxAgentJournalHelper::SOURCE_AGENT));
		}

		$ids = $this->getDefaultModel()->getJournalIds(ConfigboxChatJournalHelper::readFilters($query));
		$index = array_search((int) $this->conversation->id, $ids, true);

		if ($index === false) {
			return;
		}

		$this->position = array(
			'number'   => $index + 1,
			'total'    => count($ids),
			'previous' => isset($ids[$index - 1]) ? ConfigboxChatJournalHelper::getConversationUrl($ids[$index - 1], $this->closeUrl) : '',
			'next'     => isset($ids[$index + 1]) ? ConfigboxChatJournalHelper::getConversationUrl($ids[$index + 1], $this->closeUrl) : '',
		);
	}

	/**
	 * Adds an item to the flow.
	 *
	 * @param string $type place | visitor | assistant | did
	 * @param array  $data label (place), text and time (visitor), text (assistant, as the model wrote it); for `did`:
	 *                     kind (ok | visitor | quiet | cart | no | wish | error), title, strong (what stands out after it),
	 *                     values (list of name, value), note
	 */
	protected function addFlow($type, array $data) {
		$this->flow[] = array('type' => $type) + $data + array('label' => '', 'text' => '', 'time' => '', 'kind' => 'ok', 'title' => '', 'strong' => '', 'values' => array(), 'note' => '');
	}

	/**
	 * @param object|null $user The visitor's customer record
	 */
	protected function prepareConversation($user) {

		$conversation = $this->conversation;
		$first = $this->turns ? reset($this->turns) : null;

		$this->heading = sprintf(KText::_('CHAT_JOURNAL_QUOTED', '“%s”'), ConfigboxChatJournalHelper::getTitle($first ? $first->visitor_message : ''));
		$this->subline = array_filter(array(
			$this->getProductTitle(),
			ConfigboxChatJournalHelper::formatSpan($conversation->created_at, $conversation->updated_at),
			ConfigboxChatJournalHelper::countMessages(count($this->turns)),
		));

		$this->prepareFlow();
		$this->prepareResult();
		$this->prepareReached();

		$isKnown = ($user && empty($user->is_temporary) && !empty($user->billing_email));
		$this->who['name'] = $isKnown
			? (trim(($user->billing_first_name ?? '').' '.($user->billing_last_name ?? '')) ?: (string) $user->billing_email)
			: KText::_('CHAT_TALK_WHO_ANONYMOUS', 'A visitor without an account');
		$this->who['url'] = $isKnown ? $this->getCustomerUrl($conversation->user_id) : '';
		// The visitor's browser named it: a link only where it is one
		$this->who['startedOn'] = preg_match('~^https?://~i', (string) $conversation->page_url) ? (string) $conversation->page_url : '';

		$waits = array_map(function($turn) { return (int) $turn->duration_ms; }, (array) $this->turns);

		$this->details = array(
			array(KText::_('CHAT_TALK_DETAIL_NUMBER', 'Number'), $conversation->reference),
			array(KText::_('CHAT_TALK_DETAIL_MODEL', 'AI model'), $conversation->model),
			array(KText::_('CHAT_TALK_DETAIL_TOKENS', 'Tokens'), sprintf(KText::_('CHAT_TALK_DETAIL_TOKENS_VALUE', '%1$s in, %2$s out'),
				ConfigboxCurrencyHelper::getFormattedDecimal((int) $conversation->tokens_in, 0, true), ConfigboxCurrencyHelper::getFormattedDecimal((int) $conversation->tokens_out, 0, true))),
			array(KText::_('CHAT_TALK_DETAIL_WAIT', 'Longest wait'), $waits ? sprintf(KText::_('CHAT_TALK_DETAIL_SECONDS', '%s seconds'), ConfigboxCurrencyHelper::getFormattedDecimal(max($waits) / 1000, 1, false)) : ''),
			array(KText::_('CHAT_TALK_DETAIL_PRODUCT', 'Product number'), (int) $conversation->product_id ?: ''),
			array(KText::_('CHAT_TALK_DETAIL_CONFIGURATION', 'Configuration number'), (int) $conversation->cart_position_id ?: ''),
			array(KText::_('CHAT_TALK_DETAIL_CUSTOMER', 'Customer number'), (int) $conversation->user_id ?: ''),
			$this->getMood(),
		);
	}

	/**
	 * How the visitor seemed to feel, as the review read it: said in "What it taught us" when they were unhappy, else a
	 * detail among others.
	 *
	 * @return array label, value
	 */
	protected function getMood() {

		$mood = (string) $this->conversation->satisfaction;

		return array(KText::_('CHAT_TALK_DETAIL_MOOD', 'Mood'), ($mood === '' || $mood === 'no-indication') ? ''
			: implode(' · ', array_filter(array(mb_convert_case(mb_substr(ConfigboxChatAdvisorHelper::getSatisfactionLabel($mood), 0, 1), MB_CASE_UPPER).mb_substr(ConfigboxChatAdvisorHelper::getSatisfactionLabel($mood), 1), (string) $this->conversation->satisfaction_note))));
	}

	/**
	 * @return string
	 */
	public function getProductTitle() {

		if ((string) $this->conversation->product_title !== '') {
			return (string) $this->conversation->product_title;
		}

		return (int) $this->conversation->product_id ? sprintf(KText::_('CHAT_JOURNAL_PRODUCT_DELETED', 'Deleted product %s'), (int) $this->conversation->product_id) : '';
	}

	/**
	 * @param int $id
	 * @return string The customer's page, '' without one
	 */
	protected function getCustomerUrl($id) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_party` WHERE `id` = ?", array((int) $id));

		return (int) $db->loadResult() ? KLink::getRoute('index.php?option=com_configbox&controller=parties&task=edit&id='.(int) $id, false) : '';
	}

	/**
	 * What was said and done, from the turns and their events.
	 */
	protected function prepareFlow() {

		$place = '';
		$day = '';
		$previous = null;

		foreach ($this->turns as $turn) {

			$here = $this->getPlaceLabel($turn->surface);

			if ($here !== '' && $here !== $place) {
				$this->addFlow('place', array('label' => $here));
				$place = $here;
			}

			// Between two messages the visitor may have gone on by themselves
			if ($previous !== null) {
				$this->addOwnChanges($previous, $turn);
			}

			// The day once, and then only the time - a conversation may go on for days
			$turnDay = ConfigboxChatJournalHelper::formatDay($turn->created_at);
			$this->addFlow('visitor', array(
				'text' => trim((string) $turn->visitor_message),
				'time' => ($turnDay !== $day) ? ConfigboxChatJournalHelper::formatMoment($turn->created_at) : ConfigboxChatJournalHelper::formatTime($turn->created_at),
			));
			$day = $turnDay;

			$this->addTurnActions($turn);

			if (trim((string) $turn->error) !== '') {
				$this->addFlow('did', array('kind' => 'error', 'title' => KText::_('CHAT_SIGNAL_NO_ANSWER', 'The assistant did not answer'),
					'note' => sprintf(KText::_('CHAT_TALK_VISITOR_SAW', 'The visitor saw: “%s”'), trim((string) $turn->error))));
			}
			if (trim((string) $turn->reply) !== '') {
				$this->addFlow('assistant', array('text' => (string) $turn->reply));
			}

			$previous = $turn;
		}

		KenedoObserver::triggerEvent('onConfigboxChatConversationFlow', array(&$this->flow, $this->conversation));
	}

	/**
	 * @param string $surface
	 * @return string
	 */
	protected function getPlaceLabel($surface) {

		switch ((string) $surface) {
			case 'productlist':
				return KText::_('CHAT_TALK_PLACE_FINDER', 'In the product finder');
			case 'cart':
				return KText::_('CHAT_TALK_PLACE_CART', 'In the cart');
			case 'configurator':
				$product = $this->getProductTitle();
				return ($product !== '') ? sprintf(KText::_('CHAT_TALK_PLACE_CONFIGURING', 'Configuring: %s'), $product) : KText::_('CHAT_SURFACE_CONFIGURATOR', 'Configurator');
		}

		return (string) ConfigboxChatAdvisorHelper::getSurfaceLabel($surface);
	}

	/**
	 * What the visitor chose on the page between two messages: what the second one found different from what the first
	 * one left behind. A question that went away because of another choice is not one of them.
	 *
	 * @param object $previous
	 * @param object $turn
	 */
	protected function addOwnChanges($previous, $turn) {

		$titles = $this->getSnapshotTitles($turn->before);

		if (!$titles || !$previous->after) {
			return;
		}

		$changes = array_diff_assoc($this->getSnapshotValues($turn->before), $this->getSnapshotValues($previous->after));
		$values = array();

		foreach ($changes as $questionId => $value) {
			$values[] = array('name' => $titles[$questionId], 'value' => $value);
		}

		if ($values) {
			$this->addFlow('did', array('kind' => 'visitor', 'title' => KText::_('CHAT_TALK_VISITOR_CHOSE', 'Visitor chose on the page'), 'values' => $values));
		}
	}

	/**
	 * What the assistant did in one turn. Choices made in a row are one item.
	 *
	 * @param object $turn
	 */
	protected function addTurnActions($turn) {

		$chosen = array();

		$flush = function() use (&$chosen) {
			if ($chosen) {
				$this->addFlow('did', array('title' => KText::_('CHAT_TALK_ASSISTANT_CHOSE', 'Assistant chose'), 'values' => array_values($chosen)));
				$chosen = array();
			}
		};

		foreach ($turn->timeline as $entry) {

			$event = $entry['event'];
			$type = (string) $event->event_type;

			if ($type === 'set_selection' && $event->accepted == '1') {
				// The same question once more replaces the first
				$chosen[(int) $event->question_id] = array('name' => $this->getQuestionLabel($event->question_id), 'value' => $this->getSelectionLabel($event->outcome, $event->selection));
				continue;
			}

			$item = $this->getFlowItem($event, $entry);

			if ($item) {
				$flush();
				$this->addFlow('did', $item);
			}
		}

		$flush();
	}

	/**
	 * One thing the assistant did, in words; null for what the page keeps for the word-for-word part (thoughts, lookups).
	 *
	 * @param object $event
	 * @param array  $entry Its timeline entry
	 * @return array|null as addFlow() takes it
	 */
	protected function getFlowItem($event, array $entry) {

		$isDone = ($event->accepted == '1');
		$outcome = (string) $event->outcome;

		switch ((string) $event->event_type) {

			case 'set_selection':

				$question = $this->getQuestionLabel($event->question_id);
				$wanted = $this->getSelectionLabel(null, $event->selection);
				// The number of an answer that is gone says nothing
				if ($outcome === 'ANSWER_NOT_SELECTABLE' && $wanted === (string) $event->selection && ctype_digit($wanted)) {
					$wanted = '';
				}
				$what = $question.(($wanted !== '') ? ': '.$wanted : '');

				if ($outcome === 'needs-confirmation') {
					return array('kind' => 'quiet', 'title' => KText::_('CHAT_TALK_ASKED_FIRST', 'Asked before choosing'), 'strong' => $what);
				}
				if (strpos($outcome, 'not-needed') === 0) {
					return array('kind' => 'quiet', 'title' => KText::_('CHAT_TALK_NOT_NEEDED', 'Left out as not needed:'), 'strong' => $what);
				}
				if ($outcome === 'not-the-size-named') {
					return array('kind' => 'quiet', 'title' => KText::_('CHAT_TALK_NOT_THE_SIZE', 'Did not choose a size that differs from the one named:'), 'strong' => $what);
				}

				return array('kind' => 'no', 'title' => sprintf(KText::_('CHAT_TALK_NOT_POSSIBLE', '%s was not possible'), $what), 'note' => $this->getRefusalReason($outcome));

			case 'cart':
			case 'add_product_to_cart':
				return $isDone
					? array('kind' => 'cart', 'title' => KText::_('CHAT_TALK_IN_CART', 'Put in the cart'))
					: array('kind' => 'no', 'title' => KText::_('CHAT_TALK_CART_REFUSED', 'Could not be put in the cart'), 'note' => $this->getRefusalReason($outcome));

			case 'open_configurator':
				$product = $this->getEventProduct($event, $entry);
				return $isDone ? array('kind' => 'quiet', 'title' => KText::_('CHAT_TALK_OPENED_CONFIGURATOR', 'Opened the configurator'), 'strong' => $product) : null;

			case 'scroll_to_question':
				return $isDone ? array('kind' => 'quiet', 'title' => KText::_('CHAT_TALK_TOOK_TO', 'Took the visitor to'), 'strong' => $this->getQuestionLabel($event->question_id)) : null;

			case 'show_page':
				$payload = json_decode((string) $event->payload, true);
				$title = !empty($payload['pageId']) ? $this->getPageTitleById((int) $payload['pageId']) : '';
				return ($isDone && $title !== '') ? array('kind' => 'quiet', 'title' => KText::_('CHAT_TALK_TOOK_TO', 'Took the visitor to'), 'strong' => $title) : null;

			case 'edit_configuration':
				return $isDone ? array('kind' => 'quiet', 'title' => KText::_('CHAT_TALK_REOPENED', 'Opened the configuration again to change it')) : null;

			case 'set_cart_quantity':
				return $isDone ? array('kind' => 'cart', 'title' => KText::_('CHAT_TALK_QUANTITY', 'Changed the quantity in the cart')) : null;

			case 'remove_cart_line':
				return $isDone ? array('kind' => 'cart', 'title' => KText::_('CHAT_TALK_REMOVED', 'Took an item out of the cart')) : null;

			case 'copy_cart_line':
				return $isDone ? array('kind' => 'cart', 'title' => KText::_('CHAT_TALK_COPIED', 'Copied an item in the cart')) : null;

			case 'ask_which_cart_line':
				return $isDone ? array('kind' => 'quiet', 'title' => KText::_('CHAT_TALK_WHICH_ITEM', 'Asked which item in the cart was meant')) : null;

			case 'open_checkout':
				return $isDone ? array('kind' => 'cart',
					'title' => ((string) $event->detail === 'quote') ? KText::_('CHAT_TALK_OPENED_QUOTE', 'Opened the quote request') : KText::_('CHAT_TALK_OPENED_CHECKOUT', 'Opened the checkout'),
					'note' => KText::_('CHAT_TALK_NOT_KEPT', 'What is said there is not kept, because it holds personal details.')) : null;

			case 'wish':
				// The assistant's own remarks about the store are in the recommendations; this is what the visitor asked for
				$payload = json_decode((string) $event->payload, true);
				$asked = !empty($payload['visitorRequest']) ? (string) $payload['visitorRequest'] : '';
				return ($asked !== '') ? array('kind' => 'wish', 'title' => KText::_('CHAT_TALK_MISSING', 'Asked for something you do not have:'), 'strong' => $asked) : null;

			case 'unacted_cue':
				return array('kind' => 'no', 'title' => KText::_('CHAT_SIGNAL_MISSED_HINT', 'The assistant missed a hint'), 'note' => $this->getCueLabel((string) $event->category, $event->selection));
		}

		return null;
	}

	/**
	 * Why the store said no, in words.
	 *
	 * @param string $code
	 * @return string '' when there is nothing to say
	 */
	protected function getRefusalReason($code) {

		$reasons = array(
			'ANSWER_NOT_SELECTABLE'      => KText::_('CHAT_REFUSAL_NOT_SELECTABLE', 'It does not go together with what was chosen before.'),
			'SELECTION_REJECTED'         => KText::_('CHAT_REFUSAL_REJECTED', 'The configurator did not take this value.'),
			'UNKNOWN_ANSWER'             => KText::_('CHAT_REFUSAL_UNKNOWN', 'There is no such answer to this question.'),
			'CONFIGURATION_INCOMPLETE'   => KText::_('CHAT_REFUSAL_INCOMPLETE', 'Something was still to be chosen.'),
			'did-not-stick'              => KText::_('CHAT_REFUSAL_DID_NOT_STICK', 'It was chosen, but another choice took it back.'),
		);

		return isset($reasons[$code]) ? $reasons[$code] : '';
	}

	/**
	 * @param object $event
	 * @param array  $entry
	 * @return string The title of the product the assistant opened
	 */
	protected function getEventProduct($event, array $entry) {

		foreach (array($event->payload, $entry['tool'] ? $entry['tool']->payload : null) as $json) {
			$payload = json_decode((string) $json, true);
			foreach (array('productId', 'product_id') as $key) {
				if (is_array($payload) && !empty($payload[$key])) {
					$product = ConfigboxCacheHelper::getProduct((int) $payload[$key]);
					return $product ? (string) $product->title : '';
				}
			}
		}

		return '';
	}

	/**
	 * @param int $pageId
	 * @return string
	 */
	protected function getPageTitleById($pageId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `text` FROM `#__cbx_strings` WHERE `type` = 3 AND `key` = ? AND `language_tag` = ?", array((int) $pageId, KText::getLanguageTag()));

		return (string) $db->loadResult();
	}

	/**
	 * The question titles out of one selections snapshot.
	 *
	 * @param string[] $lines
	 * @return string[] question id => title
	 * @see getSnapshotValues()
	 */
	protected function getSnapshotTitles(array $lines) {

		$titles = array();

		foreach ($lines as $line) {
			if (preg_match('/^(.*)\[#(\d+)\]:/', (string) $line, $matches)) {
				$titles[(int) $matches[2]] = trim($matches[1]);
			}
		}

		return $titles;
	}

	/**
	 * What they ended up with: the selections after the last message, with who made each.
	 */
	protected function prepareResult() {

		$last = null;
		$byAssistant = array();

		foreach ($this->turns as $turn) {
			if ($this->getSnapshotValues($turn->after)) {
				$last = $turn;
			}
			foreach ($turn->events as $event) {
				if ((string) $event->event_type === 'set_selection' && $event->accepted == '1') {
					$byAssistant[(int) $event->question_id] = trim((string) $event->outcome);
				}
			}
		}

		if (!$last) {
			return;
		}

		$titles = $this->getSnapshotTitles($last->after);
		$presets = array();
		foreach ($last->after as $line) {
			if (strpos((string) $line, '[matches the preset default]') !== false && preg_match('/\[#(\d+)\]:/', (string) $line, $matches)) {
				$presets[(int) $matches[1]] = true;
			}
		}

		foreach ($this->getSnapshotValues($last->after) as $questionId => $value) {
			$this->result[] = array(
				'name'      => $titles[$questionId],
				'value'     => $value,
				// Neither the assistant's choice nor what the product comes with
				'byVisitor' => (!isset($presets[$questionId]) && (!isset($byAssistant[$questionId]) || $byAssistant[$questionId] !== $value)),
			);
		}
	}

	/**
	 * The four steps, with when each was reached as far as that is known, and what came of the last one.
	 */
	protected function prepareReached() {

		$conversation = $this->conversation;
		$stage = (int) $conversation->stage;
		$first = $this->turns ? reset($this->turns) : null;

		$times = array('set_selection' => '', 'cart' => '', 'open_checkout' => '');
		$way = '';

		foreach ($this->turns as $turn) {
			foreach ($turn->events as $event) {
				$type = ((string) $event->event_type === 'add_product_to_cart') ? 'cart' : (string) $event->event_type;
				if (isset($times[$type]) && $times[$type] === '' && $event->accepted == '1') {
					$times[$type] = (string) $turn->created_at;
					$way = ($type === 'open_checkout') ? (string) $event->detail : $way;
				}
			}
		}

		$documents = ConfigboxChatOutcomeHelper::getDocuments(array((int) $conversation->id));

		foreach ((isset($documents[(int) $conversation->id]) ? $documents[(int) $conversation->id] : array()) as $document) {
			$isOrder = ($document['type'] === ConfigboxChatOutcomeHelper::ORDER);
			$document['label'] = sprintf($isOrder ? KText::_('CHAT_TALK_ORDER', 'Order %s') : KText::_('CHAT_TALK_QUOTE', 'Quote %s'), $document['number']);
			$document['url'] = $this->getDocumentUrl($document);
			$this->documents[] = $document;
		}

		$inCart = $conversation->in_cart_at ? (string) $conversation->in_cart_at : $times['cart'];
		$onward = $times['open_checkout'] !== '' ? $times['open_checkout'] : ($this->documents ? $this->documents[0]['at'] : '');
		$answers = count($this->result);

		$types = array_column($this->documents, 'type');
		$last = KText::_('CHAT_STAGE_ONWARD', 'On to checkout or quote');
		if (in_array(ConfigboxChatOutcomeHelper::ORDER, $types, true)) {
			$last = KText::_('CHAT_AGENT_ENDED_ORDER', 'Ordered');
		}
		elseif (in_array(ConfigboxChatOutcomeHelper::QUOTE, $types, true)) {
			$last = KText::_('CHAT_AGENT_ENDED_QUOTE', 'Asked for a quote');
		}
		elseif ($stage === ConfigboxChatOutcomeHelper::STAGE_ONWARD) {
			$last = ($way === 'quote') ? KText::_('CHAT_TALK_WENT_QUOTE', 'Went on to the quote request') : KText::_('CHAT_TALK_WENT_CHECKOUT', 'Went on to the checkout');
		}

		$this->reached = array(
			ConfigboxChatOutcomeHelper::STAGE_ASKED => array('name' => KText::_('CHAT_STAGE_ASKED', 'Asked'),
				'note' => array(ConfigboxChatJournalHelper::formatTime($conversation->created_at), $first ? ConfigboxChatAdvisorHelper::getSurfaceLabel($first->surface) : '')),
			ConfigboxChatOutcomeHelper::STAGE_CONFIGURED => array('name' => KText::_('CHAT_STAGE_CONFIGURED', 'Configured'),
				'note' => array(ConfigboxChatJournalHelper::formatTime($times['set_selection']), !$answers ? '' : (($answers === 1) ? KText::_('CHAT_TALK_ANSWER_ONE', '1 answer') : sprintf(KText::_('CHAT_TALK_ANSWERS', '%s answers'), $answers)))),
			ConfigboxChatOutcomeHelper::STAGE_CART => array('name' => KText::_('CHAT_FIGURE_CART', 'Put it in the cart'),
				'note' => array($this->formatReached($inCart))),
			ConfigboxChatOutcomeHelper::STAGE_ONWARD => array('name' => $last, 'note' => array($this->formatReached($onward)), 'documents' => $this->documents),
		);

		foreach ($this->reached as $key => $step) {
			$this->reached[$key]['reached'] = ($stage >= $key);
			$this->reached[$key]['note'] = ($stage >= $key) ? implode(', ', array_filter($step['note'], 'strlen')) : '';
			$this->reached[$key] += array('documents' => array());
		}
	}

	/**
	 * The time of a step - with the day when it was not the day the conversation began.
	 *
	 * @param string $datetime UTC
	 * @return string
	 */
	protected function formatReached($datetime) {

		if (!$datetime) {
			return '';
		}

		$isSameDay = (KenedoTimeHelper::getFormatted($datetime, 'Y-m-d') === KenedoTimeHelper::getFormatted($this->conversation->created_at, 'Y-m-d'));

		return $isSameDay ? ConfigboxChatJournalHelper::formatTime($datetime) : ConfigboxChatJournalHelper::formatMoment($datetime);
	}

	// ================================================================================================
	// A session of a customer's AI agent
	// ================================================================================================

	protected function prepareSession() {

		$session = $this->conversation;
		$actor = ConfigboxChatJournalHelper::getActor($session);
		$agent = ConfigboxChatJournalHelper::getAgentName($session);

		$this->heading = sprintf(KText::_('CHAT_SESSION_HEADING', '%1$s for %2$s'), $agent, $actor['name']);
		$this->subline = array_filter(array(
			$actor['company'],
			ConfigboxChatJournalHelper::formatSpan($session->created_at, $session->updated_at),
			ConfigboxChatJournalHelper::countSteps($session->turn_count),
		));

		$outcomes = ConfigboxChatJournalHelper::getAgentOutcomes(array($session));
		$this->outcome = $outcomes[(int) $session->id];

		$this->who['name'] = $agent;
		$this->who['startedOn'] = sprintf(KText::_('CHAT_SESSION_FOR', 'for %s'), implode(', ', array_filter($actor)));
		$this->who['url'] = $this->getCustomerUrl($session->user_id);

		$this->details = array(
			array(KText::_('CHAT_TALK_DETAIL_NUMBER', 'Number'), $session->reference),
			array(KText::_('CHAT_SESSION_CALLS', 'Requests'), (int) $session->turn_count),
			array(KText::_('CHAT_SESSION_REFUSED', 'Refused'), (int) $session->refusal_count),
			array(KText::_('CHAT_SESSION_FAILED', 'Failed'), (int) $session->error_count),
			array(KText::_('CHAT_TALK_DETAIL_CUSTOMER', 'Customer number'), (int) $session->user_id ?: ''),
			$this->getMood(),
		);

		$this->prepareSessionFlow();
	}

	/**
	 * What the agent did, from its requests and the store's answers.
	 */
	protected function prepareSessionFlow() {

		$titles = $this->loadSessionQuestionTitles();
		$place = '';

		$go = function($label) use (&$place) {
			if ($label !== $place) {
				$place = $label;
				$this->addFlow('place', array('label' => $label));
			}
		};

		foreach ($this->steps as $step) {

			if ($step['type'] === 'agent_report') {
				$payload = $step['payload'];
				$words = !empty($payload['what_happened']) ? (string) $payload['what_happened'] : '';
				if ($words !== '') {
					$this->reports[] = (object) array('words' => $words, 'about' => !empty($payload['trying_to']) ? (string) $payload['trying_to'] : '');
					$this->addFlow('did', array('kind' => 'wish', 'title' => KText::_('CHAT_SESSION_REPORTED', 'Told you:'), 'strong' => $words));
				}
				continue;
			}

			if ($step['type'] === 'agent_repeat') {
				$this->addFlow('did', array('kind' => 'no', 'title' => KText::_('CHAT_SIGNAL_CIRCLES', 'Went in circles'), 'note' => $step['reason']));
				continue;
			}

			if ($step['type'] === 'agent_finding') {
				if ($step['outcome'] !== ConfigboxAgentCheckHelper::SEVERITY_LOW) {
					$this->addFlow('did', array('kind' => 'no', 'title' => KText::_('CHAT_SIGNAL_AGENT_FINDINGS', 'Your store noticed something odd'), 'note' => $step['reason']));
				}
				continue;
			}

			if ($step['type'] !== 'call' && $step['type'] !== 'agent_failure') {
				continue;
			}

			$label = $this->getSessionPlace($step);
			if ($label !== '') {
				$go($label);
			}

			$this->noteSessionResult($step);

			foreach ($this->getSessionItems($step, $titles) as $item) {
				$this->addFlow('did', $item);
				foreach ((!isset($item['kind']) && !empty($item['values'])) ? $item['values'] : array() as $value) {
					$this->result[$value['name']] = $value + array('byVisitor' => false);
				}
			}
		}

		KenedoObserver::triggerEvent('onConfigboxChatConversationFlow', array(&$this->flow, $this->conversation));
	}

	/**
	 * What came out of a session, from the store's answers: its quotes and orders, and which configuration was the last one.
	 *
	 * @param array $step
	 */
	protected function noteSessionResult(array $step) {

		if ($step['outcome'] !== 'ok') {
			return;
		}

		// Another configuration begins
		if (in_array($step['tool'], array('cbx_shop_start_configuration', 'cbx_shop_configure_from_code', 'cbx_shop_edit_cart_line'), true)) {
			$this->result = array();
		}

		$types = array('cbx_shop_request_quote' => 'quote', 'cbx_shop_place_order' => 'order', 'cbx_shop_accept_quote' => 'order');
		$type = isset($types[$step['tool']]) ? $types[$step['tool']] : '';

		if ($type === '' || empty($step['answer'][$type.'Id']) || empty($step['answer'][$type.'Number'])) {
			return;
		}

		$this->documents[] = array(
			'type'  => $type,
			'label' => sprintf(($type === 'order') ? KText::_('CHAT_TALK_ORDER', 'Order %s') : KText::_('CHAT_TALK_QUOTE', 'Quote %s'), $step['answer'][$type.'Number']),
			'url'   => ConfigboxAgentLogHelper::getSubjectAdminUrl((object) array('subject_type' => $type, 'subject_id' => (int) $step['answer'][$type.'Id'])),
		);
	}

	/**
	 * Where a request belongs: looking around, configuring something, the cart, quotes and orders. '' leaves it where it is.
	 *
	 * @param array $step
	 * @return string
	 */
	protected function getSessionPlace(array $step) {

		$tool = $step['tool'];

		if (in_array($tool, array('cbx_shop_start_configuration', 'cbx_shop_configure_from_code', 'cbx_shop_edit_cart_line'), true)) {
			$product = isset($step['answer']['product']['title']) ? (string) $step['answer']['product']['title'] : '';
			return ($product !== '') ? sprintf(KText::_('CHAT_TALK_PLACE_CONFIGURING', 'Configuring: %s'), $product) : '';
		}
		if (preg_match('/^cbx_shop_(search_products|list_products|get_product|get_account)$/', $tool)) {
			return KText::_('CHAT_SESSION_PLACE_LOOKING', 'Looking around');
		}
		if (preg_match('/_(quote|quotes|order|orders|approval|approvals)$/', $tool)) {
			return KText::_('CHAT_SESSION_PLACE_DOCUMENTS', 'Quotes and orders');
		}

		return '';
	}

	/**
	 * One request in words.
	 *
	 * @param array    $step   ConfigboxAgentJournalHelper::getSteps()
	 * @param string[] $titles question id => title
	 * @return array[] as addFlow() takes them
	 */
	protected function getSessionItems(array $step, array $titles) {

		$tool = $step['tool'];
		$answer = $step['answer'];
		$args = $step['args'];
		$note = $this->describeSessionAnswer($answer);

		$getTitle = function($questionId) use ($titles) {
			return isset($titles[(int) $questionId]) ? $titles[(int) $questionId] : KText::_('Question').' #'.(int) $questionId;
		};

		if ($step['outcome'] !== 'ok') {

			$isError = ($step['outcome'] === 'error');
			$what = !empty($args['question_id']) ? $getTitle($args['question_id']) : $this->getSessionActionLabel($step);

			if ($step['outcome'] === 'parked') {
				return array(array('kind' => 'quiet', 'title' => $what, 'note' => KText::_('AGENTJOURNAL_STEP_PARKED', 'Waits for approval')));
			}

			return array(array(
				'kind'  => $isError ? 'error' : 'no',
				'title' => sprintf($isError ? KText::_('CHAT_SESSION_STEP_FAILED', '%s: failed') : KText::_('CHAT_SESSION_STEP_REFUSED', '%s: refused'), $what),
				'note'  => ConfigboxAgentLogHelper::cut($step['reason'], 400),
			));
		}

		switch ($tool) {

			case 'cbx_shop_apply_selections':

				$chosen = array();
				$items = array();

				foreach ((isset($answer['results']['items']) ? (array) $answer['results']['items'] : array()) as $result) {
					$title = $getTitle(isset($result['questionId']) ? $result['questionId'] : 0);
					$value = isset($result['text']) ? (string) $result['text'] : (isset($result['requested']) ? (string) $result['requested'] : '');
					if (isset($result['outcome']) && $result['outcome'] === 'refused') {
						$items[] = array('kind' => 'no', 'title' => sprintf(KText::_('CHAT_TALK_NOT_POSSIBLE', '%s was not possible'), $title), 'note' => isset($result['reason']) ? ConfigboxAgentLogHelper::cut((string) $result['reason'], 400) : '');
					}
					else {
						$chosen[] = array('name' => $title, 'value' => $value);
					}
				}

				if ($chosen) {
					array_unshift($items, array('title' => KText::_('CHAT_SESSION_CHOSE', 'Chose'), 'values' => $chosen, 'note' => $note));
				}

				return $items;

			case 'cbx_shop_set_selection':

				$value = isset($answer['question']['outputValue']) ? (string) $answer['question']['outputValue'] : '';

				if (isset($answer['accepted']) && $answer['accepted'] === false) {
					return array(array('kind' => 'no', 'title' => sprintf(KText::_('CHAT_TALK_NOT_POSSIBLE', '%s was not possible'), $getTitle(isset($args['question_id']) ? $args['question_id'] : 0))));
				}

				return array(array('title' => KText::_('CHAT_SESSION_CHOSE', 'Chose'),
					'values' => array(array('name' => $getTitle(isset($args['question_id']) ? $args['question_id'] : 0), 'value' => $value)), 'note' => $note));

			case 'cbx_shop_add_to_cart':
				return array(array('kind' => 'cart', 'title' => KText::_('CHAT_TALK_IN_CART', 'Put in the cart'), 'note' => $note));

			case 'cbx_shop_request_quote':
				return array(array('kind' => 'cart', 'title' => KText::_('CHAT_AGENT_ENDED_QUOTE', 'Asked for a quote'), 'note' => $note));

			case 'cbx_shop_place_order':
			case 'cbx_shop_accept_quote':
				return (isset($answer['ordered']) && $answer['ordered'] === false)
					? array(array('kind' => 'quiet', 'title' => KText::_('CHAT_AGENT_ENDED_WAITING', 'Wanted to order, waits for approval'), 'note' => $note))
					: array(array('kind' => 'cart', 'title' => KText::_('CHAT_AGENT_ENDED_ORDER', 'Ordered'), 'note' => $note));

			case 'cbx_shop_search_products':
				if (!empty($args['query'])) {
					return array(array('title' => KText::_('CHAT_SESSION_SEARCHED', 'Looked for'), 'strong' => sprintf(KText::_('CHAT_JOURNAL_QUOTED', '“%s”'), $args['query']), 'note' => $note));
				}
		}

		return array(array('title' => $this->getSessionActionLabel($step), 'note' => $note));
	}

	/**
	 * What a request was for, in words.
	 *
	 * @param array $step
	 * @return string
	 */
	protected function getSessionActionLabel(array $step) {

		$labels = array(
			'cbx_shop_get_account'         => KText::_('CHAT_SESSION_ACCOUNT', 'Looked at the account'),
			'cbx_shop_search_products'     => KText::_('CHAT_SESSION_PRODUCTS', 'Looked at the products'),
			'cbx_shop_list_products'       => KText::_('CHAT_SESSION_PRODUCTS', 'Looked at the products'),
			'cbx_shop_get_product'         => KText::_('CHAT_SESSION_PRODUCT', 'Looked at a product'),
			'cbx_shop_start_configuration' => KText::_('CHAT_SESSION_START', 'Started a configuration'),
			'cbx_shop_get_configuration'   => KText::_('CHAT_SESSION_READ', 'Read the configuration'),
			'cbx_shop_set_selection'       => KText::_('CHAT_SESSION_CHOOSE', 'Choose an answer'),
			'cbx_shop_apply_selections'    => KText::_('CHAT_SESSION_CHOOSE_MANY', 'Choose several answers'),
			'cbx_shop_add_to_cart'         => KText::_('CHAT_SESSION_ADD', 'Put it in the cart'),
			'cbx_shop_get_cart'            => KText::_('CHAT_SESSION_CART', 'Looked at the cart'),
			'cbx_shop_set_cart_quantity'   => KText::_('CHAT_TALK_QUANTITY', 'Changed the quantity in the cart'),
			'cbx_shop_remove_cart_line'    => KText::_('CHAT_TALK_REMOVED', 'Took an item out of the cart'),
			'cbx_shop_copy_cart_line'      => KText::_('CHAT_TALK_COPIED', 'Copied an item in the cart'),
			'cbx_shop_edit_cart_line'      => KText::_('CHAT_TALK_REOPENED', 'Opened the configuration again to change it'),
			'cbx_shop_request_quote'       => KText::_('CHAT_SESSION_ASK_QUOTE', 'Ask for a quote'),
			'cbx_shop_get_quote'           => KText::_('CHAT_SESSION_QUOTE', 'Looked at a quote'),
			'cbx_shop_list_quotes'         => KText::_('CHAT_SESSION_QUOTES', 'Looked at the quotes'),
			'cbx_shop_accept_quote'        => KText::_('CHAT_SESSION_ACCEPT', 'Accept a quote'),
			'cbx_shop_place_order'         => KText::_('CHAT_SESSION_ORDER', 'Place the order'),
			'cbx_shop_get_order'           => KText::_('CHAT_SESSION_READ_ORDER', 'Looked at an order'),
			'cbx_shop_list_orders'         => KText::_('CHAT_SESSION_ORDERS', 'Looked at the orders'),
			'cbx_shop_save_address'        => KText::_('CHAT_SESSION_ADDRESS', 'Saved an address'),
		);

		if (isset($labels[$step['tool']])) {
			return $labels[$step['tool']];
		}

		// The sentence of the activity log; the tool's own name is the last resort
		return ($step['summary'] !== '') ? $step['summary'] : ucfirst(str_replace('_', ' ', (string) preg_replace('/^cbx_(shop_)?/', '', $step['tool'])));
	}

	/**
	 * What an answer says that is worth reading: numbers of documents, how many were found, the price.
	 *
	 * @param array $answer
	 * @return string
	 */
	protected function describeSessionAnswer(array $answer) {

		$facts = array();

		foreach (array('orderNumber' => KText::_('CHAT_TALK_ORDER', 'Order %s'), 'quoteNumber' => KText::_('CHAT_TALK_QUOTE', 'Quote %s')) as $key => $text) {
			$number = isset($answer[$key]) ? $answer[$key] : (isset($answer['quote'][$key]) ? $answer['quote'][$key] : '');
			if (is_scalar($number) && (string) $number !== '') {
				$facts[] = sprintf($text, $number);
				break;
			}
		}

		if (isset($answer['products']) && is_array($answer['products'])) {
			$count = isset($answer['products']['count']) ? (int) $answer['products']['count'] : count($answer['products']);
			$facts[] = ($count === 1) ? KText::_('CHAT_SESSION_FOUND_ONE', 'Found 1 product') : sprintf(KText::_('CHAT_SESSION_FOUND', 'Found %s products'), $count);
		}
		if (isset($answer['quantity']) && is_scalar($answer['quantity'])) {
			$facts[] = sprintf(KText::_('CHAT_SESSION_QUANTITY', 'now %s'), $answer['quantity']);
		}

		foreach (array(array('totals', 'items'), array('totals'), array('price', 'total'), array('cart', 'totals', 'items'), array('quote', 'totals')) as $path) {
			$node = $answer;
			foreach ($path as $part) {
				$node = (is_array($node) && isset($node[$part])) ? $node[$part] : null;
			}
			if (is_array($node) && isset($node['net']) && is_numeric($node['net'])) {
				$currency = isset($node['currency']) ? $node['currency'] : (isset($answer['currency']) ? $answer['currency'] : (isset($answer['quote']['currency']) ? $answer['quote']['currency'] : ''));
				$facts[] = sprintf(KText::_('CHAT_SESSION_NET', '%s net'), trim($currency.' '.ConfigboxCurrencyHelper::getFormattedDecimal((float) $node['net'], 2, false)));
				break;
			}
		}

		return implode(' · ', $facts);
	}

	/**
	 * The titles of the questions a session's requests name.
	 *
	 * @return string[] question id => title
	 */
	protected function loadSessionQuestionTitles() {

		$ids = array();

		foreach ($this->steps as $step) {
			if (!empty($step['args']['question_id']) && is_scalar($step['args']['question_id'])) {
				$ids[] = (int) $step['args']['question_id'];
			}
			foreach ((isset($step['answer']['results']['items']) ? (array) $step['answer']['results']['items'] : array()) as $result) {
				$ids[] = isset($result['questionId']) ? (int) $result['questionId'] : 0;
			}
		}

		$ids = array_values(array_unique(array_filter($ids)));

		if (!$ids) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `key`, `text` FROM `#__cbx_strings` WHERE `type` = 4 AND `key` IN (:keys) AND `language_tag` = :language",
			array('keys' => $ids, 'language' => KText::getLanguageTag()));

		$titles = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$titles[(int) $row->key] = (string) $row->text;
		}

		return $titles;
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
			$db->setPreparedQuery("SELECT `key`, `text` FROM `#__cbx_strings`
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

		if ($this->isAgentSession) {
			return '# '.$conversation->reference."\n\n".$this->heading."\n\n".implode(' - ', $this->subline)."\n\n```\n".ConfigboxAgentJournalHelper::buildTranscript($conversation)."\n```\n";
		}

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


	/**
	 * Where a quote or an order that came out of the conversation opens. An order of the host shop's own checkout opens
	 * in the shop's back office when the platform knows the address (getHostOrderAdminUrl()); '' shows its number
	 * without a link.
	 *
	 * @param array $document one of ConfigboxChatOutcomeHelper::getDocuments()
	 * @return string
	 */
	protected function getDocumentUrl(array $document) {

		if (!empty($document['hostOrder'])) {
			$platform = KenedoPlatform::p();
			return method_exists($platform, 'getHostOrderAdminUrl') ? (string) $platform->getHostOrderAdminUrl((string) $document['number']) : '';
		}

		return ConfigboxAgentLogHelper::getSubjectAdminUrl((object) array('subject_type' => $document['type'], 'subject_id' => $document['id']));
	}

}
