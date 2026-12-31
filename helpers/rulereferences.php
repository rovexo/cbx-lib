<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Where a question or an answer is NAMED by a rule - across every model that carries one.
 *
 * A rule is a JSON string in a column, so nothing in the database knows that the rule on question 12
 * refers to answer 340. The delete guards have to find out by scanning, and until now each guard
 * spelled out the two tables it knew: `cbx_questions.rules` and `cbx_answers.rules`. The
 * first model to carry a rule that was neither - the materials list, whose rows and groups say WHEN a
 * part is needed - would have been invisible to them. An answer named only there could be deleted,
 * and a dangling reference in a rule is not an error: the rule fails quietly and hides whatever it
 * governs (see KenedoPropertyRule::check()). For a materials list that is a part silently missing
 * from an order.
 *
 * So the scan asks the models instead. Every model with a KenedoPropertyRule is a place a rule can
 * live, whichever release or customization added it, and this helper is the ONE list of them.
 *
 * @see ConfigboxModelAnswers::canDelete, ConfigboxModelQuestions::getDeletionOrDisablingIssues
 */
class ConfigboxRuleReferencesHelper {

	/**
	 * @var array[]|null Memoised: [['model' => KenedoModel, 'property' => KenedoPropertyRule], …]
	 */
	protected static $ruleProperties = null;

	/**
	 * Every rule property of every model, component and customization alike.
	 *
	 * Walks the model files the way ConfigboxTypeGenerator::getModels() does, but keeps every model
	 * that has a rule property whether or not it opted into the entity API - a customization model
	 * with a rule and no entity name is still a place an answer can be referenced from.
	 *
	 * @return array[] [['model' => KenedoModel, 'property' => KenedoPropertyRule], …]
	 */
	public static function getRuleProperties() {

		if (self::$ruleProperties !== null) {
			return self::$ruleProperties;
		}

		self::$ruleProperties = array();

		// The component's models by short name (a model that moved under the namespace is one of them)
		$componentFiles = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Mvc\ClassLocator::class)->getCoreShortNames('model');
		$customFiles = glob(KenedoPlatform::p()->getDirCustomization().'/models/*.php') ?: array();

		$seen = array();

		foreach (array_merge($componentFiles, $customFiles) as $file) {

			$base = strtolower(basename($file, '.php'));

			// A customization model with a stock basename shadows the stock one; one class either way.
			if (isset($seen[$base])) {
				continue;
			}
			$seen[$base] = true;

			try {
				$model = KenedoModel::getModel('ConfigboxModel'.$base);
			}
			catch (Throwable $e) {
				// A model that cannot load is not a reason to abandon a delete guard - the guard
				// would be looking for rules in a table that cannot be read anyway.
				KLog::log('Rule reference scan skipped model "'.$base.'" - it could not be loaded: '.$e->getMessage(), 'warning');
				continue;
			}

			// models/ also holds a few legacy classes that are not Kenedo models at all (option.php,
			// for one) and know nothing of properties.
			if (!($model instanceof KenedoModel) || $model->getTableName() == '') {
				continue;
			}

			foreach ($model->getProperties() as $property) {
				if (is_a($property, 'KenedoPropertyRule')) {
					// Several models can have one table: a store's that extends one of ours has the same rules
					self::$ruleProperties[$model->getTableName().'.'.$property->propertyName] ??= array('model' => $model, 'property' => $property);
				}
			}

		}

		self::$ruleProperties = array_values(self::$ruleProperties);

		return self::$ruleProperties;

	}

	/**
	 * The records whose rule names the given answer, and which survive the current deletion scope.
	 *
	 * @param int $answerId
	 * @return array[] [['model' => KenedoModel, 'id' => int, 'description' => string], …]
	 */
	public static function findRulesNamingAnswer($answerId) {
		return self::findRulesNaming('answer', $answerId);
	}

	/**
	 * The records whose rule names the given question, and which survive the current deletion scope.
	 *
	 * @param int $questionId
	 * @return array[] [['model' => KenedoModel, 'id' => int, 'description' => string], …]
	 */
	public static function findRulesNamingQuestion($questionId) {
		return self::findRulesNaming('question', $questionId);
	}

	/**
	 * @param string $recordType 'answer' or 'question'
	 * @param int $recordId
	 * @return array[]
	 */
	protected static function findRulesNaming($recordType, $recordId) {

		$recordId = intval($recordId);
		$found = array();

		if ($recordId === 0) {
			return $found;
		}

		$db = KenedoPlatform::getDb();

		foreach (self::getRuleProperties() as $entry) {

			/** @var KenedoModel $model */
			$model = $entry['model'];
			/** @var KenedoPropertyRule $property */
			$property = $entry['property'];

			$table = $model->getTableName();
			$key = $model->getTableKey();
			$column = $property->propertyName;

			// A LIKE on the id is a pre-filter only - the id may mean something else in the string.
			// The rule parser decides below.
			$db->setQuery("SELECT `".$key."` AS `id`, `".$column."` AS `rule` FROM `".$table."` WHERE `".$column."` LIKE '%".$recordId."%'");
			$candidates = $db->loadAssocList();

			if (!$candidates) {
				continue;
			}

			foreach ($candidates as $candidate) {

				// A cascading delete takes the referenced records down alongside the rule holders -
				// the answers of a product before its questions, say. Only a rule on a record that
				// SURVIVES the operation is a reason to stop. @see KenedoModel::isBeingDeleted
				if (KenedoModel::isBeingDeleted($model->getModelName(), $candidate['id'])) {
					continue;
				}

				if ($recordType === 'answer') {
					$names = ConfigboxRulesHelper::ruleContainsAnswer($candidate['rule'], $recordId);
				}
				else {
					$names = ConfigboxRulesHelper::ruleContainsQuestion($candidate['rule'], $recordId);
				}

				if ($names) {
					$found[] = array(
						'model'       => $model,
						'id'          => (int) $candidate['id'],
						'description' => $model->describeRecord($candidate['id']),
					);
				}

			}

		}

		return $found;

	}

	/**
	 * Forgets the memoised model list - for tests and for code that adds a model at runtime.
	 * @return void
	 */
	public static function forget() {
		self::$ruleProperties = null;
	}

}
