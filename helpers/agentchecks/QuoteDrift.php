<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A quote or an order that reads differently from what the store answered when it was made (or read
 * before): another total, although a quote is a frozen copy.
 *
 * A status that moved is not drift - quotes get released, accepted and expire.
 */
class ConfigboxAgentCheckQuoteDrift extends ConfigboxAgentCheck {

	public function getKind() {
		return ConfigboxAgentCheckHelper::KIND_STATE;
	}

	public function getSeverity() {
		return ConfigboxAgentCheckHelper::SEVERITY_MEDIUM;
	}

	public function getTitle() {
		return 'A quote or order shows another total than before';
	}

	public function check(ConfigboxAgentCheckContext $call) {

		if (!$call->isOk() || !$call->result) {
			return array();
		}

		foreach (array('quote', 'order') as $type) {

			if ($call->tool !== 'cbx_shop_get_'.$type || empty($call->result[$type.'Id'])) {
				continue;
			}

			$id = (int) $call->result[$type.'Id'];
			$now = self::getTotals($call->result);

			if ($now === null) {
				return array();
			}

			$before = $call->findLast(function($entry) use ($type, $id) {
				return $entry['outcome'] === 'ok' && isset($entry['answer'][$type.'Id']) && (int) $entry['answer'][$type.'Id'] === $id
					&& ConfigboxAgentCheckQuoteDrift::getTotals($entry['answer']) !== null;
			});

			if (!$before) {
				return array();
			}

			// Lines added to the quote on purpose in between explain another total.
			$changedSince = $call->findLast(function($entry) use ($before, $type, $id) {
				return $entry['step'] > $before['step'] && $entry['outcome'] === 'ok' && $entry['tool'] === 'cbx_shop_add_to_quote';
			});

			if ($changedSince) {
				return array();
			}

			$then = self::getTotals($before['answer']);
			$lineCountThen = isset($before['answer']['lines']['count']) ? (int) $before['answer']['lines']['count'] : null;
			$lineCountNow = (isset($call->result['lines']) && is_array($call->result['lines'])) ? count($call->result['lines']) : null;

			$differs = (abs($then['net'] - $now['net']) > 0.011 || abs($then['gross'] - $now['gross']) > 0.011);
			$linesDiffer = ($lineCountThen !== null && $lineCountNow !== null && $lineCountThen !== $lineCountNow);

			if (!$differs && !$linesDiffer) {
				return array();
			}

			$number = isset($call->result[$type.'Number']) ? (string) $call->result[$type.'Number'] : '#'.$id;

			return array(array(
				'description' => ucfirst($type).' '.$number.' now reads '.number_format($now['net'], 2, '.', '').' net'.($lineCountNow !== null ? ' on '.$lineCountNow.' line(s)' : '')
					.', but '.self::shortName($before['tool']).' answered '.number_format($then['net'], 2, '.', '').' net'.($lineCountThen !== null ? ' on '.$lineCountThen.' line(s)' : '')
					.' in step '.$before['step'].' - and nothing the agent did since should have changed it.',
				'step' => $before['step'],
				'key'  => $type.'|'.$id,
				'once' => true,
			));
		}

		return array();
	}

	/**
	 * @param array $answer A whole answer, or its compact summary.
	 * @return array|null net, gross
	 */
	public static function getTotals(array $answer) {

		if (isset($answer['totals']['net'], $answer['totals']['gross']) && is_numeric($answer['totals']['net']) && is_numeric($answer['totals']['gross'])) {
			return array('net' => (float) $answer['totals']['net'], 'gross' => (float) $answer['totals']['gross']);
		}

		return null;
	}

}
