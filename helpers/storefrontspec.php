<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxStorefrontSpecHelper — a specification in, a configuration out.
 *
 * The single-step tools (set one answer, read the state) suit a conversation. A buying agent
 * usually holds something else: a finished specification - from a tender, a drawing, last year's
 * order, a part code somebody typed. These tools take it whole and say, answer by answer, what
 * became of it:
 *
 *   cbx_shop_apply_selections        several answers at once, each reported accepted / refused (and
 *                                    why) / changed later by another answer
 *   cbx_shop_configure_from_code     a configuration code from an earlier quote or order becomes a
 *                                    configuration again
 *   cbx_shop_compare_configurations  two to five configurations side by side, differences marked
 *   cbx_shop_reorder                 an earlier order back into the cart, at today's prices
 *
 * All four are COMPOSED from the single-step tools through ConfigboxStorefrontMcpHelper::run(), on
 * purpose: every answer still goes through the same rules, the same price gate and the same activity
 * log as if the agent had made the calls one by one. Nothing here writes a selection by itself.
 *
 * @see ConfigboxStorefrontMcpHelper
 */
class ConfigboxStorefrontSpecHelper {

	const MAX_SELECTIONS = 200;
	const MAX_COMPARED = 5;

	/**
	 * @param array $positionArg The shared cart_position_id argument schema.
	 * @return array[] name => tool (summary, scope, annotations, schema, composed)
	 */
	public static function getTools(array $positionArg) {

		$write = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_WRITE);

		$selectionsArg = array(
			'type'        => 'array',
			'minItems'    => 1,
			'maxItems'    => self::MAX_SELECTIONS,
			'description' => 'The answers, in the order they should be applied - earlier answers decide what later questions offer, so put the ones others depend on first (cbx_shop_get_product lists the questions in that order).',
			'items'       => array(
				'type'       => 'object',
				'properties' => array(
					'question_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'The question to answer, as cbx_shop_get_product lists it.'),
					'selection'   => array('type' => 'string', 'description' => 'What the question\'s `selectionFormat` asks for: an answer id for a choice question, the literal value for a text/number question, {"url": "https://..."} for a file upload question. Empty to clear.'),
				),
				'required'   => array('question_id', 'selection'),
			),
		);

		return array(

			'cbx_shop_apply_selections' => array(
				'summary'     => 'Apply a whole specification to a configuration in one call. Every answer is reported on its own: "accepted", "refused" with the store\'s reason, or "changed_later" when a later answer made the store replace or clear it. otherChanges lists questions you did not name whose answer moved as a consequence. Nothing is rolled back - what was accepted stays - so read the report, fix what was refused and call again with just those. Ends with what is still open and the price. Requires a customer-bound token.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
				'composed'    => true,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'cart_position_id' => $positionArg,
						'selections'       => $selectionsArg,
						'stop_on_refusal'  => array('type' => 'boolean', 'description' => 'Stop at the first refused answer and report the rest as "skipped". Default false: go on and report everything.'),
					),
					'required'   => array('cart_position_id', 'selections'),
				),
			),

			'cbx_shop_configure_from_code' => array(
				'summary'     => 'Turn a configuration code back into a configuration. The code is the one printed on this customer\'s (or their company\'s) earlier quotes and orders and returned as configurationCode on their lines. Starts a fresh configuration of that product, applies the answers it had then, and reports per answer like cbx_shop_apply_selections - a product changes over time, so an answer from then may be refused now. A code that is on none of their documents is not found: codes are not guessable keys to other customers\' configurations. Requires a customer-bound token.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false),
				'composed'    => true,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'configuration_code' => array('type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'The code, exactly as printed.'),
					),
					'required'   => array('configuration_code'),
				),
			),

			'cbx_shop_compare_configurations' => array(
				'summary'     => 'Put two to five configurations side by side: one row per question with each configuration\'s answer and whether they differ, plus each one\'s price, completeness and configuration code. The configurations may be of different products - a question one of them does not have shows as null there. Changes nothing. Requires a customer-bound token.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
				'composed'    => true,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'cart_position_ids' => array('type' => 'array', 'minItems' => 2, 'maxItems' => self::MAX_COMPARED, 'items' => array('type' => 'integer', 'minimum' => 1), 'description' => 'The configurations to compare.'),
						'only_differences'  => array('type' => 'boolean', 'description' => 'Leave out the questions every configuration answered the same. Default false.'),
					),
					'required'   => array('cart_position_ids'),
				),
			),

			'cbx_shop_reorder' => array(
				'summary'     => 'Put an earlier order back into the cart: every line is configured again with the answers it had and added with its quantity. Prices are TODAY\'s - each line reports what it cost then and what it costs now - and an answer the product no longer accepts is reported, with that line left out of the cart for you to finish (its cartPositionId is returned). Nothing is ordered: continue with cbx_shop_request_quote or cbx_shop_place_order. Requires a customer-bound token.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false),
				'composed'    => true,
				'commerceData' => true,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'order_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'The order to repeat, from cbx_shop_list_orders.'),
					),
					'required'   => array('order_id'),
				),
			),

			'cbx_shop_amend_quote' => array(
				'summary'     => 'AMEND a quote the store RETURNED FOR CHANGES (status "returned"; the store\'s reason is in `storeMessage` of cbx_shop_get_quote). Its lines are put into the cart, each configured again with the answers it had and with its quantity, and the cart is marked as amending that quote: change what the store asked for (cbx_shop_edit_cart_line, cbx_shop_set_selection, cbx_shop_add_to_cart, cbx_shop_set_cart_quantity, cbx_shop_remove_cart_line), then cbx_shop_request_quote sends THE SAME quote to the store again - same number, the next revision, prices asked for again. EVERYTHING in the cart goes into the amended quote, so look at cbx_shop_get_cart first and remove what does not belong. Refused for a quote in any other status: a quote the store declined for good starts over with cbx_shop_revise_quote. Requires a customer-bound token.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false),
				'composed'    => true,
				'commerceData' => true,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'quote_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'The returned quote, from cbx_shop_list_quotes (status "returned").'),
					),
					'required'   => array('quote_id'),
				),
			),

			'cbx_shop_revise_quote' => array(
				'summary'     => 'The way to CHANGE a quote: a quote is frozen, so its lines are put back into the cart - each configured again with the answers it had, and added with its quantity - where you change them (cbx_shop_edit_cart_line, cbx_shop_set_selection, cbx_shop_add_to_cart; cbx_shop_set_cart_quantity; cbx_shop_remove_cart_line; or add further products) and then ask for a new quote with cbx_shop_request_quote. The old quote stays as it is and stays valid; tell the customer which of the two counts. Prices are TODAY\'s. An answer the product no longer accepts is reported, with that line left out of the cart for you to finish (its cartPositionId is returned). What is in the cart already stays there - look at cbx_shop_get_cart first. Requires a customer-bound token.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false),
				'composed'    => true,
				'commerceData' => true,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'quote_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'The quote to change, from cbx_shop_list_quotes.'),
					),
					'required'   => array('quote_id'),
				),
			),
		);
	}

	/**
	 * @param string $name
	 * @param array  $args
	 * @param int    $cbUserId The customer the connection acts as.
	 * @return array
	 * @throws Exception
	 */
	public static function run($name, array $args, $cbUserId) {

		switch ($name) {

			case 'cbx_shop_apply_selections':
				return self::applySelections(
					isset($args['cart_position_id']) ? (int) $args['cart_position_id'] : 0,
					(isset($args['selections']) && is_array($args['selections'])) ? $args['selections'] : array(),
					!empty($args['stop_on_refusal'])
				);

			case 'cbx_shop_configure_from_code':
				return self::configureFromCode(isset($args['configuration_code']) ? trim((string) $args['configuration_code']) : '', (int) $cbUserId);

			case 'cbx_shop_compare_configurations':
				return self::compare(
					(isset($args['cart_position_ids']) && is_array($args['cart_position_ids'])) ? $args['cart_position_ids'] : array(),
					!empty($args['only_differences'])
				);

			case 'cbx_shop_reorder':

				// Not where the host platform runs checkout: there is no ConfigBox order to repeat.
				$withheld = ConfigboxStorefrontCommerceHelper::getHostWithheldTools();

				if (isset($withheld[$name])) {
					throw new Exception('"'.$name.'" is not available: '.$withheld[$name]);
				}

				return self::reorder(isset($args['order_id']) ? (int) $args['order_id'] : 0, (int) $cbUserId);

			case 'cbx_shop_revise_quote':

				$withheld = ConfigboxStorefrontCommerceHelper::getHostWithheldTools();

				if (isset($withheld[$name]) || isset($withheld['cbx_shop_request_quote'])) {
					throw new Exception('"'.$name.'" is not available: '.(isset($withheld[$name]) ? $withheld[$name] : $withheld['cbx_shop_request_quote']));
				}

				return self::reviseQuote(isset($args['quote_id']) ? (int) $args['quote_id'] : 0, (int) $cbUserId);

			case 'cbx_shop_amend_quote':

				$withheld = ConfigboxStorefrontCommerceHelper::getHostWithheldTools();

				if (isset($withheld['cbx_shop_request_quote'])) {
					throw new Exception('"'.$name.'" is not available: '.$withheld['cbx_shop_request_quote']);
				}

				return self::amendQuote(isset($args['quote_id']) ? (int) $args['quote_id'] : 0, (int) $cbUserId);
		}

		throw new Exception('Unknown tool "'.$name.'".');
	}

	// ================================================================================================
	// apply_selections
	// ================================================================================================

	/**
	 * @param int   $positionId
	 * @param array $selections  [{question_id, selection}]
	 * @param bool  $stopOnRefusal
	 * @return array
	 * @throws Exception
	 */
	public static function applySelections($positionId, array $selections, $stopOnRefusal = false) {

		if ($positionId < 1) {
			throw new Exception('"cbx_shop_apply_selections" needs a cart_position_id.');
		}

		if (!$selections) {
			throw new Exception('"cbx_shop_apply_selections" needs at least one selection.');
		}

		if (count($selections) > self::MAX_SELECTIONS) {
			throw new Exception('That is more than '.self::MAX_SELECTIONS.' selections in one call. Send them in several.');
		}

		// Where things stood, so that what moved without being asked can be told apart.
		$before = self::selectionMap(self::readConfiguration($positionId));

		$results = array();
		$asked = array();
		$stopped = false;

		foreach ($selections as $index => $entry) {

			$questionId = (is_array($entry) && isset($entry['question_id'])) ? (int) $entry['question_id'] : 0;
			// {"url": "https://…"} for a file upload question may arrive as an object.
			$value = (is_array($entry) && array_key_exists('selection', $entry) && $entry['selection'] !== null) ? (is_array($entry['selection']) ? json_encode($entry['selection'], JSON_UNESCAPED_SLASHES) : (string) $entry['selection']) : '';

			$report = array('questionId' => $questionId, 'requested' => $value);

			if ($questionId < 1) {
				$report['outcome'] = 'refused';
				$report['reason'] = 'Entry '.($index + 1).' names no question_id.';
				$results[] = $report;
				continue;
			}

			if ($stopped) {
				$report['outcome'] = 'skipped';
				$report['reason'] = 'Not tried: an earlier answer was refused and stop_on_refusal is set.';
				$results[] = $report;
				continue;
			}

			try {

				// `confirmed`: a batch is the caller saying "do this"; what the store changes as a
				// consequence is reported below instead of asked about one answer at a time.
				ConfigboxStorefrontMcpHelper::run('cbx_shop_set_selection', array(
					'cart_position_id' => $positionId,
					'question_id'      => $questionId,
					'selection'        => $value,
					'confirmed'        => true,
				));

				$report['outcome'] = 'accepted';
				$asked[$questionId] = $value;

			}
			catch (Exception $e) {

				$report['outcome'] = 'refused';
				$report['reason'] = $e->getMessage();

				if ($stopOnRefusal) {
					$stopped = true;
				}
			}

			$results[] = $report;
		}

		$after = self::readConfiguration($positionId);
		$now = self::selectionMap($after);

		// An answer that went in and is no longer what was asked for: a later answer replaced it.
		foreach ($results as $index => $report) {

			if ($report['outcome'] !== 'accepted') {
				continue;
			}

			$questionId = $report['questionId'];

			// Only the LAST word on a question counts when it was named twice.
			if ($asked[$questionId] !== $report['requested']) {
				continue;
			}

			$current = isset($now[$questionId]) ? $now[$questionId]['selection'] : '';

			if (!self::sameSelection($current, $report['requested'])) {
				$results[$index]['outcome'] = 'changed_later';
				$results[$index]['current'] = $current;
				$results[$index]['currentText'] = isset($now[$questionId]) ? $now[$questionId]['text'] : '';
				$results[$index]['reason'] = ($current === '')
					? 'Accepted at first, then cleared by the store when another answer made it impossible.'
					: 'Accepted at first, then replaced by the store when another answer made it impossible.';
			}
			elseif (isset($now[$questionId])) {
				$results[$index]['text'] = $now[$questionId]['text'];
			}
		}

		// What moved although nobody asked: defaults the store set, answers it cleared.
		$otherChanges = array();

		foreach (array_unique(array_merge(array_keys($before), array_keys($now))) as $questionId) {

			if (isset($asked[$questionId])) {
				continue;
			}

			$was = isset($before[$questionId]) ? $before[$questionId]['selection'] : '';
			$is = isset($now[$questionId]) ? $now[$questionId]['selection'] : '';

			if (self::sameSelection($was, $is)) {
				continue;
			}

			$source = isset($now[$questionId]) ? $now[$questionId] : $before[$questionId];

			$otherChanges[] = array(
				'questionId'    => (int) $questionId,
				'questionTitle' => $source['title'],
				'before'        => $was,
				'beforeText'    => isset($before[$questionId]) ? $before[$questionId]['text'] : '',
				'after'         => $is,
				'afterText'     => isset($now[$questionId]) ? $now[$questionId]['text'] : '',
			);
		}

		$counts = array('accepted' => 0, 'refused' => 0, 'changed_later' => 0, 'skipped' => 0);
		foreach ($results as $report) {
			$counts[$report['outcome']]++;
		}

		$out = array(
			'cartPositionId' => (int) $positionId,
			'allAccepted'    => ($counts['refused'] === 0 && $counts['changed_later'] === 0 && $counts['skipped'] === 0),
			'counts'         => $counts,
			'results'        => $results,
			'otherChanges'   => $otherChanges,
			'complete'       => !empty($after['complete']),
			'openQuestions'  => isset($after['openQuestions']) ? $after['openQuestions'] : array(),
		);

		if (isset($after['price'])) {
			$out['price'] = $after['price'];
		}

		$code = self::codeFor($after);
		if ($code !== null) {
			$out['configurationCode'] = $code;
		}

		$out['next'] = $out['allAccepted']
			? ($out['complete'] ? 'Everything was taken and nothing is open: cbx_shop_add_to_cart.' : 'Everything was taken; answer the open questions next.')
			: 'Some answers did not stay as asked. Read each reason - cbx_shop_explain_question says why an option is unavailable - then send only the corrected ones.';

		return $out;
	}

	// ================================================================================================
	// configure_from_code
	// ================================================================================================

	/**
	 * @param string $code
	 * @param int    $cbUserId
	 * @return array
	 * @throws Exception
	 */
	public static function configureFromCode($code, $cbUserId) {

		if ($code === '') {
			throw new Exception('"cbx_shop_configure_from_code" needs a configuration_code.');
		}

		$partyId = self::partyId($cbUserId, 'cbx_shop_configure_from_code');

		$db = KenedoPlatform::getDb();

		// The newest document of theirs carrying the code wins; an order before a quote on a tie,
		// because an order is what was actually built.
		$found = null;

		foreach (array(
			array('#__cbx_order_line', '#__cbx_order', 'order_id', '#__cbx_order_line_config', 'order', 'order_number'),
			array('#__cbx_quote_line', '#__cbx_quote', 'quote_id', '#__cbx_quote_line_config', 'quote', 'quote_number'),
		) as $source) {

			$db->setPreparedQuery("SELECT l.`id`, l.`product_id`, d.`id` AS `document_id`, d.`".$source[5]."` AS `document_number`, d.`created_at`
				FROM `".$source[0]."` AS l
				JOIN `".$source[1]."` AS d ON d.`id` = l.`".$source[2]."`
				WHERE l.`configuration_code` = :code AND ".Commerce2QuoteService::visibilityCondition($partyId, 'd.', $source[4])."
				ORDER BY d.`created_at` DESC, l.`id` DESC
				LIMIT 1", array('code' => $code));
			$row = $db->loadObject();

			if ($row && ($found === null || strcmp((string) $row->created_at, (string) $found['row']->created_at) > 0)) {
				$found = array('row' => $row, 'configTable' => $source[3], 'kind' => $source[4]);
			}
		}

		if ($found === null) {
			throw new Exception('The configuration code "'.$code.'" is on none of this customer\'s quotes or orders. Codes are taken from their own documents (configurationCode on a line); check the spelling, or configure the product with cbx_shop_start_configuration.');
		}

		$out = self::rebuildLine((int) $found['row']->product_id, (int) $found['row']->id, $found['configTable']);

		$out['source'] = array(
			'kind'   => $found['kind'],
			'id'     => (int) $found['row']->document_id,
			'number' => (string) $found['row']->document_number,
			'date'   => $found['row']->created_at,
		);
		$out['requestedCode'] = $code;
		$out['sameCode'] = (isset($out['configurationCode']) && $out['configurationCode'] === $code);

		if (!$out['sameCode']) {
			$out['note'] = 'The configuration that came out does not carry the same code as the one asked for: the product has changed since, or an answer was refused. Check results before relying on it.';
		}

		return $out;
	}

	/**
	 * Starts a configuration of a product and applies the answers a frozen document line had.
	 *
	 * @param int    $productId
	 * @param int    $lineId
	 * @param string $configTable
	 * @return array The applySelections() report.
	 * @throws Exception
	 */
	protected static function rebuildLine($productId, $lineId, $configTable) {

		if ($productId < 1 || !ConfigboxCacheHelper::getProduct($productId)) {
			throw new Exception('The product of that line is no longer in the catalogue, so it cannot be configured again.');
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `question_id`, `value` FROM `".$configTable."` WHERE `line_id` = ".(int) $lineId." AND `question_id` IS NOT NULL ORDER BY `ordering`, `id`");
		$rows = $db->loadObjectList();

		$started = ConfigboxStorefrontMcpHelper::run('cbx_shop_start_configuration', array('product_id' => $productId));

		if (empty($started['cartPositionId'])) {
			throw new Exception('The store could not start a configuration of product '.$productId.'.');
		}

		$positionId = (int) $started['cartPositionId'];

		$selections = array();
		foreach ($rows ? $rows : array() as $row) {
			$selections[] = array('question_id' => (int) $row->question_id, 'selection' => (string) $row->value);
		}

		if (!$selections) {
			// A product without questions, or a line frozen without any: the defaults are the configuration.
			$state = self::readConfiguration($positionId);

			$out = array(
				'cartPositionId' => $positionId,
				'allAccepted'    => true,
				'counts'         => array('accepted' => 0, 'refused' => 0, 'changed_later' => 0, 'skipped' => 0),
				'results'        => array(),
				'otherChanges'   => array(),
				'complete'       => !empty($state['complete']),
				'openQuestions'  => isset($state['openQuestions']) ? $state['openQuestions'] : array(),
			);

			if (isset($state['price'])) {
				$out['price'] = $state['price'];
			}

			return $out;
		}

		$out = self::applySelections($positionId, $selections, false);

		// The store's defaults for questions the old line never answered are not "changes" the caller
		// needs to chase - starting the configuration set them, before any answer went in.
		$out['productId'] = (int) $productId;

		// The same configuration keeps its code
		$db->setQuery("SELECT * FROM `".substr($configTable, 0, -strlen('_config'))."` WHERE `id` = ".(int) $lineId);
		$line = $db->loadObject();
		$code = $line ? ConfigboxConfigurationCodes::takeOverFromLine($positionId, $line, array_column($selections, 'selection', 'question_id')) : '';
		if ($code !== '') {
			$out['configurationCode'] = $code;
		}

		return $out;
	}

	// ================================================================================================
	// compare_configurations
	// ================================================================================================

	/**
	 * @param array $positionIds
	 * @param bool  $onlyDifferences
	 * @return array
	 * @throws Exception
	 */
	public static function compare(array $positionIds, $onlyDifferences = false) {

		$positionIds = array_values(array_unique(array_filter(array_map('intval', $positionIds))));

		if (count($positionIds) < 2) {
			throw new Exception('"cbx_shop_compare_configurations" needs at least two different cart_position_ids.');
		}

		if (count($positionIds) > self::MAX_COMPARED) {
			throw new Exception('At most '.self::MAX_COMPARED.' configurations can be compared at once.');
		}

		$configurations = array();
		$maps = array();
		$titles = array();
		$order = array();

		foreach ($positionIds as $positionId) {

			$state = self::readConfiguration($positionId);
			$map = self::selectionMap($state);
			$maps[$positionId] = $map;

			foreach ($map as $questionId => $entry) {
				// Keyed by product AND question: two products' questions never share an id, but the
				// product is what a reader needs beside a question that only one of them has.
				if (!isset($titles[$questionId])) {
					$titles[$questionId] = $entry['title'];
					$order[] = $questionId;
				}
			}

			$product = !empty($state['productId']) ? ConfigboxCacheHelper::getProduct((int) $state['productId']) : null;

			$summary = array(
				'cartPositionId' => (int) $positionId,
				'productId'      => isset($state['productId']) ? (int) $state['productId'] : 0,
				'productTitle'   => $product ? (string) $product->title : '',
				'quantity'       => isset($state['quantity']) ? (int) $state['quantity'] : 1,
				'complete'       => !empty($state['complete']),
				'openQuestions'  => isset($state['openQuestions']) ? count($state['openQuestions']) : 0,
			);

			if (isset($state['price'])) {
				$summary['price'] = $state['price'];
			}

			$code = self::codeFor($state);
			if ($code !== null) {
				$summary['configurationCode'] = $code;
			}

			$configurations[] = $summary;
		}

		$rows = array();
		$differing = 0;

		foreach ($order as $questionId) {

			$answers = array();
			$distinct = array();

			foreach ($positionIds as $positionId) {

				if (isset($maps[$positionId][$questionId])) {
					$entry = $maps[$positionId][$questionId];
					$answers[] = array('cartPositionId' => (int) $positionId, 'selection' => $entry['selection'], 'text' => $entry['text']);
					$distinct[$entry['selection']] = true;
				}
				else {
					$answers[] = array('cartPositionId' => (int) $positionId, 'selection' => null, 'text' => null);
					$distinct["\0none"] = true;
				}
			}

			$differs = (count($distinct) > 1);

			if ($differs) {
				$differing++;
			}

			if ($onlyDifferences && !$differs) {
				continue;
			}

			$rows[] = array(
				'questionId'    => (int) $questionId,
				'questionTitle' => $titles[$questionId],
				'differs'       => $differs,
				'answers'       => $answers,
			);
		}

		return array(
			'configurations'     => $configurations,
			'questions'          => $rows,
			'differingQuestions' => $differing,
			'identical'          => ($differing === 0),
		);
	}

	// ================================================================================================
	// reorder
	// ================================================================================================

	/**
	 * @param int $orderId
	 * @param int $cbUserId
	 * @return array
	 * @throws Exception
	 */
	public static function reorder($orderId, $cbUserId) {

		$partyId = self::partyId($cbUserId, 'cbx_shop_reorder');

		$order = KenedoModel::getModel('ConfigboxModelSalesOrder')->getOrderForParty($orderId, $partyId);

		if (!$order) {
			throw new Exception('There is no order with ID '.(int) $orderId.' for this customer. List theirs with cbx_shop_list_orders.');
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_order_line` WHERE `order_id` = ".(int) $orderId." ORDER BY `ordering`, `id`");
		$lines = $db->loadObjectList();

		if (!$lines) {
			throw new Exception('Order '.$order->order_number.' has no lines to repeat.');
		}

		$reports = array();
		$added = 0;

		foreach ($lines as $line) {

			$snapshot = json_decode((string) $line->product_snapshot, true);

			$report = array(
				'orderLineId'  => (int) $line->id,
				'productId'    => (int) $line->product_id,
				'productTitle' => (is_array($snapshot) && isset($snapshot['title'])) ? (string) $snapshot['title'] : '',
				'quantity'     => (int) $line->quantity,
				'unitPriceNetThen' => Commerce2QuoteService::decimal($line->unit_price_net),
			);

			try {

				$built = self::rebuildLine((int) $line->product_id, (int) $line->id, '#__cbx_order_line_config');

				$report['cartPositionId'] = $built['cartPositionId'];
				$report['selections'] = array('counts' => $built['counts'], 'problems' => array_values(array_filter($built['results'], function($result) {
					return $result['outcome'] !== 'accepted';
				})));

				if (isset($built['price']['perItem']['net'])) {
					$report['unitPriceNetNow'] = $built['price']['perItem']['net'];
					$report['priceChanged'] = ((float) $report['unitPriceNetNow'] !== (float) $report['unitPriceNetThen']);
				}

				if (isset($built['configurationCode'])) {
					$report['configurationCode'] = $built['configurationCode'];
					$report['sameConfiguration'] = ($line->configuration_code !== null) ? ($built['configurationCode'] === (string) $line->configuration_code) : null;
				}

				if (!$built['allAccepted'] || !$built['complete']) {
					$report['inCart'] = false;
					$report['reason'] = !$built['allAccepted']
						? 'Not every answer of the old order is accepted today. Finish this configuration yourself, then cbx_shop_add_to_cart.'
						: 'The product asks for more today than the old order answered. Answer what is open, then cbx_shop_add_to_cart.';
					$report['openQuestions'] = $built['openQuestions'];
				}
				else {

					ConfigboxStorefrontMcpHelper::run('cbx_shop_add_to_cart', array('cart_position_id' => $built['cartPositionId']));

					$report['inCart'] = true;

					if (self::repeatQuantity($built['cartPositionId'], (int) $line->quantity, $report)) {
						$added++;
					}
				}

			}
			catch (Exception $e) {
				$report['inCart'] = false;
				$report['reason'] = $e->getMessage();
			}

			$reports[] = $report;
		}

		$out = array(
			'order'      => array('orderId' => (int) $order->id, 'orderNumber' => (string) $order->order_number, 'date' => $order->created_at),
			'lines'      => $reports,
			'linesAdded' => $added,
			'allAdded'   => ($added === count($reports)),
		);

		try {
			$out['cart'] = ConfigboxStorefrontMcpHelper::run('cbx_shop_get_cart', array());
		}
		catch (Exception $e) {
			// The lines' own reports stand; the cart can be read separately.
		}

		$out['next'] = $out['allAdded']
			? 'Every line is in the cart at today\'s prices. Nothing is ordered yet: cbx_shop_request_quote or cbx_shop_place_order.'
			: 'Some lines are not in the cart as they were - see their reason. Finish them or go on without them; nothing is ordered yet.';

		return $out;
	}

	// ================================================================================================
	// revise_quote
	// ================================================================================================

	/**
	 * Puts the lines of a quote back into the cart, to be changed and quoted again.
	 *
	 * A quote is a frozen document; there is no editing one in place, and an assistant that was asked
	 * "make the shelf on that quote 20 cm wider" had no way to start. This is reorder for a quote.
	 *
	 * @param int        $quoteId
	 * @param int        $cbUserId
	 * @param int[]|null $onlyLineIds Only these lines of the quote (a PunchOut edit names the lines the
	 *                                buyer's system holds); null = all of them
	 * @return array
	 * @throws Exception
	 */
	public static function amendQuote($quoteId, $cbUserId) {

		$partyId = self::partyId($cbUserId, 'cbx_shop_amend_quote');

		$quote = KenedoModel::getModel('ConfigboxModelQuote')->getQuoteForParty($quoteId, $partyId);

		if (!$quote) {
			throw new Exception('There is no quote with ID '.(int) $quoteId.' for this customer. List theirs with cbx_shop_list_quotes.');
		}

		if ($quote->status !== Commerce2QuoteService::DECLINE_RETURN) {
			throw new Exception('Quote '.$quote->quote_number.' is not returned for changes (status: '.$quote->status.'). Only a returned quote can be amended; cbx_shop_revise_quote puts any quote\'s lines into the cart for a new request.');
		}

		// The amendment is exactly the quote's lines (as the page's Amend button, which starts a new
		// cart): whatever already sits in the cart would otherwise go into the next revision.
		$currentCartId = (int) KenedoModel::getModel('ConfigboxModelCart')->getSessionCartId();
		if ($currentCartId) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT COUNT(*) FROM `#__configbox_cart_positions` WHERE `cart_id` = :cart", array('cart' => $currentCartId));
			if ((int) $db->loadResult() > 0) {
				throw new Exception('The cart is not empty. Amending quote '.$quote->quote_number.' puts its lines into an empty cart and sends everything in it as the next revision - empty the cart first (cbx_shop_save_cart keeps it, cbx_shop_remove_cart_line removes a line), then call cbx_shop_amend_quote again.');
			}
		}

		$out = self::reviseQuote($quoteId, $cbUserId);

		// The cart the lines went into now amends the quote (Commerce2QuoteService::amendFromCart()).
		$cartId = (int) KenedoModel::getModel('ConfigboxModelCart')->getSessionCartId();

		if ($cartId) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__configbox_carts` SET `cbx_amends_quote_id` = :quote WHERE `id` = :cart", array('quote' => (int) $quote->id, 'cart' => $cartId));
			$db->query();
		}

		$out['amends'] = array('quoteId' => (int) $quote->id, 'quoteNumber' => (string) $quote->quote_number, 'nextRevision' => max(1, (int) $quote->revision) + 1, 'storeMessage' => ($quote->store_message !== null) ? (string) $quote->store_message : null);
		$out['next'] = 'The cart now AMENDS quote '.$quote->quote_number.'. Change what the store asked for ('.(($quote->store_message !== null) ? 'its message: "'.(string) $quote->store_message.'"' : 'see storeMessage').'), then cbx_shop_request_quote sends quote '.$quote->quote_number.' to the store again as revision '.(max(1, (int) $quote->revision) + 1).' - everything in the cart goes into it.';

		return $out;
	}

	/**
	 * @param int $quoteId
	 * @param int $cbUserId
	 * @return array
	 * @throws Exception
	 */
	public static function reviseQuote($quoteId, $cbUserId, $onlyLineIds = null) {

		$partyId = self::partyId($cbUserId, 'cbx_shop_revise_quote');

		$quote = KenedoModel::getModel('ConfigboxModelQuote')->getQuoteForParty($quoteId, $partyId);

		if (!$quote) {
			throw new Exception('There is no quote with ID '.(int) $quoteId.' for this customer. List theirs with cbx_shop_list_quotes.');
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = ".(int) $quoteId." ORDER BY `ordering`, `id`");
		$lines = $db->loadObjectList();

		if ($lines && $onlyLineIds !== null) {
			$onlyLineIds = array_map('intval', (array) $onlyLineIds);
			$lines = array_values(array_filter($lines, function($line) use ($onlyLineIds) {
				return in_array((int) $line->id, $onlyLineIds, true);
			}));
		}

		if (!$lines) {
			throw new Exception('Quote '.$quote->quote_number.' has no lines to change.');
		}

		// The price gate: a quote that still waits for its prices has none to compare with.
		$released = Commerce2QuoteService::pricesAreReleased($quote);

		$reports = array();
		$added = 0;

		foreach ($lines as $line) {

			$snapshot = json_decode((string) $line->product_snapshot, true);

			$report = array(
				'quoteLineId'  => (int) $line->id,
				'productId'    => (int) $line->product_id,
				'productTitle' => (is_array($snapshot) && isset($snapshot['title'])) ? (string) $snapshot['title'] : '',
				'quantity'     => (int) $line->quantity,
			);

			if ($released) {
				$report['unitPriceNetOnQuote'] = Commerce2QuoteService::decimal($line->unit_price_net);
			}

			try {

				$built = self::rebuildLine((int) $line->product_id, (int) $line->id, '#__cbx_quote_line_config');

				$report['cartPositionId'] = $built['cartPositionId'];
				$report['selections'] = array('counts' => $built['counts'], 'problems' => array_values(array_filter($built['results'], function($result) {
					return $result['outcome'] !== 'accepted';
				})));

				if (isset($built['price']['perItem']['net'])) {
					$report['unitPriceNetNow'] = $built['price']['perItem']['net'];
				}

				if (!$built['allAccepted'] || !$built['complete']) {
					$report['inCart'] = false;
					$report['reason'] = !$built['allAccepted']
						? 'Not every answer of the quote is accepted today. Finish this configuration yourself, then cbx_shop_add_to_cart.'
						: 'The product asks for more today than the quote answered. Answer what is open, then cbx_shop_add_to_cart.';
					$report['openQuestions'] = $built['openQuestions'];
				}
				elseif (($onlyLineIds !== null && ConfigboxCommerce2Settings::hostOwnsCheckout())
					|| isset(ConfigboxStorefrontCommerceHelper::getHostWithheldTools()['cbx_shop_add_to_cart'])) {

					// Where the host shop has the cart (Magento) the cart tools are withheld: the line is a finished
					// position of ConfigBox's cart - for startSession() to put into the host's cart (PunchOut), or for
					// the amended quote's next revision (amend_quote), which is sent from that cart.
					KenedoModel::getModel('ConfigboxModelCartposition')->editPosition($built['cartPositionId'], array('finished' => 1, 'quantity' => max(1, (int) $line->quantity)));
					KenedoModel::getModel('ConfigboxModelCart')->forgetMemoizedData();

					$report['inCart'] = true;
					$added++;
				}
				else {

					ConfigboxStorefrontMcpHelper::run('cbx_shop_add_to_cart', array('cart_position_id' => $built['cartPositionId']));

					$report['inCart'] = true;

					if (self::repeatQuantity($built['cartPositionId'], (int) $line->quantity, $report)) {
						$added++;
					}
				}

			}
			catch (Exception $e) {
				$report['inCart'] = false;
				$report['reason'] = $e->getMessage();
			}

			$reports[] = $report;
		}

		$out = array(
			'quote'      => array('quoteId' => (int) $quote->id, 'quoteNumber' => (string) $quote->quote_number, 'status' => (string) $quote->status, 'date' => $quote->created_at),
			'lines'      => $reports,
			'linesAdded' => $added,
			'allAdded'   => ($added === count($reports)),
		);

		try {
			$out['cart'] = ConfigboxStorefrontMcpHelper::run('cbx_shop_get_cart', array());
		}
		catch (Exception $e) {
			// The lines' own reports stand; the cart can be read separately.
		}

		$out['next'] = ($out['allAdded']
			? 'Every line of quote '.$quote->quote_number.' is in the cart as a configuration you can change:'
			: 'Some lines are not in the cart as they were - see their reason. For the others:')
			.' cbx_shop_edit_cart_line reopens one (then cbx_shop_set_selection, then cbx_shop_add_to_cart again), cbx_shop_set_cart_quantity and cbx_shop_remove_cart_line do what they say.'
			.' When the cart is what the customer wants, cbx_shop_request_quote makes the NEW quote. Quote '.$quote->quote_number.' is unchanged and still stands - say so.';

		return $out;
	}

	// ================================================================================================
	// Shared
	// ================================================================================================

	/**
	 * Gives a line rebuilt from an order or a quote the quantity it had. A quantity the cart takes no longer
	 * (over the product's limit, else ConfigboxCartQuantity::DEFAULT_MAX) leaves the line in the cart with 1,
	 * and the line's report says so.
	 *
	 * @param int   $positionId
	 * @param int   $quantity
	 * @param array $report the line's report; gets the reason
	 * @return bool Whether the line has the quantity
	 */
	protected static function repeatQuantity($positionId, $quantity, array &$report) {

		if ($quantity <= 1) {
			return true;
		}

		try {
			ConfigboxStorefrontMcpHelper::run('cbx_shop_set_cart_quantity', array('cart_position_id' => $positionId, 'quantity' => $quantity));
		}
		catch (Exception $e) {
			$report['reason'] = 'The line is in the cart with quantity 1, not '.$quantity.': '.$e->getMessage();
			return false;
		}

		return true;
	}

	/**
	 * @param int    $cbUserId
	 * @param string $tool
	 * @return int
	 * @throws Exception
	 */
	protected static function partyId($cbUserId, $tool) {

		if (!ConfigboxStorefrontCommerceHelper::isAvailable()) {
			throw new Exception('"'.$tool.'" reads this customer\'s quotes and orders, which this store does not keep in a form an assistant can use.');
		}

		$partyId = ConfigboxCommerce2Party::getPartyIdForCbUser((int) $cbUserId);

		if (!$partyId) {
			throw new Exception('"'.$tool.'" needs a customer with an account in this shop.');
		}

		return (int) $partyId;
	}

	/**
	 * @param int $positionId
	 * @return array cbx_shop_get_configuration's answer
	 * @throws Exception
	 */
	protected static function readConfiguration($positionId) {
		return ConfigboxStorefrontMcpHelper::run('cbx_shop_get_configuration', array('cart_position_id' => (int) $positionId));
	}

	/**
	 * @param array $state
	 * @return array questionId => [selection, text, title]
	 */
	protected static function selectionMap(array $state) {

		$map = array();

		foreach (isset($state['selections']) && is_array($state['selections']) ? $state['selections'] : array() as $selection) {

			if (!isset($selection['questionId'])) {
				continue;
			}

			$map[(int) $selection['questionId']] = array(
				'selection' => isset($selection['selection']) ? (string) $selection['selection'] : '',
				'text'      => isset($selection['outputValue']) ? (string) $selection['outputValue'] : '',
				'title'     => isset($selection['questionTitle']) ? (string) $selection['questionTitle'] : '',
			);
		}

		return $map;
	}

	/**
	 * Whether two stored selections mean the same. Numbers compare as numbers, so "1400" asked and
	 * "1400.00" stored is not reported as the store having changed the answer.
	 *
	 * @param string $a
	 * @param string $b
	 * @return bool
	 */
	protected static function sameSelection($a, $b) {

		$a = trim((string) $a);
		$b = trim((string) $b);

		if ($a === $b) {
			return true;
		}

		// A file asked for by its address is stored as the record of the downloaded file.
		if ($a !== '' && ConfigboxRemoteFileHelper::getDownloadUrl($b) !== null) {
			$record = json_decode($a, true);
			return (is_array($record) && (!empty($record['file']) || !empty($record['path'])));
		}

		return (is_numeric($a) && is_numeric($b) && (float) $a === (float) $b);
	}

	/**
	 * The configuration code of a configuration as it stands (ConfigboxConfigurationCodes::peek()).
	 *
	 * @param array $state cbx_shop_get_configuration's answer
	 * @return string|null NULL when the product has none or it is not made yet.
	 */
	public static function codeFor(array $state) {

		$productId = isset($state['productId']) ? (int) $state['productId'] : 0;

		if ($productId < 1) {
			return null;
		}

		$selections = array();
		foreach (self::selectionMap($state) as $questionId => $entry) {
			$selections[$questionId] = $entry['selection'];
		}

		$code = ConfigboxConfigurationCodes::peek(isset($state['cartPositionId']) ? (int) $state['cartPositionId'] : 0, $productId, $selections, isset($state['quantity']) ? (int) $state['quantity'] : 1);

		return ($code !== '') ? $code : null;
	}

}
