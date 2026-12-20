<?php
defined('CB_VALID_ENTRY') or die();

/**
 * HOW OFTEN A CONVERSATION'S REVIEW IS TRIED. Every review is a paid request. One that fails is tried again by the
 * scheduled analysis, but only a few times and with a growing pause; then it is given up and the journal says why. Without
 * this a conversation whose review cannot be written was sent every hour, without end.
 *
 * Kept on the conversation (#__configbox_chat_conversations):
 *   review_attempts      failed attempts since the last turn
 *   review_failed_at     the last failure (UTC), NULL when none is open
 *   review_error         why: one of the ERROR_ constants
 *   review_error_detail  e.g. "Anthropic, HTTP 400"
 *
 * A NEW TURN STARTS AGAIN: a failure from before the conversation's last activity no longer counts. AN OUTAGE IS NO ATTEMPT
 * (the provider is down, a rate limit, a key that is rejected or not paid for): the review waits for the first pause and
 * the number stays. A PERSON MAY ALWAYS TRY: "Run the analysis now" and the button on the conversation's page also take
 * what was given up.
 *
 * A store changes the limits with the event onConfigboxGetChatReviewLimits and hears of a failure through
 * onConfigboxChatReviewFailed.
 */
class ConfigboxChatReviewAttemptsHelper {

	/** The answer ended at the token limit before a review was in it */
	const ERROR_CUT_OFF = 'cut-off';
	/** The answer was complete and held no review */
	const ERROR_EMPTY = 'empty';
	/** The provider refused this request, took too long or sent something unusable */
	const ERROR_PROVIDER = 'provider';
	/** The provider was down, or takes no requests from this store at the moment */
	const ERROR_OUTAGE = 'outage';

	/**
	 * The limits, after the store's observers.
	 *
	 * maxTokens     output tokens of one review, the model's reasoning included
	 * maxAttempts   failed attempts after which the review is given up (at least 1)
	 * pauseMinutes  list: the pause after the first failure, the second, ...; the last one holds for the rest
	 *
	 * @return array
	 */
	public static function getLimits() {

		$limits = array(
			// Reasoning counts towards it. 6000 was used up by the reasoning alone in most failed reviews (December 2026).
			'maxTokens'    => 16000,
			'maxAttempts'  => 3,
			// A little under the hour, so that an hourly job does not miss its turn by seconds
			'pauseMinutes' => array(55, 355, 1435),
		);

		KenedoObserver::triggerEvent('onConfigboxGetChatReviewLimits', array(&$limits));

		$pauses = array();
		foreach ((array) $limits['pauseMinutes'] as $minutes) {
			$pauses[] = max(1, (int) $minutes);
		}

		return array(
			'maxTokens'    => max(1000, (int) $limits['maxTokens']),
			'maxAttempts'  => max(1, (int) $limits['maxAttempts']),
			'pauseMinutes' => $pauses ?: array(55),
		);
	}

	/**
	 * Whether a failure counts: it happened after the conversation's last turn.
	 *
	 * @param string $alias The table alias with its dot, e.g. 'c.'
	 * @return string SQL condition
	 */
	public static function getOpenFailureCondition($alias = '') {
		return "(".$alias."`review_failed_at` IS NOT NULL AND ".$alias."`review_failed_at` >= ".$alias."`updated_at`)";
	}

	/**
	 * @param string $alias
	 * @return string SQL condition: the review was given up
	 */
	public static function getGivenUpCondition($alias = '') {
		$limits = static::getLimits();
		return "(".static::getOpenFailureCondition($alias)." AND ".$alias."`review_attempts` >= ".(int) $limits['maxAttempts'].")";
	}

	/**
	 * @param string $alias
	 * @return string SQL condition: nothing keeps the scheduled analysis from trying - no failure, or its pause is over
	 */
	public static function getMayTryCondition($alias = '') {

		$limits = static::getLimits();
		$pauses = $limits['pauseMinutes'];

		// 0 attempts: an outage only, which waits like after a first failure
		$case = "CASE WHEN ".$alias."`review_attempts` <= 1 THEN ".$pauses[0];
		foreach ($pauses as $index => $minutes) {
			if ($index > 0) {
				$case .= " WHEN ".$alias."`review_attempts` = ".($index + 1)." THEN ".$minutes;
			}
		}
		$case .= " ELSE ".end($pauses)." END";

		return "(NOT ".static::getOpenFailureCondition($alias)." OR ".$alias."`review_failed_at` IS NULL
			OR (".$alias."`review_attempts` < ".(int) $limits['maxAttempts']."
				AND ".$alias."`review_failed_at` < DATE_SUB('".KenedoTimeHelper::nowUtc()."', INTERVAL (".$case.") MINUTE)))";
	}

	/**
	 * Keeps a failed review on its conversation.
	 *
	 * @param int    $conversationId
	 * @param string $error  One of the ERROR_ constants; an outage does not count as an attempt
	 * @param string $detail
	 */
	public static function recordFailure($conversationId, $error, $detail = '') {

		$db = KenedoPlatform::getDb();

		// MySQL sets the columns from left to right: the number is worked out with the old time of failure
		$db->setPreparedQuery("UPDATE `#__configbox_chat_conversations` SET
			`review_attempts` = IF(".static::getOpenFailureCondition().", `review_attempts`, 0) + :counts,
			`review_failed_at` = :failed_at,
			`review_error` = :error,
			`review_error_detail` = :detail
			WHERE `id` = :id",
			array(
				'counts'    => ($error === static::ERROR_OUTAGE) ? 0 : 1,
				'failed_at' => KenedoTimeHelper::nowUtc(),
				'error'     => (string) $error,
				'detail'    => mb_substr((string) $detail, 0, 255),
				'id'        => (int) $conversationId,
			));
		$db->query();

		$state = static::getState((int) $conversationId);

		if ($state !== null) {
			if ($state['givenUp']) {
				KLog::log('The review of conversation '.(int) $conversationId.' is given up after '.$state['attempts'].' failed attempts ('.$error.($detail !== '' ? ', '.$detail : '').').', 'warning');
			}
			KenedoObserver::triggerEvent('onConfigboxChatReviewFailed', array((int) $conversationId, (string) $error, $state['attempts'], $state['givenUp']));
		}
	}

	/**
	 * What the screens say about a conversation's failed review.
	 *
	 * @param int $conversationId
	 * @return array|null attempts, givenUp, error, reason (a sentence); null without an open failure
	 */
	public static function getState($conversationId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `review_attempts`, `review_error`, `review_error_detail`, ".static::getGivenUpCondition()." AS `given_up`
			FROM `#__configbox_chat_conversations` WHERE `id` = :id AND ".static::getOpenFailureCondition(), array('id' => (int) $conversationId));
		$row = $db->loadObject();

		if (!$row) {
			return null;
		}

		return array(
			'attempts' => (int) $row->review_attempts,
			'givenUp'  => (bool) $row->given_up,
			'error'    => (string) $row->review_error,
			'reason'   => static::getReasonText((string) $row->review_error, (string) $row->review_error_detail),
		);
	}

	/**
	 * @param string $error  One of the ERROR_ constants
	 * @param string $detail
	 * @return string
	 */
	public static function getReasonText($error, $detail = '') {

		switch ($error) {
			case static::ERROR_CUT_OFF:
				$text = KText::_('CHAT_REVIEW_REASON_CUT_OFF', 'The AI model reached its length limit before it had written a review.');
				break;
			case static::ERROR_EMPTY:
				$text = KText::_('CHAT_REVIEW_REASON_EMPTY', 'The answer of the AI model held no review.');
				break;
			case static::ERROR_OUTAGE:
				$text = KText::_('CHAT_REVIEW_REASON_OUTAGE', 'The AI provider could not be reached or takes no requests at the moment.');
				break;
			default:
				$text = KText::_('CHAT_REVIEW_REASON_PROVIDER', 'The AI provider did not answer this request with a usable review.');
		}

		return ($detail !== '') ? $text.' ('.$detail.')' : $text;
	}

	/**
	 * @return int How many reviews were given up
	 */
	public static function countGivenUp() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__configbox_chat_conversations`
			WHERE `persona` <> '".$db->getEscaped(ConfigboxChatAdvisorHelper::PERSONA_AUTHOR)."' AND ".static::getGivenUpCondition());
		return (int) $db->loadResult();
	}

}
