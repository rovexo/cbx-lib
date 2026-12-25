<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Releasing what the storefront builder added: the checks before it, and the release.
 *
 * Releasing publishes the drafts of ONE product (the product, its pages, questions, answers and media), and the
 * product lists it is to appear in. A working copy is written back over its product instead
 * (ConfigboxBuilderWorkingCopy::release()). Only an administrator does it, with a button; the assistant has no tool
 * for it. What the check finds never stops it: the administrator decides ("Release anyway").
 *
 * Events: `onBeforeReleaseProduct` ($productId, $drafts, $listIds, $workingCopyOf) - an observer that returns false
 * stops the release; `onAfterReleaseProduct` (the same). $workingCopyOf is the product a working copy replaces, 0 for
 * anything else; $productId is the copy before the release, and the product after it.
 * A store's own checks are `onValidateProduct` (ConfigboxProductVerificationHelper::verify()).
 */
class ConfigboxBuilderRelease {

	/** Entity => its model, in the order of publishing: the product last, so that visitors never see half of it */
	const MODELS = array(
		'product-media' => 'ConfigboxModelProductMedia',
		'answer'        => 'ConfigboxModelAnswers',
		'question'      => 'ConfigboxModelQuestions',
		'page'          => 'ConfigboxModelPages',
		'product'       => 'ConfigboxModelProducts',
	);

	/** Entity => type of its title in #__configbox_strings */
	const TITLE_TYPES = array('product' => 1, 'page' => 3, 'question' => 4, 'answer' => 5);

	/**
	 * What the administrator should know before releasing.
	 *
	 * @param int $productId
	 * @return array{isNew: bool, drafts: array, count: int, blockers: string[], warnings: string[], price: float|null, hasPrices: bool,
	 *               storeWarnings: string[], missingTexts: array<string, int>, lists: array[], changes: array|null}
	 *         `storeWarnings`: what the store's own checks say. `changes`: for a working copy, ConfigboxBuilderWorkingCopy::getChanges().
	 */
	public static function getReport($productId) {

		$drafts = ConfigboxDraftVisibility::getDraftsOfProduct($productId);
		$changes = ConfigboxBuilderWorkingCopy::getChanges($productId);
		$isNew = isset($drafts['product']) && !$changes;

		$check = ConfigboxDraftVisibility::runWith(true, function() use ($productId) {
			return ConfigboxProductVerificationHelper::verify($productId);
		});

		$messages = array('blocker' => array(), 'warning' => array(), 'store' => array());

		foreach ($check['findings'] as $finding) {
			if ($finding['code'] === ConfigboxProductVerificationHelper::CODE_STORE_CHECK) {
				$messages['store'][] = (string) $finding['message'];
			}
			// "Not published" is what a draft is
			elseif (isset($messages[$finding['severity']]) && $finding['code'] !== 'product-unpublished') {
				$messages[$finding['severity']][] = (string) $finding['message'];
			}
		}

		return array(
			'isNew'        => $isNew,
			'drafts'       => $drafts,
			'count'        => array_sum(array_map('count', $drafts)),
			'blockers'     => $messages['blocker'],
			'warnings'     => $messages['warning'],
			'storeWarnings' => $messages['store'],
			'price'        => isset($check['pricing']['total']['net']) ? (float) $check['pricing']['total']['net'] : null,
			'hasPrices'    => self::hasPrices($productId),
			'missingTexts' => self::countMissingTexts($productId),
			'lists'        => $isNew ? self::getLists($productId) : array(),
			'changes'      => $changes,
		);
	}

	/**
	 * @param int   $productId
	 * @param int[] $listIds The product lists a NEW product is to appear in; not looked at for a public one
	 * @return int The product that is public now: for a working copy the one it stood for
	 * @throws KenedoValidationException
	 */
	public static function release($productId, array $listIds) {

		$drafts = ConfigboxDraftVisibility::getDraftsOfProduct($productId);

		if (count($drafts) === 0) {
			throw new KenedoValidationException(KText::_('BUILDER_NOTHING_HIDDEN', 'There is nothing hidden here to release.'));
		}

		$copy = ConfigboxBuilderWorkingCopy::getByCopy($productId);
		$workingCopyOf = $copy ? (int) $copy->product_id : 0;
		$answers = KenedoObserver::triggerEvent('onBeforeReleaseProduct', array($productId, $drafts, $listIds, $workingCopyOf));

		if (in_array(false, (array) $answers, true)) {
			throw new KenedoValidationException(KText::_('BUILDER_RELEASE_STOPPED', 'This store has a check of its own that stopped the release.'));
		}

		if ($copy) {
			$productId = ConfigboxBuilderWorkingCopy::release($productId);
			KenedoObserver::triggerEvent('onAfterReleaseProduct', array($productId, $drafts, $listIds, $workingCopyOf));
			return $productId;
		}

		$db = KenedoPlatform::getDb();
		$db->startTransaction();

		try {

			if (isset($drafts['product'])) {
				self::assignLists($productId, $listIds);
				$listDrafts = array_values(array_filter($listIds, function($listId) {
					return ConfigboxDraftVisibility::isDraft('product-list', $listId);
				}));
				KenedoModel::getModel('ConfigboxModelLists')->publish($listDrafts, true);
			}

			foreach (self::MODELS as $entity => $modelName) {
				if (isset($drafts[$entity])) {
					KenedoModel::getModel($modelName)->publish($drafts[$entity], true);
				}
			}

			// Whatever is published now is no draft any more
			ConfigboxDraftVisibility::removeStaleRows();

			$db->commitTransaction();
		}
		catch (Throwable $e) {
			$db->rollbackTransaction();
			ConfigboxDraftVisibility::forgetReadRecords();
			throw $e;
		}

		ConfigboxCacheHelper::purgeCache();
		KenedoObserver::triggerEvent('onAfterReleaseProduct', array($productId, $drafts, $listIds, 0));

		return (int) $productId;
	}

	/**
	 * @param int $productId
	 * @return bool Whether anything in the product costs something: many start at nothing until the first choice
	 */
	protected static function hasPrices($productId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT 1 FROM `#__configbox_products` WHERE `id` = ? AND (`baseprice` <> 0 OR `baseprice_recurring` <> 0)", array($productId));

		if ($db->loadResult()) {
			return true;
		}

		$db->setPreparedQuery("
			SELECT 1
			FROM `#__configbox_questions` AS q
			INNER JOIN `#__configbox_pages` AS p ON p.`id` = q.`page_id`
			LEFT JOIN `#__configbox_answers` AS a ON a.`question_id` = q.`id`
			WHERE p.`product_id` = ? AND (q.`calcmodel` > 0 OR q.`calcmodel_recurring` > 0 OR a.`price` <> 0 OR a.`price_recurring` <> 0 OR a.`calcmodel` > 0 OR a.`calcmodel_recurring` > 0)
			LIMIT 1", array($productId));

		return (bool) $db->loadResult();
	}

	/**
	 * How many titles of the product have no text in a language of the store.
	 *
	 * @param int $productId
	 * @return array<string, int> Name of the language => number, languages without a gap left out
	 */
	protected static function countMissingTexts($productId) {

		$db = KenedoPlatform::getDb();
		$ids = array('product' => array((int) $productId));

		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_pages` WHERE `product_id` = ?", array($productId));
		$ids['page'] = array_map('intval', (array) $db->loadResultList());

		$db->setPreparedQuery("
			SELECT q.`id` FROM `#__configbox_questions` AS q
			INNER JOIN `#__configbox_pages` AS p ON p.`id` = q.`page_id` WHERE p.`product_id` = ?", array($productId));
		$ids['question'] = array_map('intval', (array) $db->loadResultList());

		$db->setPreparedQuery("
			SELECT a.`id` FROM `#__configbox_answers` AS a
			INNER JOIN `#__configbox_questions` AS q ON q.`id` = a.`question_id`
			INNER JOIN `#__configbox_pages` AS p ON p.`id` = q.`page_id` WHERE p.`product_id` = ?", array($productId));
		$ids['answer'] = array_map('intval', (array) $db->loadResultList());

		$missing = array();

		foreach (KenedoLanguageHelper::getActiveLanguages() as $language) {

			$count = 0;

			foreach (self::TITLE_TYPES as $entity => $type) {

				if (count($ids[$entity]) === 0) {
					continue;
				}

				$db->setPreparedQuery("
					SELECT COUNT(*) FROM `#__configbox_strings`
					WHERE `type` = :type AND `language_tag` = :tag AND `text` <> '' AND `key` IN (:ids)", array('type' => $type, 'tag' => $language->tag, 'ids' => $ids[$entity]));
				$count += count($ids[$entity]) - (int) $db->loadResult();
			}

			if ($count > 0) {
				$missing[$language->label] = $count;
			}
		}

		return $missing;
	}

	/**
	 * @param int $productId
	 * @return array[] id, title, isDraft, isChosen
	 */
	protected static function getLists($productId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT l.`id`, l.`published`, MAX(x.`id`) AS `assignment`
			FROM `#__configbox_lists` AS l
			LEFT JOIN `#__configbox_xref_list_product` AS x ON x.`list_id` = l.`id` AND x.`product_id` = ?
			GROUP BY l.`id`, l.`published`
			ORDER BY l.`id`", array($productId));

		$lists = array();

		foreach ((array) $db->loadObjectList() as $row) {

			$isDraft = ConfigboxDraftVisibility::isDraft('product-list', (int) $row->id);

			// A list the store switched off itself stays its business
			if (!$row->published && !$isDraft) {
				continue;
			}

			$lists[] = array(
				'id'       => (int) $row->id,
				'title'    => ConfigboxBuilderAssistant::getTitle('product-list', (int) $row->id),
				'isDraft'  => $isDraft,
				'isChosen' => !empty($row->assignment),
			);
		}

		return $lists;
	}

	/**
	 * Puts the product on these lists and takes it off the others the dialog offered.
	 *
	 * @param int   $productId
	 * @param int[] $listIds
	 */
	protected static function assignLists($productId, array $listIds) {

		$db = KenedoPlatform::getDb();

		foreach (self::getLists($productId) as $list) {

			$isWanted = in_array($list['id'], $listIds, true);

			if ($isWanted && !$list['isChosen']) {
				$db->setPreparedQuery("
					INSERT INTO `#__configbox_xref_list_product` (`list_id`, `product_id`, `ordering`)
					SELECT ?, ?, COALESCE(MAX(`ordering`), 0) + 10 FROM `#__configbox_xref_list_product` WHERE `list_id` = ?", array($list['id'], $productId, $list['id']));
				$db->query();
			}
			elseif (!$isWanted && $list['isChosen']) {
				$db->setPreparedQuery("DELETE FROM `#__configbox_xref_list_product` WHERE `list_id` = ? AND `product_id` = ?", array($list['id'], $productId));
				$db->query();
			}
		}
	}

}
