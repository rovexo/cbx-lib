<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The materials list of a configuration: resolving a product's rows against the selections.
 *
 * THE METHOD is the one variant configuration has used for decades - a "super BOM" per product that
 * lists every part the product could ever need, each row with a selection condition and a quantity,
 * and an order's list is that super BOM filtered by the selections with the quantities evaluated.
 * Three principles, each the remedy for a failure the established tools are known for:
 *
 *   - The list stops at parts the ERP knows. Whatever sits below a part is the ERP's.
 *   - Rows are independent: no row reads another row's result, there is no evaluation order.
 *   - Nothing is dropped silently. A lookup with no match, a formula that fails, an obsolete part
 *     each become a visible `problem` on a line, never a missing line.
 *
 * SELECTIONS, NOT A POSITION. The engine evaluates a rule against a selections map
 * (ConfigboxRulesHelper::getEvaluationResult) and a calculation likewise
 * (ConfigboxCalculation::calculate), so this resolver takes the map too. A live cart position, a
 * frozen order line and a saved reference configuration then all go through ONE path.
 *
 * @see docs/internal/specs/com_configbox_bom_proposal.md
 * @see ConfigboxModelBomItems, ConfigboxModelBomGroups
 */
class ConfigboxBomHelper {

	const LOG_CHANNEL = 'custom_bom';

	/**
	 * Length and area units a part can be measured in, as the factor to metres / square metres. A part
	 * whose unit is none of these takes the piece count as its quantity, and the cut dimensions travel
	 * as information.
	 */
	protected static $lengthUnits = array('mm' => 0.001, 'cm' => 0.01, 'm' => 1, 'in' => 0.0254, 'ft' => 0.3048);
	protected static $areaUnits = array('mm2' => 0.000001, 'cm2' => 0.0001, 'm2' => 1, 'in2' => 0.00064516, 'sqin' => 0.00064516, 'ft2' => 0.09290304, 'sqft' => 0.09290304);

	/**
	 * @var string The guide article that walks through a first materials list, relative to docs/admin-guide
	 */
	const GETTING_STARTED_ARTICLE = 'materials/build-your-first-materials-list.md';

	/**
	 * THE BILL OF MATERIALS SWITCH (spec §5): whether the `bom` add-on is in the licence. There is no
	 * store setting - the materials lists are there when the store fills them in - so the licence is
	 * the only condition. Asked by everything that shows, freezes, sends or syncs materials outside
	 * helpers/bom*; while it says no, the data stays as it is and comes back unchanged.
	 *
	 * @return bool
	 */
	public static function isAvailable() {
		return ConfigboxLicense::has(ConfigboxLicense::ADDON_BOM);
	}

	/**
	 * The one-line pointer to the getting-started article, for the top of the materials screens: the
	 * product's Materials list group, and the parts, part sources and kits lists and forms. The
	 * link opens the article in the help drawer (ConfigboxHelpHelper::getArticleLinkHtml).
	 *
	 * @return string HTML
	 */
	public static function getGettingStartedHint() {
		return hsc(KText::_('MATERIALS_HELP_LEAD', 'New to materials lists?')).' '
			.ConfigboxHelpHelper::getArticleLinkHtml(self::GETTING_STARTED_ARTICLE, KText::_('MATERIALS_HELP_LINK', 'Build your first materials list, step by step'));
	}

	/**
	 * How a row may choose its part. The stock kinds, plus whatever a customization adds under
	 * classes/bom_row_kinds/ (later phase).
	 *
	 * @return string[] kind => label
	 */
	public static function getRowKindChoices() {

		$choices = array(
			ConfigboxModelBomItems::KIND_PART    => KText::_('A fixed part'),
			ConfigboxModelBomItems::KIND_CHOICE  => KText::_('Chosen by answer - a grid'),
			ConfigboxModelBomItems::KIND_PATTERN => KText::_('By part number pattern'),
			ConfigboxModelBomItems::KIND_KIT     => KText::_('A kit'),
		);

		try {
			foreach (ConfigboxBomRowKindRegistry::getKinds() as $key => $kind) {
				$choices[$key] = $kind->getLabel();
			}
		}
		catch (Throwable $e) {
			KLog::log('Materials: the row kind registry is unavailable: '.$e->getMessage(), self::LOG_CHANNEL);
		}

		return $choices;

	}

	// ---------------------------------------------------------------------------------------------
	// Entry points
	// ---------------------------------------------------------------------------------------------

	/**
	 * The materials of a live cart position.
	 *
	 * @param int $positionId
	 * @return array The resolution, see resolve()
	 * @throws Exception when the position does not exist
	 */
	public static function resolveForPosition($positionId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `prod_id`, `quantity` FROM `#__configbox_cart_positions` WHERE `id` = ".intval($positionId));
		$position = $db->loadAssoc();

		if (!$position) {
			throw new Exception('Cart position '.intval($positionId).' does not exist.');
		}

		$selections = ConfigboxConfiguration::getInstance((int) $positionId)->getSelections();

		$quantity = max(1, (int) $position['quantity']);
		// A code that is given out once stands with the cart line; any other is worked out in resolve()
		$code = ConfigboxConfigurationCodes::peek((int) $positionId, (int) $position['prod_id'], $selections, $quantity);

		return self::resolve((int) $position['prod_id'], $selections, $quantity, ($code !== '') ? $code : null);

	}

	/**
	 * The materials a product's list gives for a selections map.
	 *
	 * @param int $productId
	 * @param string[] $selections question id => selection, as ConfigboxConfiguration::getSelections() gives it
	 * @param int $positionQuantity How many configured units the line is for
	 * @param string|null $configurationCode The order line's code ('' for none); null to have it made here, where the
	 *                                       product's generator can (ConfigboxConfigurationCodes::forSelections())
	 * @return array {
	 *     productId: int, revision: int, status: string, positionQuantity: int,
	 *     lines: array[]     one per part that applies - see makeLine(),
	 *     skipped: array[]   the rows that did NOT apply, each with `why`,
	 *     problems: string[] what needs a human, beyond the per-line `problem`s,
	 *     flattened: array[] identical parts summed, cut pieces kept apart by dimension,
	 *     cutList: array[]   the cut lines only,
	 *     totals: {lines: int, weight: float|null, cost: float|null, problems: int},
	 *     finishedItem: array|null the line flagged as the finished product, when one applies
	 * }
	 */
	public static function resolve($productId, array $selections, $positionQuantity = 1, $configurationCode = null) {

		$productId = (int) $productId;
		$positionQuantity = max(1, (int) $positionQuantity);

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `bom_status`, `bom_revision` FROM `#__configbox_products` WHERE `id` = ".$productId);
		$product = $db->loadAssoc();

		$result = array(
			'productId'        => $productId,
			'revision'         => $product ? (int) $product['bom_revision'] : 0,
			'status'           => $product ? (string) $product['bom_status'] : '',
			'positionQuantity' => $positionQuantity,
			'configurationCode' => '',
			'lines'            => array(),
			'skipped'          => array(),
			'problems'         => array(),
			'flattened'        => array(),
			'cutList'          => array(),
			'totals'           => array('lines' => 0, 'weight' => null, 'cost' => null, 'problems' => 0),
			'finishedItem'     => null,
		);

		$groups = self::loadGroups($productId);
		$rows = self::loadRows($productId);
		$attributesByRow = self::loadAttributes($productId);
		$today = KenedoTimeHelper::getNormalizedTime('now', 'Y-m-d');

		// The configuration code (ConfigboxConfigurationCodes): the order line's own, else what the product's
		// generator says to these selections. Never a key - an attribute every line carries, so it reaches
		// production and the ERP with the parts.
		if ($product && $configurationCode !== null) {
			$result['configurationCode'] = (string) $configurationCode;
		}
		elseif ($product) {

			$code = ConfigboxConfigurationCodes::forSelections($productId, $selections, $positionQuantity);
			$result['configurationCode'] = $code['code'];

			if ($code['problem'] !== '') {
				$result['problems'][] = KText::sprintf('The configuration code could not be built - %s', $code['problem']);
			}

		}

		// Which groups hold, decided once each. A group that does not hold takes its rows out with
		// the group's reason, so the preview says "group X does not apply" once rather than per row.
		$groupHolds = array();
		$groupWhy = array();

		foreach ($groups as $group) {

			if (!$group['published']) {
				$groupHolds[$group['id']] = false;
				$groupWhy[$group['id']] = KText::sprintf('Group %s is inactive', $group['title']);
				continue;
			}

			$evaluation = self::evaluateRule($group['rules'], $selections, 'materials group', $group['id']);

			if ($evaluation['error'] !== '') {
				$groupHolds[$group['id']] = false;
				$groupWhy[$group['id']] = KText::sprintf('The condition of group %s could not be evaluated', $group['title']);
				$result['problems'][] = KText::sprintf('The condition of group %s could not be evaluated - %s', $group['title'], $evaluation['error']);
				continue;
			}

			$groupHolds[$group['id']] = $evaluation['holds'];

			if ($evaluation['text'] === '') {
				$groupWhy[$group['id']] = KText::sprintf('Group %s always applies', $group['title']);
			}
			else {
				$groupWhy[$group['id']] = $evaluation['holds']
					? KText::sprintf('Group %s applies - %s', $group['title'], $evaluation['text'])
					: KText::sprintf('Group %s does not apply - %s', $group['title'], $evaluation['text']);
			}

		}

		$appliedPerGroup = array();

		foreach ($rows as $row) {

			$groupId = (int) $row['group_id'];
			$groupTitle = ($groupId && isset($groups[$groupId])) ? $groups[$groupId]['title'] : '';

			if (!$row['published']) {
				$result['skipped'][] = self::makeSkipped($row, $groupTitle, KText::_('The row is inactive'));
				continue;
			}

			if ($groupId && isset($groupHolds[$groupId]) && !$groupHolds[$groupId]) {
				$result['skipped'][] = self::makeSkipped($row, $groupTitle, $groupWhy[$groupId]);
				continue;
			}

			if ($groupId && !isset($groups[$groupId])) {
				// The group is gone or inactive-and-unloaded; the FK says it exists, so it is inactive.
				$result['skipped'][] = self::makeSkipped($row, $groupTitle, KText::_('The row\'s group is inactive'));
				continue;
			}

			if (!empty($row['valid_from']) && $today < $row['valid_from']) {
				$result['skipped'][] = self::makeSkipped($row, $groupTitle, KText::sprintf('The row is valid from %s', $row['valid_from']));
				continue;
			}

			if (!empty($row['valid_to']) && $today > $row['valid_to']) {
				$result['skipped'][] = self::makeSkipped($row, $groupTitle, KText::sprintf('The row was valid until %s', $row['valid_to']));
				continue;
			}

			$evaluation = self::evaluateRule($row['rules'], $selections, 'materials row', $row['id']);

			if ($evaluation['error'] !== '') {
				$line = self::makeLine($row, self::partFromRow($row), 1.0, $groupTitle, $positionQuantity, $selections);
				$line['problem'] = KText::sprintf('The row\'s condition could not be evaluated - %s', $evaluation['error']);
				$line['quantity'] = 0;
				$line['quantityPerUnit'] = 0;
				unset($line['quantityReason']);
				$result['lines'][] = $line;
				continue;
			}

			if (!$evaluation['holds']) {
				$result['skipped'][] = self::makeSkipped($row, $groupTitle, KText::sprintf('The row\'s condition does not hold - %s', $evaluation['text']));
				continue;
			}

			$reasons = array();
			if ($groupId) {
				$reasons[] = $groupWhy[$groupId];
			}
			$reasons[] = ($evaluation['text'] === '') ? KText::_('The row always applies') : KText::sprintf('The row\'s condition holds - %s', $evaluation['text']);

			// The row holds. What it yields depends on its kind: one line, several (a kit), or none
			// (a grid cell saying "no part needed" - skipped, with the reason).
			$yield = self::linesForRow($row, $groupTitle, $positionQuantity, $selections);

			foreach ($yield['skipped'] as $why) {
				$result['skipped'][] = self::makeSkipped($row, $groupTitle, $why, true);
			}

			foreach ($yield['lines'] as $line) {

				// A quantity of nothing - the calculation said 0, the row says 0 on purpose - is not
				// a line production would want to see. It goes among the skipped with the reason,
				// and the row still counts as applied for its group's promise below.
				if ($line['problem'] === '' && (float) $line['quantity'] == 0.0) {
					$result['skipped'][] = self::makeSkipped($row, $groupTitle, KText::sprintf('The quantity is 0 - %s', $line['quantityReason'] !== '' ? $line['quantityReason'] : KText::_('nothing needed')), true);
					continue;
				}

				$lineReasons = $reasons;
				if ($line['kindReason'] !== '') {
					$lineReasons[] = $line['kindReason'];
				}
				$lineReasons[] = $line['quantityReason'];
				$line['reason'] = implode(' · ', array_filter($lineReasons));
				unset($line['quantityReason'], $line['kindReason']);

				// What the line carries to production besides a quantity.
				$attributeProblems = array();
				$line['attributes'] = self::attributesForRow(isset($attributesByRow[(int) $row['id']]) ? $attributesByRow[(int) $row['id']] : array(), $selections, $attributeProblems);

				if ($result['configurationCode'] !== '') {
					$line['attributes']['configuration_code'] = $result['configurationCode'];
				}

				if (count($attributeProblems)) {
					$line['problem'] = trim($line['problem'].' '.implode('. ', $attributeProblems));
				}

				$result['lines'][] = $line;

				if ($line['isFinishedItem'] && $result['finishedItem'] === null && $line['problem'] === '') {
					$result['finishedItem'] = $line;
				}

			}

			if ($groupId && count($yield['lines'])) {
				$appliedPerGroup[$groupId] = isset($appliedPerGroup[$groupId]) ? $appliedPerGroup[$groupId] + 1 : 1;
			}

		}

		// What each group promised about its rows.
		foreach ($groups as $group) {

			if (!$group['published'] || empty($groupHolds[$group['id']])) {
				continue;
			}

			$applied = isset($appliedPerGroup[$group['id']]) ? $appliedPerGroup[$group['id']] : 0;

			if ($group['expect'] === ConfigboxModelBomGroups::EXPECT_EXACTLY_ONE && $applied !== 1) {
				$result['problems'][] = KText::sprintf('Group %s promises exactly one of its rows, but %s apply.', $group['title'], $applied);
			}
			elseif ($group['expect'] === ConfigboxModelBomGroups::EXPECT_AT_LEAST_ONE && $applied < 1) {
				$result['problems'][] = KText::sprintf('Group %s promises at least one of its rows, but none applies.', $group['title']);
			}

		}

		$result['flattened'] = self::flatten($result['lines']);
		$result['cutList'] = array_values(array_filter($result['lines'], function($line) { return $line['cut'] !== null; }));
		$result['totals'] = self::totals($result);

		return $result;

	}

	// ---------------------------------------------------------------------------------------------
	// What a row yields, by kind
	// ---------------------------------------------------------------------------------------------

	/**
	 * The lines a row that holds produces, by its kind.
	 *
	 *   part     the row's part, once
	 *   choice   the part in the grid cell the current answer(s) pick - a missing cell is a problem
	 *            line, a cell saying "no part needed" is a skip with that reason
	 *   pattern  the part whose number the pattern yields from the answers' SKUs - a number the
	 *            catalogue does not know is a problem line carrying that number
	 *   kit      one line per part of the kit, each times the kit's quantity of it
	 *
	 * Nothing is dropped silently: whatever cannot be resolved becomes a line with a `problem`.
	 *
	 * @param array $row
	 * @param string $groupTitle
	 * @param int $positionQuantity
	 * @param string[] $selections
	 * @return array {lines: array[], skipped: string[]}
	 */
	protected static function linesForRow(array $row, $groupTitle, $positionQuantity, array $selections) {

		$kind = (string) $row['kind'];

		if ($kind === ConfigboxModelBomItems::KIND_CHOICE) {
			return self::linesForChoiceRow($row, $groupTitle, $positionQuantity, $selections);
		}

		if ($kind === ConfigboxModelBomItems::KIND_PATTERN) {
			return self::linesForPatternRow($row, $groupTitle, $positionQuantity, $selections);
		}

		if ($kind === ConfigboxModelBomItems::KIND_KIT) {
			return self::linesForKitRow($row, $groupTitle, $positionQuantity, $selections);
		}

		if (ConfigboxBomRowKindRegistry::hasKind($kind)) {
			return self::linesForCustomKindRow($row, $groupTitle, $positionQuantity, $selections);
		}

		return array('lines' => array(self::makeLine($row, self::partFromRow($row), 1.0, $groupTitle, $positionQuantity, $selections)), 'skipped' => array());

	}

	/**
	 * @param array $row
	 * @param string $groupTitle
	 * @param int $positionQuantity
	 * @param string[] $selections
	 * @return array
	 */
	protected static function linesForChoiceRow(array $row, $groupTitle, $positionQuantity, array $selections) {

		$rowQuestionId = (int) $row['row_question_id'];
		$columnQuestionId = (int) $row['column_question_id'];

		if (!$rowQuestionId) {
			$line = self::makeLine($row, null, 1.0, $groupTitle, $positionQuantity, $selections);
			$line['problem'] = KText::_('The row names no question to choose by');
			return array('lines' => array($line), 'skipped' => array());
		}

		$rowAnswerId = isset($selections[$rowQuestionId]) ? (int) $selections[$rowQuestionId] : 0;
		$columnAnswerId = ($columnQuestionId && isset($selections[$columnQuestionId])) ? (int) $selections[$columnQuestionId] : 0;

		$rowAnswerName = self::answerName($rowQuestionId, $rowAnswerId);
		$columnAnswerName = $columnQuestionId ? self::answerName($columnQuestionId, $columnAnswerId) : '';
		$picked = $columnQuestionId ? KText::sprintf('%s and %s', $rowAnswerName, $columnAnswerName) : $rowAnswerName;

		if (!$rowAnswerId || ($columnQuestionId && !$columnAnswerId)) {
			$line = self::makeLine($row, null, 1.0, $groupTitle, $positionQuantity, $selections);
			$line['problem'] = KText::sprintf('No answer is chosen for %s', $picked);
			return array('lines' => array($line), 'skipped' => array());
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `part_id` FROM `#__configbox_bom_item_choices` WHERE `bom_item_id` = ".intval($row['id'])." AND `y` = ".$rowAnswerId." AND `x` = ".$columnAnswerId);
		$cell = $db->loadAssoc();

		if (!$cell) {
			$line = self::makeLine($row, null, 1.0, $groupTitle, $positionQuantity, $selections);
			$line['problem'] = KText::sprintf('No part is decided for %s', $picked);
			return array('lines' => array($line), 'skipped' => array());
		}

		if ($cell['part_id'] === null) {
			return array('lines' => array(), 'skipped' => array(KText::sprintf('No part is needed for %s', $picked)));
		}

		$line = self::makeLine($row, self::loadPart((int) $cell['part_id']), 1.0, $groupTitle, $positionQuantity, $selections);
		$line['kindReason'] = KText::sprintf('chosen by %s', $picked);

		return array('lines' => array($line), 'skipped' => array());

	}

	/**
	 * @param array $row
	 * @param string $groupTitle
	 * @param int $positionQuantity
	 * @param string[] $selections
	 * @return array
	 */
	protected static function linesForPatternRow(array $row, $groupTitle, $positionQuantity, array $selections) {

		$filled = self::fillPattern((string) $row['part_number_pattern'], (int) $row['product_id'], $selections);

		if ($filled['problem'] !== '') {
			$line = self::makeLine($row, null, 1.0, $groupTitle, $positionQuantity, $selections);
			$line['partNumber'] = $filled['number'];
			$line['problem'] = $filled['problem'];
			return array('lines' => array($line), 'skipped' => array());
		}

		$part = self::loadPartByNumber($filled['number']);

		if (!$part) {
			$line = self::makeLine($row, null, 1.0, $groupTitle, $positionQuantity, $selections);
			$line['partNumber'] = $filled['number'];
			$line['problem'] = KText::sprintf('The catalogue has no part with number %s', $filled['number']);
			$line['kindReason'] = KText::sprintf('part number %s from pattern %s', $filled['number'], $row['part_number_pattern']);
			return array('lines' => array($line), 'skipped' => array());
		}

		$line = self::makeLine($row, $part, 1.0, $groupTitle, $positionQuantity, $selections);
		$line['kindReason'] = KText::sprintf('part number %s from pattern %s', $filled['number'], $row['part_number_pattern']);

		return array('lines' => array($line), 'skipped' => array());

	}

	/**
	 * @param array $row
	 * @param string $groupTitle
	 * @param int $positionQuantity
	 * @param string[] $selections
	 * @return array
	 */
	protected static function linesForKitRow(array $row, $groupTitle, $positionQuantity, array $selections) {

		$kitId = (int) $row['kit_id'];

		if (!$kitId) {
			$line = self::makeLine($row, null, 1.0, $groupTitle, $positionQuantity, $selections);
			$line['problem'] = KText::_('The row names no kit');
			return array('lines' => array($line), 'skipped' => array());
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `kit`.`name`, `item`.`part_id`, `item`.`quantity` FROM `#__configbox_bom_kits` AS `kit` LEFT JOIN `#__configbox_bom_kit_items` AS `item` ON `item`.`kit_id` = `kit`.`id` WHERE `kit`.`id` = ".$kitId." ORDER BY `item`.`ordering` ASC, `item`.`id` ASC");
		$items = $db->loadAssocList() ?: array();

		if (!count($items)) {
			$line = self::makeLine($row, null, 1.0, $groupTitle, $positionQuantity, $selections);
			$line['problem'] = KText::sprintf('Kit ID %s does not exist', $kitId);
			return array('lines' => array($line), 'skipped' => array());
		}

		if ($items[0]['part_id'] === null) {
			$line = self::makeLine($row, null, 1.0, $groupTitle, $positionQuantity, $selections);
			$line['problem'] = KText::sprintf('Kit %s holds no parts', $items[0]['name']);
			return array('lines' => array($line), 'skipped' => array());
		}

		$lines = array();

		foreach ($items as $item) {
			$line = self::makeLine($row, self::loadPart((int) $item['part_id']), (float) $item['quantity'], $groupTitle, $positionQuantity, $selections);
			$line['kitName'] = (string) $item['name'];
			$line['kindReason'] = KText::sprintf('from kit %s, %s per kit', $item['name'], self::formatNumber((float) $item['quantity']));
			$lines[] = $line;
		}

		return array('lines' => $lines, 'skipped' => array());

	}

	/**
	 * A row's attributes evaluated against the selections: name => value, every value a string.
	 * A fixed text is itself; an answer's SKU is the chosen answer's (empty when none, or when the
	 * answer has no SKU); an entry is what the customer typed; a calculation is its result. A
	 * calculation that throws is a problem on the line, not a silent blank.
	 *
	 * @param array[] $attributes The row's attribute records
	 * @param string[] $selections
	 * @param string[] $problems by reference
	 * @return string[]
	 */
	protected static function attributesForRow(array $attributes, array $selections, array &$problems) {

		$values = array();

		foreach ($attributes as $attribute) {

			$name = (string) $attribute['name'];
			$source = (string) $attribute['source'];
			$value = '';

			if ($source === ConfigboxModelBomItemAttributes::SOURCE_TEXT) {
				$value = (string) $attribute['value'];
			}
			elseif ($source === ConfigboxModelBomItemAttributes::SOURCE_ANSWER_CODE || $source === ConfigboxModelBomItemAttributes::SOURCE_ENTRY) {

				$questionId = (int) $attribute['question_id'];
				$selection = ($questionId && isset($selections[$questionId])) ? (string) $selections[$questionId] : '';

				if ($source === ConfigboxModelBomItemAttributes::SOURCE_ENTRY) {
					$value = trim($selection);
				}
				elseif ($selection !== '') {
					try {
						$sku = ConfigboxQuestion::getQuestion($questionId)->getSku($selection);
						$value = ($sku === null) ? '' : (string) $sku;
					}
					catch (Throwable $e) {
						$problems[] = KText::sprintf('Attribute %s reads a question that no longer exists', $name);
					}
				}

			}
			elseif ($source === ConfigboxModelBomItemAttributes::SOURCE_CALCULATION) {

				try {
					$calculated = ConfigboxCalculation::calculate((int) $attribute['calculation_id'], NULL, NULL, $selections);
					$value = is_numeric($calculated) ? self::formatNumber((float) $calculated) : (string) $calculated;
				}
				catch (Throwable $e) {
					$problems[] = KText::sprintf('Attribute %s could not be calculated - %s', $name, $e->getMessage());
				}

			}

			$values[$name] = $value;

		}

		return $values;

	}

	/**
	 * A custom kind: the class says which parts in what amount; this turns them into lines. A
	 * kind that throws is a problem line, never a dead resolution.
	 *
	 * @param array $row
	 * @param string $groupTitle
	 * @param int $positionQuantity
	 * @param string[] $selections
	 * @return array
	 */
	protected static function linesForCustomKindRow(array $row, $groupTitle, $positionQuantity, array $selections) {

		$kind = ConfigboxBomRowKindRegistry::getKind((string) $row['kind']);
		$settings = ConfigboxProviderSettings::readBlob((string) $row['kind_settings']);

		try {
			$yield = $kind->resolve($row, $settings, $selections, new ConfigboxBomRowKindContext((int) $row['product_id'], $selections));
		}
		catch (Throwable $e) {
			$line = self::makeLine($row, null, 1.0, $groupTitle, $positionQuantity, $selections);
			$line['problem'] = KText::sprintf('The row kind %s failed - %s', $kind->getLabel(), $e->getMessage());
			return array('lines' => array($line), 'skipped' => array());
		}

		if ($yield->problem !== '') {
			$line = self::makeLine($row, null, 1.0, $groupTitle, $positionQuantity, $selections);
			$line['problem'] = $yield->problem;
			return array('lines' => array($line), 'skipped' => $yield->skipped);
		}

		$lines = array();

		foreach ($yield->parts as $wanted) {

			$part = self::loadPartByNumber($wanted['partNumber']);

			if (!$part) {
				$line = self::makeLine($row, null, 1.0, $groupTitle, $positionQuantity, $selections);
				$line['partNumber'] = (string) $wanted['partNumber'];
				$line['problem'] = KText::sprintf('The catalogue has no part with number %s', $wanted['partNumber']);
				$line['kindReason'] = (string) $wanted['reason'];
				$lines[] = $line;
				continue;
			}

			$line = self::makeLine($row, $part, (float) $wanted['factor'], $groupTitle, $positionQuantity, $selections);
			$line['kindReason'] = (string) $wanted['reason'];
			$lines[] = $line;

		}

		return array('lines' => $lines, 'skipped' => $yield->skipped);

	}

	/**
	 * Fills a part-number pattern from the selections: each {placeholder} is a question of the
	 * product by its internal name, replaced by the chosen answer's SKU - or by what the customer
	 * typed, for a question without answers.
	 *
	 * @param string $pattern
	 * @param int $productId
	 * @param string[] $selections
	 * @return array {number: string, problem: string}
	 */
	public static function fillPattern($pattern, $productId, array $selections) {

		$pattern = trim((string) $pattern);

		if ($pattern === '') {
			return array('number' => '', 'problem' => KText::_('The row has no part number pattern'));
		}

		$questions = self::questionsByInternalName((int) $productId);
		$problems = array();

		$number = preg_replace_callback('/\{([^{}]+)\}/', function($match) use ($questions, $selections, &$problems) {

			$name = trim($match[1]);

			if (!isset($questions[$name])) {
				$problems[] = KText::sprintf('The pattern names %s, which is no question of the product', '{'.$name.'}');
				return '';
			}

			$questionId = (int) $questions[$name];
			$selection = isset($selections[$questionId]) ? (string) $selections[$questionId] : '';

			if ($selection === '') {
				$problems[] = KText::sprintf('Nothing is chosen for %s', '{'.$name.'}');
				return '';
			}

			try {
				$question = ConfigboxQuestion::getQuestion($questionId);
			}
			catch (Throwable $e) {
				$problems[] = KText::sprintf('The pattern names %s, which is no question of the product', '{'.$name.'}');
				return '';
			}

			if (!count($question->answers)) {
				return trim($selection);
			}

			$sku = $question->getSku($selection);

			if ($sku === null) {
				$problems[] = KText::sprintf('The chosen answer of %s has no SKU', '{'.$name.'}');
				return '';
			}

			return $sku;

		}, $pattern);

		return array('number' => (string) $number, 'problem' => implode('. ', $problems));

	}

	/**
	 * The placeholders a pattern names.
	 *
	 * @param string $pattern
	 * @return string[]
	 */
	public static function placeholdersOfPattern($pattern) {
		preg_match_all('/\{([^{}]+)\}/', (string) $pattern, $matches);
		return array_values(array_unique(array_map('trim', $matches[1])));
	}

	/**
	 * A product's questions by internal name.
	 *
	 * @param int $productId
	 * @return int[] internal name => question id
	 */
	public static function questionsByInternalName($productId) {

		static $memo = array();

		if (!isset($memo[$productId])) {

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `q`.`id`, `q`.`internal_name` FROM `#__configbox_questions` AS `q` INNER JOIN `#__configbox_pages` AS `p` ON `p`.`id` = `q`.`page_id` WHERE `p`.`product_id` = ".intval($productId));

			$memo[$productId] = array();

			foreach ($db->loadAssocList() ?: array() as $question) {
				if ((string) $question['internal_name'] !== '') {
					$memo[$productId][(string) $question['internal_name']] = (int) $question['id'];
				}
			}

		}

		return $memo[$productId];

	}

	/**
	 * A question's name for the admin - its internal name, or its title when internal names are
	 * not in use, or its id as a last resort. Memoised per request.
	 *
	 * @param int $questionId
	 * @return string
	 */
	public static function questionName($questionId) {

		static $memo = array();

		$questionId = (int) $questionId;

		if (!$questionId) {
			return KText::_('an answer');
		}

		if (!isset($memo[$questionId])) {

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `internal_name` FROM `#__configbox_questions` WHERE `id` = ".$questionId);
			$name = (string) $db->loadResult();

			if ($name === '' || !CbSettings::getInstance()->get('use_internal_question_names')) {
				try {
					$title = ConfigboxQuestion::getQuestion($questionId)->title;
					$name = ((string) $title !== '') ? (string) $title : $name;
				}
				catch (Throwable $e) {
					// keep the internal name
				}
			}

			$memo[$questionId] = ($name !== '') ? $name : KText::sprintf('question ID %s', $questionId);

		}

		return $memo[$questionId];

	}

	/**
	 * A calculation's name for the admin, or its id when it has none. Memoised per request. The rows
	 * model joins the calculations model four times (quantity, pieces, length, width), and Kenedo
	 * gives every join to one model the same table alias, so the joined `_display_value` columns all
	 * read the last join - whatever needs a calculation's name looks it up here instead.
	 *
	 * @param int $calculationId
	 * @return string
	 */
	public static function calculationName($calculationId) {

		static $memo = array();

		$calculationId = (int) $calculationId;

		if (!$calculationId) {
			return '';
		}

		if (!isset($memo[$calculationId])) {
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `name` FROM `#__configbox_calculations` WHERE `id` = ".$calculationId);
			$name = trim((string) $db->loadResult());
			$memo[$calculationId] = ($name !== '') ? $name : KText::sprintf('calculation ID %s', $calculationId);
		}

		return $memo[$calculationId];

	}

	/**
	 * @param int $questionId
	 * @param int $answerId
	 * @return string
	 */
	protected static function answerName($questionId, $answerId) {

		if (!$answerId) {
			return KText::_('no answer');
		}

		$names = KenedoPropertyBomchoices::getAnswerNamesOfQuestion($questionId);

		return isset($names[$answerId]) ? $names[$answerId] : KText::sprintf('answer ID %s', $answerId);

	}

	/**
	 * The part columns a line needs, from the row's own join (kind `part`).
	 *
	 * @param array $row
	 * @return array|null
	 */
	protected static function partFromRow(array $row) {

		if (empty($row['part_id'])) {
			return null;
		}

		return array(
			'id'          => (int) $row['part_id'],
			'part_number' => (string) $row['part_number'],
			'title'       => (string) $row['part_title'],
			'unit'        => (string) $row['part_unit'],
			'status'      => (string) $row['part_status'],
			'revision'    => (string) $row['part_revision'],
			'pack_size'   => $row['part_pack_size'],
			'weight'      => $row['part_weight'],
			'unit_cost'   => $row['part_unit_cost'],
			'source_key'  => (string) $row['source_key'],
			'external_id' => $row['external_id'],
		);

	}

	/**
	 * @param int $partId
	 * @return array|null
	 */
	protected static function loadPart($partId) {

		static $memo = array();

		if (!array_key_exists($partId, $memo)) {
			$db = KenedoPlatform::getDb();
			$db->setQuery(self::partSelect()." WHERE `part`.`id` = ".intval($partId));
			$memo[$partId] = $db->loadAssoc() ?: null;
		}

		return $memo[$partId];

	}

	/**
	 * @param string $partNumber
	 * @return array|null
	 */
	protected static function loadPartByNumber($partNumber) {

		if (trim((string) $partNumber) === '') {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery(self::partSelect()." WHERE `part`.`part_number` = :number", array('number' => trim((string) $partNumber)));

		return $db->loadAssoc() ?: null;

	}

	/**
	 * @return string
	 */
	protected static function partSelect() {
		return "SELECT `part`.`id`, `part`.`part_number`, `part`.`title`, `part`.`unit`, `part`.`status`, `part`.`revision`, `part`.`pack_size`, `part`.`weight`, `part`.`unit_cost`, `part`.`external_id`, `source`.`source_key`
			FROM `#__configbox_parts` AS `part`
			LEFT JOIN `#__configbox_part_sources` AS `source` ON `source`.`id` = `part`.`source_id`";
	}

	// ---------------------------------------------------------------------------------------------
	// One line
	// ---------------------------------------------------------------------------------------------

	/**
	 * A line for a row that applies, with its quantity pipeline run.
	 *
	 * The pipeline, and it runs in this order for a reason:
	 *
	 *   base      the quantity - a number or a calculation - or, for a cut row, pieces x length
	 *             (x width) converted from the cut unit to the part's unit
	 *   x (1 + scrap / 100)
	 *   = quantityPerUnit
	 *   x the position's quantity
	 *   rounding, ONCE, on that line total: up to a whole unit, or up to whole packs
	 *   = quantity
	 *
	 * Rounding once on the total, never per configured unit: rounding twice is exactly how scrap
	 * plus pack sizes distort small quantities, and a piece count is whole by nature.
	 *
	 * @param array $row
	 * @param array|null $part The part the line is for (see partSelect() for its keys), or null when the kind could not find one
	 * @param float $factor A kit's quantity of the part; 1 otherwise
	 * @param string $groupTitle
	 * @param int $positionQuantity
	 * @param string[] $selections
	 * @return array
	 */
	protected static function makeLine(array $row, $part, $factor, $groupTitle, $positionQuantity, array $selections) {

		$line = array(
			'rowId'           => (int) $row['id'],
			'groupId'         => (int) $row['group_id'],
			'groupTitle'      => (string) $groupTitle,
			'kind'            => (string) $row['kind'],
			'kitName'         => '',
			'partId'          => $part ? (int) $part['id'] : 0,
			'partNumber'      => $part ? (string) $part['part_number'] : '',
			'partTitle'       => $part ? (string) $part['title'] : '',
			'partStatus'      => $part ? (string) $part['status'] : '',
			'partRevision'    => $part ? (string) $part['revision'] : '',
			'sourceKey'       => $part ? (string) $part['source_key'] : '',
			'externalId'      => $part ? $part['external_id'] : null,
			'unit'            => $part ? (string) $part['unit'] : '',
			'quantityPerUnit' => 0.0,
			'quantity'        => 0.0,
			'cut'             => null,
			'attributes'      => array(),
			'unitWeight'      => ($part === null || $part['weight'] === null) ? null : (float) $part['weight'],
			'unitCost'        => ($part === null || $part['unit_cost'] === null) ? null : (float) $part['unit_cost'],
			'isFinishedItem'  => !empty($row['is_finished_item']),
			'reason'          => '',
			'quantityReason'  => '',
			'kindReason'      => '',
			'problem'         => '',
		);

		if ($part === null) {
			$line['problem'] = KText::_('The row names no part');
			return $line;
		}

		if ($part['status'] === ConfigboxModelParts::STATUS_OBSOLETE) {
			$line['problem'] = KText::sprintf('Part %s is obsolete', $part['part_number']);
		}

		$problems = array();
		$reasons = array();

		// ---- base quantity ----

		if ($row['measure'] === ConfigboxModelBomItems::MEASURE_CUT) {

			// The fixed dimensions are said once, by cutConsumption(); only a calculated one is
			// worth a reason of its own, because that is the one an admin cannot read off the row.
			$pieces = self::numberOrCalculation($row['cut_pieces'], $row['cut_pieces_calculation_id'], $selections, KText::_('pieces'), $reasons, $problems, false);
			$length = self::numberOrCalculation($row['cut_length'], $row['cut_length_calculation_id'], $selections, KText::_('length'), $reasons, $problems, false);
			$width  = self::numberOrCalculation($row['cut_width'],  $row['cut_width_calculation_id'],  $selections, KText::_('width'),  $reasons, $problems, false);

			if ($pieces === null || $pieces <= 0) {
				$pieces = 1.0;
			}

			$line['cut'] = array(
				'pieces' => $pieces,
				'length' => $length,
				'width'  => $width,
				'unit'   => (string) $row['cut_unit'],
			);

			if ($length === null || $length <= 0) {
				$problems[] = KText::_('The cut length is missing or not positive');
				$base = 0.0;
			}
			else {
				$base = self::cutConsumption($pieces, $length, $width, $row['cut_unit'], $part['unit'], $reasons);
			}

		}
		else {

			$base = self::numberOrCalculation($row['quantity'], $row['quantity_calculation_id'], $selections, KText::_('quantity'), $reasons, $problems);

			if ($base === null) {
				$base = 0.0;
			}

		}

		// ---- a kit's quantity of this part ----

		if ($factor != 1) {
			$base = $base * (float) $factor;
		}

		// ---- scrap ----

		$scrap = (float) $row['scrap_percent'];

		if ($scrap > 0) {
			$base = $base * (1 + $scrap / 100);
			$reasons[] = KText::sprintf('plus %s%% scrap', rtrim(rtrim(number_format($scrap, 2, '.', ''), '0'), '.'));
		}

		$line['quantityPerUnit'] = round($base, 4);

		// ---- the line total, rounded once ----

		$total = $base * $positionQuantity;

		if ($positionQuantity > 1) {
			$reasons[] = KText::sprintf('times %s configured units', $positionQuantity);
		}

		if ($row['rounding'] === ConfigboxModelBomItems::ROUNDING_WHOLE) {
			$rounded = ceil($total - 0.00005);
			if ($rounded != $total) {
				$reasons[] = KText::sprintf('rounded up to %s', $rounded);
			}
			$total = $rounded;
		}
		elseif ($row['rounding'] === ConfigboxModelBomItems::ROUNDING_PACK) {

			$pack = (float) $part['pack_size'];

			if ($pack <= 0) {
				// A kit row rounds the parts that come in packs and leaves the others whole - a
				// bundle of runners, a handle and screws is not eight problems. A plain part row
				// asked for packs on THIS part, so there it is a problem.
				if ((string) $row['kind'] !== ConfigboxModelBomItems::KIND_KIT) {
					$problems[] = KText::sprintf('Rounding to packs, but part %s has no pack size', $part['part_number']);
				}
			}
			else {
				$packs = ceil($total / $pack - 0.00005);
				$rounded = $packs * $pack;
				if ($rounded != $total) {
					$reasons[] = KText::sprintf('rounded up to %s packs of %s', $packs, $pack);
				}
				$total = $rounded;
			}

		}

		$line['quantity'] = (abs($total) < 0.00005) ? 0.0 : round($total, 4);
		$line['quantityReason'] = implode(', ', $reasons);

		if (count($problems)) {
			$line['problem'] = trim($line['problem'].' '.implode('. ', $problems));
		}

		return $line;

	}

	/**
	 * A fixed number, or a calculation's result when one is set. A calculation that throws or gives
	 * a non-number is a problem on the line, never a silent zero.
	 *
	 * @param mixed $fixed
	 * @param int|null $calculationId
	 * @param string[] $selections
	 * @param string $what For the reason text
	 * @param string[] $reasons by reference
	 * @param string[] $problems by reference
	 * @param bool $describeFixed Whether a fixed number gets a reason line too
	 * @return float|null
	 */
	protected static function numberOrCalculation($fixed, $calculationId, array $selections, $what, array &$reasons, array &$problems, $describeFixed = true) {

		if (!empty($calculationId)) {

			try {
				$value = ConfigboxCalculation::calculate((int) $calculationId, NULL, NULL, $selections);
			}
			catch (Throwable $e) {
				KLog::log('Materials: calculation '.intval($calculationId).' failed: '.$e->getMessage(), self::LOG_CHANNEL);
				$problems[] = KText::sprintf('The %s calculation failed - %s', $what, $e->getMessage());
				return null;
			}

			if (!is_numeric($value)) {
				$problems[] = KText::sprintf('The %s calculation gave no number', $what);
				return null;
			}

			$value = (float) $value;

			// Zero is an answer - "no label holders", "no grommets" - and yields nothing (the
			// caller lists the row among the skipped). Below zero is a mistake in the formula.
			if ($value < 0) {
				$problems[] = KText::sprintf('The %s calculation gave %s', $what, $value);
			}

			$reasons[] = KText::sprintf('%s from calculation %s gives %s', ucfirst($what), self::calculationName($calculationId), self::formatNumber($value));

			return $value;

		}

		if ($fixed === null || $fixed === '') {
			return null;
		}

		if ($describeFixed) {
			$reasons[] = ucfirst($what).' '.self::formatNumber((float) $fixed);
		}

		return (float) $fixed;

	}

	/**
	 * pieces x length (x width) in the cut unit, converted to the part's unit. A part measured in
	 * pieces takes the piece count; a length part the total length; an area part the total area.
	 *
	 * @param float $pieces
	 * @param float $length
	 * @param float|null $width
	 * @param string $cutUnit mm | cm | m | in
	 * @param string $partUnit
	 * @param string[] $reasons by reference
	 * @return float
	 */
	protected static function cutConsumption($pieces, $length, $width, $cutUnit, $partUnit, array &$reasons) {

		$toMetres = isset(self::$lengthUnits[$cutUnit]) ? self::$lengthUnits[$cutUnit] : 0.001;
		$partUnit = strtolower(trim((string) $partUnit));

		if (isset(self::$areaUnits[$partUnit]) && $width !== null && $width > 0) {
			$areaM2 = $pieces * ($length * $toMetres) * ($width * $toMetres);
			$quantity = $areaM2 / self::$areaUnits[$partUnit];
			$reasons[] = KText::sprintf('%s pieces of %s x %s %s make %s %s', self::formatNumber($pieces), self::formatNumber($length), self::formatNumber($width), $cutUnit, self::formatNumber($quantity), $partUnit);
			return $quantity;
		}

		if (isset(self::$lengthUnits[$partUnit])) {
			$lengthM = $pieces * $length * $toMetres;
			$quantity = $lengthM / self::$lengthUnits[$partUnit];
			$reasons[] = KText::sprintf('%s pieces of %s %s make %s %s', self::formatNumber($pieces), self::formatNumber($length), $cutUnit, self::formatNumber($quantity), $partUnit);
			return $quantity;
		}

		// A part sold by the piece: the pieces are the quantity, the dimensions ride along.
		$reasons[] = KText::sprintf('%s pieces of %s %s', self::formatNumber($pieces), self::formatNumber($length), $cutUnit);
		return $pieces;

	}

	/**
	 * A skipped entry. `applied` says whether the row held and just yielded nothing (a grid cell
	 * saying no part, a quantity of 0) - as opposed to a row whose condition did not hold. The
	 * dead-row check counts the former as used.
	 *
	 * @param array $row
	 * @param string $groupTitle
	 * @param string $why
	 * @param bool $applied
	 * @return array
	 */
	protected static function makeSkipped(array $row, $groupTitle, $why, $applied = false) {
		return array(
			'rowId'      => (int) $row['id'],
			'groupId'    => (int) $row['group_id'],
			'groupTitle' => (string) $groupTitle,
			'partNumber' => (string) $row['part_number'],
			'partTitle'  => (string) $row['part_title'],
			'why'        => (string) $why,
			'applied'    => (bool) $applied,
			'what'       => self::rowWhat($row),
		);
	}

	/**
	 * What a row without a fixed part stands for, for a listing that would otherwise show an empty
	 * part cell: the pattern, the grid's axes, the kit, a custom kind's own description. Empty for
	 * a part row - its part number says it.
	 *
	 * @param array $row a row as loadRows() gives it
	 * @return string
	 */
	protected static function rowWhat(array $row) {

		$kind = isset($row['kind']) ? (string) $row['kind'] : '';

		if ($kind === ConfigboxModelBomItems::KIND_CHOICE) {
			$axes = array();
			foreach (array('row_question_id', 'column_question_id') as $key) {
				if (!empty($row[$key])) {
					$axes[] = self::questionName($row[$key]);
				}
			}
			return KText::sprintf('Chosen by %s', count($axes) ? implode(' x ', $axes) : KText::_('an answer'));
		}

		if ($kind === ConfigboxModelBomItems::KIND_PATTERN) {
			return isset($row['part_number_pattern']) ? (string) $row['part_number_pattern'] : '';
		}

		if ($kind === ConfigboxModelBomItems::KIND_KIT) {
			static $kitNames = array();
			$kitId = !empty($row['kit_id']) ? (int) $row['kit_id'] : 0;
			if ($kitId && !isset($kitNames[$kitId])) {
				$db = KenedoPlatform::getDb();
				$db->setQuery("SELECT `name` FROM `#__configbox_bom_kits` WHERE `id` = ".$kitId);
				$kitNames[$kitId] = (string) $db->loadResult();
			}
			return KText::sprintf('Kit %s', ($kitId && $kitNames[$kitId] !== '') ? $kitNames[$kitId] : $kitId);
		}

		if ($kind !== '' && $kind !== ConfigboxModelBomItems::KIND_PART && ConfigboxBomRowKindRegistry::hasKind($kind)) {
			$settings = ConfigboxProviderSettings::readBlob(isset($row['kind_settings']) ? (string) $row['kind_settings'] : '');
			return (string) ConfigboxBomRowKindRegistry::getKind($kind)->describe($row, $settings);
		}

		return '';

	}

	// ---------------------------------------------------------------------------------------------
	// Rules
	// ---------------------------------------------------------------------------------------------

	/**
	 * Whether a rule holds for the selections, with the rule in words for the reason.
	 *
	 * @param string|null $jsonRule
	 * @param string[] $selections
	 * @param string $recordType For the log
	 * @param int $recordId For the log
	 * @return array {holds: bool, text: string, error: string}
	 */
	protected static function evaluateRule($jsonRule, array $selections, $recordType, $recordId) {

		$jsonRule = (string) $jsonRule;

		if ($jsonRule === '' || $jsonRule === '[]') {
			return array('holds' => true, 'text' => '', 'error' => '');
		}

		try {
			$holds = (bool) ConfigboxRulesHelper::getEvaluationResult($jsonRule, $selections);
			$text = trim(preg_replace('/\s+/', ' ', strip_tags((string) ConfigboxRulesHelper::getRuleHtml($jsonRule, false))));
		}
		catch (Throwable $e) {
			KLog::log('Materials: the rule of '.$recordType.' '.intval($recordId).' could not be evaluated: '.$e->getMessage(), self::LOG_CHANNEL);
			return array('holds' => false, 'text' => '', 'error' => $e->getMessage());
		}

		return array('holds' => $holds, 'text' => $text, 'error' => '');

	}

	// ---------------------------------------------------------------------------------------------
	// Loading
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param int $productId
	 * @return array[] keyed by group id, in ordering; published and unpublished alike
	 */
	protected static function loadGroups($productId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `title`, `rules`, `expect`, `published` FROM `#__configbox_bom_groups` WHERE `product_id` = ".intval($productId)." ORDER BY `ordering` ASC, `id` ASC");
		$rows = $db->loadAssocList();

		$groups = array();

		foreach ($rows ?: array() as $row) {
			$row['id'] = (int) $row['id'];
			$row['published'] = (int) $row['published'];
			$groups[$row['id']] = $row;
		}

		return $groups;

	}

	/**
	 * The attributes of a product's rows, keyed by row id, in ordering.
	 *
	 * @param int $productId
	 * @return array[]
	 */
	protected static function loadAttributes($productId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("
			SELECT `attribute`.*
			FROM `#__configbox_bom_item_attributes` AS `attribute`
			INNER JOIN `#__configbox_bom_items` AS `row` ON `row`.`id` = `attribute`.`bom_item_id`
			WHERE `row`.`product_id` = ".intval($productId)."
			ORDER BY `attribute`.`bom_item_id` ASC, `attribute`.`ordering` ASC, `attribute`.`id` ASC
		");

		$byRow = array();

		foreach ($db->loadAssocList() ?: array() as $attribute) {
			$byRow[(int) $attribute['bom_item_id']][] = $attribute;
		}

		return $byRow;

	}

	/**
	 * The rows with their part joined, in ordering. One query, because a list is resolved on every
	 * preview and at every freeze.
	 *
	 * @param int $productId
	 * @return array[]
	 */
	protected static function loadRows($productId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("
			SELECT
				`row`.*,
				`part`.`part_number`, `part`.`title` AS `part_title`, `part`.`unit` AS `part_unit`,
				`part`.`status` AS `part_status`, `part`.`revision` AS `part_revision`,
				`part`.`pack_size` AS `part_pack_size`, `part`.`weight` AS `part_weight`,
				`part`.`unit_cost` AS `part_unit_cost`, `part`.`external_id`,
				`source`.`source_key`
			FROM `#__configbox_bom_items` AS `row`
			LEFT JOIN `#__configbox_parts` AS `part` ON `part`.`id` = `row`.`part_id`
			LEFT JOIN `#__configbox_part_sources` AS `source` ON `source`.`id` = `part`.`source_id`
			WHERE `row`.`product_id` = ".intval($productId)."
			ORDER BY `row`.`ordering` ASC, `row`.`id` ASC
		");

		return $db->loadAssocList() ?: array();

	}

	// ---------------------------------------------------------------------------------------------
	// Views of the result
	// ---------------------------------------------------------------------------------------------

	/**
	 * Identical parts summed - the purchasing view. Cut lines never merge across different
	 * dimensions: two 1,340 mm pieces and one 900 mm piece of the same profile are two lines of a cut
	 * list and one line of a purchasing list, and this is the purchasing list.
	 *
	 * @param array[] $lines
	 * @return array[]
	 */
	public static function flatten(array $lines) {

		$sums = array();

		foreach ($lines as $line) {

			if ($line['problem'] !== '' && $line['quantity'] <= 0) {
				continue;
			}

			$key = $line['partNumber'].'|'.$line['unit'];

			if (!isset($sums[$key])) {
				$sums[$key] = array(
					'partId'     => $line['partId'],
					'partNumber' => $line['partNumber'],
					'partTitle'  => $line['partTitle'],
					'partStatus' => $line['partStatus'],
					'unit'       => $line['unit'],
					'quantity'   => 0.0,
					'lines'      => 0,
					'unitWeight' => $line['unitWeight'],
					'unitCost'   => $line['unitCost'],
				);
			}

			$sums[$key]['quantity'] = round($sums[$key]['quantity'] + $line['quantity'], 4);
			$sums[$key]['lines']++;

		}

		return array_values($sums);

	}

	/**
	 * @param array $result
	 * @return array {lines, weight, cost, problems}
	 */
	protected static function totals(array $result) {

		$weight = 0.0;
		$weightKnown = false;
		$cost = 0.0;
		$costKnown = false;
		$problems = count($result['problems']);

		foreach ($result['lines'] as $line) {

			if ($line['problem'] !== '') {
				$problems++;
			}

			if ($line['unitWeight'] !== null) {
				$weight += $line['unitWeight'] * $line['quantity'];
				$weightKnown = true;
			}

			if ($line['unitCost'] !== null) {
				$cost += $line['unitCost'] * $line['quantity'];
				$costKnown = true;
			}

		}

		return array(
			'lines'    => count($result['lines']),
			'weight'   => $weightKnown ? round($weight, 4) : null,
			'cost'     => $costKnown ? round($cost, 4) : null,
			'problems' => $problems,
		);

	}

	// ---------------------------------------------------------------------------------------------
	// Freezing onto orders
	// ---------------------------------------------------------------------------------------------

	/**
	 * Resolves a cart position's materials and writes them as frozen lines of a legacy order
	 * position (#__cbcheckout_order_bom_lines). Called inside createOrderRecord()'s transaction.
	 *
	 * A product whose list is still in progress freezes NOTHING: a half-built list on an order is
	 * worse than none, because production would trust it. And a materials problem never blocks a
	 * checkout - the resolver's failures become lines with a `problem`, and a failure of this method
	 * itself becomes ONE such line plus a log entry.
	 *
	 * @param int $orderId
	 * @param int $orderPositionId
	 * @param object $cartPosition The cart position as getCartDetails() hands it (id, prod_id, quantity)
	 * @return int The number of lines written
	 */
	public static function freezeForLegacyPosition($orderId, $orderPositionId, $cartPosition) {

		$keys = array('order_id' => (int) $orderId, 'position_id' => (int) $orderPositionId);

		return self::freezeLines('#__cbcheckout_order_bom_lines', $keys, (int) $cartPosition->prod_id, (int) $cartPosition->id, max(1, (int) $cartPosition->quantity), (string) ConfigboxConfigurationCodes::getDocumentColumns($cartPosition)['configuration_code']);

	}

	/**
	 * The same for a Commerce 2 order line (#__cbx_order_line_bom). Orders only - a quote's materials
	 * are a preview, and the definitions may legitimately improve before it becomes an order.
	 *
	 * @param int $orderId
	 * @param int $lineId
	 * @param object $cartPosition
	 * @return int
	 */
	public static function freezeForCommerce2Line($orderId, $lineId, $cartPosition) {

		if (!ConfigboxUpdateHelper::tableExists('#__cbx_order_line_bom')) {
			return 0;
		}

		$keys = array('order_id' => (int) $orderId, 'line_id' => (int) $lineId);

		return self::freezeLines('#__cbx_order_line_bom', $keys, (int) $cartPosition->prod_id, (int) $cartPosition->id, max(1, (int) $cartPosition->quantity), (string) ConfigboxConfigurationCodes::getDocumentColumns($cartPosition)['configuration_code']);

	}

	/**
	 * @param string $table
	 * @param array $keys Columns naming the order and its position / line
	 * @param int $productId
	 * @param int $cartPositionId
	 * @param int $quantity
	 * @param string $configurationCode The line's, '' for none
	 * @return int
	 */
	protected static function freezeLines($table, array $keys, $productId, $cartPositionId, $quantity, $configurationCode) {
		return self::freezeSelections($table, $keys, $productId, function () use ($cartPositionId) {
			return ConfigboxConfiguration::getInstance($cartPositionId)->getSelections();
		}, $quantity, '', $configurationCode);
	}

	/**
	 * Orders placed while the bill of materials add-on was off and that have no frozen materials
	 * (decision D7): Commerce orders since the time it ended.
	 *
	 * @param int $since Unix time the add-on ended
	 * @return int[] order ids
	 */
	public static function getOrdersMissingMaterials($since) {

		if (!ConfigboxUpdateHelper::tableExists('#__cbx_order_line_bom')) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT DISTINCT o.`id` FROM `#__cbx_order` AS o
			JOIN `#__cbx_order_line` AS l ON l.`order_id` = o.`id`
			JOIN `#__configbox_products` AS p ON p.`id` = l.`product_id` AND p.`bom_status` = 'active'
			WHERE o.`created_at` >= :since AND ".ConfigboxCommerce2Provisional::sqlVisible('o.')."
			AND NOT EXISTS (SELECT 1 FROM `#__cbx_order_line_bom` AS b WHERE b.`order_id` = o.`id`)
			ORDER BY o.`id`", array('since' => gmdate('Y-m-d H:i:s', (int) $since)));

		return array_map('intval', $db->loadResultList() ?: array());
	}

	/**
	 * Adds the materials of orders placed while the add-on was off - resolved from each line's stored
	 * configuration against the CURRENT lists, and marked as resolved later (decision D7).
	 *
	 * @param int[] $orderIds
	 * @return array{orders: int, lines: int}
	 */
	public static function backfillOrders(array $orderIds) {

		$db = KenedoPlatform::getDb();
		$orders = 0;
		$written = 0;
		$marker = str_replace('{date}', gmdate('Y-m-d'), KText::_('BOM_RESOLVED_LATER', 'Resolved later on {date} against the lists of that day'));

		foreach ($orderIds as $orderId) {

			$db->setPreparedQuery("SELECT `id`, `product_id`, `quantity`, `configuration_code` FROM `#__cbx_order_line` WHERE `order_id` = :id ORDER BY `ordering`", array('id' => (int) $orderId));
			$lines = $db->loadObjectList() ?: array();

			foreach ($lines as $line) {

				$lineId = (int) $line->id;

				$written += self::freezeSelections('#__cbx_order_line_bom', array('order_id' => (int) $orderId, 'line_id' => $lineId), (int) $line->product_id, function () use ($lineId) {
					$db = KenedoPlatform::getDb();
					$db->setPreparedQuery("SELECT `question_id`, `value` FROM `#__cbx_order_line_config` WHERE `line_id` = :line ORDER BY `ordering`", array('line' => $lineId));
					$selections = array();
					foreach ($db->loadObjectList() ?: array() as $config) {
						// The selection as the configurator stored it: an answer's id, or the value the customer entered
						$selections[(int) $config->question_id] = (string) $config->value;
					}
					return $selections;
				}, max(1, (int) $line->quantity), $marker, (string) $line->configuration_code);
			}

			$orders++;
		}

		return array('orders' => $orders, 'lines' => $written);
	}

	/**
	 * Writes the configuration code into the frozen materials of an order line whose code was made later
	 * (ConfigboxConfigurationCodes::makeAgainForLine()).
	 *
	 * @param int $lineId
	 * @param string $code
	 */
	public static function setCodeOfFrozenMaterials($lineId, $code) {

		if (!ConfigboxUpdateHelper::tableExists('#__cbx_order_line_bom')) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `attributes` FROM `#__cbx_order_line_bom` WHERE `line_id` = :line", array('line' => (int) $lineId));

		foreach ($db->loadObjectList() ?: array() as $row) {
			$attributes = self::decodeAttributes($row->attributes);
			$attributes['configuration_code'] = (string) $code;
			$db->setPreparedQuery("UPDATE `#__cbx_order_line_bom` SET `attributes` = :attributes WHERE `id` = :id", array('attributes' => json_encode($attributes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'id' => (int) $row->id));
			$db->query();
		}
	}

	/**
	 * Resolves and writes the frozen materials of one order line or position.
	 *
	 * @param string $table
	 * @param array $keys
	 * @param int $productId
	 * @param callable $selectionsOf Answers the selections (question id => answer id or value)
	 * @param int $quantity
	 * @param string $reasonPrefix '' when frozen at order time; else what says it was resolved later
	 * @param string $configurationCode The line's, '' for none
	 * @return int
	 */
	protected static function freezeSelections($table, array $keys, $productId, $selectionsOf, $quantity, $reasonPrefix, $configurationCode = '') {

		$cartPositionId = isset($keys['line_id']) ? (int) $keys['line_id'] : (isset($keys['position_id']) ? (int) $keys['position_id'] : 0);

		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT `bom_status`, `bom_revision` FROM `#__configbox_products` WHERE `id` = ".intval($productId));
		$product = $db->loadAssoc();

		if (!$product || $product['bom_status'] !== 'active') {
			return 0;
		}

		$revision = (int) $product['bom_revision'];
		$rows = array();

		try {

			$selections = call_user_func($selectionsOf);
			$resolution = self::resolve($productId, $selections, $quantity, $configurationCode);

			$ordering = 0;

			foreach ($resolution['lines'] as $line) {
				$row = self::frozenRowFromLine($line, $keys, $revision, $ordering++);
				if ($reasonPrefix !== '') {
					$row->reason = $reasonPrefix.' - '.(string) $row->reason;
				}
				$rows[] = $row;
			}

			foreach ($resolution['problems'] as $problem) {
				$row = self::emptyFrozenRow($keys, $revision, $ordering++);
				$row->problem = mb_substr($problem, 0, 500);
				$rows[] = $row;
			}

		}
		catch (Throwable $e) {

			KLog::log('Materials: freezing the list of product '.intval($productId).' for cart position '.intval($cartPositionId).' failed: '.$e->getMessage(), self::LOG_CHANNEL);

			$row = self::emptyFrozenRow($keys, $revision, 0);
			$row->problem = mb_substr(KText::sprintf('The materials list could not be resolved for this order line - %s', $e->getMessage()), 0, 500);
			$rows = array($row);

		}

		foreach ($rows as $row) {
			$db->insertObject($table, $row, 'id');
		}

		return count($rows);

	}

	/**
	 * @param array $line A resolved line
	 * @param array $keys
	 * @param int $revision
	 * @param int $ordering
	 * @return object
	 */
	protected static function frozenRowFromLine(array $line, array $keys, $revision, $ordering) {

		$row = self::emptyFrozenRow($keys, $revision, $ordering);

		$row->bom_item_id = $line['rowId'] ?: NULL;
		$row->part_id = $line['partId'] ?: NULL;
		$row->group_title = mb_substr((string) $line['groupTitle'], 0, 255);
		$row->kit_name = mb_substr(isset($line['kitName']) ? (string) $line['kitName'] : '', 0, 200);
		$row->part_number = mb_substr((string) $line['partNumber'], 0, 100);
		$row->part_title = mb_substr((string) $line['partTitle'], 0, 255);
		$row->part_revision = mb_substr((string) $line['partRevision'], 0, 40);
		$row->part_status = (string) $line['partStatus'];
		$row->source_key = mb_substr((string) $line['sourceKey'], 0, 60);
		$row->external_id = ($line['externalId'] === null || $line['externalId'] === '') ? NULL : mb_substr((string) $line['externalId'], 0, 190);
		$row->unit = mb_substr((string) $line['unit'], 0, 20);
		$row->quantity_per_unit = (float) $line['quantityPerUnit'];
		$row->quantity = (float) $line['quantity'];

		if ($line['cut']) {
			$row->cut_pieces = $line['cut']['pieces'];
			$row->cut_length = $line['cut']['length'];
			$row->cut_width = $line['cut']['width'];
			$row->cut_unit = (string) $line['cut']['unit'];
		}

		$row->attributes = count($line['attributes']) ? json_encode($line['attributes'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : NULL;
		$row->unit_weight = $line['unitWeight'];
		$row->unit_cost = $line['unitCost'];
		$row->is_finished_item = $line['isFinishedItem'] ? 1 : 0;
		$row->reason = (string) $line['reason'];
		$row->problem = mb_substr((string) $line['problem'], 0, 500);

		return $row;

	}

	/**
	 * @param array $keys
	 * @param int $revision
	 * @param int $ordering
	 * @return object
	 */
	protected static function emptyFrozenRow(array $keys, $revision, $ordering) {

		$row = new stdClass();

		foreach ($keys as $column => $value) {
			$row->{$column} = $value;
		}

		$row->bom_item_id = NULL;
		$row->part_id = NULL;
		$row->group_title = '';
		$row->kit_name = '';
		$row->part_number = '';
		$row->part_title = '';
		$row->part_revision = '';
		$row->part_status = '';
		$row->source_key = '';
		$row->external_id = NULL;
		$row->unit = '';
		$row->quantity_per_unit = 0;
		$row->quantity = 0;
		$row->cut_pieces = NULL;
		$row->cut_length = NULL;
		$row->cut_width = NULL;
		$row->cut_unit = '';
		$row->attributes = NULL;
		$row->unit_weight = NULL;
		$row->unit_cost = NULL;
		$row->definition_revision = (int) $revision;
		$row->is_finished_item = 0;
		$row->is_manual = 0;
		$row->original_quantity = NULL;
		$row->edited_by = NULL;
		$row->edited_at = NULL;
		$row->is_removed = 0;
		$row->reason = NULL;
		$row->problem = '';
		$row->ordering = (int) $ordering;

		return $row;

	}

	/**
	 * The frozen materials of a legacy order, per position, with the purchasing list and the
	 * totals over the whole order - what the order's Materials tab, the CSV, the PDF and the API show.
	 *
	 * @param int $orderId
	 * @return array {
	 *     positions: array[] [['positionId', 'productTitle', 'quantity', 'lines' => object[]], …],
	 *     flattened: array[], cutList: object[], problems: int, revisionRange: string, hasLines: bool
	 * }
	 */
	public static function getFrozenMaterialsOfOrder($orderId) {

		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT `id`, `product_id`, `quantity`, `price_net`, `weight` FROM `#__cbcheckout_order_positions` WHERE `order_id` = ".intval($orderId)." ORDER BY `id`");
		$positions = $db->loadAssocList() ?: array();

		$db->setQuery("SELECT * FROM `#__cbcheckout_order_bom_lines` WHERE `order_id` = ".intval($orderId)." ORDER BY `position_id`, `ordering`, `id`");
		$lines = $db->loadObjectList() ?: array();

		return self::assembleFrozen($orderId, $positions, $lines, 'position_id');

	}

	/**
	 * The frozen materials of a Commerce order (#__cbx_order_line_bom), in the same shape as
	 * getFrozenMaterialsOfOrder() - one position per order line.
	 *
	 * A line's net price is its line total (quantity included, as a classic position's is); its title
	 * and per-unit weight come from the product snapshot frozen with the line.
	 *
	 * @param int $orderId Commerce order id (#__cbx_order)
	 * @return array @see getFrozenMaterialsOfOrder()
	 */
	public static function getFrozenMaterialsOfCommerce2Order($orderId) {

		if (!ConfigboxUpdateHelper::tableExists('#__cbx_order_line_bom')) {
			return array('hasLines' => false);
		}

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT `id`, `product_id`, `quantity`, `line_total_net`, `product_snapshot` FROM `#__cbx_order_line` WHERE `order_id` = :id ORDER BY `ordering`, `id`", array('id' => (int) $orderId));
		$lineRows = $db->loadAssocList() ?: array();

		$positions = array();
		foreach ($lineRows as $row) {
			$snapshot = json_decode((string) $row['product_snapshot'], true);
			$positions[] = array(
				'id'           => (int) $row['id'],
				'product_id'   => (int) $row['product_id'],
				'quantity'     => (int) $row['quantity'],
				'price_net'    => (float) $row['line_total_net'],
				'weight'       => (is_array($snapshot) && isset($snapshot['weight'])) ? (float) $snapshot['weight'] : null,
				'productTitle' => (is_array($snapshot) && isset($snapshot['title'])) ? (string) $snapshot['title'] : '',
			);
		}

		$db->setPreparedQuery("SELECT * FROM `#__cbx_order_line_bom` WHERE `order_id` = :id ORDER BY `line_id`, `ordering`, `id`", array('id' => (int) $orderId));
		$lines = $db->loadObjectList() ?: array();

		return self::assembleFrozen($orderId, $positions, $lines, 'line_id');

	}

	/**
	 * @param int $orderId
	 * @param array[] $positions
	 * @param object[] $lines
	 * @param string $lineKey
	 * @return array
	 */
	protected static function assembleFrozen($orderId, array $positions, array $lines, $lineKey) {

		$byPosition = array();
		foreach ($lines as $line) {
			$byPosition[(int) $line->{$lineKey}][] = $line;
		}

		$result = array(
			'positions' => array(), 'flattened' => array(), 'cutList' => array(), 'problems' => 0, 'revisionRange' => '', 'hasLines' => count($lines) > 0,
			// The roll-ups over the order: what the parts weigh and cost, against what was sold.
			// null where no line carries the figure - a blank is honest, a zero is a claim.
			'totals' => array('weight' => null, 'cost' => null, 'priceNet' => 0.0, 'margin' => null, 'marginPercent' => null, 'configuratorWeight' => null),
		);
		$revisions = array();
		$activeLines = array();

		foreach ($positions as $position) {

			$positionLines = isset($byPosition[(int) $position['id']]) ? $byPosition[(int) $position['id']] : array();

			$weight = null;
			$cost = null;

			foreach ($positionLines as $line) {
				if ($line->problem !== '' && !$line->is_removed) {
					$result['problems']++;
				}
				if (!$line->is_removed && $line->part_number !== '') {
					$activeLines[] = $line;
					if ($line->unit_weight !== null) {
						$weight = ($weight === null ? 0.0 : $weight) + (float) $line->quantity * (float) $line->unit_weight;
					}
					if ($line->unit_cost !== null) {
						$cost = ($cost === null ? 0.0 : $cost) + (float) $line->quantity * (float) $line->unit_cost;
					}
				}
				if ((int) $line->definition_revision) {
					$revisions[(int) $line->definition_revision] = true;
				}
			}

			// The position's net price and the configurator's own shipping weight, for comparison:
			// a materials weight far from the configurator's is worth seeing.
			//
			// THE PRICE ALREADY INCLUDES THE QUANTITY - the position freezes baseTotalUnreducedNet, which
			// the cart multiplies by the quantity (ConfigboxModelCartposition). Multiplying again showed
			// "of 39,896" for a 2-cabinet position worth 19,948. The weight is the cart's PER-UNIT figure
			// and does need the quantity.
			//
			// A weight of 0 is "the product has no shipping weight set" (the column is NOT NULL, default 0),
			// not a configurator claiming the order weighs nothing - "the configurator says 0 kg" next to
			// 412 kg of parts read as a bug. null, so the comparison is not shown.
			$priceNet = isset($position['price_net']) ? (float) $position['price_net'] : 0.0;
			$configuratorWeight = (isset($position['weight']) && (float) $position['weight'] > 0) ? (float) $position['weight'] * max(1, (int) $position['quantity']) : null;

			$result['totals']['priceNet'] += $priceNet;
			if ($weight !== null) {
				$result['totals']['weight'] = ($result['totals']['weight'] === null ? 0.0 : $result['totals']['weight']) + $weight;
			}
			if ($cost !== null) {
				$result['totals']['cost'] = ($result['totals']['cost'] === null ? 0.0 : $result['totals']['cost']) + $cost;
			}
			if ($configuratorWeight !== null) {
				$result['totals']['configuratorWeight'] = ($result['totals']['configuratorWeight'] === null ? 0.0 : $result['totals']['configuratorWeight']) + $configuratorWeight;
			}

			// The configuration code travels as an attribute of every line; the position shows it once.
			$configurationCode = '';
			foreach ($positionLines as $line) {
				$attributes = self::decodeAttributes($line->attributes);
				if (!empty($attributes['configuration_code'])) {
					$configurationCode = (string) $attributes['configuration_code'];
					break;
				}
			}

			$result['positions'][] = array(
				'positionId'        => (int) $position['id'],
				// A Commerce line brings its title from its product snapshot; a classic position's is in the
				// order's frozen strings.
				'productTitle'      => isset($position['productTitle']) ? $position['productTitle'] : ConfigboxCacheHelper::getOrderTranslation((int) $orderId, 'configbox_strings', 1, $position['product_id']),
				'quantity'          => (int) $position['quantity'],
				'configurationCode' => $configurationCode,
				'lines'             => $positionLines,
				'totals'            => array(
					'weight'             => ($weight === null) ? null : round($weight, 4),
					'cost'               => ($cost === null) ? null : round($cost, 4),
					'priceNet'           => round($priceNet, 4),
					'margin'             => ($cost === null) ? null : round($priceNet - $cost, 4),
					'marginPercent'      => ($cost === null || $priceNet <= 0) ? null : round(($priceNet - $cost) / $priceNet * 100, 2),
					'configuratorWeight' => ($configuratorWeight === null) ? null : round($configuratorWeight, 4),
				),
			);

		}

		// The purchasing list over the whole order, and the cut list.
		$sums = array();
		foreach ($activeLines as $line) {

			$key = $line->part_number.'|'.$line->unit;

			if (!isset($sums[$key])) {
				$sums[$key] = array('partNumber' => $line->part_number, 'partTitle' => $line->part_title, 'unit' => $line->unit, 'quantity' => 0.0, 'externalId' => $line->external_id, 'sourceKey' => $line->source_key);
			}

			$sums[$key]['quantity'] = round($sums[$key]['quantity'] + (float) $line->quantity, 4);

			if ($line->cut_length !== null) {
				$result['cutList'][] = $line;
			}

		}

		$result['flattened'] = array_values($sums);

		$totals = &$result['totals'];
		$totals['priceNet'] = round($totals['priceNet'], 4);
		$totals['weight'] = ($totals['weight'] === null) ? null : round($totals['weight'], 4);
		$totals['configuratorWeight'] = ($totals['configuratorWeight'] === null) ? null : round($totals['configuratorWeight'], 4);
		if ($totals['cost'] !== null) {
			$totals['cost'] = round($totals['cost'], 4);
			$totals['margin'] = round($totals['priceNet'] - $totals['cost'], 4);
			$totals['marginPercent'] = ($totals['priceNet'] > 0) ? round($totals['margin'] / $totals['priceNet'] * 100, 2) : null;
		}
		unset($totals);

		if (count($revisions)) {
			$list = array_keys($revisions);
			sort($list);
			$result['revisionRange'] = (count($list) === 1) ? (string) $list[0] : ($list[0].'-'.end($list));
		}

		return $result;

	}

	/**
	 * A production planner corrects a frozen line: a new quantity, or removed. The original stays
	 * readable, the editor and the time are kept - an audited edit, not a lost one.
	 *
	 * @param int $lineId
	 * @param float|null $quantity The new quantity, or null to leave it
	 * @param bool|null $removed true to remove, false to restore, null to leave it
	 * @return bool Whether a line was changed
	 */
	public static function correctFrozenLine($lineId, $quantity = null, $removed = null) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbcheckout_order_bom_lines` WHERE `id` = ".intval($lineId));
		$line = $db->loadObject();

		if (!$line) {
			return false;
		}

		$update = new stdClass();
		$update->id = (int) $lineId;
		$update->is_manual = 1;
		$update->edited_by = ConfigboxBackOfficeAccounts::getCurrentUserId() ?: NULL;
		$update->edited_at = KenedoTimeHelper::getNormalizedTime('now', 'datetime');

		if ($quantity !== null) {
			if ($line->original_quantity === null) {
				$update->original_quantity = (float) $line->quantity;
			}
			$update->quantity = round((float) $quantity, 4);
			// A corrected line is no longer the resolver's problem to report.
			$update->problem = '';
		}

		if ($removed !== null) {
			$update->is_removed = $removed ? 1 : 0;
		}

		return (bool) $db->updateObject('#__cbcheckout_order_bom_lines', $update, 'id');

	}

	/**
	 * A production planner adds a part to a frozen order position.
	 *
	 * @param int $orderId
	 * @param int $positionId
	 * @param int $partId
	 * @param float $quantity
	 * @return int The new line's id, 0 when the part or position does not exist
	 */
	public static function addFrozenLine($orderId, $positionId, $partId, $quantity) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__cbcheckout_order_positions` WHERE `id` = ".intval($positionId)." AND `order_id` = ".intval($orderId));

		if (!$db->loadResult()) {
			return 0;
		}

		$part = KenedoModel::getModel('ConfigboxModelParts')->getRecord((int) $partId);

		if (!$part) {
			return 0;
		}

		$db->setQuery("SELECT COALESCE(MAX(`ordering`), -1) + 1 FROM `#__cbcheckout_order_bom_lines` WHERE `position_id` = ".intval($positionId));
		$ordering = (int) $db->loadResult();

		$row = self::emptyFrozenRow(array('order_id' => (int) $orderId, 'position_id' => (int) $positionId), 0, $ordering);
		$row->part_id = (int) $part->id;
		$row->part_number = $part->part_number;
		$row->part_title = $part->title;
		$row->part_revision = (string) $part->revision;
		$row->part_status = (string) $part->status;
		$row->external_id = $part->external_id;
		$row->unit = $part->unit;
		$row->quantity_per_unit = 0;
		$row->quantity = round((float) $quantity, 4);
		$row->unit_weight = ($part->weight === null || $part->weight === '') ? NULL : (float) $part->weight;
		$row->unit_cost = ($part->unit_cost === null || $part->unit_cost === '') ? NULL : (float) $part->unit_cost;
		$row->is_manual = 1;
		$row->edited_by = ConfigboxBackOfficeAccounts::getCurrentUserId() ?: NULL;
		$row->edited_at = KenedoTimeHelper::getNormalizedTime('now', 'datetime');
		$row->reason = KText::_('Added by hand');

		$db->insertObject('#__cbcheckout_order_bom_lines', $row, 'id');

		return (int) $row->id;

	}

	/**
	 * The frozen materials as CSV rows: the purchasing list, or every line per position, or the cut
	 * list. Semicolon-separated with a UTF-8 BOM, decimal point - what a spreadsheet in this market
	 * opens without a dialog and what a cut optimiser reads.
	 *
	 * @param int $orderId
	 * @param string $view 'purchasing' | 'lines' | 'cut'
	 * @return string
	 */
	public static function getFrozenMaterialsCsv($orderId, $view = 'purchasing') {

		$frozen = self::getFrozenMaterialsOfOrder($orderId);
		$rows = array();

		if ($view === 'cut') {
			$rows[] = array('Order', 'Position', 'Part number', 'Part', 'Pieces', 'Length', 'Width', 'Unit', 'Quantity', 'Quantity unit');
			foreach ($frozen['positions'] as $position) {
				foreach ($position['lines'] as $line) {
					if ($line->cut_length === null || $line->is_removed) {
						continue;
					}
					$rows[] = array($orderId, $position['positionId'], $line->part_number, $line->part_title, self::formatNumber($line->cut_pieces), self::formatNumber($line->cut_length), ($line->cut_width === null) ? '' : self::formatNumber($line->cut_width), $line->cut_unit, self::formatNumber($line->quantity), $line->unit);
				}
			}
		}
		elseif ($view === 'lines') {
			$rows[] = array('Order', 'Position', 'Product', 'Group', 'Part number', 'Part', 'Quantity', 'Unit', 'Per unit', 'External id', 'Source', 'Revision', 'Attributes', 'Problem');
			foreach ($frozen['positions'] as $position) {
				foreach ($position['lines'] as $line) {
					if ($line->is_removed) {
						continue;
					}
					$rows[] = array($orderId, $position['positionId'], $position['productTitle'], $line->group_title, $line->part_number, $line->part_title, self::formatNumber($line->quantity), $line->unit, self::formatNumber($line->quantity_per_unit), (string) $line->external_id, $line->source_key, $line->part_revision, (string) $line->attributes, $line->problem);
				}
			}
		}
		else {
			$rows[] = array('Order', 'Part number', 'Part', 'Quantity', 'Unit', 'External id', 'Source');
			foreach ($frozen['flattened'] as $sum) {
				$rows[] = array($orderId, $sum['partNumber'], $sum['partTitle'], self::formatNumber($sum['quantity']), $sum['unit'], (string) $sum['externalId'], $sum['sourceKey']);
			}
		}

		$out = "\xEF\xBB\xBF";

		foreach ($rows as $row) {
			$cells = array();
			foreach ($row as $cell) {
				$cell = (string) $cell;
				$cells[] = (strpbrk($cell, ";\"\n\r") !== false) ? '"'.str_replace('"', '""', $cell).'"' : $cell;
			}
			$out .= implode(';', $cells)."\r\n";
		}

		return $out;

	}

	// ---------------------------------------------------------------------------------------------
	// Reference configurations: the regression check
	// ---------------------------------------------------------------------------------------------

	/**
	 * What a reference compares: the purchasing list (part number, unit, quantity) and the problems.
	 * Not the lines by row id - rows get deleted and recreated while the list stays the same, and a
	 * reference is about what production receives, not about how the rows are arranged.
	 *
	 * @param array $resolution From resolve()
	 * @return array {parts: array[], problems: string[]}
	 */
	public static function snapshotForReference(array $resolution) {

		$parts = array();

		foreach ($resolution['flattened'] as $sum) {
			$parts[] = array(
				'partNumber' => $sum['partNumber'],
				'unit'       => $sum['unit'],
				'quantity'   => (float) $sum['quantity'],
			);
		}

		usort($parts, function($a, $b) {
			return strcmp($a['partNumber'].'|'.$a['unit'], $b['partNumber'].'|'.$b['unit']);
		});

		$problems = $resolution['problems'];

		foreach ($resolution['lines'] as $line) {
			if ($line['problem'] !== '') {
				$problems[] = $line['partNumber'].': '.$line['problem'];
			}
		}

		return array('parts' => $parts, 'problems' => array_values($problems));

	}

	/**
	 * Runs one reference: resolves its selections, compares with what it expects, stores the verdict.
	 *
	 * A reference saved without an expected result adopts what it finds - the first run is the
	 * baseline. A selection naming an answer that no longer exists makes the reference `stale`
	 * rather than a fail: the configuration cannot be ordered any more, so the list it would give
	 * says nothing.
	 *
	 * @param int $referenceId
	 * @return array {result: string, diff: array}
	 */
	public static function runReference($referenceId) {

		$model = KenedoModel::getModel('ConfigboxModelBomReferenceConfigs');
		$model->forgetRecord($referenceId);
		$reference = $model->getRecord($referenceId);

		if (!$reference) {
			return array('result' => ConfigboxModelBomReferenceConfigs::RESULT_ERROR, 'diff' => array());
		}

		$selections = json_decode((string) $reference->selections, true);
		$selections = is_array($selections) ? $selections : array();

		$stale = self::findStaleSelections((int) $reference->product_id, $selections);

		if (count($stale)) {
			$diff = array('actual' => null, 'added' => array(), 'removed' => array(), 'changed' => array(), 'problems' => $stale);
			self::storeReferenceRun($referenceId, ConfigboxModelBomReferenceConfigs::RESULT_STALE, $diff);
			return array('result' => ConfigboxModelBomReferenceConfigs::RESULT_STALE, 'diff' => $diff);
		}

		try {
			$resolution = self::resolve((int) $reference->product_id, $selections, 1);
		}
		catch (Throwable $e) {
			KLog::log('Materials: reference '.intval($referenceId).' could not be resolved: '.$e->getMessage(), self::LOG_CHANNEL);
			$diff = array('actual' => null, 'added' => array(), 'removed' => array(), 'changed' => array(), 'problems' => array($e->getMessage()));
			self::storeReferenceRun($referenceId, ConfigboxModelBomReferenceConfigs::RESULT_ERROR, $diff);
			return array('result' => ConfigboxModelBomReferenceConfigs::RESULT_ERROR, 'diff' => $diff);
		}

		$actual = self::snapshotForReference($resolution);
		$expected = json_decode((string) $reference->expected, true);

		if (!is_array($expected) || !isset($expected['parts'])) {
			// The baseline. Adopted, and the run passes by definition.
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__configbox_bom_reference_configs` SET `expected` = :expected WHERE `id` = :id", array('expected' => json_encode($actual, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'id' => (int) $referenceId));
			$db->query();
			$expected = $actual;
		}

		$diff = self::diffSnapshots($expected, $actual);
		$diff['actual'] = $actual;

		$result = (count($diff['added']) || count($diff['removed']) || count($diff['changed']) || count($diff['problems']))
			? ConfigboxModelBomReferenceConfigs::RESULT_DIFFERS
			: ConfigboxModelBomReferenceConfigs::RESULT_PASS;

		self::storeReferenceRun($referenceId, $result, $diff);

		return array('result' => $result, 'diff' => $diff);

	}

	/**
	 * Runs every reference of a product. Called after every change to the product's rows and groups,
	 * and by the CLI.
	 *
	 * @param int $productId
	 * @return array<int, string> reference id => result
	 */
	public static function runReferencesOfProduct($productId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__configbox_bom_reference_configs` WHERE `product_id` = ".intval($productId)." ORDER BY `ordering` ASC, `id` ASC");

		$results = array();

		foreach ($db->loadResultList() ?: array() as $referenceId) {
			$run = self::runReference((int) $referenceId);
			$results[(int) $referenceId] = $run['result'];
		}

		return $results;

	}

	/** @var bool See pauseReferences() */
	protected static $isReferencesPaused = false;

	/**
	 * For work that changes many materials rows at once, like a product import: checking the references after each one
	 * takes long and reports a half-finished list as wrong. Whoever pauses runs them afterwards.
	 *
	 * @param bool $isPaused
	 * @return void
	 */
	public static function pauseReferences($isPaused) {
		self::$isReferencesPaused = (bool) $isPaused;
	}

	/**
	 * Called from the row and group models after a change. Wrapped, because a failing regression
	 * run is a log line and a red badge, never a refused save.
	 *
	 * @param int $productId
	 * @return void
	 */
	public static function runReferencesAfterChange($productId) {

		if (!$productId || self::$isReferencesPaused || KenedoModel::isBeingDeleted('products', $productId)) {
			return;
		}

		try {
			self::runReferencesOfProduct((int) $productId);
		}
		catch (Throwable $e) {
			KLog::log('Materials: the references of product '.intval($productId).' could not be run after a change: '.$e->getMessage(), self::LOG_CHANNEL);
		}

	}

	/**
	 * Accepts a reference's latest actual result as its expected one.
	 *
	 * @param int $referenceId
	 * @return bool Whether there was a run to accept
	 */
	public static function acceptReferenceResult($referenceId) {

		$model = KenedoModel::getModel('ConfigboxModelBomReferenceConfigs');
		$model->forgetRecord($referenceId);
		$reference = $model->getRecord($referenceId);

		if (!$reference) {
			return false;
		}

		$diff = json_decode((string) $reference->last_diff, true);

		if (!is_array($diff) || empty($diff['actual'])) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__configbox_bom_reference_configs` SET `expected` = :expected WHERE `id` = :id", array('expected' => json_encode($diff['actual'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'id' => (int) $referenceId));
		$db->query();

		ConfigboxBomChangesHelper::recordProductChange((int) $reference->product_id, KText::sprintf('Accepted the new result of %s', $model->describeRecord($reference)), array('expected' => json_decode((string) $reference->expected, true)), array('expected' => $diff['actual']));

		self::runReference($referenceId);

		return true;

	}

	/**
	 * @param int $productId
	 * @param array $selections
	 * @return string[] One line per selection that names something gone
	 */
	protected static function findStaleSelections($productId, array $selections) {

		$stale = array();
		$questionIds = ConfigboxAssignmentsHelper::getProductQuestionIds($productId);

		foreach ($selections as $questionId => $selection) {

			$questionId = (int) $questionId;

			if (!isset($questionIds[$questionId]) || !ConfigboxQuestion::questionExists($questionId)) {
				$stale[] = KText::sprintf('Question %s no longer exists', $questionId);
				continue;
			}

			$question = ConfigboxQuestion::getQuestion($questionId);

			if (count($question->answers) && !isset($question->answers[(int) $selection])) {
				$stale[] = KText::sprintf('Answer %s of question %s no longer exists', $selection, $question->title);
			}

		}

		return $stale;

	}

	/**
	 * @param array $expected {parts, problems}
	 * @param array $actual {parts, problems}
	 * @return array {added: array[], removed: array[], changed: array[], problems: string[]}
	 */
	protected static function diffSnapshots(array $expected, array $actual) {

		$key = function($part) { return $part['partNumber'].'|'.$part['unit']; };

		$expectedParts = array();
		foreach ((array) ($expected['parts'] ?? array()) as $part) {
			$expectedParts[$key($part)] = $part;
		}

		$actualParts = array();
		foreach ((array) ($actual['parts'] ?? array()) as $part) {
			$actualParts[$key($part)] = $part;
		}

		$added = array();
		$removed = array();
		$changed = array();

		foreach ($actualParts as $k => $part) {
			if (!isset($expectedParts[$k])) {
				$added[] = $part;
			}
			elseif (abs((float) $expectedParts[$k]['quantity'] - (float) $part['quantity']) > 0.00005) {
				$changed[] = array('partNumber' => $part['partNumber'], 'unit' => $part['unit'], 'from' => (float) $expectedParts[$k]['quantity'], 'to' => (float) $part['quantity']);
			}
		}

		foreach ($expectedParts as $k => $part) {
			if (!isset($actualParts[$k])) {
				$removed[] = $part;
			}
		}

		$expectedProblems = array_values((array) ($expected['problems'] ?? array()));
		$actualProblems = array_values((array) ($actual['problems'] ?? array()));
		$problems = array();

		foreach ($actualProblems as $problem) {
			if (!in_array($problem, $expectedProblems, true)) {
				$problems[] = $problem;
			}
		}

		return array('added' => $added, 'removed' => $removed, 'changed' => $changed, 'problems' => $problems);

	}

	/**
	 * @param int $referenceId
	 * @param string $result
	 * @param array $diff
	 * @return void
	 */
	protected static function storeReferenceRun($referenceId, $result, array $diff) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__configbox_bom_reference_configs` SET `last_result` = :result, `last_run_at` = :at, `last_diff` = :diff WHERE `id` = :id", array(
			'result' => $result,
			'at'     => KenedoTimeHelper::getNormalizedTime('now', 'datetime'),
			'diff'   => json_encode($diff, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
			'id'     => (int) $referenceId,
		));
		$db->query();

		KenedoModel::getModel('ConfigboxModelBomReferenceConfigs')->forgetRecord($referenceId);

	}

	/**
	 * The rows of a product that no reference configuration ever triggers - dead rows, or missing
	 * references; either way worth a look.
	 *
	 * @param int $productId
	 * @return array {rowIds: int[], references: int} rows never applied, and how many references ran
	 */
	public static function findRowsNoReferenceTriggers($productId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `selections` FROM `#__configbox_bom_reference_configs` WHERE `product_id` = ".intval($productId));
		$references = $db->loadAssocList() ?: array();

		$db->setQuery("SELECT `id` FROM `#__configbox_bom_items` WHERE `product_id` = ".intval($productId)." AND `published` = 1");
		$untouched = array_map('intval', $db->loadResultList() ?: array());

		if (!count($references) || !count($untouched)) {
			return array('rowIds' => $untouched, 'references' => count($references));
		}

		$applied = array();

		foreach ($references as $reference) {

			$selections = json_decode((string) $reference['selections'], true);

			try {
				$resolution = self::resolve((int) $productId, is_array($selections) ? $selections : array(), 1);
			}
			catch (Throwable $e) {
				continue;
			}

			foreach ($resolution['lines'] as $line) {
				$applied[(int) $line['rowId']] = true;
			}

			// A row that held and yielded nothing on purpose (a "no part" cell, a quantity of 0)
			// was used as much as one that yielded a line.
			foreach ($resolution['skipped'] as $skipped) {
				if (!empty($skipped['applied'])) {
					$applied[(int) $skipped['rowId']] = true;
				}
			}

		}

		return array(
			'rowIds'     => array_values(array_filter($untouched, function($rowId) use ($applied) { return !isset($applied[$rowId]); })),
			'references' => count($references),
		);

	}

	// ---------------------------------------------------------------------------------------------
	// The gaps report: what a product's list forgets
	// ---------------------------------------------------------------------------------------------

	/**
	 * What is wrong or missing in a product's materials list, in the admin's words.
	 *
	 * Not the resolver's per-configuration problems - these are about the DEFINITION: answers no row
	 * or group ever mentions, rows pointing at parts that are gone from their source or still typed by
	 * hand, references that differ or went stale, rows no reference ever triggers, and a list still in
	 * progress. Each finding names what to open.
	 *
	 * @param int $productId
	 * @return array[] [['level' => 'danger'|'warning'|'info', 'text' => string, 'rowId' => int|null, 'referenceId' => int|null], …]
	 */
	public static function checkProduct($productId) {

		$productId = (int) $productId;
		$findings = array();
		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT `bom_status` FROM `#__configbox_products` WHERE `id` = ".$productId);
		$status = (string) $db->loadResult();

		$rows = self::loadRows($productId);
		$groups = self::loadGroups($productId);
		$rowModel = KenedoModel::getModel('ConfigboxModelBomItems');

		if (!count($rows)) {
			$findings[] = array('level' => 'info', 'text' => KText::_('The product has no materials rows yet.'), 'rowId' => null, 'referenceId' => null);
			return $findings;
		}

		// Parts that are gone from their source, or never confirmed by one; grids with undecided
		// cells; patterns naming no question; empty kits.
		$mentionedByGrid = array();

		foreach ($rows as $row) {

			if (!$row['published']) {
				continue;
			}

			$kind = (string) $row['kind'];
			$rowId = (int) $row['id'];
			$name = $rowModel->describeRecord($rowId);

			// The parts this row can yield: the row's own, every cell's, every kit item's.
			$parts = array();

			if ($kind === ConfigboxModelBomItems::KIND_PART) {

				if (empty($row['part_id'])) {
					$findings[] = array('level' => 'danger', 'text' => KText::sprintf('%s names no part.', $name), 'rowId' => $rowId, 'referenceId' => null);
				}
				else {
					$parts[] = self::partFromRow($row);
				}

			}
			elseif ($kind === ConfigboxModelBomItems::KIND_CHOICE) {

				if (empty($row['row_question_id'])) {
					$findings[] = array('level' => 'danger', 'text' => KText::sprintf('%s names no question to choose by.', $name), 'rowId' => $rowId, 'referenceId' => null);
				}
				else {

					$gaps = self::undecidedCellsOfRow($row);

					if (count($gaps)) {
						$findings[] = array('level' => 'danger', 'text' => KText::sprintf('The grid of %s has %s undecided cells - %s.', $name, count($gaps), implode(', ', array_slice($gaps, 0, 8)).(count($gaps) > 8 ? ', …' : '')), 'rowId' => $rowId, 'referenceId' => null);
					}

					foreach (KenedoPropertyBomchoices::getCells($rowId) as $cell) {
						$mentionedByGrid[$cell['row_answer_id']] = true;
						if ($cell['column_answer_id']) {
							$mentionedByGrid[$cell['column_answer_id']] = true;
						}
						if ($cell['part_id'] !== null) {
							$parts[] = self::loadPart($cell['part_id']);
						}
					}

				}

			}
			elseif ($kind === ConfigboxModelBomItems::KIND_PATTERN) {

				$questions = self::questionsByInternalName($productId);

				foreach (self::placeholdersOfPattern($row['part_number_pattern']) as $placeholder) {
					if (!isset($questions[$placeholder])) {
						$findings[] = array('level' => 'danger', 'text' => KText::sprintf('The pattern of %s names %s, which is no question of the product.', $name, '{'.$placeholder.'}'), 'rowId' => $rowId, 'referenceId' => null);
					}
				}

				if (trim((string) $row['part_number_pattern']) === '') {
					$findings[] = array('level' => 'danger', 'text' => KText::sprintf('%s has no part number pattern.', $name), 'rowId' => $rowId, 'referenceId' => null);
				}

			}
			elseif ($kind === ConfigboxModelBomItems::KIND_KIT) {

				$db->setQuery("SELECT `part_id` FROM `#__configbox_bom_kit_items` WHERE `kit_id` = ".intval($row['kit_id']));
				$kitPartIds = $db->loadResultList() ?: array();

				if (empty($row['kit_id']) || !count($kitPartIds)) {
					$findings[] = array('level' => 'danger', 'text' => KText::sprintf('%s names a kit that holds no parts.', $name), 'rowId' => $rowId, 'referenceId' => null);
				}

				foreach ($kitPartIds as $kitPartId) {
					$parts[] = self::loadPart((int) $kitPartId);
				}

			}
			elseif (ConfigboxBomRowKindRegistry::hasKind($kind)) {

				$kindClass = ConfigboxBomRowKindRegistry::getKind($kind);
				$settings = ConfigboxProviderSettings::readBlob((string) $row['kind_settings']);
				$problem = $kindClass->getConfigurationProblem($settings);

				if ($problem !== '') {
					$findings[] = array('level' => 'danger', 'text' => KText::sprintf('%s is not set up - %s', $name, $problem), 'rowId' => $rowId, 'referenceId' => null);
				}

				foreach ($kindClass->getPossiblePartNumbers($row, $settings) as $number) {
					$part = self::loadPartByNumber($number);
					if (!$part) {
						$findings[] = array('level' => 'danger', 'text' => KText::sprintf('%s names part %s, which the catalogue does not have.', $name, $number), 'rowId' => $rowId, 'referenceId' => null);
					}
					else {
						$parts[] = $part;
					}
				}

			}
			elseif (!in_array($kind, array(ConfigboxModelBomItems::KIND_PART, ConfigboxModelBomItems::KIND_CHOICE, ConfigboxModelBomItems::KIND_PATTERN), true)) {
				$findings[] = array('level' => 'danger', 'text' => KText::sprintf('%s has the kind %s, which this install does not have - a customization is missing.', $name, $kind), 'rowId' => $rowId, 'referenceId' => null);
			}

			foreach ($parts as $part) {

				if ($part === null) {
					continue;
				}

				if ($part['status'] === ConfigboxModelParts::STATUS_OBSOLETE) {
					$findings[] = array('level' => 'danger', 'text' => KText::sprintf('%s points at part %s, which is obsolete.', $name, $part['part_number']), 'rowId' => $rowId, 'referenceId' => null);
				}
				elseif ($part['status'] === ConfigboxModelParts::STATUS_PROVISIONAL) {
					$findings[] = array('level' => 'warning', 'text' => KText::sprintf('%s points at part %s, which no import has confirmed yet.', $name, $part['part_number']), 'rowId' => $rowId, 'referenceId' => null);
				}

				if ($row['rounding'] === ConfigboxModelBomItems::ROUNDING_PACK && (float) $part['pack_size'] <= 0 && $kind !== ConfigboxModelBomItems::KIND_KIT) {
					$findings[] = array('level' => 'danger', 'text' => KText::sprintf('%s rounds to packs, but part %s has no pack size.', $name, $part['part_number']), 'rowId' => $rowId, 'referenceId' => null);
				}

			}

		}

		// Answers no condition mentions. Every answer of a question WITH answers should either be
		// named by some row or group, or be one where the same parts apply whatever is chosen - the
		// report cannot tell the two apart, so it says "mentioned nowhere" and leaves the judgement.
		$mentioned = $mentionedByGrid;

		foreach ($rows as $row) {
			foreach (self::answersNamedByRule($row['rules']) as $answerId) {
				$mentioned[$answerId] = true;
			}
		}
		foreach ($groups as $group) {
			foreach (self::answersNamedByRule($group['rules']) as $answerId) {
				$mentioned[$answerId] = true;
			}
		}

		if (count($mentioned)) {

			$unmentioned = array();

			foreach (ConfigboxAssignmentsHelper::getProductQuestionIds($productId) as $questionId) {

				if (!ConfigboxQuestion::questionExists($questionId)) {
					continue;
				}

				$question = ConfigboxQuestion::getQuestion($questionId);

				if (!count($question->answers)) {
					continue;
				}

				$questionMentioned = false;
				$missing = array();

				foreach ($question->answers as $answer) {
					if (isset($mentioned[(int) $answer->id])) {
						$questionMentioned = true;
					}
					else {
						$missing[] = $answer->title;
					}
				}

				// Only questions the list cares about at all: a question none of whose answers is
				// ever named is a question the list does not depend on, which is fine.
				if ($questionMentioned && count($missing)) {
					$unmentioned[] = KText::sprintf('%s of question %s', implode(', ', $missing), $question->title);
				}

			}

			foreach ($unmentioned as $line) {
				$findings[] = array('level' => 'warning', 'text' => KText::sprintf('No row or group mentions %s. Fine if the same parts apply either way - a gap otherwise.', $line), 'rowId' => null, 'referenceId' => null);
			}

		}

		// Groups that promise something but are never checked.
		$db->setQuery("SELECT COUNT(*) FROM `#__configbox_bom_reference_configs` WHERE `product_id` = ".$productId);
		$referenceCount = (int) $db->loadResult();

		if (!$referenceCount) {
			$findings[] = array('level' => 'warning', 'text' => KText::_('The product has no reference configuration. Nothing will notice when a change to the list changes what an order gets - save one from the materials preview.'), 'rowId' => null, 'referenceId' => null);
		}
		else {

			$db->setQuery("SELECT `id`, `title`, `last_result` FROM `#__configbox_bom_reference_configs` WHERE `product_id` = ".$productId." AND `last_result` <> 'pass' ORDER BY `ordering`");

			foreach ($db->loadAssocList() ?: array() as $reference) {
				$labels = ConfigboxModelBomReferenceConfigs::getResultChoices();
				$level = ($reference['last_result'] === ConfigboxModelBomReferenceConfigs::RESULT_STALE) ? 'warning' : 'danger';
				$findings[] = array('level' => $level, 'text' => KText::sprintf('Reference configuration %s reports %s.', $reference['title'], $labels[$reference['last_result']] ?? $reference['last_result']), 'rowId' => null, 'referenceId' => (int) $reference['id']);
			}

			$dead = self::findRowsNoReferenceTriggers($productId);

			foreach ($dead['rowIds'] as $rowId) {
				$findings[] = array('level' => 'info', 'text' => KText::sprintf('%s is never used by any of the %s reference configurations - a dead row, or a missing reference.', $rowModel->describeRecord($rowId), $dead['references']), 'rowId' => (int) $rowId, 'referenceId' => null);
			}

		}

		if ($status !== 'active') {
			$findings[] = array('level' => 'info', 'text' => KText::_('The list is still in progress, so orders of this product get no materials yet.'), 'rowId' => null, 'referenceId' => null);
		}

		return $findings;

	}

	/**
	 * The combinations of a grid row's axis answers that have no cell, in words.
	 *
	 * @param array $row
	 * @return string[]
	 */
	public static function undecidedCellsOfRow(array $row) {

		$rowAnswers = KenedoPropertyBomchoices::getAnswerNamesOfQuestion((int) $row['row_question_id']);
		$columnAnswers = !empty($row['column_question_id']) ? KenedoPropertyBomchoices::getAnswerNamesOfQuestion((int) $row['column_question_id']) : array(0 => '');

		$decided = array();
		foreach (KenedoPropertyBomchoices::getCells((int) $row['id']) as $cell) {
			$decided[$cell['row_answer_id'].'|'.$cell['column_answer_id']] = true;
		}

		$gaps = array();

		foreach ($rowAnswers as $rowAnswerId => $rowAnswerName) {
			foreach ($columnAnswers as $columnAnswerId => $columnAnswerName) {
				if (!isset($decided[$rowAnswerId.'|'.$columnAnswerId])) {
					$gaps[] = $columnAnswerId ? $rowAnswerName.' / '.$columnAnswerName : $rowAnswerName;
				}
			}
		}

		return $gaps;

	}

	/**
	 * A kit changed: every product whose rows use it gets a history line and its references run.
	 *
	 * @param int $kitId
	 * @param string $summaryTemplate With one %s for the kit's name
	 * @return void
	 */
	public static function noteKitChange($kitId, $summaryTemplate) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `name` FROM `#__configbox_bom_kits` WHERE `id` = ".intval($kitId));
		$name = (string) $db->loadResult();

		$db->setQuery("SELECT DISTINCT `product_id` FROM `#__configbox_bom_items` WHERE `kit_id` = ".intval($kitId));

		foreach ($db->loadResultList() ?: array() as $productId) {
			ConfigboxBomChangesHelper::recordProductChange((int) $productId, sprintf($summaryTemplate, $name), array(), array('kit_id' => (int) $kitId));
			self::runReferencesAfterChange((int) $productId);
		}

	}

	/**
	 * The answer ids a rule names, or none.
	 *
	 * @param string|null $jsonRule
	 * @return int[]
	 */
	protected static function answersNamedByRule($jsonRule) {

		$jsonRule = (string) $jsonRule;

		if ($jsonRule === '' || $jsonRule === '[]') {
			return array();
		}

		// The stored token stream names answers as values of `selected` conditions; the ids that
		// occur are cheaper to collect than to parse, and a false positive here only means an answer
		// counts as mentioned.
		$ids = array();

		if (preg_match_all('/"(?:value|answerId|answer_id)"\s*:\s*"?(\d+)"?/', $jsonRule, $matches)) {
			foreach ($matches[1] as $id) {
				$ids[] = (int) $id;
			}
		}

		return $ids;

	}

	/**
	 * Every product with a materials list, with the count of findings per level - the dashboard's
	 * and the check screen's overview.
	 *
	 * @return array[] [['productId', 'title', 'status', 'rows', 'danger', 'warning', 'info'], …]
	 */
	public static function checkAllProducts() {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `product_id`, COUNT(*) AS `rows` FROM `#__configbox_bom_items` GROUP BY `product_id`");
		$counts = $db->loadAssocList() ?: array();

		$products = KenedoModel::getModel('ConfigboxModelProducts');
		$report = array();

		foreach ($counts as $count) {

			$product = $products->getRecord((int) $count['product_id']);

			if (!$product) {
				continue;
			}

			$findings = self::checkProduct((int) $product->id);
			$levels = array('danger' => 0, 'warning' => 0, 'info' => 0);

			foreach ($findings as $finding) {
				$levels[$finding['level']]++;
			}

			$report[] = array(
				'productId' => (int) $product->id,
				'title'     => $product->title,
				'status'    => (string) $product->bom_status,
				'rows'      => (int) $count['rows'],
				'danger'    => $levels['danger'],
				'warning'   => $levels['warning'],
				'info'      => $levels['info'],
			);

		}

		return $report;

	}

	/**
	 * How many products have a reference that does not pass, or a published row pointing at an
	 * obsolete part - the dashboard's number. Two cheap queries, not a full check per product.
	 *
	 * @return int
	 */
	public static function countProductsInTrouble() {
		return count(self::getProductsInTrouble());
	}

	/**
	 * The products countProductsInTrouble() counts: a reference configuration that no longer passes,
	 * or a published row pointing at an obsolete part.
	 *
	 * @return int[] Product ids
	 */
	public static function getProductsInTrouble() {

		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT DISTINCT `product_id` FROM `#__configbox_bom_reference_configs` WHERE `last_result` IN ('differs', 'error')");
		$products = array_map('intval', $db->loadResultList() ?: array());

		$db->setQuery("SELECT DISTINCT `row`.`product_id` FROM `#__configbox_bom_items` AS `row` INNER JOIN `#__configbox_parts` AS `part` ON `part`.`id` = `row`.`part_id` WHERE `row`.`published` = 1 AND `part`.`status` = '".ConfigboxModelParts::STATUS_OBSOLETE."'");
		$products = array_merge($products, array_map('intval', $db->loadResultList() ?: array()));

		return array_values(array_unique($products));

	}

	// ---------------------------------------------------------------------------------------------
	// Replacing a part everywhere
	// ---------------------------------------------------------------------------------------------

	/**
	 * Points every row, grid cell and kit item at another part, in one transaction, logged per
	 * product. The old part is left in the catalogue - obsoleting or deleting it is a separate,
	 * visible step.
	 *
	 * @param int $fromPartId
	 * @param int $toPartId
	 * @return array {rows: int, cells: int, kitItems: int}
	 * @throws KenedoValidationException when either part does not exist or they are the same
	 */
	public static function replacePart($fromPartId, $toPartId) {

		$parts = KenedoModel::getModel('ConfigboxModelParts');
		$from = $parts->getRecord((int) $fromPartId);
		$to = $parts->getRecord((int) $toPartId);

		if (!$from || !$to) {
			throw new KenedoValidationException(KText::_('Pick the part to replace and the part to replace it with.'));
		}

		if ((int) $from->id === (int) $to->id) {
			throw new KenedoValidationException(KText::_('That is the same part.'));
		}

		$db = KenedoPlatform::getDb();
		$db->startTransaction();

		try {

			$db->setQuery("SELECT `id`, `product_id` FROM `#__configbox_bom_items` WHERE `part_id` = ".intval($from->id));
			$rows = $db->loadAssocList() ?: array();

			$db->setQuery("UPDATE `#__configbox_bom_items` SET `part_id` = ".intval($to->id)." WHERE `part_id` = ".intval($from->id));
			$db->query();

			$db->setQuery("UPDATE `#__configbox_bom_item_choices` SET `part_id` = ".intval($to->id)." WHERE `part_id` = ".intval($from->id));
			$db->query();
			$cells = $db->getAffectedRows();

			$db->setQuery("UPDATE `#__configbox_bom_kit_items` SET `part_id` = ".intval($to->id)." WHERE `part_id` = ".intval($from->id));
			$db->query();
			$kitItems = $db->getAffectedRows();

			$perProduct = array();
			foreach ($rows as $row) {
				$perProduct[(int) $row['product_id']] = isset($perProduct[(int) $row['product_id']]) ? $perProduct[(int) $row['product_id']] + 1 : 1;
			}

			foreach ($perProduct as $productId => $count) {
				ConfigboxBomChangesHelper::recordProductChange($productId, KText::sprintf('Replaced part %s with %s on %s rows', $from->part_number, $to->part_number, $count), array('part_id' => (int) $from->id), array('part_id' => (int) $to->id));
			}

			$db->commitTransaction();

		}
		catch (Throwable $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		KenedoModel::getModel('ConfigboxModelBomItems')->forgetRecords();

		foreach (array_keys($perProduct) as $productId) {
			self::runReferencesAfterChange($productId);
		}

		return array('rows' => count($rows), 'cells' => (int) $cells, 'kitItems' => (int) $kitItems);

	}

	// ---------------------------------------------------------------------------------------------
	// Where things are used - for the delete guards and where-used
	// ---------------------------------------------------------------------------------------------

	/**
	 * The materials rows, grid cells and kit items that point at a part, in words.
	 *
	 * @param int $partId
	 * @return string[]
	 */
	public static function describeUsesOfPart($partId) {

		$partId = intval($partId);
		$uses = array();
		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT `id` FROM `#__configbox_bom_items` WHERE `part_id` = ".$partId);
		$rowModel = KenedoModel::getModel('ConfigboxModelBomItems');

		foreach ($db->loadResultList() ?: array() as $rowId) {
			if (!KenedoModel::isBeingDeleted('bomitems', $rowId)) {
				$uses[] = $rowModel->describeRecord($rowId);
			}
		}

		$db->setQuery("SELECT DISTINCT `bom_item_id` FROM `#__configbox_bom_item_choices` WHERE `part_id` = ".$partId);

		foreach ($db->loadResultList() ?: array() as $rowId) {
			if (!KenedoModel::isBeingDeleted('bomitems', $rowId)) {
				$uses[] = KText::sprintf('a cell of %s', $rowModel->describeRecord($rowId));
			}
		}

		$db->setQuery("SELECT `kit`.`id`, `kit`.`name` FROM `#__configbox_bom_kit_items` AS `item` INNER JOIN `#__configbox_bom_kits` AS `kit` ON `kit`.`id` = `item`.`kit_id` WHERE `item`.`part_id` = ".$partId);

		foreach ($db->loadAssocList() ?: array() as $kit) {
			if (!KenedoModel::isBeingDeleted('bomkits', $kit['id'])) {
				$uses[] = KText::sprintf('kit %s', $kit['name']);
			}
		}

		// A pattern row CAN yield the part when the part's number starts with the pattern's fixed
		// beginning - the best a where-used can say about a number built at resolve time.
		$db->setQuery("SELECT `part_number` FROM `#__configbox_parts` WHERE `id` = ".$partId);
		$partNumber = (string) $db->loadResult();

		if ($partNumber !== '') {

			$db->setQuery("SELECT `id`, `part_number_pattern` FROM `#__configbox_bom_items` WHERE `kind` = '".ConfigboxModelBomItems::KIND_PATTERN."' AND `part_number_pattern` <> ''");

			foreach ($db->loadAssocList() ?: array() as $row) {
				$prefix = (string) strstr((string) $row['part_number_pattern'], '{', true);
				if ($prefix === '' || strpos($partNumber, $prefix) === 0) {
					if (!KenedoModel::isBeingDeleted('bomitems', $row['id'])) {
						$uses[] = KText::sprintf('possibly %s, by its pattern %s', $rowModel->describeRecord($row['id']), $row['part_number_pattern']);
					}
				}
			}

			// A custom kind names the parts it can yield.
			$customKinds = array_keys(ConfigboxBomRowKindRegistry::getKinds());

			if (count($customKinds)) {

				$db->setPreparedQuery("SELECT `id`, `kind`, `kind_settings`, `product_id`, `quantity` FROM `#__configbox_bom_items` WHERE `kind` IN (:kinds)", array('kinds' => $customKinds));

				foreach ($db->loadAssocList() ?: array() as $row) {
					$kindClass = ConfigboxBomRowKindRegistry::getKind($row['kind']);
					$numbers = $kindClass->getPossiblePartNumbers($row, ConfigboxProviderSettings::readBlob((string) $row['kind_settings']));
					if (in_array($partNumber, $numbers, true) && !KenedoModel::isBeingDeleted('bomitems', $row['id'])) {
						$uses[] = $rowModel->describeRecord($row['id']);
					}
				}

			}

		}

		return $uses;

	}

	/**
	 * The grids whose cells are keyed on an answer, in words.
	 *
	 * @param int $answerId
	 * @return string[]
	 */
	public static function describeUsesOfAnswer($answerId) {

		$answerId = intval($answerId);
		$uses = array();
		$db = KenedoPlatform::getDb();
		$rowModel = KenedoModel::getModel('ConfigboxModelBomItems');

		$db->setQuery("SELECT DISTINCT `bom_item_id` FROM `#__configbox_bom_item_choices` WHERE `y` = ".$answerId." OR `x` = ".$answerId);

		foreach ($db->loadResultList() ?: array() as $rowId) {
			if (!KenedoModel::isBeingDeleted('bomitems', $rowId)) {
				$uses[] = KText::sprintf('the grid of %s', $rowModel->describeRecord($rowId));
			}
		}

		return $uses;

	}

	/**
	 * The materials rows that use a question outside a rule: as a grid axis, or as the source of an
	 * attribute.
	 *
	 * @param int $questionId
	 * @return string[]
	 */
	public static function describeUsesOfQuestion($questionId) {

		$questionId = intval($questionId);
		$uses = array();
		$db = KenedoPlatform::getDb();
		$rowModel = KenedoModel::getModel('ConfigboxModelBomItems');

		$db->setQuery("SELECT `id` FROM `#__configbox_bom_items` WHERE `row_question_id` = ".$questionId." OR `column_question_id` = ".$questionId);

		foreach ($db->loadResultList() ?: array() as $rowId) {
			if (!KenedoModel::isBeingDeleted('bomitems', $rowId)) {
				$uses[] = KText::sprintf('the grid of %s', $rowModel->describeRecord($rowId));
			}
		}

		$db->setQuery("SELECT `bom_item_id`, `name` FROM `#__configbox_bom_item_attributes` WHERE `question_id` = ".$questionId);

		foreach ($db->loadAssocList() ?: array() as $attribute) {
			if (!KenedoModel::isBeingDeleted('bomitems', $attribute['bom_item_id'])) {
				$uses[] = KText::sprintf('attribute %s of %s', $attribute['name'], $rowModel->describeRecord($attribute['bom_item_id']));
			}
		}

		// A pattern names a question by its internal name, in braces - WITHIN THE QUESTION'S OWN
		// PRODUCT. Internal names are unique per product, not per store: a "width" on the shelving
		// unit is not the "width" the Workbench's pattern reads, and treating it as such made the
		// one undeletable while the other's list existed.
		$db->setQuery("SELECT `q`.`internal_name`, `p`.`product_id` FROM `#__configbox_questions` AS `q` INNER JOIN `#__configbox_pages` AS `p` ON `p`.`id` = `q`.`page_id` WHERE `q`.`id` = ".$questionId);
		$question = $db->loadAssoc();
		$internalName = $question ? (string) $question['internal_name'] : '';
		$productId = $question ? (int) $question['product_id'] : 0;

		if ($internalName !== '' && $productId) {

			$db->setPreparedQuery("SELECT `id` FROM `#__configbox_bom_items` WHERE `product_id` = :product AND `kind` = :kind AND `part_number_pattern` LIKE :placeholder", array('product' => $productId, 'kind' => ConfigboxModelBomItems::KIND_PATTERN, 'placeholder' => '%{'.$internalName.'}%'));

			foreach ($db->loadResultList() ?: array() as $rowId) {
				if (!KenedoModel::isBeingDeleted('bomitems', $rowId)) {
					$uses[] = KText::sprintf('the part number pattern of %s', $rowModel->describeRecord($rowId));
				}
			}

			// The product's configuration code pattern reads the same placeholders.
			$db->setPreparedQuery("SELECT `configuration_code_pattern` FROM `#__configbox_products` WHERE `id` = :product AND `configuration_code_generator` = 'pattern' AND `configuration_code_pattern` LIKE :placeholder", array('product' => $productId, 'placeholder' => '%{'.$internalName.'}%'));

			// Not where the whole product goes: its pattern goes with it
			if ($db->loadResult() && !KenedoModel::isBeingDeleted('products', $productId)) {
				$uses[] = KText::sprintf('the configuration code pattern of product %s', $productId);
			}

			// A custom row kind names questions in its settings (the run length's source).
			$db->setPreparedQuery("SELECT `id`, `kind`, `kind_settings` FROM `#__configbox_bom_items` WHERE `product_id` = :product AND `kind_settings` LIKE :name", array('product' => $productId, 'name' => '%'.$internalName.'%'));

			foreach ($db->loadAssocList() ?: array() as $row) {
				if (!ConfigboxBomRowKindRegistry::hasKind((string) $row['kind']) || KenedoModel::isBeingDeleted('bomitems', $row['id'])) {
					continue;
				}
				foreach (ConfigboxProviderSettings::parseBlob((string) $row['kind_settings']) as $value) {
					if (trim((string) $value) === $internalName) {
						$uses[] = KText::sprintf('the settings of %s', $rowModel->describeRecord($row['id']));
						break;
					}
				}
			}

		}

		return $uses;

	}

	/**
	 * A frozen line's attributes, from the JSON the freeze wrote.
	 *
	 * @param string|null $json
	 * @return string[]
	 */
	public static function decodeAttributes($json) {

		if ($json === null || $json === '') {
			return array();
		}

		$decoded = json_decode((string) $json, true);

		return is_array($decoded) ? $decoded : array();

	}

	// ---------------------------------------------------------------------------------------------
	// Seeding a list from the answers' SKUs
	// ---------------------------------------------------------------------------------------------

	/**
	 * Turns a product's answer SKUs into a starting point for its materials list: for every answer
	 * that carries a SKU, a part with that number - created provisional when the catalogue has none
	 * - and a row "1 x that part when this answer is chosen". Idempotent: an answer whose part is
	 * already named by a row whose condition names the answer is skipped, so running it twice adds
	 * nothing, and a list that has been edited since keeps its edits.
	 *
	 * Today's flat SKU list is what most shops have; this is what makes it a list to refine rather
	 * than a screen to fill from nothing.
	 *
	 * @param int $productId
	 * @return array {answers: int, partsCreated: int, rowsCreated: int, skipped: int}
	 * @throws KenedoValidationException when the product does not exist
	 */
	public static function seedFromSkus($productId) {

		$productId = (int) $productId;
		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT `id` FROM `#__configbox_products` WHERE `id` = ".$productId);

		if (!$db->loadResult()) {
			throw new KenedoValidationException(KText::_('There is no such product.'));
		}

		$db->setQuery("
			SELECT `a`.`id`, `a`.`question_id`, `a`.`sku`, `a`.`internal_name`
			FROM `#__configbox_answers` AS `a`
			INNER JOIN `#__configbox_questions` AS `q` ON `q`.`id` = `a`.`question_id`
			INNER JOIN `#__configbox_pages` AS `p` ON `p`.`id` = `q`.`page_id`
			WHERE `p`.`product_id` = ".$productId." AND `a`.`sku` <> ''
			ORDER BY `q`.`ordering` ASC, `a`.`ordering` ASC, `a`.`id` ASC
		");
		$answers = $db->loadAssocList() ?: array();

		$counts = array('answers' => count($answers), 'partsCreated' => 0, 'rowsCreated' => 0, 'skipped' => 0);

		if (!count($answers)) {
			return $counts;
		}

		$parts = KenedoModel::getModel('ConfigboxModelParts');

		// The rows that already name an answer with their part, so a second run adds nothing.
		$existing = array();
		foreach (self::loadRows($productId) as $row) {
			if ($row['kind'] === ConfigboxModelBomItems::KIND_PART && !empty($row['part_id'])) {
				foreach (self::answersNamedByRule($row['rules']) as $answerId) {
					$existing[$answerId.'|'.(int) $row['part_id']] = true;
				}
			}
		}

		// Through the entity API's pipeline, so every guard, default and hook a form save runs also
		// runs here - the change log, the references, the rule's authoring form.
		foreach ($answers as $answer) {

			$sku = trim((string) $answer['sku']);
			$part = $parts->getRecordByPartNumber($sku);

			if (!$part) {

				$created = ConfigboxEntityApiHelper::create('part', array(
					'part_number' => mb_substr($sku, 0, 100),
					'title'       => ($answer['internal_name'] !== '') ? (string) $answer['internal_name'] : $sku,
					'unit'        => 'pc',
					'status'      => ConfigboxModelParts::STATUS_PROVISIONAL,
				));
				$counts['partsCreated']++;

				$part = $parts->getRecord((int) $created['id']);

			}

			if (isset($existing[(int) $answer['id'].'|'.(int) $part->id])) {
				$counts['skipped']++;
				continue;
			}

			ConfigboxEntityApiHelper::create('materials-row', array(
				'product_id' => $productId,
				'kind'       => ConfigboxModelBomItems::KIND_PART,
				'part_id'    => (int) $part->id,
				'measure'    => ConfigboxModelBomItems::MEASURE_QUANTITY,
				'quantity'   => 1,
				'rounding'   => ConfigboxModelBomItems::ROUNDING_NONE,
				'rules'      => array('all' => array(array('question' => (int) $answer['question_id'], 'operator' => '==', 'value' => (int) $answer['id']))),
				'note'       => KText::sprintf('Seeded from the SKU of answer %s', ($answer['internal_name'] !== '') ? $answer['internal_name'] : $answer['id']),
				'published'  => 1,
			));
			$counts['rowsCreated']++;

		}

		return $counts;

	}

	// ---------------------------------------------------------------------------------------------
	// Who may see what
	// ---------------------------------------------------------------------------------------------

	/**
	 * Whether the current admin user may see part costs and the cost roll-up. Purchase prices are
	 * the one thing on a materials list many shops will not show every back-office user, so on the
	 * hosts with a user hierarchy it is super-user only; a standalone or Magento admin is trusted.
	 *
	 * @return bool
	 */
	public static function currentUserMaySeeCosts() {

		$platform = KenedoPlatform::getName();

		if ($platform == 'joomla' || $platform == 'wordpress') {
			return (bool) KenedoPlatform::p()->platformUserIsSuperUser((int) KenedoPlatform::p()->getUserId());
		}

		return true;

	}

	// ---------------------------------------------------------------------------------------------
	// Small helpers
	// ---------------------------------------------------------------------------------------------

	/**
	 * A number as a person reads it on a screen or in a PDF: the language's decimal mark and digit grouping, no
	 * trailing zeros, at most four decimals - "197,46" in a German back office. Files and data a machine reads
	 * (CSV, the ERP hand-over, stored attributes) keep formatNumber().
	 *
	 * @param float $value
	 * @return string
	 */
	public static function formatNumberForReader($value) {
		return ConfigboxCurrencyHelper::getFormattedDecimal((float) $value, 4);
	}

	/**
	 * A number as a machine reads it: a dot, no grouping, no trailing zeros, at most four decimals.
	 *
	 * @param float $value
	 * @return string
	 */
	public static function formatNumber($value) {
		$text = number_format((float) $value, 4, '.', '');
		$text = rtrim(rtrim($text, '0'), '.');
		return ($text === '' || $text === '-0') ? '0' : $text;
	}

}
