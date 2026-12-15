<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A refusal that does not say what to do instead.
 *
 * An agent can act on "… is below the minimum of 100" or on "answer it with cbx_shop_set_selection".
 * It cannot act on "Not possible." - it guesses, repeats the call or gives up.
 */
class ConfigboxAgentCheckRefusalWithoutNextStep extends ConfigboxAgentCheck {

	public function getKind() {
		return ConfigboxAgentCheckHelper::KIND_CONTRACT;
	}

	public function getSeverity() {
		return ConfigboxAgentCheckHelper::SEVERITY_LOW;
	}

	public function getTitle() {
		return 'A refusal does not say what to do instead';
	}

	public function check(ConfigboxAgentCheckContext $call) {

		if ($call->outcome !== 'refused' || trim($call->reason) === '') {
			return array();
		}

		$reason = trim($call->reason);

		// It names a tool to use, or it says what is allowed.
		if (strpos($reason, 'cbx_shop_') !== false || strpos($reason, 'cbx_') !== false) {
			return array();
		}

		if (preg_match('/\b(use|call|try|choose|pick|pass|send|set|answer|select|first|instead|between|allowed|must|needs?|required?|minimum|maximum|at least|at most|only|one of|from \d|up to|ask|sign in|connect|wait|later|again)\b/i', $reason)) {
			return array();
		}

		return array(array(
			'description' => self::shortName($call->tool).' was refused with "'.mb_substr($reason, 0, 200).'" - which names no next step: no tool to use, no value that would be accepted.',
			'key'  => $call->tool.'|'.mb_substr($reason, 0, 80),
			'once' => true,
		));
	}

}
