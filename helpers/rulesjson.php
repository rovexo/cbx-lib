<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Walks the stored JSON of a rule or a calculation formula.
 *
 * Both are the same shape: a list of items in which conditions (or terms) alternate with
 * combinators (or operators), a nested list is a bracket, and a Function term carries its
 * parameters as a list of such lists. Every reader that has to touch each condition or term -
 * a migration rewriting the vocabulary, the transfer import re-aiming ids - walks that shape, and
 * this is the one place the walk is written down.
 *
 * Nothing here knows what a condition or a term MEANS; that is the type classes' business
 * (ConfigboxCondition, ConfigboxCalcTerm). The walk hands each item to a callback and puts back
 * what the callback returns.
 *
 * @see ConfigboxRulesHelper::getConditionsCode()      the engine's own walk (encoded)
 * @see ConfigboxCalculation::getTermsCode()            same for formulas
 * @see ConfigboxProductTransferImportHelper::remapJsonReferences()
 */
class ConfigboxRulesJsonHelper {

	/**
	 * The rule as HTML (ConfigboxRulesHelper::getRuleHtml) with its combinator chips worded like the
	 * editor's AND/OR blueprints, in the reader's language.
	 *
	 * The engine writes a combinator chip's text as the stored kind, verbatim: a rule the editor saved
	 * read "OR", one written through the authoring vocabulary (MCP, entity API, the demo seeds) "or",
	 * and neither followed the back office's language while the blueprints next to them did.
	 *
	 * The back office writes it: questions and answers are named whether they are published or not, so a rule in a
	 * product that is still being built does not read "[deleted question #id]".
	 *
	 * @param string|array $rule       The stored rule (JSON) or its decoded form
	 * @param bool         $forEditing As getRuleHtml's second parameter
	 * @return string
	 * @see ConfigboxDraftVisibility::runShowingEverything()
	 */
	public static function getRuleHtml($rule, $forEditing = true) {

		if (empty($rule)) {
			return '';
		}

		$html = (string) ConfigboxDraftVisibility::runShowingEverything(function() use ($rule, $forEditing) {
			return ConfigboxRulesHelper::getRuleHtml($rule, $forEditing);
		});

		return self::localizeCombinators($html);
	}

	/**
	 * Rewrites the text of every combinator chip in rule HTML to the localized AND/OR.
	 *
	 * @param string $html
	 * @return string
	 */
	public static function localizeCombinators($html) {
		$words = array(
			'and' => KText::_('RULE_COMBINATOR_AND', 'AND'),
			'or' => KText::_('RULE_COMBINATOR_OR', 'OR'),
		);
		return preg_replace_callback(
			'#(<span\b[^>]*\bclass="item combinator"[^>]*\bdata-kind="(and|or)"[^>]*>)\s*[^<]*(</span>)#i',
			function($match) use ($words) {
				return $match[1].hsc($words[strtolower($match[2])]).$match[3];
			},
			$html
		);
	}

	/**
	 * Applies $callback to every condition or term in the tree and returns the rewritten tree.
	 *
	 * Brackets recurse, combinators and operators pass through untouched, and a Function term's
	 * parameters (each a list of items) recurse as well. Items stored in the pre-3.6 shape that
	 * nests the fields under `data` are flattened first, so a callback always sees a flat item.
	 *
	 * @param array    $items    A json-decoded rule or formula (or a bracket's contents)
	 * @param callable $callback function(array $item): array
	 * @return array
	 */
	public static function walk(array $items, $callback) {

		foreach ($items as $index => $item) {

			if (!is_array($item)) {
				continue;
			}

			// A nested list is a bracket
			if (!isset($item['type']) || $item['type'] === 'bracket') {
				$items[$index] = self::walk($item, $callback);
				continue;
			}

			$type = strtolower((string) $item['type']);

			if ($type === 'combinator' || $type === 'operator' || $type === 'negation') {
				continue;
			}

			$item = self::flattenLegacyData($item);

			if ($type === 'function' && !empty($item['parameters']) && is_array($item['parameters'])) {
				foreach ($item['parameters'] as $parameterIndex => $parameterItems) {
					if (is_array($parameterItems)) {
						$item['parameters'][$parameterIndex] = self::walk($parameterItems, $callback);
					}
				}
			}

			$items[$index] = call_user_func($callback, $item);

		}

		return $items;

	}

	/**
	 * The pre-3.6 term shape kept the fields under `data` ({"type":…,"data":{…}}); the engine still
	 * flattens it on read. Writers emit the flat shape only.
	 *
	 * @param array $item
	 * @return array
	 */
	public static function flattenLegacyData(array $item) {

		if (!empty($item['data']) && is_array($item['data'])) {
			foreach ($item['data'] as $key => $value) {
				$item[$key] = $value;
			}
			unset($item['data']);
		}

		return $item;

	}

	/**
	 * Rewrites one item from the vocabulary older editors and authoring paths wrote to the current
	 * one. Idempotent: an item already in the current vocabulary comes back unchanged.
	 *
	 *   - the `data` wrapper is flattened (see flattenLegacyData)
	 *   - a QuestionProperty field `selectedAnswer.id` or `selection` becomes `selected` - the one
	 *     field that names the selection, whatever the question type
	 *   - a QuestionProperty term's `fieldPath` becomes `field`, the same key rules use
	 *   - a QuestionProperty item's `questionId` becomes an int (the editor used to store strings),
	 *     except the formula's "regarding" marker
	 *
	 * @param array $item A flat condition or term
	 * @return array
	 */
	public static function normalizeItem(array $item) {

		$item = self::flattenLegacyData($item);

		if (!isset($item['type']) || strtolower((string) $item['type']) !== 'questionproperty') {
			return $item;
		}

		if (isset($item['fieldPath'])) {
			if (!isset($item['field'])) {
				$item['field'] = $item['fieldPath'];
			}
			unset($item['fieldPath']);
		}

		if (isset($item['field']) && in_array($item['field'], array('selectedAnswer.id', 'selection'), true)) {
			$item['field'] = 'selected';
		}

		if (isset($item['questionId']) && is_numeric($item['questionId'])) {
			$item['questionId'] = (int) $item['questionId'];
		}

		return $item;

	}

	/**
	 * A stored rule or formula rewritten to the current vocabulary, or null when there was nothing
	 * to change (so a caller can skip the write).
	 *
	 * @param string|null $json
	 * @return string|null
	 */
	public static function normalize($json) {

		if ($json === null || trim((string) $json) === '' || $json === '[]') {
			return null;
		}

		$items = json_decode($json, true);

		if (!is_array($items)) {
			return null;
		}

		$rewritten = self::walk($items, array('ConfigboxRulesJsonHelper', 'normalizeItem'));

		$rewrittenJson = json_encode($rewritten);

		return ($rewrittenJson === $json) ? null : $rewrittenJson;

	}

	/**
	 * Rewrites every rule or formula in one table column to the current vocabulary, the way migration
	 * 3.8.26 did for the rules on questions and answers and the formulas: rows are read once, the ones
	 * normalize() changes are written back 200 at a time as one prepared UPDATE ... SET col = CASE id
	 * WHEN ? THEN ? ... END inside one transaction, and a value that does not decode as JSON is left as
	 * it is and named in the migration log. Idempotent - a second run finds nothing to rewrite.
	 *
	 * For a migration (3.8.29 runs it over every `rule`-typed column a model declares) and for a
	 * customization update script whose own table holds rule JSON that no model declares.
	 *
	 * @param string $table  With the #__ prefix placeholder
	 * @param string $column
	 * @param string $what   Names a row in the log ("question rule", "my table rule")
	 * @param string $tag    Prefixes the log lines (the migration version, usually)
	 * @return array{rows: int, rewritten: int}
	 */
	public static function normalizeColumn($table, $column, $what, $tag) {

		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT `id`, `".$column."` AS `json` FROM `".$table."` WHERE `".$column."` IS NOT NULL AND `".$column."` <> '' AND `".$column."` <> '[]'");
		$rows = $db->loadObjectList();

		$rewritten = 0;

		$db->startTransaction();

		try {

			$pending = array();

			$flush = function() use (&$pending, &$rewritten, $db, $table, $column) {
				if (count($pending) == 0) {
					return;
				}
				$params = array();
				foreach ($pending as $id => $json) {
					$params[] = (int) $id;
					$params[] = $json;
				}
				$db->setPreparedQuery(
					"UPDATE `".$table."` SET `".$column."` = CASE `id`".str_repeat(" WHEN ? THEN ?", count($pending))." END"
					." WHERE `id` IN (".implode(',', array_keys($pending)).")",
					$params
				);
				$db->query();
				$rewritten += count($pending);
				$pending = array();
			};

			foreach ($rows as $row) {

				if (json_decode($row->json, true) === null) {
					KLog::log($tag.': '.$what.' '.$row->id.' is not valid JSON and was left as it is: '.$row->json, 'upgrade_errors');
					continue;
				}

				$normalized = self::normalize($row->json);

				if ($normalized === null) {
					continue;
				}

				$pending[(int) $row->id] = $normalized;

				if (count($pending) >= 200) {
					$flush();
				}

			}

			$flush();

			$db->commitTransaction();

		}
		catch (Throwable $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		KLog::log($tag.': rewrote '.$rewritten.' of '.count($rows).' '.$what.'s in '.$table.'.'.$column.' to the current vocabulary.', 'upgrade_errors');

		return array('rows' => count($rows), 'rewritten' => $rewritten);

	}

	/**
	 * A stored rule or formula with every record id it holds pointed at the copies in $copyIds -
	 * the product transfer import's half of what product copy does through the type classes'
	 * getCopiedConditionData() / getCopiedTermData().
	 *
	 * Question and calculation items go through their type class's remap, which knows which of
	 * their values are ids (the question condition's `value` is an answer id only for an
	 * answer-taking question). Every other type - a site's own condition or term - gets the
	 * generic treatment: the keys `questionId`, `answerId` and `calcId` are ids wherever they
	 * appear. The import cannot copy calculations the way product copy does (it already created
	 * them from the package), which is why the Calculation types are handled here rather than
	 * through their copy methods.
	 *
	 * @param string|null $json
	 * @param array       $copyIds As produced by KenedoModel::recordCopyId
	 * @return string|null NULL when there was nothing to rewrite
	 */
	public static function remapReferences($json, array $copyIds) {

		if ($json === null || trim((string) $json) === '' || $json === '[]') {
			return null;
		}

		$items = json_decode($json, true);

		if (!is_array($items)) {
			return null;
		}

		$rewritten = self::walk($items, function($item) use ($copyIds) {

			$item = ConfigboxRulesJsonHelper::normalizeItem($item);
			$type = strtolower((string) $item['type']);

			if ($type === 'questionproperty') {
				// Through the factory, which loads the condition classes - they are not autoloaded, and
				// on an import nothing has touched a rule before this runs. The condition's remap is a
				// superset of the term's (a term has no `value`), so one call serves both.
				return ConfigboxCondition::getCondition('QuestionProperty')->getCopiedConditionData($item, $copyIds);
			}

			if ($type === 'datedifference') {
				return ConfigboxCondition::getCondition('DateDifference')->getCopiedConditionData($item, $copyIds);
			}

			if ($type === 'calculation') {
				// The condition names its calculation `calcId`, the term `value`
				if (!empty($item['calcId']) && is_numeric($item['calcId'])) {
					$item['calcId'] = KenedoModel::getCopiedId($copyIds, 'calculations', (int) $item['calcId']);
				}
				if (!empty($item['value']) && is_numeric($item['value'])) {
					$item['value'] = KenedoModel::getCopiedId($copyIds, 'calculations', (int) $item['value']);
				}
				return $item;
			}

			foreach (array('questionId' => 'questions', 'answerId' => 'answers', 'calcId' => 'calculations') as $key => $model) {
				if (!empty($item[$key]) && is_numeric($item[$key])) {
					$item[$key] = KenedoModel::getCopiedId($copyIds, $model, (int) $item[$key]);
				}
			}

			return $item;

		});

		return json_encode($rewritten);

	}

}
