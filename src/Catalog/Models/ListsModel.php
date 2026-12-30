<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Models;

use ConfigboxRecordProductList;
use ConfigboxTrackingIdentifiers;
use ConfigboxUrlSegmentHelper;
use ConfigboxWriteProductList;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Platform\OnlyWhere;
use Rovexo\CbxCore\Framework\Properties\Types\JoinProperty as KenedoPropertyJoin;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function array_merge;
use function intval;
use function natcasesort;
use function property_exists;
use function trim;

/**
 * @method ConfigboxRecordProductList|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordProductList[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteProductList getDataFromRequest()
 */
#[LegacyName('ConfigboxModelLists')]
class ListsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'lists';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'product-list';
    }

    /**
     * This model was renamed from ConfigboxModelAdminlistings ("product listing" became "product list") before it
     * lost the admin prefix. parent:: covers the prefix; this adds the site's
     * model_property_customization/adminlistings.php from before the first rename.
     * @see KenedoModel::getCustomPropertyDefinitions
     */
    public function getLegacyCustomizationAliases()
    {
        return array_merge(parent::getLegacyCustomizationAliases(), ['adminlistings']);
    }

    public function getTableName()
    {
        return '#__cbx_lists';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id',
            'type' => 'id',
            'default' => 0,
            'label' => KText::_('ID'),
            'positionList' => 10000,
            'canSortBy' => true,
            'positionForm' => 10000,
        ];

        $propDefs['title'] = [
            'name' => 'title',
            'label' => KText::_('Title'),
            'type' => 'translatable',
            'langType' => 20,
            'required' => 1,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminlists',
            'positionList' => 20000,
            'canSortBy' => true,
            'positionForm' => 20000,
            'apiTitle' => 'Title',
            'apiDescription' => 'The product list\'s name, shown as the heading of its storefront page.',
        ];

        // Not on Magento, which shows the shop's own lists
        $propDefs['label'] = [
            'name' => 'label',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('LABEL_SEF_SEGMENT'),
            'tooltip' => KText::_('TOOLTIP_URL_SEGMENT_LIST'),
            'type' => 'translatable',
            'langType' => ConfigboxUrlSegmentHelper::TYPE_LIST,
            'required' => 0,
            'positionForm' => 25000,
            'apiTitle' => 'URL segment',
            'apiDescription' => 'The list\'s slug in its storefront address. Generated from the title when left empty. A word that is taken (by another list, a product or a page of the shop) gets a number behind it; the returned record has the final one.',
        ];

        // The host keeps a page of its own for each list, and the word is that page's name
        if (Cbx::get(OnlyWhere::class)->is(OnlyWhere::HOST_KEEPS_PAGES)) {
            $propDefs['label']['label'] = KText::_('WORDPRESS_LABEL_SEF_SEGMENT_PRODUCT');
        }

        $propDefs['layoutname'] = [
            'name' => 'layoutname',
            'label' => KText::_('Template'),
            'type' => 'pseudojoin',
            'isPseudoJoin' => true,

            'propNameKey' => 'value',
            'propNameDisplay' => 'title',

            'modelClass' => 'ConfigboxModelTemplates',
            'modelMethod' => 'getProductsTemplates',

            'default' => 'default',
            'tooltip' => KText::_('If you created special templates for product overviews you can choose it here.'),
            'required' => 0,
            'listCellWidth' => '100px',

            'canSortBy' => true,
            'positionList' => 30000,
            'positionForm' => 30000,
        ];

        $propDefs['published'] = [
            'name' => 'published',
            'label' => KText::_('Active'),
            'type' => 'published',
            'default' => 1,
            'addDropdownFilter' => true,
            'listCellWidth' => '50px',
            'positionList' => 40000,
            'canSortBy' => true,
            'positionForm' => 40000,
        ];

        // The lists' own order. A store can show the category chips of a product list in it (Settings >
        // Storefront pages, "Order of the category chips"); by default they go by title.
        $propDefs['ordering'] = [
            'name' => 'ordering', 'dataType' => 'int',
            'label' => KText::_('Ordering'),
            'type' => 'ordering',
            'canSortBy' => true,
            'positionList' => 5000, // first, like the other sortable listings
            'positionForm' => 45000,
            'apiTitle' => 'Ordering',
            'apiDescription' => 'The list\'s place among the product lists. The category chips of a product list follow it where the store setting `product_list_chip_order` is `ordering`.',
        ];

        $propDefs['description_start'] = [
            'name' => 'description_start',
            'type' => 'groupstart',
            'title' => KText::_('Description'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 50000,
        ];

        $propDefs['description'] = [
            'name' => 'description',
            'label' => KText::_('Description'),
            'type' => 'translatable',
            'langType' => 40,
            'required' => 0,
            'tooltip' => KText::_('This text is shown on top of the product list - above the list of products.'),
            'options' => 'USE_HTMLEDITOR ALLOW_HTML',
            'positionForm' => 60000,
            'apiTitle' => 'Description',
            'apiDescription' => 'Rich text rendered above the products. Accepts HTML.',
        ];

        $propDefs['description_end'] = [
            'name' => 'description_end',
            'type' => 'groupend',
            'positionForm' => 70000,
        ];

        $propDefs['tracking_start'] = [
            'name' => 'tracking_start',
            'type' => 'groupstart',
            'title' => KText::_('TRACKING_SETTINGS_GROUP', 'Conversion tracking'),
            'notes' => KText::_('TRACKING_LIST_NOTES', 'How this list appears in your reports. These stay as they are when you change the title.'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 81000,
        ];

        $propDefs['tracking_list_id'] = [
            'name' => 'tracking_list_id', 'dataType' => 'varchar(50)', 'nullable' => true,
            // A copy starts without one (copy())
            'unique' => true, 'maxLength' => 50,
            'label' => KText::_('TRACKING_LIST_ID_LABEL', 'Tracking ID'),
            'tooltip' => KText::_('TRACKING_LIST_ID_TOOLTIP', 'The list\'s ID in your reports. Up to 50 letters, digits, dashes and underscores. Leave it empty to get one made from the title.'),
            'type' => 'string',
            'required' => 0,
            'default' => '',
            'positionForm' => 82000,
            'apiTitle' => 'Tracking ID',
            'apiDescription' => '`item_list_id` in GA4. Generated from the title when empty.',
        ];

        $propDefs['tracking_list_name'] = [
            'name' => 'tracking_list_name', 'dataType' => 'varchar(100)', 'nullable' => true, 'maxLength' => 100,
            'label' => KText::_('TRACKING_LIST_NAME_LABEL', 'Tracking name'),
            'tooltip' => KText::_('TRACKING_LIST_NAME_TOOLTIP', 'The name in your reports. It does not change with the title.'),
            'type' => 'string',
            'required' => 0,
            'default' => '',
            'positionForm' => 83000,
            'apiTitle' => 'Tracking name',
            'apiDescription' => '`item_list_name` in GA4.',
        ];

        $propDefs['tracking_category'] = [
            'name' => 'tracking_category', 'dataType' => 'varchar(500)', 'nullable' => true,
            'label' => KText::_('TRACKING_CATEGORY_LABEL', 'Category'),
            'tooltip' => KText::_('TRACKING_CATEGORY_TOOLTIP', 'For products of this list that have no category of their own, for example Furniture > Tables.'),
            'type' => 'string',
            'required' => 0,
            'default' => '',
            'positionForm' => 84000,
            'apiTitle' => 'Tracking category',
            'apiDescription' => 'Category path for products without one of their own.',
        ];

        $propDefs['tracking_end'] = [
            'name' => 'tracking_end',
            'type' => 'groupend',
            'positionForm' => 89000,
        ];

        $propDefs['assignments_group'] = [
            'name' => 'assignments_group',
            'type' => 'groupstart',
            'title' => KText::_('Products in this list'),
            'notes' => KText::_('GROUP_NOTE_LISTING_ASSIGNMENTS'),
            'toggle' => true,
            'defaultState' => 'opened',
            'positionForm' => 90000,
        ];

        $propDefs['product_sorting'] = [
            'name' => 'product_sorting',
            'label' => KText::_('Sort products by'),
            'type' => 'dropdown',
            'default' => 0,
            'choices' => [0 => KText::_('Title'), 1 => KText::_('Manual ordering')],
            'positionForm' => 100000,
            'apiTitle' => 'Product order',
            'apiDescription' => 'How products are ordered on the list page. `manual` uses the order set by the assignment records; the other values sort by the named field.',
        ];

        $propDefs['featured_product_id'] = [
            'name' => 'featured_product_id',
            'label' => KText::_('FEATURED_PRODUCT_LABEL', 'Featured product'),
            'tooltip' => KText::_('FEATURED_PRODUCT_TOOLTIP', 'Shown large above the other products of this list. You can pick any active product of the list – a product you just added appears here after you saved. If the product is made inactive or taken out of the list, the list simply shows no featured product.'),
            'type' => 'join',
            'nullable' => true,
            'defaultlabel' => KText::_('FEATURED_PRODUCT_NONE', 'None'),
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'modelClass' => 'ConfigboxModelProducts',
            'modelMethod' => 'getRecords',
            'formChoices' => ['ConfigboxModelLists', 'getFeaturedProductChoices'],
            'required' => 0,
            'positionForm' => 105000,
            'apiTitle' => 'Featured product',
            'apiDescription' => 'The product shown large above the cards of the unfiltered list. Null for none. Shown only while the product is published and assigned to this list.',
        ];

        $propDefs['product_assignments'] =  [
            'name' => 'product_assignments',
            'label' => KText::_('Products'),
            'hideAdminLabel' => true,
            'titleInListToolbar' => true,
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdminproductlistassignments',
            'viewFilters' => [
                ['filterName' => 'productlistassignments.list_id', 'filterValueKey' => 'id'],
            ],
            // The child row points back at its list through list_id - which is also what viewFilters
            // filters on. It said product_id, so copying a list wrote the new list's id into the
            // product column: the foreign key rejected it (no product has that id), and had it not,
            // the copy would have added a bogus product to the ORIGINAL list.
            'foreignKeyField' => 'list_id',
            'parentKeyField' => 'id',
            'positionForm' => 110000,
        ];

        $propDefs['assignments_group_end'] = [
            'name' => 'assignments_group_end',
            'type' => 'groupend',
            'positionForm' => 120000,
        ];

        // Fields that sat outside any group get one, so every field of the form lines up with the
        // grouped ones (a loose field and a grouped field are indented differently).
        $propDefs['general_start'] = [
            'name' => 'general_start',
            'type' => 'groupstart',
            'title' => KText::_('General'),
            'toggle' => true,
            'defaultState' => 'opened',
            'positionForm' => 15000,
        ];

        $propDefs['general_end'] = [
            'name' => 'general_end',
            'type' => 'groupend',
            'positionForm' => 45000,
        ];

        return $propDefs;

    }

    /**
     * @return bool Whether lists have a URL segment here (not on Magento)
     */
    protected function hasUrlSegments()
    {
        return isset($this->getProperties()['label']);
    }

    public function prepareForStorage($data)
    {

        foreach (['tracking_list_id', 'tracking_list_name', 'tracking_category'] as $identifier) {
            if (property_exists($data, $identifier) && trim((string) $data->$identifier) === '') {
                $data->$identifier = null;
            }
        }

        if ($this->hasUrlSegments()) {

            $typedTags = ConfigboxUrlSegmentHelper::getTypedLanguageTags($data);
            $this->fillEmptyUrlSegments($data);

            foreach (ConfigboxUrlSegmentHelper::freeSegments(ConfigboxUrlSegmentHelper::TYPE_LIST, $data, $typedTags) as $notice) {
                $this->addStoreNotice($notice);
            }
        }

        return parent::prepareForStorage($data);
    }

    /**
     * Importers and scripts call store() without prepareForStorage(). A list has its segment then too: one
     * the data does not mention is kept, not deleted.
     */
    public function store($data)
    {

        if ($this->hasUrlSegments()) {
            $this->fillEmptyUrlSegments($data);
        }

        return parent::store($data);
    }

    public function validateData($data, $context = '')
    {

        parent::validateData($data, $context);

        $failure = null;
        foreach (ConfigboxTrackingIdentifiers::getIssues($data) as $field => $message) {
            $issue = $this->refuse($field, $message);
            if ($failure === null) {
                $failure = $issue;
            } else {
                $failure->absorb($issue);
            }
        }
        if ($failure !== null) {
            throw $failure;
        }

        return true;
    }

    public function afterStore($id, $wasInsert)
    {
        ConfigboxTrackingIdentifiers::fillEmpty('list', (int) $id);
        return parent::afterStore($id, $wasInsert);
    }

    /** A copy is another list: it gets a Tracking ID and name from its own title when it is first saved. */
    public function copy($data)
    {
        $data = clone $data;
        $data->tracking_list_id = $data->tracking_list_name = null;
        return parent::copy($data);
    }

    /**
     * A segment per language the list has a title in: the stored one if the data does not mention it (NULL),
     * else made from the title, and where that is empty from the title in the store's default language.
     *
     * @param stdClass $data
     * @return void
     */
    protected function fillEmptyUrlSegments($data)
    {

        $id = (int) ($data->id ?? 0);
        $stored = null;

        foreach (KenedoLanguageHelper::getActiveLanguageTags() as $tag) {

            $segmentKey = KenedoLanguageHelper::getTranslationKey('label', $tag);
            $titleKey = KenedoLanguageHelper::getTranslationKey('title', $tag);

            if (isset($data->$segmentKey) && trim((string) $data->$segmentKey) !== '') {
                continue;
            }

            if ($stored === null) {
                $stored = ConfigboxUrlSegmentHelper::getStoredSegments(ConfigboxUrlSegmentHelper::TYPE_LIST, $id);
            }

            if (!isset($data->$segmentKey) && !empty($stored[$tag])) {
                $data->$segmentKey = $stored[$tag];
                continue;
            }

            $title = trim((string) ($data->$titleKey ?? ''));

            if ($title !== '') {
                $data->$segmentKey = ConfigboxUrlSegmentHelper::getFreeSegment(
                    ConfigboxUrlSegmentHelper::TYPE_LIST,
                    ConfigboxUrlSegmentHelper::fromListTitle($title, $tag),
                    $tag,
                    $id
                );
                continue;
            }

            // Without a title the list shows the default language's, and has its address from it too
            $segment = ConfigboxUrlSegmentHelper::fromMainTitle(ConfigboxUrlSegmentHelper::TYPE_LIST, $data, $tag);

            if ($segment !== '') {
                $data->$segmentKey = $segment;
            }
        }

    }

    public function afterDelete($id)
    {
        ConfigboxUrlSegmentHelper::forgetFormerSegments(ConfigboxUrlSegmentHelper::TYPE_LIST, (int) $id);
    }

    /**
     * The featured product's choices: the list's published products, by title.
     *
     * @param stdClass|null $data the list being edited
     * @return string[] product id => title
     * @see KenedoPropertyJoin::getFormChoices()
     */
    public static function getFeaturedProductChoices($data)
    {

        $listId = !empty($data->id) ? (int) $data->id : 0;
        $choices = [];

        if (!$listId) {
            return $choices;
        }

        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery("
			SELECT p.`id`, COALESCE(s.`text`, '') AS `title`
			FROM `#__cbx_xref_list_product` AS x
			INNER JOIN `#__cbx_products` AS p ON p.`id` = x.`product_id`
			LEFT JOIN `#__cbx_strings` AS s ON s.`key` = p.`id` AND s.`type` = 1 AND s.`language_tag` = :languageTag
			WHERE x.`list_id` = :listId AND p.`published` = '1'", ['listId' => $listId, 'languageTag' => KText::getLanguageTag()]);

        foreach ((array) $db->loadObjectList() as $product) {
            $choices[(int) $product->id] = ($product->title !== '') ? $product->title : 'ID '.(int) $product->id;
        }

        natcasesort($choices);

        return $choices;

    }

    public function canDelete($id)
    {

        $db = KenedoPlatform::getDb();
        $query = 'SELECT `id` FROM `#__cbx_xref_list_product` WHERE `list_id` = '.intval($id).' LIMIT 1';
        $db->setQuery($query);
        $result = $db->loadResult();

        if (!$result) {
            return true;
        } else {
            throw new KenedoValidationException(KText::_('Could not delete product list, because it contains products.'));
        }
    }

}
