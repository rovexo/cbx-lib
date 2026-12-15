<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The cart the store shows does not hold the line the agent added last.
 *
 * Between the add and this look at the cart, the agent removed nothing, reopened nothing and asked
 * for no quote or order - so the line it was told is in the cart should be in it.
 */
class ConfigboxAgentCheckAddedLineMissing extends ConfigboxAgentCheck {

	public function getKind() {
		return ConfigboxAgentCheckHelper::KIND_STATE;
	}

	public function getSeverity() {
		return ConfigboxAgentCheckHelper::SEVERITY_HIGH;
	}

	public function getTitle() {
		return 'The cart does not show the line the agent added last';
	}

	public function check(ConfigboxAgentCheckContext $call) {

		if (!$call->isOk() || $call->tool !== 'cbx_shop_get_cart' || !empty($call->args['cart_id']) || !isset($call->result['positions']) || !is_array($call->result['positions'])) {
			return array();
		}

		// What may have moved or removed a line since: anything but reads and selections.
		$moving = array('cbx_shop_add_to_cart', 'cbx_shop_remove_cart_line', 'cbx_shop_edit_cart_line', 'cbx_shop_request_quote', 'cbx_shop_place_order', 'cbx_shop_accept_quote', 'cbx_shop_revise_quote', 'cbx_shop_add_to_quote');

		$last = $call->findLast(function($entry) use ($moving) {
			return $entry['outcome'] === 'ok' && in_array($entry['tool'], $moving, true);
		});

		if (!$last || $last['tool'] !== 'cbx_shop_add_to_cart') {
			return array();
		}

		$positionId = isset($last['args']['cart_position_id']) ? (int) $last['args']['cart_position_id'] : (isset($last['answer']['cartPositionId']) ? (int) $last['answer']['cartPositionId'] : 0);

		if (!$positionId) {
			return array();
		}

		foreach ($call->result['positions'] as $position) {
			if (is_array($position) && isset($position['cartPositionId']) && (int) $position['cartPositionId'] === $positionId) {
				return array();
			}
		}

		$shown = isset($call->result['cartId']) ? (int) $call->result['cartId'] : 0;
		$addedTo = isset($last['answer']['cartId']) ? (int) $last['answer']['cartId'] : 0;

		$text = 'get_cart shows cart '.$shown.' with '.count($call->result['positions']).' line(s), and line '.$positionId.' is not among them - although add_to_cart answered in step '.$last['step']
			.' that it is in the cart'.($addedTo ? ' (cart '.$addedTo.')' : '').', and the agent removed nothing since.';

		if ($addedTo && $shown && $addedTo !== $shown) {
			$text .= ' The line went into another cart than the one the store shows.';
		}

		return array(array('description' => $text, 'step' => $last['step'], 'key' => $positionId.'|'.$shown, 'once' => true));
	}

}
