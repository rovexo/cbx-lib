<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A change that went into a cart which had already become a quote or an order.
 *
 * The lines of such a cart are a document; the customer's current cart is another one. A change that
 * still lands there is done as far as the agent can tell, shows nowhere it looks, and is part of
 * nothing the customer gets.
 */
class ConfigboxAgentCheckClosedCartWrite extends ConfigboxAgentCheck {

	public function getKind() {
		return ConfigboxAgentCheckHelper::KIND_STATE;
	}

	public function getSeverity() {
		return ConfigboxAgentCheckHelper::SEVERITY_HIGH;
	}

	public function getTitle() {
		return 'A change went into a cart that had already become a quote or an order';
	}

	public function check(ConfigboxAgentCheckContext $call) {

		if (!$call->isOk() || !in_array($call->tool, self::WRITE_TOOLS, true)) {
			return array();
		}

		$cartIds = array();

		if (!empty($call->args['cart_id'])) {
			$cartIds[] = (int) $call->args['cart_id'];
		}

		if (!empty($call->result['cartId'])) {
			$cartIds[] = (int) $call->result['cartId'];
		}

		// A copy may be taken OF a closed cart's line; what counts is where the copy went.
		$sourcePositionId = ($call->tool === 'cbx_shop_copy_cart_line') ? 0 : (isset($call->args['cart_position_id']) ? $call->args['cart_position_id'] : 0);

		foreach (array($sourcePositionId, isset($call->result['cartPositionId']) ? $call->result['cartPositionId'] : 0) as $positionId) {
			if ((int) $positionId) {
				$cartIds[] = $call->getCartIdOfPosition((int) $positionId);
			}
		}

		$findings = array();

		foreach (array_unique(array_filter($cartIds)) as $cartId) {

			// The call that turns a cart into a quote is not a call that wrote into a closed one.
			if ($call->wasClosedByThisCall($cartId)) {
				continue;
			}

			$closure = $call->getCartClosure($cartId);

			if (!$closure) {
				continue;
			}

			$document = $closure['type'].' '.$closure['number'];

			$made = $call->findLast(function($entry) use ($closure) {
				return $entry['outcome'] === 'ok' && isset($entry['answer'][$closure['type'].'Id']) && (int) $entry['answer'][$closure['type'].'Id'] === (int) $closure['id'];
			});

			$current = $call->getCurrentCartId();

			$text = self::shortName($call->tool).' changed cart '.$cartId.', which had already become '.$document
				.($made ? ' in step '.$made['step'] : '').'. The store answered as if nothing was unusual.';

			if ($current && $current !== (int) $cartId) {
				$text .= ' The customer\'s current cart is '.$current.', so the change shows in no cart the agent looks at and is not part of the '.$closure['type'].' either.';
			}

			if (in_array($call->tool, array('cbx_shop_edit_cart_line', 'cbx_shop_remove_cart_line', 'cbx_shop_set_cart_quantity'), true)) {
				$text .= ' The tool\'s description promises a refusal for a cart that is no longer editable.';
			}

			// One cause, one finding: every further change to the same closed cart joins it.
			$findings[] = array('description' => $text, 'step' => $made ? $made['step'] : 0, 'key' => 'cart|'.$cartId, 'once' => true);
		}

		return $findings;
	}

}
