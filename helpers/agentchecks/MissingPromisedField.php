<?php
defined('CB_VALID_ENTRY') or die();

/**
 * An answer that lacks what an agent needs from it, or carries an empty value where content belongs:
 * a question without `selectionFormat` (the agent has to guess what to send), a product without a
 * description or an address, an empty SKU or title, a description that stops mid-sentence, a
 * configurable product priced 0.00 with nothing saying the price comes from the configuration.
 *
 * Some of these are the catalogue's (a product nobody described), some the tools' (a field the
 * answer should carry) - the finding names the record, the review sorts out whose it is.
 */
class ConfigboxAgentCheckMissingPromisedField extends ConfigboxAgentCheck {

	const PRODUCT_TOOLS = array('cbx_shop_search_products', 'cbx_shop_list_products', 'cbx_shop_get_product');

	public function getKind() {
		return ConfigboxAgentCheckHelper::KIND_CONTRACT;
	}

	public function getSeverity() {
		return ConfigboxAgentCheckHelper::SEVERITY_LOW;
	}

	public function getTitle() {
		return 'An answer lacks a field an agent needs, or carries an empty one';
	}

	public function check(ConfigboxAgentCheckContext $call) {

		if (!$call->isOk() || !$call->result) {
			return array();
		}

		$findings = array();

		// --- Questions: how to answer each must be said ---------------------------------------------
		$questions = array();

		if (isset($call->result['pages']) && is_array($call->result['pages'])) {
			foreach ($call->result['pages'] as $page) {
				if (is_array($page) && isset($page['questions']) && is_array($page['questions'])) {
					$questions = array_merge($questions, $page['questions']);
				}
			}
		}

		$without = array();
		$untitled = array();

		foreach ($questions as $question) {

			if (!is_array($question) || !isset($question['id'])) {
				continue;
			}

			if (!isset($question['selectionFormat']) || trim((string) $question['selectionFormat']) === '') {
				$without[] = '"'.(isset($question['title']) ? $question['title'] : '').'" ('.(int) $question['id'].')';
			}

			foreach ((isset($question['answers']) && is_array($question['answers'])) ? $question['answers'] : array() as $answer) {
				if (is_array($answer) && isset($answer['id']) && (!isset($answer['title']) || trim((string) $answer['title']) === '')) {
					$untitled[] = (int) $answer['id'].' of "'.(isset($question['title']) ? $question['title'] : '').'"';
				}
			}
		}

		if ($without) {
			$findings[] = array(
				'severity'    => ConfigboxAgentCheckHelper::SEVERITY_MEDIUM,
				'description' => self::shortName($call->tool).' answered '.count($without).' question(s) without `selectionFormat`, so the agent has to guess what to send: '.self::some($without).'.',
				'key'  => $call->tool.'|format|'.$without[0],
				'once' => true,
			);
		}

		if ($untitled) {
			$findings[] = array(
				'description' => self::shortName($call->tool).' answered '.count($untitled).' answer(s) without a title - the agent cannot tell its person what they are: '.self::some($untitled).'.',
				'key'  => $call->tool.'|untitled|'.$untitled[0],
				'once' => true,
			);
		}

		// --- Products -------------------------------------------------------------------------------
		if (in_array($call->tool, self::PRODUCT_TOOLS, true)) {

			$products = array();

			if (isset($call->result['products']) && is_array($call->result['products'])) {
				$products = $call->result['products'];
			}
			elseif (isset($call->result['product']) && is_array($call->result['product'])) {
				$products = array($call->result['product']);
			}

			// One finding per kind of gap, naming every product that has it: a catalogue of twenty
			// products without a description is one thing to fix, not twenty.
			$gaps = array();

			foreach ($products as $product) {

				if (!is_array($product) || !isset($product['id'])) {
					continue;
				}

				$name = '"'.(isset($product['title']) ? $product['title'] : '').'" ('.(int) $product['id'].')';

				if (!isset($product['title']) || trim((string) $product['title']) === '') {
					$gaps['have no title'][(int) $product['id']] = $name;
				}

				if (isset($product['sku']) && trim((string) $product['sku']) === '') {
					$gaps['have an empty SKU'][(int) $product['id']] = $name;
				}

				if (!isset($product['description']) || trim((string) $product['description']) === '') {
					$gaps['have no description'][(int) $product['id']] = $name;
				}
				elseif (self::stopsMidSentence((string) $product['description'])) {
					$gaps['have a description that stops mid-sentence'][(int) $product['id']] = $name;
				}

				if (!isset($product['url']) || trim((string) $product['url']) === '') {
					$gaps['have no address (`url`) the agent could give its person'][(int) $product['id']] = $name;
				}

				// A product priced by its configuration says so (priceDependsOnConfiguration, no figure
				// in basePrice, fromPrice where its starting configuration costs something). A plain
				// 0.00 without that reads as "free".
				if (!empty($product['isConfigurable']) && isset($product['basePrice']['net']) && is_numeric($product['basePrice']['net']) && (float) $product['basePrice']['net'] == 0.0
					&& empty($product['priceDependsOnConfiguration']) && empty($product['priceNote'])) {
					$gaps['are priced 0.00 with nothing saying that the price comes from the configuration'][(int) $product['id']] = $name;
				}
			}

			foreach ($gaps as $gap => $names) {

				$ids = array_keys($names);
				sort($ids);

				$shown = array_slice(array_values($names), 0, 8);
				$more = count($names) - count($shown);

				$findings[] = array(
					'description' => ((count($names) === 1)
						? 'Product '.$shown[0].' in the answer of '.self::shortName($call->tool).' '.preg_replace('/^(have|are)\b/', (strpos($gap, 'are') === 0) ? 'is' : 'has', $gap).'.'
						: count($names).' products in the answer of '.self::shortName($call->tool).' '.$gap.': '.implode(', ', $shown).(($more > 0) ? ' and '.$more.' more' : '').'.'),
					'key'  => 'product|'.$gap.'|'.implode(',', array_slice($ids, 0, 40)),
					'once' => true,
				);
			}
		}

		return $findings;
	}

	/**
	 * @param string $text
	 * @return bool Whether a text that otherwise uses full stops ends without one, on a letter.
	 */
	protected static function stopsMidSentence($text) {

		$text = trim($text);

		if (mb_strlen($text) < 40 || !preg_match('/[.!?]\s/u', $text)) {
			return false;
		}

		return (bool) preg_match('/[\p{L}\p{N},;:\-]$/u', $text);
	}

	protected static function some(array $items) {
		return implode(', ', array_slice($items, 0, 5)).(count($items) > 5 ? ' and '.(count($items) - 5).' more' : '');
	}

}
