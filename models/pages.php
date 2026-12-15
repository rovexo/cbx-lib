<?php
defined('CB_VALID_ENTRY') or die();

/**
 * @method ConfigboxRecordPage|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordPage[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWritePage getDataFromRequest()
 */
class ConfigboxModelPages extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'page';
	}

	function getTableName() {
		return '#__configbox_pages';
	}

	function getTableKey() {
		return 'id';
	}

	function getChildModel() {
		return 'ConfigboxModelQuestions';
	}

    function getChildModelForeignKey() {
        return 'page_id';
    }

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array(
			'name'=>'id',
			'type'=>'id',
			'default'=>0,
			'label'=>KText::_('ID'),
			'positionList'=>1,
			'canSortBy'=>true,
			'positionForm'=>100,
		);

		$propDefs['general_start'] = array(
			'name'=>'general_start',
			'type'=>'groupstart',
			'title'=>KText::_('General'),
			'toggle'=>true,
			'defaultState'=>'opened',
			'notes'=>KText::_('GROUP_NOTE_PAGE_GENERAL', ''),
			'positionForm'=>200,
		);

		$propDefs['title'] = array(
			'name'=>'title',
			'label'=>KText::_('Title'),
			'type'=>'translatable',
			'langType'=>3,
			'required'=>1,
			'positionList'=>10,
			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'adminpages',
			'canSortBy'=>true,
			'positionForm'=>300,
			'apiTitle'=>'Title',
			'apiDescription'=>'The page heading, and its label in the configurator\'s step navigation.',
		);

		$propDefs['published'] = array(
			'name'=>'published',
			'label'=>KText::_('LABEL_PAGE_ACTIVE'),
			'default'=>1,
			'type'=>'published',
			'positionList'=>40,
			'canSortBy'=>true,
			'addDropdownFilter'=>true,
			'listCellWidth'=>'60px',
			'positionForm'=>500,
		);

		$propDefs['general_end'] = array(
			'name'=>'general_end',
			'type'=>'groupend',
			'positionForm'=>600,
		);

		$propDefs['display_start'] = array(
			'name'=>'display_start',
			'type'=>'groupstart',
			'title'=>KText::_('Display'),
			'toggle'=>true,
			'defaultState'=>'closed',
			'notes'=>KText::_('GROUP_NOTE_PAGE_DISPLAY', ''),
			'positionForm'=>700,
		);

		// Declared, not branched: 'platforms' names where these exist, and the runtime filter in KenedoModel::getProperties() enforces it. Not on magento2.
		$propDefs['label'] = array(
			'name'=>'label',
			'platforms' => array('joomla', 'standalone', 'wordpress'),
			'label'=>KText::_('LABEL_SEF_SEGMENT'),
			'tooltip'=>KText::_('TOOLTIP_PAGE_SEF_SEGMENT'),
			'required'=>0,
			'type'=>'translatable',
			'langType'=>18,
			'positionForm'=>800,
			'apiTitle'=>'URL segment',
			'apiDescription'=>'The page\'s slug in configurator URLs. Generated from the title when left empty; must be unique within the product.',
		);

		$propDefs['layoutname'] = array(
			'name'=>'layoutname',
			'label'=>KText::_('Template'),
			'type'=>'pseudojoin',
			'isPseudoJoin'=>true,

			'propNameKey'=>'value',
			'propNameDisplay'=>'title',

			'modelClass'=>'ConfigboxModelTemplates',
			'modelMethod'=>'getConfiguratorPageTemplates',

			'default'=>'default',

			'tooltip'=>KText::_('If you have custom templates for configurator pages set you can choose one here to display the page in a custom design.'),
			'required'=>0,
			'positionForm'=>1000,
		);

		$propDefs['css_classes'] = array(
			'name'=>'css_classes',
			'label'=>KText::_('CSS Classes'),
			'tooltip'=>KText::_('The CSS classes entered here will be set for the wrapping DIV element of the configurator page.'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>1100,
			'apiTitle'=>'CSS classes',
			'apiDescription'=>'Space-separated classes added to the page\'s wrapper element in the storefront. Presentation only.',
		);

		$propDefs['product_id'] = array(
			'name'=>'product_id', 'nullable' => false,
			'label'=>KText::_('Product'),
			'type'=>'join',

			'propNameKey'=>'id',
			'propNameDisplay'=>'title',
			'defaultlabel'=>KText::_('Select Product'),

			'modelClass'=>'ConfigboxModelProducts',
			'modelMethod'=>'getFilterSelectData',

			'joinAdditionalProps'=>array(
				array('propertyName'=>'published', 				'selectAliasOverride'=>'product_published'),
				array('propertyName'=>'title', 					'selectAliasOverride'=>'product_title'),
				array('propertyName'=>'visualization_type', 	'selectAliasOverride'=>'visualization_type'),
				array('propertyName'=>'use_recurring_pricing'),
			),

			'parent'=>1,
			'required'=>1,
			'positionList'=>20,
			'canSortBy'=>true,
			'addDropdownFilter'=>true,
			'listCellWidth'=>'200px',
			'positionForm'=>1150,
			'apiTitle'=>'Product',
			'apiDescription'=>'The product this page belongs to. Pages are the configurator\'s steps, in `ordering` sequence.',
		);

		$propDefs['description'] = array(
			'name'=>'description',
			'label'=>KText::_('LABEL_PAGE_DESCRIPTION'),
			'type'=>'translatable',
			'langType'=>13,
			'required'=>0,
			'options'=>'USE_HTMLEDITOR ALLOW_HTML',
			'positionForm'=>400,
			'apiTitle'=>'Intro content',
			'apiDescription'=>'Rich text rendered above the page\'s questions. Accepts HTML.',
		);

		$propDefs['display_end'] = array(
			'name'=>'display_end',
			'type'=>'groupend',
			'positionForm'=>1200,
		);


		$propDefs['ordering'] = array(
			'name'=>'ordering', 'dataType' => 'int',
			'label'=>KText::_('Ordering'),
			'type'=>'ordering',
			'group'=>'product_id',
			'positionList'=>5,
			'canSortBy'=>true,
			'positionForm'=>1800,
		);

		return $propDefs;

	}

	/**
	 * Auto-fills empty URL segments (label) and runs the parent prepare method.
	 *
	 * @see ConfigboxModelPages::fillEmptyUrlSegments
	 * @param object $data
	 * @return bool
	 */
	function prepareForStorage($data) {

		// In case we got labels (CB for Magento doesn't), auto-fill labels if nec.
		$props = $this->getProperties();
		if (!empty($props['label'])) {
			$this->fillEmptyUrlSegments($data);
		}

		return parent::prepareForStorage($data);
	}

	/**
	 * Checks for duplicate URL segments (label) and runs the parent checks.
	 * Copies old URL segments into the old_labels table if all checks are ok.
	 *
	 * THROWS on refusal, never returns false (exceptions conversion). Callers catch
	 * KenedoValidationException; comparing the return value against false is dead code.
	 *
	 * @see ConfigboxModelPages::checkForDuplicateUrlSegment
	 * @param object $data
	 * @param string $context
	 * @return true
	 * @throws KenedoValidationException carrying one issue per refused field
	 */
	function validateData($data, $context = '') {

		$response = parent::validateData($data, $context);

		if ($response === false) {
			return false;
		}

		$response = $this->checkForDuplicateUrlSegment($data);

		if ($response === false) {
			return false;
		}

		$this->storeOldUrlSegments($data);

		return true;

	}

	/**
	 * Checks if CB questions are assigned to that page.
	 *
	 * @param $id
	 * @return bool
	 */
	function canDelete($id) {

		$db = KenedoPlatform::getDb();

		// No LIMIT 1 any more: under a cascading delete the first question found may well be one the
		// cascade is taking down too, and the answer then depends on whether ANY of them survives it.
		// @see KenedoModel::isBeingDeleted
		$query = "SELECT `id` FROM `#__configbox_questions` WHERE `page_id` = ".intval($id);
		$db->setQuery($query);
		$result = $this->firstIdNotBeingDeleted($db->loadResultList(), 'questions');

		if (!$result) {
			return true;
		}
		else {
			throw new KenedoValidationException(KText::_('Could not delete the page, because it contains questions.'));
		}
	}

	/**
	 * Removes old URL segments for that page
	 * @param int $id
	 * @return bool
	 */
	function afterDelete($id) {
		$db = KenedoPlatform::getDb();
		$query = "DELETE FROM `#__configbox_oldlabels` WHERE `key` = ".(int)$id." AND `type` = 18";
		$db->setQuery($query);
		$db->query();
		return true;
	}

	/**
	 * Helper method for prepareForStorage().
	 * Auto-fills empty URL Segment fields (property is called label)
	 *
	 * @param object $data Data object as coming in to prepareForStorage
	 */
	protected function fillEmptyUrlSegments(&$data) {

		if (KenedoPlatform::getName() == 'magento2') {
			return;
		}

		$tags = KenedoLanguageHelper::getActiveLanguageTags();

		foreach ($tags as $tag) {

			// Prepare keys for readablity
			$segmentKey = KenedoLanguageHelper::getTranslationKey('label', $tag);
			$titleKey = KenedoLanguageHelper::getTranslationKey('title', $tag);

			if (empty($data->$segmentKey)) {

				// Get the corresponding title value. Cast for the same reason as the identical block in
				// ConfigboxModelProducts: a language the request did not carry arrives as NULL, and
				// trim(NULL) is deprecated on 8.4 and a TypeError in PHP 9.
				$autoValue = isset($data->$titleKey) ? (string)$data->$titleKey : '';

				// Make the value URL-friendly: letters in plain Latin (Ström -> stroem, not strm)
				$autoValue = ConfigboxUrlSegmentHelper::fromTitle($autoValue, $tag);
				// If nothing is left of the value, use the current datetime
				if(trim(str_replace('-','',$autoValue)) == '') {
					$autoValue = KenedoTimeHelper::getFormatted('NOW','datetime');
				}

				// Set the label to the auto value
				$data->$segmentKey = $autoValue;

			}
		}

	}

	/**
	 * Helper method for validateData(). Checks if provided URL segment (label) is already used in other pages of
	 * the same product.
	 * @param $data
	 * @return bool
	 */
	protected function checkForDuplicateUrlSegment($data) {

		if (KenedoPlatform::getName() == 'magento2') {
			return true;
		}

		$languages = KenedoLanguageHelper::getActiveLanguages();

		$db = KenedoPlatform::getDb();

		foreach ($languages as $language) {

			// Prepare label value for convenience
			$segmentValue = $data->{KenedoLanguageHelper::getTranslationKey('label', $language->tag)};

			$query = "
			SELECT str.text AS title
			FROM `#__configbox_pages` AS page
			LEFT JOIN `#__configbox_products` AS p ON p.id = page.product_id
			LEFT JOIN `#__configbox_strings` AS str ON str.key = page.id AND str.type = 3 AND str.language_tag = '".$db->getEscaped($language->tag)."'
			LEFT JOIN `#__configbox_strings` AS catlabel ON catlabel.key = page.id AND catlabel.type = 18 AND catlabel.language_tag = '".$db->getEscaped($language->tag)."'
			WHERE catlabel.text = '".$db->getEscaped($segmentValue)."' AND p.id = ".intval($data->product_id)." AND page.id != ".intval($data->id)."
			LIMIT 1";

			$db->setQuery($query);
			$title = $db->loadResult();
			if ($title) {
				throw $this->refuse('label', KText::sprintf('PAGE_FEEDBACK_SEF_SEGMENT_TAKEN', $segmentValue, $title, $language->label));
			}

		}

		return true;

	}

	/**
	 * Checks if the URL segment has changed. If so, the methods stores a copy in the oldlabels table.
	 * @param object $data
	 */
	protected function storeOldUrlSegments($data) {

		if (KenedoPlatform::getName() == 'magento2') {
			return;
		}

		// In case of inserts, don't act
		if ($this->isInsert($data)) {
			return;
		}

		// Get the current URL segments (The ones that will get replaced)
		$db = KenedoPlatform::getDb();
		$query = "
		SELECT segment.text, segment.language_tag, p.product_id
		FROM `#__configbox_strings` AS segment
		LEFT JOIN `#__configbox_pages` AS p ON p.id = ".intval($data->id)."
		WHERE segment.key = ".intval($data->id)." AND segment.type = 18 AND p.id = ".intval($data->id);
		$db->setQuery($query);
		$currentSegments = $db->loadObjectList('language_tag');

		// Get the active languages
		$languages = KenedoLanguageHelper::getActiveLanguages();

		foreach ($languages as $language) {

			// Prepare segment value for convenience
			$newSegment = $data->{KenedoLanguageHelper::getTranslationKey('label', $language->tag)};
			$currentSegment = !empty($currentSegments[$language->tag]->text) ? $currentSegments[$language->tag]->text : '';

			if ($currentSegment && $newSegment != $currentSegment) {
				$query = "
					REPLACE INTO `#__configbox_oldlabels` (`key`, `type`, `label`, `language_tag`, `created`, `prod_id`)
					VALUES (".intval($data->id).", 18, '".$db->getEscaped($currentSegment)."', '".$db->getEscaped($language->tag)."', ".time().", ".intval($currentSegments[$language->tag]->product_id).")";
				$db->setQuery($query);
				$db->query();
			}

		}

	}

}