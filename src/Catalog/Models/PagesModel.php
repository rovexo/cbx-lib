<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Models;

use ConfigboxRecordPage;
use ConfigboxUrlSegmentHelper;
use ConfigboxWritePage;
use KenedoPlatform;
use Rovexo\CbxCore\Catalog\Models\PagesModel as ConfigboxModelPages;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Platform\HostCommerce;
use Rovexo\CbxCore\Framework\Platform\OnlyWhere;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use stdClass;

use function intval;

/**
 * @method ConfigboxRecordPage|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordPage[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWritePage getDataFromRequest()
 */
#[LegacyName('ConfigboxModelPages')]
class PagesModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'pages';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'page';
    }

    public function getTableName()
    {
        return '#__cbx_pages';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getChildModel()
    {
        return 'ConfigboxModelQuestions';
    }

    public function getChildModelForeignKey()
    {
        return 'page_id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id',
            'type' => 'id',
            'default' => 0,
            'label' => KText::_('ID'),
            'positionList' => 1,
            'canSortBy' => true,
            'positionForm' => 100,
        ];

        $propDefs['general_start'] = [
            'name' => 'general_start',
            'type' => 'groupstart',
            'title' => KText::_('General'),
            'toggle' => true,
            'defaultState' => 'opened',
            'notes' => KText::_('GROUP_NOTE_PAGE_GENERAL', ''),
            'positionForm' => 200,
        ];

        $propDefs['title'] = [
            'name' => 'title',
            'label' => KText::_('Title'),
            'type' => 'translatable',
            'langType' => 3,
            'required' => 1,
            'positionList' => 10,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminpages',
            'canSortBy' => true,
            'positionForm' => 300,
            'apiTitle' => 'Title',
            'apiDescription' => 'The page heading, and its label in the configurator\'s step navigation.',
        ];

        $propDefs['published'] = [
            'name' => 'published',
            'label' => KText::_('LABEL_PAGE_ACTIVE'),
            'default' => 1,
            'type' => 'published',
            'positionList' => 40,
            'canSortBy' => true,
            'addDropdownFilter' => true,
            'listCellWidth' => '60px',
            'positionForm' => 500,
        ];

        $propDefs['general_end'] = [
            'name' => 'general_end',
            'type' => 'groupend',
            'positionForm' => 600,
        ];

        $propDefs['display_start'] = [
            'name' => 'display_start',
            'type' => 'groupstart',
            'title' => KText::_('Display'),
            'toggle' => true,
            'defaultState' => 'closed',
            'notes' => KText::_('GROUP_NOTE_PAGE_DISPLAY', ''),
            'positionForm' => 700,
        ];

        // Declared, not branched: 'platforms' says where the field has a place. @see OnlyWhere
        $propDefs['label'] = [
            'name' => 'label',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('LABEL_SEF_SEGMENT'),
            'tooltip' => KText::_('TOOLTIP_PAGE_SEF_SEGMENT'),
            'required' => 0,
            'type' => 'translatable',
            'langType' => 18,
            'positionForm' => 800,
            'apiTitle' => 'URL segment',
            'apiDescription' => 'The page\'s slug in configurator URLs. Generated from the title when left empty; must be unique within the product.',
        ];

        $propDefs['layoutname'] = [
            'name' => 'layoutname',
            'label' => KText::_('Template'),
            'type' => 'pseudojoin',
            'isPseudoJoin' => true,

            'propNameKey' => 'value',
            'propNameDisplay' => 'title',

            'modelClass' => 'ConfigboxModelTemplates',
            'modelMethod' => 'getConfiguratorPageTemplates',

            'default' => 'default',

            'tooltip' => KText::_('If you have custom templates for configurator pages set you can choose one here to display the page in a custom design.'),
            'required' => 0,
            'positionForm' => 1000,
        ];

        $propDefs['css_classes'] = [
            'name' => 'css_classes',
            'label' => KText::_('CSS Classes'),
            'tooltip' => KText::_('The CSS classes entered here will be set for the wrapping DIV element of the configurator page.'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 1100,
            'apiTitle' => 'CSS classes',
            'apiDescription' => 'Space-separated classes added to the page\'s wrapper element in the storefront. Presentation only.',
        ];

        $propDefs['product_id'] = [
            'name' => 'product_id', 'nullable' => false,
            'label' => KText::_('Product'),
            'type' => 'join',

            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('Select Product'),

            'modelClass' => 'ConfigboxModelProducts',
            'modelMethod' => 'getFilterSelectData',

            'joinAdditionalProps' => [
                ['propertyName' => 'published', 				'selectAliasOverride' => 'product_published'],
                ['propertyName' => 'title', 					'selectAliasOverride' => 'product_title'],
                ['propertyName' => 'visualization_type', 	'selectAliasOverride' => 'visualization_type'],
                ['propertyName' => 'use_recurring_pricing'],
            ],

            'parent' => 1,
            'required' => 1,
            'positionList' => 20,
            'canSortBy' => true,
            'addDropdownFilter' => true,
            'listCellWidth' => '200px',
            'positionForm' => 1150,
            'apiTitle' => 'Product',
            'apiDescription' => 'The product this page belongs to. Pages are the configurator\'s steps, in `ordering` sequence.',
        ];

        $propDefs['description'] = [
            'name' => 'description',
            'label' => KText::_('LABEL_PAGE_DESCRIPTION'),
            'type' => 'translatable',
            'langType' => 13,
            'required' => 0,
            'options' => 'USE_HTMLEDITOR ALLOW_HTML',
            'positionForm' => 400,
            'apiTitle' => 'Intro content',
            'apiDescription' => 'Rich text rendered above the page\'s questions. Accepts HTML.',
        ];

        $propDefs['display_end'] = [
            'name' => 'display_end',
            'type' => 'groupend',
            'positionForm' => 1200,
        ];

        $propDefs['ordering'] = [
            'name' => 'ordering', 'dataType' => 'int',
            'label' => KText::_('Ordering'),
            'type' => 'ordering',
            'group' => 'product_id',
            'positionList' => 5,
            'canSortBy' => true,
            'positionForm' => 1800,
        ];

        return $propDefs;

    }

    /**
     * Auto-fills empty URL segments (label) and runs the parent prepare method.
     *
     * @see ConfigboxModelPages::fillEmptyUrlSegments
     * @param stdClass $data
     * @return bool
     */
    public function prepareForStorage($data)
    {

        // In case we got labels (CB for Magento doesn't), auto-fill labels if nec.
        $props = $this->getProperties();
        if (!empty($props['label'])) {
            $this->fillEmptyUrlSegments($data);
        }

        return parent::prepareForStorage($data);
    }

    /**
     * Checks for duplicate URL segments (label) and runs the parent checks.
     *
     * THROWS on refusal, never returns false (exceptions conversion). Callers catch
     * KenedoValidationException; comparing the return value against false is dead code.
     *
     * @see ConfigboxModelPages::checkForDuplicateUrlSegment
     * @param stdClass $data
     * @param string $context
     * @return true
     * @throws KenedoValidationException carrying one issue per refused field
     */
    public function validateData($data, $context = '')
    {

        parent::validateData($data, $context);
        $this->checkForDuplicateUrlSegment($data);

        return true;

    }

    /**
     * Checks if CB questions are assigned to that page.
     *
     * @param int $id
     * @return bool
     */
    public function canDelete($id)
    {

        $db = KenedoPlatform::getDb();

        // No LIMIT 1 any more: under a cascading delete the first question found may well be one the
        // cascade is taking down too, and the answer then depends on whether ANY of them survives it.
        // @see KenedoModel::isBeingDeleted
        $query = 'SELECT `id` FROM `#__cbx_questions` WHERE `page_id` = '.intval($id);
        $db->setQuery($query);
        $result = $this->firstIdNotBeingDeleted($db->loadResultList(), 'questions');

        if (!$result) {
            return true;
        } else {
            throw new KenedoValidationException(KText::_('Could not delete the page, because it contains questions.'));
        }
    }

    /**
     * Removes old URL segments for that page
     * @param int $id
     * @return bool
     */
    public function afterDelete($id)
    {
        ConfigboxUrlSegmentHelper::forgetFormerSegments(ConfigboxUrlSegmentHelper::TYPE_PAGE, (int) $id);
        return true;
    }

    /**
     * Helper method for prepareForStorage().
     * Auto-fills empty URL Segment fields (property is called label)
     *
     * @param stdClass $data Data object as coming in to prepareForStorage
     * @return void
     */
    protected function fillEmptyUrlSegments(&$data)
    {

        if (Cbx::get(HostCommerce::class)->hostOwnsProductPages()) {
            return;
        }

        $tags = KenedoLanguageHelper::getActiveLanguageTags();
        $stored = ConfigboxUrlSegmentHelper::getStoredSegments(ConfigboxUrlSegmentHelper::TYPE_PAGE, (int) ($data->id ?? 0));

        foreach ($tags as $tag) {

            // Prepare keys for readablity
            $segmentKey = KenedoLanguageHelper::getTranslationKey('label', $tag);
            $titleKey = KenedoLanguageHelper::getTranslationKey('title', $tag);

            if (empty($data->$segmentKey)) {

                // A language the data says nothing about keeps the address it has
                if (!isset($data->$segmentKey) && !empty($stored[$tag])) {
                    $data->$segmentKey = $stored[$tag];
                    continue;
                }

                // Letters in plain Latin (Ström -> stroem, not strm). A language without a title shows the default
                // language's, and gets its address from it too
                $autoValue = ConfigboxUrlSegmentHelper::fromTitle((string) ($data->$titleKey ?? ''), $tag);

                if ($autoValue === '') {
                    $autoValue = ConfigboxUrlSegmentHelper::fromMainTitle(ConfigboxUrlSegmentHelper::TYPE_PAGE, $data, $tag);
                }

                // If nothing is left of the value, use the current datetime
                if ($autoValue === '') {
                    $autoValue = KenedoTimeHelper::getFormatted('NOW', 'datetime');
                }

                // Set the label to the auto value
                $data->$segmentKey = $autoValue;

            }
        }

    }

    /**
     * Helper method for validateData(). Checks if provided URL segment (label) is already used in other pages of
     * the same product.
     * @param stdClass $data
     * @return bool
     */
    protected function checkForDuplicateUrlSegment($data)
    {

        if (Cbx::get(HostCommerce::class)->hostOwnsProductPages()) {
            return true;
        }

        $languages = KenedoLanguageHelper::getActiveLanguages();

        $db = KenedoPlatform::getDb();

        foreach ($languages as $tag => $language) {

            // Prepare label value for convenience
            $segmentValue = $data->{KenedoLanguageHelper::getTranslationKey('label', $tag)};

            $query = "
			SELECT str.text AS title
			FROM `#__cbx_pages` AS page
			LEFT JOIN `#__cbx_products` AS p ON p.id = page.product_id
			LEFT JOIN `#__cbx_strings` AS str ON str.key = page.id AND str.type = 3 AND str.language_tag = '".$db->getEscaped($tag)."'
			LEFT JOIN `#__cbx_strings` AS catlabel ON catlabel.key = page.id AND catlabel.type = 18 AND catlabel.language_tag = '".$db->getEscaped($tag)."'
			WHERE catlabel.text = '".$db->getEscaped($segmentValue)."' AND p.id = ".intval($data->product_id).' AND page.id != '.intval($data->id).'
			LIMIT 1';

            $db->setQuery($query);
            $title = $db->loadResult();
            if ($title) {
                throw $this->refuse('label', KText::sprintf('PAGE_FEEDBACK_SEF_SEGMENT_TAKEN', $segmentValue, $title, KenedoLanguageHelper::getLabel($language)));
            }

        }

        return true;

    }

}
