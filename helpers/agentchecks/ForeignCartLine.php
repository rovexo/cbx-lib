<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The agent worked on a line of another cart than the customer's current one - an older cart that
 * is still open.
 *
 * (A cart that became a quote or an order is ConfigboxAgentCheckClosedCartWrite's.) The store let it:
 * the line is the customer's. But what the agent changes there shows in no cart it is shown.
 */
class ConfigboxAgentCheckForeignCartLine extends ConfigboxAgentCheck {

	public function getKind() {
		return ConfigboxAgentCheckHelper::KIND_FLOW;
	}

	public function getSeverity() {
		return ConfigboxAgentCheckHelper::SEVERITY_MEDIUM;
	}

	public function getTitle() {
		return 'The agent worked on a line of another cart than the current one';
	}

	public function check(ConfigboxAgentCheckContext $call) {

		if (!$call->isOk() || !in_array($call->tool, self::WRITE_TOOLS, true) || empty($call->args['cart_position_id'])) {
			return array();
		}

		$positionId = (int) $call->args['cart_position_id'];
		$cartId = $call->getCartIdOfPosition($positionId);
		$current = $call->getCurrentCartId();

		if (!$cartId || !$current || $cartId === $current || $call->getCartClosure($cartId) || $call->wasClosedByThisCall($cartId)) {
			return array();
		}

		return array(array(
			'description' => self::shortName($call->tool).' worked on line '.$positionId.' of cart '.$cartId.', but the customer\'s current cart is '.$current.' - get_cart will not show what changed.',
			'key'  => 'cart|'.$cartId,
			'once' => true,
		));
	}

}
