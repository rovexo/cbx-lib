<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The agent passed an argument the tool does not know, and the tool went on without it.
 *
 * The agent is told so in the answer; the store's team should hear it too: an agent that sends
 * `zip` for `postal_code` read a description that let it guess, or wanted something the tool
 * cannot do.
 */
class ConfigboxAgentCheckIgnoredArguments extends ConfigboxAgentCheck {

	public function getKind() {
		return ConfigboxAgentCheckHelper::KIND_CONTRACT;
	}

	public function getSeverity() {
		return ConfigboxAgentCheckHelper::SEVERITY_LOW;
	}

	public function getTitle() {
		return 'The agent passed an argument the tool does not know';
	}

	public function check(ConfigboxAgentCheckContext $call) {

		$unknown = $call->getUnknownArguments();

		if (!$unknown) {
			return array();
		}

		sort($unknown);

		return array(array(
			'description' => 'The agent passed `'.implode('`, `', array_slice($unknown, 0, 6)).'` to '.self::shortName($call->tool).', which does not know '.(count($unknown) > 1 ? 'these arguments' : 'this argument')
				.' and ignored '.(count($unknown) > 1 ? 'them' : 'it').'. Either the description lets an agent guess, or it wanted something the tool cannot do.',
			'key'  => $call->tool.'|'.implode(',', $unknown),
			'once' => true,
		));
	}

}
