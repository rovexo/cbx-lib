<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A long session that reached neither the cart nor a quote.
 *
 * Forty calls are more than any product here takes to configure; an agent that is still not there
 * is looking for something it does not find.
 */
class ConfigboxAgentCheckLongSessionNoCart extends ConfigboxAgentCheck {

	const CALLS = 40;

	public function getKind() {
		return ConfigboxAgentCheckHelper::KIND_FLOW;
	}

	public function getSeverity() {
		return ConfigboxAgentCheckHelper::SEVERITY_LOW;
	}

	public function getTitle() {
		return 'A long session that reached neither the cart nor a quote';
	}

	public function check(ConfigboxAgentCheckContext $call) {

		if ($call->getCallCount() !== self::CALLS || $call->hasReachedCart()) {
			return array();
		}

		$committed = $call->findLast(function($entry) {
			return $entry['outcome'] === 'ok' && in_array($entry['tool'], array('cbx_shop_add_to_cart', 'cbx_shop_request_quote', 'cbx_shop_place_order', 'cbx_shop_accept_quote', 'cbx_shop_add_to_quote'), true);
		});

		if ($committed) {
			return array();
		}

		return array(array(
			'description' => 'The agent has made '.self::CALLS.' calls and put nothing into the cart or a quote.',
			'key'  => 'long',
			'once' => true,
		));
	}

}
