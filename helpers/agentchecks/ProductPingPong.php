<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The agent went back and forth between two products: A, B, A, B.
 *
 * It could not tell them apart from what it was given, or neither did what its person wanted.
 */
class ConfigboxAgentCheckProductPingPong extends ConfigboxAgentCheck {

	const TOOLS = array('cbx_shop_get_product', 'cbx_shop_start_configuration');

	public function getKind() {
		return ConfigboxAgentCheckHelper::KIND_FLOW;
	}

	public function getSeverity() {
		return ConfigboxAgentCheckHelper::SEVERITY_LOW;
	}

	public function getTitle() {
		return 'The agent went back and forth between two products';
	}

	public function check(ConfigboxAgentCheckContext $call) {

		if (!in_array($call->tool, self::TOOLS, true) || empty($call->args['product_id'])) {
			return array();
		}

		// The products it opened, in order, the same one twice in a row counted once.
		$visits = array();

		foreach ($call->getHistory() as $entry) {
			if (in_array($entry['tool'], self::TOOLS, true) && !empty($entry['args']['product_id'])) {
				$productId = (int) $entry['args']['product_id'];
				if (!$visits || $visits[count($visits) - 1]['id'] !== $productId) {
					$visits[] = array('id' => $productId, 'step' => $entry['step']);
				}
			}
		}

		$current = (int) $call->args['product_id'];

		if (!$visits || $visits[count($visits) - 1]['id'] !== $current) {
			$visits[] = array('id' => $current, 'step' => $call->step);
		}

		$n = count($visits);

		if ($n < 4) {
			return array();
		}

		$a = $visits[$n - 4]['id'];
		$b = $visits[$n - 3]['id'];

		if ($a === $b || $visits[$n - 2]['id'] !== $a || $visits[$n - 1]['id'] !== $b) {
			return array();
		}

		return array(array(
			'description' => 'The agent went back and forth between product '.$a.' and product '.$b.' (steps '.$visits[$n - 4]['step'].', '.$visits[$n - 3]['step'].', '.$visits[$n - 2]['step'].' and '.$call->step
				.') - it could not tell from the answers which of the two fits.',
			'step' => $visits[$n - 4]['step'],
			'key'  => min($a, $b).'|'.max($a, $b),
			'once' => true,
		));
	}

}
