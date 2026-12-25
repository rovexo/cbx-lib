<?php
defined('CB_VALID_ENTRY') or die();

/**
 * What the conversation list and the page of one conversation share: which filters an address carries and how it is
 * put together, days and times as people write them, and how a session of a customer's AI agent ended.
 *
 * @see ConfigboxViewAdminchatconversations
 * @see ConfigboxViewAdminchatconversation
 */
class ConfigboxChatJournalHelper {

	const BASE_URL = 'index.php?option=com_configbox&controller=adminchatconversations';

	/** Conversations the list shows, and adds with "Show more" */
	const STEP = 25;

	/** The most it shows at once */
	const MOST = 1000;

	// ================================================================================================
	// Filters and addresses
	// ================================================================================================

	/**
	 * The filters an address carries, as ConfigboxModelChatConversations::getJournalList() takes them. An unknown value
	 * reads as no filter, so a mistyped link shows the whole list instead of an unexplained empty one.
	 *
	 * @param array $query The address' parameters
	 * @return array
	 */
	public static function readFilters(array $query) {

		$get = function($name) use ($query) {
			return (isset($query[$name]) && is_scalar($query[$name])) ? trim((string) $query[$name]) : '';
		};

		$source = ConfigboxAgentJournalHelper::cleanSource($get('filter_source'));

		// Visitors and AI agents have a tab each; an old link to both of them opens the visitors'
		if ($source === ConfigboxAgentJournalHelper::SOURCE_BOTH) {
			$source = (strpos(strtoupper($get('search')), 'AGNT-') === 0) ? ConfigboxAgentJournalHelper::SOURCE_AGENT : ConfigboxAgentJournalHelper::SOURCE_HUMAN;
		}

		$period = $get('filter_period');
		$stage = (int) $get('filter_stage');

		$filters = array(
			'source'      => $source,
			'search'      => $get('search'),
			'period'      => (ConfigboxModelChatConversations::resolveJournalPeriod($period) === null) ? '' : $period,
			'product_id'  => max(0, (int) $get('filter_product_id')),
			'customer_id' => max(0, (int) $get('filter_customer_id')),
			'stage'       => ($stage >= ConfigboxChatOutcomeHelper::STAGE_CONFIGURED && $stage <= ConfigboxChatOutcomeHelper::STAGE_ONWARD) ? $stage : 0,
			'match'       => 'any',
		);

		foreach (array_keys(self::getModel()->getJournalSignals()) as $key) {
			$filters[$key] = (int) $get('filter_'.$key) ? 1 : 0;
		}

		return $filters;
	}

	/**
	 * @param array $filters as readFilters() gives them
	 * @param array $change  What to set instead: filter => value, '' takes one out
	 * @param int   $limit   How many are on show
	 * @return string The list's address
	 */
	public static function getListUrl(array $filters, array $change = array(), $limit = self::STEP) {

		$filters = array_merge($filters, $change);
		$url = self::BASE_URL;

		foreach ($filters as $key => $value) {
			if ($key === 'match' || $value === '' || $value === 0 || $value === null) {
				continue;
			}
			// The first tab is what the bare address shows
			if ($key === 'source' && $value === ConfigboxAgentJournalHelper::SOURCE_HUMAN) {
				continue;
			}
			$url .= '&'.(($key === 'search') ? 'search' : 'filter_'.$key).'='.rawurlencode((string) $value);
		}

		if ((int) $limit !== self::STEP) {
			$url .= '&limit='.(int) $limit;
		}

		return KLink::getRoute($url, false);
	}

	/**
	 * @param int    $id
	 * @param string $listUrl The list it is opened from: its Back button leads there
	 * @return string The address of one conversation's page
	 */
	public static function getConversationUrl($id, $listUrl = '') {
		return KLink::getRoute(self::BASE_URL.'&id='.(int) $id.(($listUrl !== '') ? '&return='.KLink::base64UrlEncode($listUrl) : ''), false);
	}

	/**
	 * @return ConfigboxModelChatConversations
	 */
	protected static function getModel() {
		return KenedoModel::getModel('ConfigboxModelChatConversations');
	}

	// ================================================================================================
	// Days and times
	// ================================================================================================

	/**
	 * A day in the reader's language and zone.
	 *
	 * @param string $datetime UTC
	 * @param string $skeleton What to name, as ICU writes it: EEEEdMMMM "Friday, 18 December", dMMM "18 Dec", dMMMMy "18 December 2026"
	 * @return string
	 */
	public static function formatDay($datetime, $skeleton = 'dMMM') {

		if (!$datetime) {
			return '';
		}

		$local = KenedoTimeHelper::getFormatted($datetime, 'Y-m-d');

		if (class_exists('IntlDatePatternGenerator') && class_exists('IntlDateFormatter')) {
			try {
				// British English puts the day first, as the back office does everywhere
				$locale = str_replace('-', '_', KText::getLanguageTag());
				$pattern = (new IntlDatePatternGenerator($locale))->getBestPattern($skeleton);
				$formatter = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', null, $pattern);
				$day = $formatter->format(strtotime($local.' 12:00:00 UTC'));
				if ($day !== false && $day !== '') {
					return $day;
				}
			}
			catch (Throwable $e) {
				// The plain form below
			}
		}

		return KenedoTimeHelper::getFormattedOnly($local.' 12:00:00', 'date');
	}

	/**
	 * @param string $datetime UTC
	 * @return string Today, Yesterday, "Friday, 18 December" - with the year when it is not this one
	 */
	public static function formatDayTitle($datetime) {

		$day = KenedoTimeHelper::getFormatted($datetime, 'Y-m-d');

		if ($day === KenedoTimeHelper::getFormatted('NOW', 'Y-m-d')) {
			return KText::_('AGENTLOG_TODAY', 'Today');
		}
		if ($day === KenedoTimeHelper::getFormatted('-1 day', 'Y-m-d')) {
			return KText::_('AGENTLOG_YESTERDAY', 'Yesterday');
		}

		return self::formatDay($datetime, (substr($day, 0, 4) === KenedoTimeHelper::getFormatted('NOW', 'Y')) ? 'EEEEdMMMM' : 'EEEEdMMMMy');
	}

	/**
	 * @param string $datetime UTC
	 * @return string "19:01"
	 */
	public static function formatTime($datetime) {
		return $datetime ? KenedoTimeHelper::getFormatted($datetime, 'H:i') : '';
	}

	/**
	 * @param string $datetime UTC
	 * @return string "18 Dec, 19:01"
	 */
	public static function formatMoment($datetime) {
		return $datetime ? self::formatDay($datetime).', '.self::formatTime($datetime) : '';
	}

	/**
	 * @param string $from UTC
	 * @param string $to   UTC
	 * @return string "18 December 2026, 19:01 to 19:09" - with both days when it went over midnight
	 */
	public static function formatSpan($from, $to) {

		$start = self::formatDay($from, 'dMMMMy').', '.self::formatTime($from);

		if (KenedoTimeHelper::getFormatted($from, 'Y-m-d H:i') === KenedoTimeHelper::getFormatted($to, 'Y-m-d H:i')) {
			return $start;
		}

		$end = (KenedoTimeHelper::getFormatted($from, 'Y-m-d') === KenedoTimeHelper::getFormatted($to, 'Y-m-d'))
			? self::formatTime($to)
			: self::formatDay($to, 'dMMMMy').', '.self::formatTime($to);

		return sprintf(KText::_('CHAT_JOURNAL_SPAN', '%1$s to %2$s'), $start, $end);
	}

	// ================================================================================================
	// Conversations in words
	// ================================================================================================

	/**
	 * The first message as a title: one line, without the notes the panel puts under it about pictures.
	 *
	 * @param string $message
	 * @param int    $length
	 * @return string
	 */
	public static function getTitle($message, $length = 160) {

		$text = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/^\[(Image|File) upload[^\]]*\]\s*$/mu', '', (string) $message)));

		if ($text === '') {
			return ((string) $message !== '') ? KText::_('CHAT_JOURNAL_TITLE_PICTURE', 'Sent a picture') : KText::_('CHAT_JOURNAL_TITLE_NONE', 'Nothing was written');
		}

		return mb_strimwidth($text, 0, $length, '…');
	}

	/**
	 * @param int $number
	 * @return string "1 message", "5 messages"
	 */
	public static function countMessages($number) {
		return ((int) $number === 1) ? KText::_('CHAT_JOURNAL_MESSAGE_ONE', '1 message') : sprintf(KText::_('CHAT_JOURNAL_MESSAGES', '%s messages'), (int) $number);
	}

	/**
	 * @param int $number
	 * @return string "1 step", "13 steps"
	 */
	public static function countSteps($number) {
		return ((int) $number === 1) ? KText::_('CHAT_JOURNAL_STEP_ONE', '1 step') : sprintf(KText::_('CHAT_JOURNAL_STEPS', '%s steps'), (int) $number);
	}

	/**
	 * What stands out about conversations, by the flags of the model's rows.
	 *
	 * @param object $conversation A row of ConfigboxModelChatConversations::getJournalList()
	 * @return array[] key, kind (danger | warning | info), icon, label
	 */
	public static function getFlags($conversation) {

		$flags = array();

		if ((int) $conversation->error_count > 0) {
			$flags[] = array('key' => 'with_errors', 'kind' => 'danger', 'icon' => 'fa-exclamation-triangle', 'label' => KText::_('CHAT_SIGNAL_NO_ANSWER', 'The assistant did not answer'));
		}
		if (!empty($conversation->left_refused)) {
			$flags[] = array('key' => 'left_refused', 'kind' => 'warning', 'icon' => 'fa-ban', 'label' => KText::_('CHAT_SIGNAL_LEFT_REFUSED', 'Left after something was not possible'));
		}
		if (!empty($conversation->went_in_circles)) {
			$flags[] = array('key' => 'with_circles', 'kind' => 'warning', 'icon' => 'fa-undo', 'label' => KText::_('CHAT_SIGNAL_CIRCLES', 'Went in circles'));
		}
		if ((int) $conversation->unfulfilled_count > 0) {
			$flags[] = array('key' => 'with_unfulfilled', 'kind' => 'info', 'icon' => 'fa-star', 'label' => KText::_('CHAT_SIGNAL_ASKED_MISSING', 'Asked for something you do not have'));
		}
		if (in_array((string) $conversation->satisfaction, array('negative', 'mixed'), true)) {
			$flags[] = array('key' => 'unhappy', 'kind' => 'danger', 'icon' => 'fa-frown', 'label' => KText::_('CHAT_SIGNAL_UNHAPPY', 'Visitor was unhappy'));
		}

		return $flags;
	}

	/**
	 * How sessions of customers' AI agents ended.
	 *
	 * @param object[] $sessions Conversation rows with persona `agent`
	 * @return array[] conversation id => kind ('' | warning | info), label
	 */
	public static function getAgentOutcomes(array $sessions) {

		$ids = array();
		foreach ($sessions as $session) {
			$ids[] = (int) $session->id;
		}

		if (!$ids) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT `conversation_id`, IF(`payload` LIKE '%\"ordered\":false%', 'waiting', `tool_name`) AS `tool_name`, COUNT(*) AS `number`
			FROM `#__configbox_chat_events`
			WHERE `conversation_id` IN (:ids) AND `event_type` = 'agent_call' AND `outcome` = 'ok'
			GROUP BY 1, 2", array('ids' => $ids));

		$done = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$done[(int) $row->conversation_id][(string) $row->tool_name] = (int) $row->number;
		}

		$db->setPreparedQuery("
			SELECT e.`conversation_id`, e.`outcome`
			FROM `#__configbox_chat_events` AS e
			INNER JOIN (SELECT MAX(`id`) AS `id` FROM `#__configbox_chat_events` WHERE `conversation_id` IN (:ids) AND `event_type` = 'agent_call' GROUP BY `conversation_id`) AS l ON l.`id` = e.`id`",
			array('ids' => $ids));

		$last = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$last[(int) $row->conversation_id] = (string) $row->outcome;
		}

		$outcomes = array();
		foreach ($sessions as $session) {
			$id = (int) $session->id;
			$outcomes[$id] = self::getAgentOutcome($session, isset($done[$id]) ? $done[$id] : array(), isset($last[$id]) ? $last[$id] : '');
		}

		return $outcomes;
	}

	/**
	 * @param object $session
	 * @param int[]  $done tool => how often it worked
	 * @param string $last How the last call ended: ok | refused | error | parked
	 * @return array kind, label
	 */
	protected static function getAgentOutcome($session, array $done, $last) {

		$count = function() use ($done) {
			return array_sum(array_intersect_key($done, array_flip(func_get_args())));
		};

		$orders = $count('cbx_shop_place_order', 'cbx_shop_accept_quote');
		$quotes = $count('cbx_shop_request_quote', 'cbx_shop_revise_quote');
		$items = $count('cbx_shop_add_to_cart');

		if ($orders > 0) {
			return array('kind' => '', 'label' => ($orders === 1) ? KText::_('CHAT_AGENT_ENDED_ORDER', 'Ordered') : sprintf(KText::_('CHAT_AGENT_ENDED_ORDERS', 'Ordered %s times'), $orders));
		}
		if (!empty($done['waiting'])) {
			return array('kind' => '', 'label' => KText::_('CHAT_AGENT_ENDED_WAITING', 'Wanted to order, waits for approval'));
		}
		if ($quotes > 0) {
			return array('kind' => '', 'label' => ($quotes === 1) ? KText::_('CHAT_AGENT_ENDED_QUOTE', 'Asked for a quote') : sprintf(KText::_('CHAT_AGENT_ENDED_QUOTES', 'Asked for %s quotes'), $quotes));
		}
		if ($items > 0 || $session->added_to_cart == '1') {
			return array('kind' => '', 'label' => ($items <= 1) ? KText::_('CHAT_AGENT_ENDED_CART', 'Put 1 item in the cart') : sprintf(KText::_('CHAT_AGENT_ENDED_CARTS', 'Put %s items in the cart'), $items));
		}
		if ((int) $session->wish_count > 0) {
			return array('kind' => 'info', 'label' => ((int) $session->wish_count === 1) ? KText::_('CHAT_AGENT_ENDED_REPORT', 'Told you about a problem') : sprintf(KText::_('CHAT_AGENT_ENDED_REPORTS', 'Told you about %s problems'), (int) $session->wish_count));
		}
		if ((int) $session->refusal_count > 0 && $last === 'refused') {
			return array('kind' => 'warning', 'label' => ((int) $session->refusal_count === 1) ? KText::_('CHAT_AGENT_ENDED_REFUSED', 'Gave up after a refusal') : sprintf(KText::_('CHAT_AGENT_ENDED_REFUSALS', 'Gave up after %s refusals'), (int) $session->refusal_count));
		}
		if ($last === 'error') {
			return array('kind' => 'warning', 'label' => KText::_('CHAT_AGENT_ENDED_ERROR', 'Stopped at an error'));
		}
		if ((int) $session->selection_count > 0 || $count('cbx_shop_start_configuration', 'cbx_shop_configure_from_code') > 0) {
			return array('kind' => '', 'label' => KText::_('CHAT_AGENT_ENDED_CONFIGURED', 'Configured something'));
		}

		foreach (array_keys($done) as $tool) {
			if (!preg_match('/^cbx_shop_(get|list|search|find|explain|preview|compare)_/', (string) $tool)) {
				return array('kind' => '', 'label' => KText::_('CHAT_AGENT_ENDED_OTHER', 'Worked on the account, quotes or approvals'));
			}
		}

		return array('kind' => '', 'label' => KText::_('CHAT_AGENT_ENDED_LOOKED', 'Only looked around'));
	}

	/**
	 * Whom an agent acted for.
	 *
	 * @param object $session
	 * @return array name, company
	 */
	public static function getActor($session) {

		$name = trim((string) $session->actor_name);
		$company = trim((string) $session->actor_company);

		if ($name === '') {
			return array('name' => ($company !== '') ? $company : sprintf(KText::_('CHAT_AGENT_CUSTOMER_NUMBER', 'Customer %s'), (int) $session->user_id), 'company' => '');
		}

		return array('name' => $name, 'company' => $company);
	}

	/**
	 * @param object $session
	 * @return string
	 */
	public static function getAgentName($session) {
		return (trim((string) $session->connection_name) !== '') ? trim((string) $session->connection_name) : KText::_('CHAT_AGENT_UNNAMED', 'AI agent without a name');
	}

}
