<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Models;

use CbSettings;
use ConfigboxBomChangesHelper;
use ConfigboxBomHelper;
use ConfigboxCacheHelper;
use ConfigboxCommerce2Partner;
use ConfigboxConfigurationCodeGeneratorRegistry;
use ConfigboxConfigurationCodes;
use ConfigboxCurrencyHelper;
use ConfigboxProviderSettings;
use ConfigboxRecordProduct;
use ConfigboxTrackingIdentifiers;
use ConfigboxUrlSegmentHelper;
use ConfigboxVisualization;
use ConfigboxVisualizationRendererRegistry;
use ConfigboxWriteProduct;
use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Catalog\Controllers\Admin\ProductsController as ConfigboxControllerAdminproducts;
use Rovexo\CbxCore\Catalog\Models\ProductsModel as ConfigboxModelProducts;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Configurator\Models\CalculationsModel as ConfigboxModelCalculations;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Platform\HostCommerce;
use Rovexo\CbxCore\Framework\Platform\OnlyWhere;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use stdClass;

use function array_keys;
use function array_map;
use function count;
use function in_array;
use function intval;
use function property_exists;
use function sprintf;
use function substr;
use function trim;

/**
 * @method ConfigboxRecordProduct|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordProduct[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteProduct getDataFromRequest()
 */
#[LegacyName('ConfigboxModelProducts')]
class ProductsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'products';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'product';
    }

    /**
     * @return string Table used for storage
     */
    public function getTableName()
    {
        return '#__cbx_products';
    }

    /**
     * @return string Name of the table's primary key
     */
    public function getTableKey()
    {
        return 'id';
    }

    public function getChildModel()
    {
        return 'ConfigboxModelPages';
    }

    public function getChildModelForeignKey()
    {
        return 'product_id';
    }

    /**
     * Same three buttons as any other list, except that Remove runs the cascading delete instead of
     * the plain one.
     *
     * The task name is what routes it: `remove` is KenedoController's own task and refuses a product
     * that still has pages, which is every product anyone would want to remove. `deleteCascade` goes
     * through a confirmation dialog first and then takes the whole graph down.
     *
     * The LABEL stays "Remove" on purpose - it is the same button in the same place doing what an
     * operator already expected it to do. The warning belongs in the dialog, where it can say what
     * exactly is about to go, and not in a toolbar button that has room for one word.
     *
     * @see ConfigboxControllerAdminproducts::deleteCascade
     * @see configbox/adminProducts for the dialog
     * @return array<array-key, array<string, mixed>>
     */
    public function getListingTasks()
    {

        $tasks = parent::getListingTasks();

        foreach ($tasks as &$task) {
            if ($task['task'] === 'remove') {
                $task['task'] = 'deleteCascade';
            }
        }

        return $tasks;

    }

    public function getPropertyDefinitions()
    {

        $propDefs['id'] = [
            'name' => 'id',
            'type' => 'id',
            'default' => 0,
            'label' => KText::_('ID'),
            'positionList' => 10,
            'canSortBy' => true,
            'positionForm' => 10000,
        ];

        $propDefs['generalStart'] = [
            'name' => 'generalStart',
            'type' => 'groupstart',
            'title' => KText::_('General'),
            'toggle' => true,
            'defaultState' => 'opened',
            'positionForm' => 20000,
        ];

        $propDefs['title'] = [
            'name' => 'title',
            'label' => KText::_('Title'),
            'type' => 'translatable',
            'langType' => 1,
            'required' => 1,
            'canSortBy' => true,
            'addDropdownFilter' => true,
            'addSearchBox' => true,
            'positionList' => 20,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminproducts',
            'positionForm' => 40000,
            'apiTitle' => 'Title',
            'apiDescription' => 'The product name as customers read it, in listings, the configurator and summaries.',
        ];

        // Declared, not branched: 'platforms' says where a property APPLIES. It still exists on every
        // host - stored, readable, writable - and the key hides it in the form and clears its
        // `required` where it does not apply. @see KenedoProperty::appliesToThisPlatform
        //
        // Not for these where the host shows the products: it owns SEF, product lists and imagery. The
        // branch below is a label swap, which has no declarative form yet and stays imperative.
        $propDefs['label'] = [
            'name' => 'label',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('LABEL_SEF_SEGMENT'),
            'tooltip' => KText::_('TOOLTIP_SEF_SEGMENT'),
            'required' => true,
            'type' => 'translatable',
            'langType' => 17,
            'positionForm' => 40100,
            'apiTitle' => 'URL segment',
            'apiDescription' => 'The product\'s slug in storefront URLs. Generated from the title when left empty; must be unique.',
        ];

        // The host keeps a page of its own for each product, and the word is that page's name
        if (Cbx::get(OnlyWhere::class)->is(OnlyWhere::HOST_KEEPS_PAGES)) {
            $propDefs['label']['label'] = KText::_('WORDPRESS_LABEL_SEF_SEGMENT_PRODUCT');
            $propDefs['label']['tooltip'] = KText::_('WORDPRESS_TOOLTIP_SEF_SEGMENT_PRODUCT');
        }

        $propDefs['product_list_ids'] = [
            'name' => 'product_list_ids',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('FIELD_LABEL_PRODUCT_LIST_IDS'),
            'labelList' => KText::_('Product Lists'),
            'tooltip' => KText::_('TOOLTIP_PRODUCT_LIST_IDS'),
            'type' => 'multiselect',

            'modelClass' => 'ConfigboxModelLists',
            'modelMethod' => 'getRecords',

            'xrefTable' => '#__cbx_xref_list_product',
            'fkOwn' => 'product_id',
            'fkOther' => 'list_id',

            'keyOwn' => 'id',

            'tableOther' => '#__cbx_lists',
            'keyOther' => 'id',
            'displayColumnOther' => 'title',

            'usesOrdering' => true,
            'asCheckboxes' => true,
            'required' => 0,
            'positionList' => 200,
            'positionForm' => 50000,
        ];

        $propDefs['prod_image'] = [
            'name' => 'prod_image',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Product Image'),
            'type' => 'image',
            'appendSerial' => 1,
            'allowedExtensions' => ['jpg', 'jpeg', 'gif', 'tif', 'bmp', 'png'],
            'allowedMimeTypes' => ['image/pjpeg', 'image/jpg', 'image/jpeg', 'image/gif', 'image/tif', 'image/bmp', 'image/png', 'image/x-png'],
            'maxFileSizeKb' => '2000',
            'dirBase' => KenedoPlatform::p()->getDirDataStore().'/public/product_images',
            'urlBase' => KenedoPlatform::p()->getUrlDataStore().'/public/product_images',
            'required' => 0,
            'options' => 'FILENAME_TO_RECORD_ID',
            'tooltip' => KText::_('The product image is displayed in product lists and product pages.'),
            'positionForm' => 90000,
            'apiTitle' => 'Product image',
            'apiDescription' => 'Image shown in product lists and on the product page. Unrelated to the configurator visualisation - that uses `visualization_base_image`.',
        ];

        $propDefs['published'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'name' => 'published',
            'label' => KText::_('LABEL_PRODUCT_ACTIVE'),
            'labelList' => KText::_('Active'),
            'type' => 'published',
            'default' => 1,
            // Last column: the state flag reads best at the end of the row, after the facts.
            'positionList' => 300,
            'addDropdownFilter' => true,
            'canSortBy' => true,
            'listCellWidth' => '50px',
            'tooltip' => KText::_('Choose no to hide the product from lists and searches.'),
            'positionForm' => 99000,
            'apiTitle' => 'Published',
            'apiDescription' => 'Whether the product is live. An unpublished product stays readable through the API but cannot be configured or bought.',
        ];

        $propDefs['generalEnd'] = [
            'name' => 'generalEnd',
            'type' => 'groupend',
            'positionForm' => 110000,
        ];

        // The media gallery: right after General, where the product image is - the image is the
        // gallery's first slide. Its own group in the free range between General and Visualization
        // (positions are group-scoped).
        $propDefs['media_start'] = [
            'name' => 'media_start',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'type' => 'groupstart',
            'title' => KText::_('PRODUCT_MEDIA_GROUP', 'Media gallery'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 110010,
        ];

        // The shape of the gallery's pictures: a modifier class that sets --cb-gallery-ratio (views/productmedia,
        // productmedia.css); the large view in the dialog keeps showing each picture whole.
        $propDefs['gallery_ratio'] = [
            'name' => 'gallery_ratio', 'dataType' => 'varchar(8)',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('GALLERY_RATIO_LABEL', 'Gallery picture shape'),
            'tooltip' => KText::_('GALLERY_RATIO_TOOLTIP', 'The shape of the pictures in the product page slideshow and of its small pictures. Choose the one closest to your photos: a picture of another shape is trimmed to fit, and the large view shows it whole.'),
            'type' => 'dropdown',
            'choices' => [
                '4-3' => KText::_('GALLERY_RATIO_4_3', 'Landscape 4:3'),
                '3-2' => KText::_('GALLERY_RATIO_3_2', 'Landscape 3:2'),
                '16-9' => KText::_('GALLERY_RATIO_16_9', 'Wide 16:9'),
                '1-1' => KText::_('GALLERY_RATIO_1_1', 'Square 1:1'),
            ],
            'default' => '4-3',
            'positionForm' => 110015,
            'apiTitle' => 'Gallery picture shape',
            'apiDescription' => 'The aspect ratio of the product page slideshow\'s picture boxes and small pictures: `4-3` (the default), `3-2`, `16-9` or `1-1`. A picture of another shape is trimmed to fill the box; the large view in the dialog shows it whole. Presentation only.',
        ];

        $propDefs['product_media'] = [
            'name' => 'product_media',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('PRODUCT_MEDIA_GROUP', 'Media gallery'),
            'tooltip' => KText::_('PRODUCT_MEDIA_GROUP_TOOLTIP', 'Pictures, videos, YouTube videos and embedded pages such as Vimeo shown in a slideshow on the product page, after the product image. Drag the rows to change the order.'),
            'hideAdminLabel' => true,
            'tooltipAsText' => true,
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdminproductmedia',
            'viewFilters' => [
                ['filterName' => 'productmedia.product_id', 'filterValueKey' => 'id'],
            ],
            'foreignKeyField' => 'product_id',
            'parentKeyField' => 'id',
            'positionForm' => 110020,
            'apiTitle' => 'Media gallery',
            'apiDescription' => 'The product\'s media gallery items (entity `product-media`), shown after the product image in the product page slideshow.',
        ];

        $propDefs['media_end'] = [
            'name' => 'media_end',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'type' => 'groupend',
            'positionForm' => 110030,
        ];

        $propDefs['visualization_start'] = [
            'name' => 'visualization_start',
            'type' => 'groupstart',
            'title' => KText::_('Visualization'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 110100,
        ];

        $propDefs['visualization_type'] = [
            'name' => 'visualization_type',
            'label' => KText::_('What type of visualization do you want to use?'),
            'tooltip' => KText::_('TOOLTIP_PRODUCT_VIS_TYPE'),
            'type' => 'dropdown',
            'items' => [
                'none' => KText::_('No Visualisation'),
                'composite' => KText::_('Composite Image'),
                ConfigboxVisualization::TYPE => KText::_('VISUALIZATION_TYPE_GENERATED', 'Generated image'),
            ],
            'default' => 'none',
            'positionForm' => 110200,
            'apiTitle' => 'Visualisation',
            'apiDescription' => 'Which viewer the configurator renders beside the questions. `none` shows no visualisation; `composite` stacks the selected answers\' images over `visualization_base_image`, ordered by each answer\'s `visualization_stacking`; `generated` shows the image or 3D model that `visualization_renderer` makes of the selections.',
        ];

        $propDefs['visualization_base_image'] =  [
            'name' => 'visualization_base_image',
            'label' => KText::_('Base image of the product visualization'),
            'tooltip' => KText::_('This image will be shown on the bottom of the image stack.'),
            'type' => 'image',
            'appendSerial' => 1,
            'allowedExtensions' => ['jpg','jpeg','gif','tif','bmp','png'],
            'allowedMimeTypes' => ['image/pjpeg','image/jpg','image/jpeg','image/gif','image/tif','image/bmp','image/png','image/x-png'],
            'maxFileSizeKb' => '1000',
            'dirBase' => KenedoPlatform::p()->getDirDataStore().'/public/vis_product_images',
            'urlBase' => KenedoPlatform::p()->getUrlDataStore().'/public/vis_product_images',
            'required' => 0,
            'options' => 'FILENAME_TO_RECORD_ID',
            'positionForm' => 110300,
            'appliesWhen' => [
                'visualization_type' => 'composite',
            ],
            'apiTitle' => 'Base image',
            'apiDescription' => 'Bottom layer of a `composite` visualisation, over which the selected answers\' images are stacked. Ignored for the other visualisation types. The record also carries read-only `visualization_base_image_href` and `visualization_base_image_path`.',
        ];

        // Who makes the image of the type `generated`, and that renderer's settings
        $propDefs += ConfigboxVisualizationRendererRegistry::getPropertyDefinitions(110400, 0.1, true);

        $propDefs['visualization_end'] = [
            'name' => 'visualization_end',
            'type' => 'groupend',
            'positionForm' => 110500,
        ];

        $propDefs['baseprice_start'] = [
            'name' => 'baseprice_start',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'type' => 'groupstart',
            'title' => KText::_('Base price'),
            'toggle' => true,
            'defaultState' => 'opened',
            'positionForm' => 180000,
        ];

        $propDefs['baseprice'] = [
            'name' => 'baseprice', 'dataType' => 'decimal(20,4) unsigned',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Base Price'),
            'type' => 'number', 'numberType' => 'money',
            'unit' => ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
            'tooltip' => KText::_('The product price without any upgrades.'),
            'positionForm' => 190000,
            'apiTitle' => 'Base price',
            'apiDescription' => 'Starting price of the configuration before any answer or calculation adds to it, in the store\'s base currency and net of tax.',
        ];

        $propDefs['baseprice_overrides'] = [
            'name' => 'baseprice_overrides',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'default' => '[]',
            'label' => KText::_('Base Price Override'),
            'type' => 'groupPrice',
            'overridePropertyName' => 'baseprice',
            'unit' => ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
            'positionForm' => 191000,
            'apiTitle' => 'Base price overrides',
            'apiDescription' => 'Per customer-group base prices, as a JSON array. Empty is `[]`, never an empty string - a blank here is what once produced a 500 on the product list.',
        ];

        $propDefs['was_price'] = [
            'name' => 'was_price',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Was Price'),
            'tooltip' => KText::_('The Was Price is the striked-through price when you set a price reduction. It is NOT the effective price.'),
            'type' => 'number', 'numberType' => 'money',
            'unit' => ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
            'listCellWidth' => '100px',
            'positionForm' => 200000,
            'apiTitle' => 'Reference price',
            'apiDescription' => 'Struck-through price shown beside the total to indicate a reduction. Display only; never enters a total.',
        ];

        $propDefs['taxclass_id'] = [
            'name' => 'taxclass_id', 'nullable' => true,
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('LABEL_PRODUCT_TAX_CLASS'),
            'tooltip' => KText::_('TOOLTIP_PRODUCT_TAX_CLASS'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'modelClass' => 'ConfigboxModelTaxClasses',
            'modelMethod' => 'getRecords',
            'required' => 0,
            'positionForm' => 210000,
            'apiTitle' => 'Tax class',
            'apiDescription' => 'Tax class applied to the one-off total.',
        ];

        $propDefs['pricelabel'] = [
            'name' => 'pricelabel',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Price Label'),
            'type' => 'translatable',
            'langType' => 26,
            'required' => 0,
            'tooltip' => KText::_('Use this text to explain the purpose of the price. E.g. Setup cost, downpayment etc.'),
            'positionForm' => 220000,
            'appliesWhen' => [
                'use_recurring_pricing' => '1',
            ],
        ];

        $propDefs['custom_price_text'] = [
            'name' => 'custom_price_text',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Custom Price Text'),
            'type' => 'translatable',
            'langType' => 29,
            'required' => 0,
            'tooltip' => KText::_('TOOLTIP_PRODUCT_CUSTOM_PRICE_TEXT'),
            'positionForm' => 230000,
        ];

        $propDefs['baseprice_end'] = [
            'name' => 'baseprice_end',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'type' => 'groupend',
            'positionForm' => 240000,
        ];

        $propDefs['baseprice_recurring_start'] = [
            'name' => 'baseprice_recurring_start',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'type' => 'groupstart',
            'title' => KText::_('Base price Recurring'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 250000,
            'appliesWhen' => [
                'use_recurring_pricing' => '1',
            ],
        ];

        $propDefs['baseprice_recurring'] = [
            'name' => 'baseprice_recurring', 'dataType' => 'decimal(20,4) unsigned',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Base Price Recurring'),
            'type' => 'number', 'numberType' => 'money',
            'unit' => ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
            'tooltip' => KText::_('The recurring product price without any upgrades.'),
            'positionForm' => 260000,
            'apiTitle' => 'Recurring base price',
            'apiDescription' => 'Starting recurring (subscription) price. Only used when `use_recurring_pricing` is set.',
        ];

        $propDefs['baseprice_recurring_overrides'] = [
            'name' => 'baseprice_recurring_overrides',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'default' => '[]',
            'label' => KText::_('Base Price Recurring Override'),
            'type' => 'groupPrice',
            'overridePropertyName' => 'baseprice_recurring',
            'unit' => ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
            'positionForm' => 261000,
            'apiTitle' => 'Recurring base price overrides',
            'apiDescription' => 'Per customer-group recurring base prices, as a JSON array. Empty is `[]`, never an empty string.',
        ];

        $propDefs['was_price_recurring'] = [
            'name' => 'was_price_recurring',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Was Price Recurring'),
            'tooltip' => KText::_('The Was Price is the striked-through price when you set a price reduction. It is NOT the effective price.'),
            'type' => 'number', 'numberType' => 'money',
            'unit' => ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
            'listCellWidth' => '100px',
            'positionForm' => 270000,
            'apiTitle' => 'Recurring reference price',
            'apiDescription' => 'Struck-through recurring price. Display only; never enters a total.',
        ];

        $propDefs['taxclass_recurring_id'] = [
            'name' => 'taxclass_recurring_id', 'nullable' => true,
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Tax Class'),
            'tooltip' => KText::_('TOOLTIP_PRODUCT_TAX_CLASS'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'modelClass' => 'ConfigboxModelTaxClasses',
            'modelMethod' => 'getRecords',
            'required' => 0,
            'positionForm' => 280000,
            'apiTitle' => 'Recurring tax class',
            'apiDescription' => 'Tax class applied to the recurring total, which may differ from the one-off rate.',
        ];

        $propDefs['pricelabel_recurring'] = [
            'name' => 'pricelabel_recurring',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Price Label Recurring'),
            'type' => 'translatable',
            'langType' => 31,
            'required' => 0,
            'tooltip' => KText::_('Use this text to explain the purpose of the price. E.g. Setup cost, downpayment etc.'),
            'positionForm' => 290000,
        ];

        $propDefs['recurring_interval'] = [
            'name' => 'recurring_interval',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Recurring Interval'),
            'type' => 'translatable',
            'langType' => 25,
            'required' => 0,
            'tooltip' => KText::_("The interval recurring prices are due. E.g. 'monthly'."),
            'positionForm' => 300000,
        ];

        $propDefs['custom_price_text_recurring'] = [
            'name' => 'custom_price_text_recurring',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Custom Price Text Recurring Price'),
            'type' => 'translatable',
            'langType' => 30,
            'required' => 0,
            'tooltip' => KText::_('TOOLTIP_PRODUCT_CUSTOM_PRICE_TEXT'),
            'positionForm' => 310000,
        ];

        $propDefs['baseprice_recurring_end'] = [
            'name' => 'baseprice_recurring_end',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'type' => 'groupend',
            'positionForm' => 320000,
        ];

        $propDefs['display_detail_page_start'] = [
            'name' => 'display_detail_page_start',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'type' => 'groupstart',
            'title' => KText::_('Display in product detail page'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 330000,
        ];

        $propDefs['product_details_page_type'] = [
            'name' => 'product_details_page_type',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('What kind of product detail page do you want to use?'),
            'tooltip' => KText::_('You can link to any CMS page or use the built-in ConfigBox product detail page.'),
            'type' => 'dropdown',
            'choices' => [
                'none' => KText::_('No detail page'),
                'cms_page' => KText::_('A CMS page'),
                'configbox_page' => KText::_('A ConfigBox product page'),
            ],
            'default' => 'none',
            'positionForm' => 330200,
            'apiTitle' => 'Details page',
            'apiDescription' => 'Which kind of product detail page is rendered before the configurator, if any.',
        ];

        $propDefs['product_details_url'] = [
            'name' => 'product_details_url',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('URL to product detail page'),
            'tooltip' => KText::_('We recommend using a relative URL'),
            'type' => 'translatable',
            'langType' => 101,
            'required' => 1,
            'positionForm' => 330300,
            'appliesWhen' => ['product_details_page_type' => 'cms_page'],
            'apiTitle' => 'Details URL',
            'apiDescription' => 'External URL used when the details page type points elsewhere.',
        ];

        $propDefs['layoutname'] = [
            'name' => 'layoutname',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Theme for product detail page'),
            'tooltip' => KText::_('You can have custom themes made for product detail pages by ConfigBox service providers and use them for all or individual products.'),
            'type' => 'pseudojoin',
            'isPseudoJoin' => true,
            'default' => 'default',
            'propNameKey' => 'value',
            'propNameDisplay' => 'title',
            'modelClass' => 'ConfigboxModelTemplates',
            'modelMethod' => 'getProductTemplates',
            'required' => 0,
            'positionForm' => 330400,
            'appliesWhen' => ['product_details_page_type' => 'configbox_page'],
            'apiTitle' => 'Layout',
            'apiDescription' => 'Template override used to render this product\'s configurator. Empty uses the store default.',
        ];

        $propDefs['longdescription'] = [
            'name' => 'longdescription',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Description on product detail page'),
            'type' => 'translatable',
            'langType' => 24,
            'required' => 0,
            'options' => 'USE_HTMLEDITOR ALLOW_HTML',
            'positionForm' => 331000,
            'appliesWhen' => ['product_details_page_type' => 'configbox_page'],
            'apiTitle' => 'Long description',
            'apiDescription' => 'Secondary rich text for a product detail pane. Accepts HTML.',
        ];

        $propDefs['product_detail_panes_in_product_pages'] = [
            'name' => 'product_detail_panes_in_product_pages',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Show product detail panes in product pages'),
            'tooltip' => KText::_('See the section product detail panes below.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 332000,
            'appliesWhen' => ['product_details_page_type' => 'configbox_page'],
        ];

        $propDefs['display_detail_page_end'] = [
            'name' => 'display_detail_page_end',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'type' => 'groupend',
            'positionForm' => 340000,
        ];

        $propDefs['display_listing_start'] = [
            'name' => 'display_listing_start',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'type' => 'groupstart',
            'title' => KText::_('Display in product lists'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 361000,
        ];

        $propDefs['show_buy_button'] = [
            'name' => 'show_buy_button',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Show buy button on product list page'),
            'tooltip' => KText::_('Choose yes if your product can be bought straight away without going through the configurator.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 362000,
            'apiTitle' => 'Show buy button',
            'apiDescription' => 'Whether the product list and the product page offer Buy. Off, neither does; for a configurable product `show_buy_as_shown` decides as well.',
        ];

        // Not gated on show_buy_button (appliesWhen): kenedo.js fills a field it shows again with its
        // default, so switching the buy button off and on would turn a stored "no" back into "yes".
        $propDefs['show_buy_as_shown'] = [
            'name' => 'show_buy_as_shown',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('BUY_AS_SHOWN_LABEL', 'Offer to buy it as shown, without configuring'),
            'tooltip' => KText::_('BUY_AS_SHOWN_TOOLTIP', 'Only for a product with a configurator whose buy button is shown. Yes – where the preset answers already make a complete configuration, the product list and the product page offer Buy beside Configure. No – customers always go through the configurator.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 362100,
            'apiTitle' => 'Offer to buy it as shown',
            'apiDescription' => 'For a configurable product with `show_buy_button` on: whether the product list and the product page offer Buy beside Configure when the preset answers already make a complete configuration. Off, the customer always goes through the configurator.',
        ];

        $propDefs['show_product_details_button'] = [
            'name' => 'show_product_details_button',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Show a product details button on product list page?'),
            'tooltip' => KText::_('Be sure to make appropriate settings at Display on Product detail pages.'),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 362500,
        ];

        $propDefs['enable_reviews'] = [
            'name' => 'enable_reviews',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Enable Reviews'),
            'type' => 'dropdown',
            'items' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'default' => 2,
            'tooltip' => KText::_('Choose yes to enable reviews on this item. Choose Use Default to use the setting of the configuration.'),
            'positionForm' => 363000,
            'apiTitle' => 'Reviews',
            'apiDescription' => 'Whether customer reviews are shown and accepted for this product.',
        ];

        $propDefs['external_reviews_id'] = [
            'name' => 'external_reviews_id',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('External Review ID'),
            'tooltip' => KText::_('If you use an external review extension, enter the ID of the item.'),
            'type' => 'string',
            'positionForm' => 364000,
            'appliesWhen' => ['enable_reviews' => [1,2]],
            'apiTitle' => 'External reviews id',
            'apiDescription' => 'Identifier used by a third-party review provider to match this product.',
        ];

        $propDefs['description'] = [
            'name' => 'description',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Description in product lists'),
            'tooltip' => KText::_('PRODUCT_DESCRIPTION_IN_LISTS_TIP', 'Shown on the product\'s card in product lists (as plain text, two lines at most) and beside the pictures on the product page.'),
            'type' => 'translatable',
            'langType' => 11,
            'required' => 0,
            'options' => 'USE_HTMLEDITOR ALLOW_HTML',
            'positionForm' => 365000,
            'apiTitle' => 'Description',
            'apiDescription' => 'Rich text shown on the product\'s own page. Accepts HTML.',
        ];

        $propDefs['display_listing_end'] = [
            'name' => 'display_listing_end',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'type' => 'groupend',
            'positionForm' => 368000,
        ];

        $propDefs['displayStart'] = [
            'name' => 'displayStart',
            'type' => 'groupstart',
            'title' => KText::_('Display in configurator'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 368500,
        ];

        $propDefs['product_detail_panes_in_configurator_pages'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'name' => 'product_detail_panes_in_configurator_steps',
            'label' => KText::_('Show product detail panes in configurator pages'),
            'tooltip' => KText::_('See the section product detail panes below.'),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 368550,
        ];

        $propDefs['page_nav_show_tabs'] = [
            'name' => 'page_nav_show_tabs',
            'label' => KText::_('Show page navigation using tabs'),
            'tooltip' => KText::_('Choose yes to show page tabs above the page questions.'),
            'type' => 'dropdown',
            'default' => 2,
            'items' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'positionForm' => 368600,
        ];

        $propDefs['page_nav_show_buttons'] = [
            'name' => 'page_nav_show_buttons',
            'label' => KText::_('Show page navigation with next and previous buttons'),
            'tooltip' => KText::_('Choose yes to show next and previous buttons below the page questions.'),
            'type' => 'dropdown',
            'default' => 2,
            'items' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'positionForm' => 368700,
        ];

        $propDefs['page_nav_block_on_missing_selections'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'defaultElsewhere' => 0,
            'name' => 'page_nav_block_on_missing_selections',
            'label' => KText::_('FIELD_LABEL_PRODUCT_BLOCK_ON_MISSING'),
            'tooltip' => KText::_('TOOLTIP_PRODUCT_BLOCK_ON_MISSING'),
            'type' => 'dropdown',
            'choices' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'default' => 2,
            'positionForm' => 368800,
        ];

        $propDefs['page_nav_cart_button_last_page_only'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'defaultElsewhere' => 0,
            'name' => 'page_nav_cart_button_last_page_only',
            'label' => KText::_('FIELD_LABEL_PRODUCT_CART_BUTTON_LAST_PAGE_ONLY'),
            'tooltip' => KText::_('TOOLTIP_PRODUCT_CART_BUTTON_LAST_PAGE_ONLY'),
            'type' => 'dropdown',
            'choices' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'default' => 2,
            'positionForm' => 368800,
            'appliesWhen' => [
                'page_nav_show_buttons' => ['1', '2'],
            ],
        ];

        $propDefs['display_end'] = [
            'name' => 'display_end',
            'type' => 'groupend',
            'positionForm' => 369000,
        ];

        // Its own group in the gap after "Display in configurator": a position inside another group's
        // range would render inside that group.
        $propDefs['page_layout_start'] = [
            'name' => 'page_layout_start',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'type' => 'groupstart',
            'title' => KText::_('PAGE_LAYOUT_GROUP', 'Page layout'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 369100,
        ];

        $propDefs['page_layout'] = [
            'name' => 'page_layout',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('PAGE_LAYOUT_LABEL', 'Configurator page layout'),
            'tooltip' => KText::_('PAGE_LAYOUT_PRODUCT_TOOLTIP', 'Where the product picture, the configuration overview and the questions go on this product\'s configurator pages - for desktop, tablet and phone. Store default uses the layout chosen in Settings.'),
            'type' => 'pagelayout',
            'allowStoreDefault' => true,
            'nullable' => true,
            'default' => '',
            'hideAdminLabel' => true,
            'tooltipAsText' => true,
            'positionForm' => 369200,
            'apiTitle' => 'Configurator page layout',
            'apiDescription' => 'Where the product picture (`visualization`), the selections overview (`overview`) and the questions (`configurator`) go on the configurator page, per screen size: a preset by name, or `custom` with `desktop`, `tablet` and `phone`. `{"preset":"default"}` uses the store\'s default (settings `page_layout`). Normalised on write: the questions are always visible, each block appears once, a left column width outside 3-9 becomes 7. A block hidden at every size is not rendered. Not used on Magento.',
        ];

        $propDefs['page_layout_end'] = [
            'name' => 'page_layout_end',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'type' => 'groupend',
            'positionForm' => 369300,
        ];

        $propDefs['detail_panes_start'] = [
            'name' => 'detail_panes_start',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'type' => 'groupstart',
            'title' => KText::_('Product Detail Panes'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 370000,
        ];

        $propDefs['product_detail_panes'] = [
            'name' => 'product_detail_panes',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Product Detail Panes'),
            'tooltip' => KText::_('With product detail panes you can show detailled product information segmented with a tabbed interface or an accordion. You can display the panes in the product list, the product page and the configurator page.'),
            // The group says "Product Detail Panes" already; the explanation sits beside the buttons.
            'hideAdminLabel' => true,
            'tooltipAsText' => true,
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdminproductdetailpanes',
            'viewFilters' => [
                ['filterName' => 'productdetailpanes.product_id', 'filterValueKey' => 'id'],
            ],
            'foreignKeyField' => 'product_id',
            'parentKeyField' => 'id',
            'positionForm' => 380000,
        ];

        $propDefs['product_detail_panes_method'] = [
            'name' => 'product_detail_panes_method',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('Product panes display method'),
            'type' => 'dropdown',
            'choices' => ['tabs' => KText::_('Tabbed interface')],
            // Was 'accordeon' - misspelled, and not in choices either, so it disagreed with its own
            // definition. EntityApi's dropUnacceptableDefaults() blanked it on every seeded product,
            // and an empty method has no template: the product page died with "View template not
            // found". Keep this in the choices list.
            'default' => 'tabs',
            'tooltip' => KText::_('Choose the way the product detail panes should be displayed.'),
            'positionForm' => 390000,
            'invisible' => true,
        ];

        $propDefs['detail_panes_end'] = [
            'name' => 'detail_panes_end',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'type' => 'groupend',
            'positionForm' => 420000,
        ];

        $propDefs['tracking_start'] = [
            'name' => 'tracking_start',
            'type' => 'groupstart',
            'title' => KText::_('TRACKING_SETTINGS_GROUP', 'Conversion tracking'),
            'notes' => KText::_('TRACKING_PRODUCT_NOTES', 'How this product appears in Google Analytics, Google Ads, Meta, Pinterest and LinkedIn. These stay as they are when you change the title, so your reports keep adding up.'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 421000,
        ];

        $propDefs['tracking_item_id'] = [
            'name' => 'tracking_item_id', 'dataType' => 'varchar(50)', 'nullable' => true,
            // A copy starts without one (copy())
            'unique' => true, 'maxLength' => 50,
            'label' => KText::_('TRACKING_ITEM_ID_LABEL', 'Tracking ID'),
            'tooltip' => KText::_('TRACKING_ITEM_ID_TOOLTIP', 'The product ID in your product feeds and reports. Use the same one in Google Merchant Center, Meta and Pinterest. Up to 50 letters, digits, dashes and underscores. Leave it empty to get one made from the title.'),
            'type' => 'string',
            'required' => 0,
            'default' => '',
            'positionForm' => 422000,
            'apiTitle' => 'Tracking ID',
            'apiDescription' => '`item_id` in GA4, `id` in the Google and Meta catalogues, `product_id` at Pinterest. 1-50 characters `A-Z a-z 0-9 - _`, unique. Generated from the title when empty.',
        ];

        $propDefs['tracking_item_name'] = [
            'name' => 'tracking_item_name', 'dataType' => 'varchar(100)', 'nullable' => true, 'maxLength' => 100,
            'label' => KText::_('TRACKING_ITEM_NAME_LABEL', 'Tracking name'),
            'tooltip' => KText::_('TRACKING_ITEM_NAME_TOOLTIP', 'The name in your reports. It does not change with the title.'),
            'type' => 'string',
            'required' => 0,
            'default' => '',
            'positionForm' => 423000,
            'apiTitle' => 'Tracking name',
            'apiDescription' => '`item_name` in GA4. Taken from the title once, then independent of it.',
        ];

        $propDefs['tracking_group_id'] = [
            'name' => 'tracking_group_id', 'dataType' => 'varchar(50)', 'nullable' => true,
            'label' => KText::_('TRACKING_GROUP_ID_LABEL', 'Item group ID'),
            'tooltip' => KText::_('TRACKING_GROUP_ID_TOOLTIP', 'Only if your product feeds list variants of this product: the ID they share. It must differ from every Tracking ID.'),
            'type' => 'string',
            'required' => 0,
            'default' => '',
            'positionForm' => 424000,
            'apiTitle' => 'Item group ID',
            'apiDescription' => '`item_group_id` in the Google and Meta catalogues.',
        ];

        $propDefs['tracking_category'] = [
            'name' => 'tracking_category', 'dataType' => 'varchar(500)', 'nullable' => true,
            'label' => KText::_('TRACKING_CATEGORY_LABEL', 'Category'),
            'tooltip' => KText::_('TRACKING_CATEGORY_TOOLTIP', 'From the broadest to the narrowest, for example Furniture > Tables > Dining tables. Up to five levels. Empty: the category of the product list it was opened from.'),
            'type' => 'string',
            'required' => 0,
            'default' => '',
            'positionForm' => 425000,
            'apiTitle' => 'Tracking category',
            'apiDescription' => 'Levels separated by ` > `, five at most: `item_category` to `item_category5`, `product_type` in Google feeds.',
        ];

        $propDefs['tracking_google_category'] = [
            'name' => 'tracking_google_category', 'dataType' => 'varchar(16)', 'nullable' => true,
            'label' => KText::_('TRACKING_GOOGLE_CATEGORY_LABEL', 'Google product category'),
            'tooltip' => KText::_('TRACKING_GOOGLE_CATEGORY_TOOLTIP', 'The number from Google\'s product taxonomy, for example 6392.'),
            'type' => 'string',
            'required' => 0,
            'default' => '',
            'positionForm' => 426000,
            'apiTitle' => 'Google product category',
            'apiDescription' => 'Numeric ID of the Google product taxonomy.',
        ];

        $propDefs['tracking_linkedin_id'] = [
            'name' => 'tracking_linkedin_id', 'dataType' => 'varchar(32)', 'nullable' => true,
            'label' => KText::_('TRACKING_LINKEDIN_ID_LABEL', 'LinkedIn conversion ID'),
            'tooltip' => KText::_('TRACKING_LINKEDIN_ID_TOOLTIP', 'LinkedIn has no product IDs. To measure this product on its own, create a conversion in Campaign Manager and enter its number.'),
            'type' => 'string',
            'required' => 0,
            'default' => '',
            'positionForm' => 427000,
            'apiTitle' => 'LinkedIn conversion ID',
            'apiDescription' => 'ID of a LinkedIn conversion rule for this product.',
        ];

        $propDefs['tracking_end'] = [
            'name' => 'tracking_end',
            'type' => 'groupend',
            'positionForm' => 429000,
        ];

        $propDefs['custom_fields_start'] = [
            'name' => 'custom_fields_start',
            'type' => 'groupstart',
            'title' => KText::_('Custom Fields'),
            'toggle' => true,
            'defaultState' => 'closed',
            'notes' => KText::_('With these fields you can add your own data. You can use this data in your own templates and calculation models.'),
            'positionForm' => 520000,
        ];

        $label = CbSettings::getInstance()->get('label_product_custom_1');
        if (!$label) {
            $label = KText::_('Custom Field 1');
        }

        $propDefs['product_custom_1'] = [
            'name' => 'product_custom_1', 'dataType' => 'text',
            'label' => $label,
            'type' => 'string',
            'default' => '',
            'tooltip' => KText::sprintf('You can access this field with the key %s', 'product_custom_1'),
            'positionForm' => 530000,
            'apiTitle' => 'Custom field 1',
            'apiDescription' => 'Free-text slot for integrations. Not interpreted by ConfigBox; readable as `product_custom_1`.',
        ];

        $label = CbSettings::getInstance()->get('label_product_custom_2');
        if (!$label) {
            $label = KText::_('Custom Field 2');
        }

        $propDefs['product_custom_2'] = [
            'name' => 'product_custom_2', 'dataType' => 'text',
            'label' => $label,
            'type' => 'string',
            'default' => '',
            'tooltip' => KText::sprintf('You can access this field with the key %s', 'product_custom_2'),
            'positionForm' => 540000,
            'apiTitle' => 'Custom field 2',
            'apiDescription' => 'Free-text slot for integrations. Readable as `product_custom_2`.',
        ];

        $label = CbSettings::getInstance()->get('label_product_custom_3');
        if (!$label) {
            $label = KText::_('Custom Field 3');
        }

        $propDefs['product_custom_3'] = [
            'name' => 'product_custom_3', 'dataType' => 'text',
            'label' => $label,
            'type' => 'string',
            'default' => '',
            'tooltip' => KText::sprintf('You can access this field with the key %s', 'product_custom_3'),
            'positionForm' => 550000,
            'apiTitle' => 'Custom field 3',
            'apiDescription' => 'Free-text slot for integrations. Readable as `product_custom_3`.',
        ];

        $label = CbSettings::getInstance()->get('label_product_custom_4');
        if (!$label) {
            $label = KText::_('Custom Field 4');
        }

        $propDefs['product_custom_4'] = [
            'name' => 'product_custom_4', 'dataType' => 'text',
            'label' => $label,
            'type' => 'string',
            'default' => '',
            'tooltip' => KText::sprintf('You can access this field with the key %s', 'product_custom_4'),
            'positionForm' => 560000,
            'apiTitle' => 'Custom field 4',
            'apiDescription' => 'Free-text slot for integrations. Readable as `product_custom_4`.',
        ];

        $label = CbSettings::getInstance()->get('label_product_custom_5');
        if (!$label) {
            $label = KText::_('Custom Field 5');
        }

        $propDefs['product_custom_5'] = [
            'name' => 'product_custom_5',
            'label' => $label,
            'type' => 'translatable',
            'langType' => 52,
            'required' => 0,
            'tooltip' => KText::sprintf('You can access this field with the key %s', 'product_custom_5'),
            'positionForm' => 570000,
        ];

        $label = CbSettings::getInstance()->get('label_product_custom_6');
        if (!$label) {
            $label = KText::_('Custom Field 6');
        }

        $propDefs['product_custom_6'] = [
            'name' => 'product_custom_6',
            'label' => $label,
            'type' => 'translatable',
            'langType' => 53,
            'required' => 0,
            'tooltip' => KText::sprintf('You can access this field with the key %s', 'product_custom_6'),
            'positionForm' => 580000,
        ];

        $propDefs['custom_fields_end'] = [
            'name' => 'custom_fields_end',
            'type' => 'groupend',
            'positionForm' => 590000,
        ];

        // Watch out - for M2 the entire group is hidden (by CSS style in assets/css/hosts/magento2-admin.css)
        $propDefs['price_module_start'] = [
            'name' => 'price_module_start',
            'type' => 'groupstart',
            'title' => KText::_('Selection overview on configurator pages'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 600000,
        ];

        $propDefs['pm_show_regular_first'] = [
            'name' => 'pm_show_regular_first', 'nullable' => false,
            'label' => KText::_('Overview to show first'),
            'type' => 'dropdown',
            'choices' => [2 => KText::_('Use default from settings'),1 => KText::_('Regular Prices'), 0 => KText::_('Recurring Prices')],
            'default' => 2,
            'tooltip' => KText::_('The order in which to show the 2 overviews.'),
            'positionForm' => 610000,
            // There are two overviews only with recurring pricing. Switching it off resets this to its
            // default (the setting's) - see kenedo.js, a hidden dropdown falls back to its default.
            'appliesWhen' => [
                'use_recurring_pricing' => '1',
            ],
            'apiTitle' => 'Overview shown first',
            'apiDescription' => 'Which of the two selection overviews (one-off and recurring prices) comes first on configurator pages: 1 one-off, 0 recurring, 2 the shop-wide setting. Only relevant when `use_recurring_pricing` is set.',
        ];

        $propDefs['pm_show_delivery_options'] = [
            'name' => 'pm_show_delivery_options',
            'label' => KText::_('Show delivery option'),
            'apiDescription' => 'Whether the price overview on the configurator page shows the delivery (shipping) line. This product\'s own choice: 1 = yes, 0 = no, 2 = follow the store\'s setting of the same name.',
            'type' => 'dropdown',
            'default' => 2,
            'items' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'positionForm' => 620000,
        ];

        $propDefs['pm_show_payment_options'] = [
            'name' => 'pm_show_payment_options',
            'label' => KText::_('Show payment option'),
            'apiDescription' => 'Whether the price overview shows the payment line. This product\'s own choice: 1 = yes, 0 = no, 2 = follow the store\'s setting of the same name.',
            'type' => 'dropdown',
            'default' => 2,
            'items' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'positionForm' => 630000,
        ];

        $propDefs['pm_show_net_in_b2c'] = [
            'name' => 'pm_show_net_in_b2c',
            'label' => KText::_('Show net in B2C mode'),
            'apiDescription' => 'Whether the price overview shows net amounts as well in a store that shows gross prices (B2C mode). This product\'s own choice: 1 = yes, 0 = no, 2 = follow the store\'s setting of the same name.',
            'type' => 'dropdown',
            'default' => 2,
            'choices' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'positionForm' => 640000,
        ];

        $propDefs['pm_price_module_start_regular'] = [
            'name' => 'price_module_start_regular',
            'type' => 'groupstart',
            'title' => KText::_('Regular Prices'),
            'toggle' => false,
            'positionForm' => 650000,
        ];

        $propDefs['pm_regular_show_overview'] = [
            'name' => 'pm_regular_show_overview', 'nullable' => false,
            'label' => KText::_('Show overview'),
            'apiDescription' => 'Whether the configurator page shows the price overview of the one-off (regular) prices at all. This product\'s own choice: 1 = yes, 0 = no, 2 = follow the store\'s setting of the same name.',
            'type' => 'dropdown',
            'default' => 2,
            'choices' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'positionForm' => 660000,
        ];

        $propDefs['pm_regular_show_prices'] = [
            'name' => 'pm_regular_show_prices', 'nullable' => false,
            'label' => KText::_('Show Prices'),
            'apiDescription' => 'Whether customers see the one-off (regular) prices of the product: on the product and configurator pages, in the cart, in the assistant and in the storefront API. Off: none of them names a figure and the cart has no total; the product can then be quoted, not ordered. This product\'s own choice: 1 = yes, 0 = no, 2 = follow the store\'s setting of the same name.',
            'type' => 'dropdown',
            'default' => 2,
            'choices' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'positionForm' => 670000,
        ];

        $propDefs['pm_regular_show_categories'] = [
            'name' => 'pm_regular_show_categories', 'nullable' => false,
            'label' => KText::_('Show Configurator Pages'),
            'apiDescription' => 'Whether the overview of the one-off (regular) prices groups its lines by configurator page. This product\'s own choice: 1 = yes, 0 = no, 2 = follow the store\'s setting of the same name.',
            'type' => 'dropdown',
            'default' => 2,
            'choices' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'positionForm' => 680000,
        ];

        $propDefs['pm_regular_show_questions'] = [
            'name' => 'pm_regular_show_questions', 'nullable' => false,
            'label' => KText::_('Show questions'),
            'apiDescription' => 'Whether the overview of the one-off (regular) prices names the question of each selection. This product\'s own choice: 1 = yes, 0 = no, 2 = follow the store\'s setting of the same name.',
            'type' => 'dropdown',
            'default' => 2,
            'choices' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'positionForm' => 690000,
        ];

        $propDefs['pm_regular_show_questionprices'] = [
            'name' => 'pm_regular_show_questionprices', 'nullable' => false,
            'label' => KText::_('Show question prices'),
            'apiDescription' => 'Whether customers see what each question and answer adds to the one-off (regular) price, and each configurator page\'s subtotal of it: in the overview, on the answers, in the cart and in the storefront API. Off: the product\'s price and total stay. This product\'s own choice: 1 = yes, 0 = no, 2 = follow the store\'s setting of the same name.',
            'type' => 'dropdown',
            'default' => 2,
            'choices' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'positionForm' => 700000,
        ];

        $propDefs['pm_regular_expand_categories'] = [
            'name' => 'pm_regular_expand_categories', 'nullable' => false,
            'label' => KText::_('Expand Configurator Pages'),
            'apiDescription' => 'Whether the page groups in the overview of the one-off (regular) prices start opened. This product\'s own choice: 1 = yes, 0 = no, 2 = follow the store\'s setting of the same name.',
            'type' => 'dropdown',
            'choices' => [1 => KText::_('All'), 0 => KText::_('No Page'), 2 => KText::_('Active page only'), 3 => KText::_('Use default from settings')],
            'default' => 3,
            'positionForm' => 710000,
        ];

        $propDefs['pm_regular_show_taxes'] = [
            'name' => 'pm_regular_show_taxes',
            'label' => KText::_('Show taxes'),
            'apiDescription' => 'Whether the overview of the one-off (regular) prices shows the tax lines. This product\'s own choice: 1 = yes, 0 = no, 2 = follow the store\'s setting of the same name.',
            'type' => 'dropdown',
            'default' => 2,
            'choices' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'positionForm' => 720000,
        ];

        $propDefs['pm_price_module_end_regular'] = [
            'name' => 'price_module_end_regular',
            'type' => 'groupend',
            'positionForm' => 740000,
        ];

        $propDefs['pm_price_module_start_recurring'] = [
            'name' => 'price_module_start_recurring',
            'type' => 'groupstart',
            'title' => KText::_('Recurring Prices'),
            'positionForm' => 750000,
            'appliesWhen' => [
                'use_recurring_pricing' => '1',
            ],
        ];

        $propDefs['pm_recurring_show_overview'] = [
            'name' => 'pm_recurring_show_overview', 'nullable' => false,
            'label' => KText::_('Show overview'),
            'apiDescription' => 'Whether the configurator page shows the price overview of the recurring prices at all. This product\'s own choice: 1 = yes, 0 = no, 2 = follow the store\'s setting of the same name.',
            'type' => 'dropdown',
            'default' => 2,
            'choices' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'positionForm' => 760000,
        ];

        $propDefs['pm_recurring_show_prices'] = [
            'name' => 'pm_recurring_show_prices', 'nullable' => false,
            'label' => KText::_('Show Prices'),
            'apiDescription' => 'Whether customers see the recurring prices of the product: on the product and configurator pages, in the cart, in the assistant and in the storefront API. Off: none of them names a figure. This product\'s own choice: 1 = yes, 0 = no, 2 = follow the store\'s setting of the same name.',
            'type' => 'dropdown',
            'default' => 2,
            'choices' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'positionForm' => 770000,
        ];

        $propDefs['pm_recurring_show_categories'] = [
            'name' => 'pm_recurring_show_categories', 'nullable' => false,
            'label' => KText::_('Show Configurator Pages'),
            'apiDescription' => 'Whether the overview of the recurring prices groups its lines by configurator page. This product\'s own choice: 1 = yes, 0 = no, 2 = follow the store\'s setting of the same name.',
            'type' => 'dropdown',
            'default' => 2,
            'choices' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'positionForm' => 780000,
        ];

        $propDefs['pm_recurring_show_questions'] = [
            'name' => 'pm_recurring_show_questions', 'nullable' => false,
            'label' => KText::_('Show questions'),
            'apiDescription' => 'Whether the overview of the recurring prices names the question of each selection. This product\'s own choice: 1 = yes, 0 = no, 2 = follow the store\'s setting of the same name.',
            'type' => 'dropdown',
            'default' => 2,
            'choices' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'positionForm' => 790000,
        ];

        $propDefs['pm_recurring_show_questionprices'] = [
            'name' => 'pm_recurring_show_questionprices', 'nullable' => false,
            'label' => KText::_('Show question prices'),
            'apiDescription' => 'Whether customers see what each question and answer adds to the recurring price, and each configurator page\'s subtotal of it: in the overview, on the answers, in the cart and in the storefront API. Off: the product\'s price and total stay. This product\'s own choice: 1 = yes, 0 = no, 2 = follow the store\'s setting of the same name.',
            'type' => 'dropdown',
            'default' => 2,
            'choices' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'positionForm' => 800000,
        ];

        $propDefs['pm_recurring_expand_categories'] = [
            'name' => 'pm_recurring_expand_categories', 'nullable' => false,
            'label' => KText::_('Expand Configurator Pages'),
            'apiDescription' => 'Whether the page groups in the overview of the recurring prices start opened. This product\'s own choice: 1 = yes, 0 = no, 2 = follow the store\'s setting of the same name.',
            'type' => 'dropdown',
            'choices' => [1 => KText::_('All'), 0 => KText::_('No Page'), 2 => KText::_('Active page only'), 3 => KText::_('Use default from settings')],
            'default' => 3,
            'positionForm' => 810000,
        ];

        $propDefs['pm_recurring_show_taxes'] = [
            'name' => 'pm_recurring_show_taxes',
            'label' => KText::_('Show taxes'),
            'apiDescription' => 'Whether the overview of the recurring prices shows the tax lines. This product\'s own choice: 1 = yes, 0 = no, 2 = follow the store\'s setting of the same name.',
            'type' => 'dropdown',
            'default' => 2,
            'choices' => [1 => KText::_('CBYES'), 0 => KText::_('CBNO'), 2 => KText::_('Use default from settings')],
            'positionForm' => 820000,
        ];

        $propDefs['price_module_end_recurring'] = [
            'name' => 'price_module_end_recurring',
            'type' => 'groupend',
            'positionForm' => 840000,
        ];

        $propDefs['price_module_end'] = [
            'name' => 'price_module_end',
            'type' => 'groupend',
            'positionForm' => 850000,
        ];

        $propDefs['misc_start'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'name' => 'misc_start',
            'type' => 'groupstart',
            'title' => KText::_('Others'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 1000000,
        ];

        $propDefs['sku'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'defaultElsewhere' => 0,
            'name' => 'sku',
            'label' => KText::_('LABEL_PRODUCT_SKU'),
            'labelList' => KText::_('SKU'),
            'type' => 'string',
            'maxLength' => '50',
            'required' => 0,
            'tooltip' => KText::_('The article ID of the product.'),
            'positionList' => 30,
            'canSortBy' => true,
            'addSearchBox' => true,
            'addDropdownFilter' => true,
            'listCellWidth' => '100px',
            'positionForm' => 1001000,
            'apiTitle' => 'SKU',
            'apiDescription' => 'Stock keeping unit for the product. Carried onto order lines, so it is what an ERP or fulfilment integration matches on.',
        ];

        $propDefs['use_recurring_pricing'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'name' => 'use_recurring_pricing',
            'label' => KText::_('Does the product also use recurring pricing?'),
            'tooltip' => KText::_('If you want to show one-time and recurring prices, click yes. There will be price entries for two types of prices then.'),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 1002000,
            'apiTitle' => 'Recurring pricing',
            'apiDescription' => 'Whether this product carries a second, recurring total alongside the one-off one. Off makes every `*_recurring` field inert.',
        ];

        $propDefs['dispatch_time'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'name' => 'dispatch_time', 'nullable' => true, 'dataType' => 'int unsigned', 'signed' => false, 'numberType' => 'integer',
            'label' => KText::_('Dispatch Time'),
            'tooltip' => KText::_('Define how many days it takes to dispatch the product after the order is completed. Set to 0 for immediate dispatch.'),
            'type' => 'number',
            'default' => 0,
            'unit' => KText::_('days'),
            'positionForm' => 1005000,
            'apiTitle' => 'Dispatch time',
            'apiDescription' => 'Delivery lead time shown to customers, as free text. Display only; it does not affect any calculation.',
        ];

        // Next to the dispatch time, in "Others": whether the right of withdrawal applies to the product (ConfigboxWithdrawal)
        $propDefs['made_to_spec'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'name' => 'made_to_spec', 'nullable' => false, 'dataType' => 'tinyint unsigned',
            'label' => KText::_('LABEL_PRODUCT_MADE_TO_SPEC_SHORT', 'Made to customer specification'),
            'tooltip' => KText::_('TOOLTIP_PRODUCT_MADE_TO_SPEC_EFFECT', 'Yes: the checkout and the order e-mail say that this product cannot be withdrawn, and the customer area does not offer withdrawal for it. Store default: Settings › Legal texts and right of withdrawal › “Products are made to the customer’s specification”.'),
            'type' => 'dropdown',
            'default' => 2,
            // The store's default first, naming what it is now
            'choices' => [
                2 => sprintf(KText::_('MADE_TO_SPEC_USE_STORE_DEFAULT', 'Use the store default (%s)'), ((int) CbSettings::getInstance()->get('made_to_spec_default') === 1) ? KText::_('CBYES') : KText::_('CBNO')),
                1 => KText::_('CBYES'),
                0 => KText::_('CBNO'),
            ],
            'positionForm' => 1005500,
            'apiTitle' => 'Made to specification',
            'apiDescription' => 'Whether the product is made to the customer\'s specification or clearly personalised, so the consumer\'s right of withdrawal does not apply (Art. 16(c) Directive 2011/83/EU): 1 = yes, 0 = no, 2 = follow the store setting `made_to_spec_default`. The checkout shows a notice for such products and the withdrawal button leaves them out.',
        ];

        $propDefs['baseweight'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'defaultElsewhere' => 0,
            'name' => 'baseweight', 'dataType' => 'decimal(20,4) unsigned',
            'label' => KText::_('Base Weight'),
            'type' => 'number',
            'unit' => CbSettings::getInstance()->get('weightunits'),
            'tooltip' => KText::_('The product weight without any upgrades. You can change the weight unit in the configuration globally.'),
            'positionForm' => 1006000,
            'apiTitle' => 'Base weight',
            'apiDescription' => 'Weight of the configuration before any answer adds to it, in the store\'s weight unit.',
        ];

        $propDefs['misc_end'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'name' => 'misc_end',
            'type' => 'groupend',
            'positionForm' => 1200000,
        ];

        $propDefs['size_start'] = [
            'name' => 'size_start',
            'type' => 'groupstart',
            'title' => KText::_('CBX_SIZE_GROUP_PRODUCT', 'Size and packing for shipping'),
            'toggle' => true,
            'defaultState' => 'closed',
            'notes' => KText::_('CBX_SIZE_GROUP_PRODUCT_NOTE', 'Carriers price a parcel by its weight and its size. Enter the size of one packed piece without any choices. Answers and calculations change it.'),
            'positionForm' => 1201000,
        ];

        // Close together: stores have fields of their own from 1250000 on
        $sizePosition = 1201000;
        foreach (['length' => KText::_('CBX_SIZE_LENGTH', 'Length'), 'width' => KText::_('CBX_SIZE_WIDTH', 'Width'), 'height' => KText::_('CBX_SIZE_HEIGHT', 'Height')] as $side => $label) {
            $propDefs['size_'.$side] = [
                'name' => 'size_'.$side,
                'label' => $label,
                'type' => 'number',
                'default' => 0,
                'unit' => CbSettings::getInstance()->get('dimensionunits'),
                'positionForm' => $sizePosition += 10,
                'apiTitle' => ucfirst($side),
                'apiDescription' => 'The '.$side.' of one piece before any choice changes it, in the store\'s length unit. 0 means not known: carriers give no price then.',
            ];
        }

        $propDefs['parcel_pieces'] = [
            'name' => 'parcel_pieces', 'nullable' => false,
            'label' => KText::_('CBX_PARCEL_PIECES', 'Pieces per parcel'),
            'tooltip' => KText::_('CBX_PARCEL_PIECES_TOOLTIP', 'How many pieces go into one parcel. Ten pieces at four per parcel ship as three parcels.'),
            'type' => 'number', 'dataType' => 'int unsigned',
            'default' => 1,
            'positionForm' => 1201040,
            'apiTitle' => 'Pieces per parcel',
            'apiDescription' => 'How many pieces go into one parcel. The ordered quantity is split by it; pieces are stacked on their shortest side.',
        ];

        $propDefs['parcel_padding'] = [
            'name' => 'parcel_padding',
            'label' => KText::_('CBX_PARCEL_PADDING', 'Packaging on each side'),
            'type' => 'number',
            'default' => 0,
            'unit' => CbSettings::getInstance()->get('dimensionunits'),
            'positionForm' => 1201050,
            'apiTitle' => 'Packaging on each side',
            'apiDescription' => 'Thickness of the packaging on every side of a parcel, in the store\'s length unit. Added twice to each side.',
        ];

        $propDefs['parcel_weight'] = [
            'name' => 'parcel_weight',
            'label' => KText::_('CBX_PARCEL_WEIGHT', 'Weight of the packaging'),
            'type' => 'number',
            'default' => 0,
            'unit' => CbSettings::getInstance()->get('weightunits'),
            'positionForm' => 1201060,
            'apiTitle' => 'Weight of the packaging',
            'apiDescription' => 'What the packaging of one parcel weighs, in the store\'s weight unit.',
        ];

        $propDefs['customs_tariff_number'] = [
            'name' => 'customs_tariff_number',
            'label' => KText::_('CBX_CUSTOMS_TARIFF', 'Customs tariff number'),
            'tooltip' => KText::_('CBX_CUSTOMS_TARIFF_TIP', 'Only for parcels that cross a customs border: 6 to 10 digits. Ask your customs adviser which number is right for your goods.'),
            'type' => 'string', 'dataType' => 'varchar(20)',
            'positionForm' => 1201063,
            'apiTitle' => 'Customs tariff number',
            'apiDescription' => 'The HS or tariff number of the product, digits only. Goes on the customs papers of parcels that leave the customs area.',
        ];

        $propDefs['customs_origin_country'] = [
            'name' => 'customs_origin_country',
            'label' => KText::_('CBX_CUSTOMS_ORIGIN', 'Made in'),
            'type' => 'countryselect',
            'defaultlabel' => KText::_('CBX_CUSTOMS_ORIGIN_NONE', 'Not entered'),
            'positionForm' => 1201066,
            'apiTitle' => 'Made in',
            'apiDescription' => 'ID of the country the product is made in. Goes on the customs papers.',
        ];

        $propDefs['size_end'] = [
            'name' => 'size_end',
            'type' => 'groupend',
            'positionForm' => 1201070,
        ];

        // Its OWN group in a free position range, deliberately: a Kenedo position sits inside whichever
        // groupstart..groupend range it falls in, so a field placed at someone else's number renders
        // inside that group - and disappears with it when the group is collapsed or does not apply.
        $propDefs['ai_advice_start'] = [
            'name' => 'ai_advice_start',
            'type' => 'groupstart',
            'title' => KText::_('AI assistant advice'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 1300000,
        ];

        $propDefs['ai_agent_advice'] = [
            'readNullable' => true,
            'name' => 'ai_agent_advice',
            'label' => KText::_('Advice for AI assistants'),
            // 'string', not 'text' - Kenedo has no text/textarea property type (see
            // external/kenedo/properties/), and an unknown type is not loaded at all, so the field
            // silently never reaches the record. USE_TEXTAREA makes the string a multi-line field (as
            // the shop-wide house rules in Settings). The column is TEXT, so the 2000 here is an
            // authoring cap rather than a storage limit.
            'type' => 'string',
            'options' => 'USE_TEXTAREA',
            'rows' => 5,
            // The STORAGE type, which is separate from the property type and is not inferred: without
            // it the generator defaults a `string` to varchar(255) and the published schema advertises
            // a 255-character cap over a TEXT column. `product_custom_1` is the model to copy.
            'dataType' => 'text',
            'maxLength' => 2000,
            'style' => 'width: 100%;',
            'required' => 0,
            'tooltip' => KText::_('Optional. Notes for an AI assistant configuring THIS product for a customer - the things a salesperson would know that the questions and rules do not say. Shown to the assistant when it reads the product; never shown to customers.'),
            'positionForm' => 1310000,
            'apiTitle' => 'AI assistant advice',
            'apiDescription' => 'Free-text guidance for an AI assistant configuring this product, surfaced in the storefront MCP tools as `aiAdvice`. For what is specific to THIS product and not derivable from its questions and rules - a sensible order to ask in, which answers usually decide the rest, a constraint the rules cannot express, vocabulary a customer is likely to use. Empty for most products; the generic advice about how a configurator behaves is already given to assistants.',
        ];

        $propDefs['ai_advice_end'] = [
            'name' => 'ai_advice_end',
            'type' => 'groupend',
            'positionForm' => 1320000,
        ];

        // How the product's configuration code is made (ConfigboxConfigurationCodes) - part of every licence, so not in
        // the materials group. The order matters: the settings property reads the generator chosen before it.
        $propDefs['configuration_code_start'] = [
            'name' => 'configuration_code_start',
            'type' => 'groupstart',
            'title' => KText::_('CONFIGURATION_CODE_GROUP', 'Configuration code'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 1350000,
        ];

        $propDefs['configuration_code_generator'] = [
            'name' => 'configuration_code_generator', 'dataType' => 'varchar(64)',
            'label' => KText::_('CONFIGURATION_CODE_GENERATOR', 'How is the code made?'),
            'tooltip' => KText::_('CONFIGURATION_CODE_GENERATOR_HINT', 'The configuration code names one configuration of the product, for example WB-1400-ST40-BE. It goes with the item into the cart, onto quotes, orders and their PDFs, into the materials list and to your ERP. Codes on existing quotes and orders stay as they are.'),
            'type' => 'dropdown',
            'choices' => ConfigboxConfigurationCodeGeneratorRegistry::getChoices(),
            'searchable' => (count(ConfigboxConfigurationCodeGeneratorRegistry::getChoices()) > 10),
            // A store adds its own (configuration_code_generators/<key>.php): not a closed set in the committed schemas
            'choicesAreSiteData' => true,
            'default' => ConfigboxConfigurationCodeGeneratorRegistry::NONE,
            'required' => 0,
            'positionForm' => 1351000,
            'apiTitle' => 'Configuration code generator',
            'apiDescription' => 'What makes the product\'s configuration code: `none`, `pattern` (from `configuration_code_pattern`), `automatic` (the product\'s SKU and the chosen answers\' SKUs, joined by `csetting_automatic_separator`) or the key of a generator this store added in its customization folder. Its settings are written as fields `csetting_<generator>_<setting>`. Giving a product without a generator its first pattern sets `pattern`.',
        ];

        $propDefs['configuration_code_none_note'] = [
            'name' => 'configuration_code_none_note',
            'type' => 'note',
            'noteText' => hsc(KText::_('CONFIGURATION_CODE_NONE_NOTE', 'Carts, quotes and orders show no code for this product.')),
            'appliesWhen' => ['configuration_code_generator' => [ConfigboxConfigurationCodeGeneratorRegistry::NONE]],
            'positionForm' => 1352000,
        ];

        $propDefs['configuration_code_pattern'] = [
            'name' => 'configuration_code_pattern', 'dataType' => 'varchar(255)',
            'label' => KText::_('CONFIGURATION_CODE_PATTERN', 'Pattern'),
            'tooltip' => KText::_('CONFIGURATION_CODE_PATTERN_HINT', 'Fixed text with placeholders, each a question\'s internal name in braces. A placeholder is replaced by the SKU of the chosen answer, or by what the customer entered.'),
            'type' => 'string',
            'default' => '',
            'required' => 0,
            'appliesWhen' => ['configuration_code_generator' => ['pattern']],
            'positionForm' => 1353000,
            'apiTitle' => 'Configuration code pattern',
            'apiDescription' => 'For the generator `pattern`: a text with placeholders in braces naming the product\'s questions by internal name - `WB-{frame}-{width}` - filled from the chosen answers\' SKUs (or the typed value) into a readable configuration code.',
        ];

        // The chosen generator's settings as real form rows; `configuration_code_settings` is the blob's one writer.
        $position = 1354000;
        foreach (ConfigboxConfigurationCodeGeneratorRegistry::getGenerators() as $generatorKey => $generator) {
            foreach ($generator->getConfigFields() as $field) {
                $showWhen = [];
                foreach (isset($field['showWhen']) ? (array) $field['showWhen'] : [] as $name => $values) {
                    $showWhen['csetting_'.$generatorKey.'_'.$name] = (array) $values;
                }
                $propDefs['csetting_'.$generatorKey.'_'.$field['name']] = [
                    'name' => 'csetting_'.$generatorKey.'_'.$field['name'],
                    'type' => 'providersetting',
                    'settingsRegistry' => 'codegenerators',
                    'label' => $field['label'] ?? '',
                    'hideAdminLabel' => (($field['label'] ?? '') === '') ? 1 : 0,
                    'required' => !empty($field['required']) ? 1 : 0,
                    'tooltip' => $field['tooltip'] ?? null,
                    'settingType' => $field['type'],
                    'settingName' => $field['name'],
                    'providerKey' => $generatorKey,
                    'choices' => $field['choices'] ?? [],
                    'default' => $field['default'] ?? '',
                    'helpText' => $field['helpText'] ?? '',
                    'appliesWhen' => ['configuration_code_generator' => [$generatorKey]] + $showWhen,
                    'positionForm' => $position++,
                ];
            }
        }

        $propDefs['configuration_code_settings'] = [
            'name' => 'configuration_code_settings', 'nullable' => true, 'dataType' => 'mediumtext',
            'label' => KText::_('CONFIGURATION_CODE_SETTINGS', 'Settings of the configuration code'),
            'type' => 'codegeneratorsettings',
            'settingsRegistry' => 'codegenerators',
            'positionForm' => 1365000,
            // May hold a generator's credentials. Accepted on writes, never returned by any API read.
            'apiSensitive' => true,
            'apiTitle' => 'Configuration code settings',
            'apiDescription' => 'The settings of the chosen generator. Write-only: post them as `csetting_<generator>_<setting>` instead of this.',
        ];

        $propDefs['configuration_code_example'] = [
            'name' => 'configuration_code_example',
            'label' => KText::_('CONFIGURATION_CODE_EXAMPLE', 'Example, with the default answers'),
            'type' => 'codeexample',
            'appliesWhen' => ['configuration_code_generator' => array_map('strval', array_keys(ConfigboxConfigurationCodeGeneratorRegistry::getGenerators()))],
            'positionForm' => 1366000,
        ];

        $propDefs['configuration_code_end'] = [
            'name' => 'configuration_code_end',
            'type' => 'groupend',
            'positionForm' => 1370000,
        ];

        // The materials list - its own group in a free range, for the reason given above.
        $propDefs['materials_start'] = [
            'name' => 'materials_start',
            'type' => 'groupstart',
            'title' => KText::_('Materials list'),
            'toggle' => true,
            'defaultState' => 'closed',
            // A link to the getting-started article, as the group's first line.
            'notes' => ConfigboxBomHelper::getGettingStartedHint(),
            'showNotes' => true,
            'positionForm' => 1400000,
        ];

        $propDefs['bom_status'] = [
            'name' => 'bom_status', 'dataType' => 'varchar(20)',
            'label' => KText::_('Materials list is'),
            'tooltip' => KText::_('A list in progress is never put on an order - production would trust it. Set it to ready once the preview and the reference configurations look right.'),
            'type' => 'dropdown',
            'choices' => [
                'draft'  => KText::_('In progress - not used on orders'),
                'active' => KText::_('Ready - frozen onto every order'),
            ],
            'default' => 'draft',
            'required' => 0,
            'positionForm' => 1401000,
            'apiTitle' => 'Materials list status',
            'apiDescription' => '`draft` (the list is being built and is not frozen onto orders) or `active` (every order line of this product gets its resolved materials).',
        ];

        $propDefs['bom_revision'] = [
            'name' => 'bom_revision',
            'label' => KText::_('Materials list revision'),
            'tooltip' => KText::_('Counts up with every change to the list. Every order line carries the revision that produced its materials.'),
            'type' => 'number',
            'numberType' => 'integer',
            'default' => 0,
            'required' => 0,
            'readonly' => true,
            'positionForm' => 1402000,
            'apiTitle' => 'Materials list revision',
            'apiDescription' => 'Read-only. Incremented by every change to the product\'s rows, groups or references; frozen onto order lines.',
        ];

        $propDefs['materials_groups'] = [
            'name' => 'materials_groups',
            'label' => KText::_('Groups'),
            'tooltip' => KText::_('Rows under one shared condition, such as the drawer set of the four-drawer model. Optional - rows can stand on their own.'),
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdminbomgroups',
            'viewFilters' => [
                ['filterName' => 'bomgroups.product_id', 'filterValueKey' => 'id'],
            ],
            'foreignKeyField' => 'product_id',
            'parentKeyField' => 'id',
            'positionForm' => 1403000,
        ];

        $propDefs['materials_rows'] = [
            'name' => 'materials_rows',
            'label' => KText::_('Rows'),
            'tooltip' => KText::_('Each row says which part, how much of it, and when. Every row whose condition holds is included.'),
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdminbomitems',
            'viewFilters' => [
                ['filterName' => 'bomitems.product_id', 'filterValueKey' => 'id'],
            ],
            'foreignKeyField' => 'product_id',
            'parentKeyField' => 'id',
            'positionForm' => 1404000,
        ];

        $propDefs['materials_references'] = [
            'name' => 'materials_references',
            'label' => KText::_('Reference configurations'),
            'tooltip' => KText::_('Saved configurations with the materials they are supposed to give. All of them run again after every change to the list and report whether the result still matches. Save one from the materials preview.'),
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdminbomreferences',
            'viewFilters' => [
                ['filterName' => 'bomreferenceconfigs.product_id', 'filterValueKey' => 'id'],
            ],
            'foreignKeyField' => 'product_id',
            'parentKeyField' => 'id',
            'positionForm' => 1405000,
        ];

        $propDefs['materials_end'] = [
            'name' => 'materials_end',
            'type' => 'groupend',
            'positionForm' => 1490000,
        ];

        // The bill of materials add-on (ConfigboxLicense): without it the group is not shown. The
        // definitions stay - the API, the schemas and the generated types keep them - and so does
        // every product's list, back unchanged when the add-on returns.
        if (!ConfigboxBomHelper::isAvailable()) {
            foreach (['materials_start', 'bom_status', 'bom_revision', 'materials_groups', 'materials_rows', 'materials_references', 'materials_end'] as $materialsProp) {
                $propDefs[$materialsProp]['invisible'] = true;
            }
        }

        // What sales partners earn on this product, where it differs from what they earn in general.
        // The columns arrive with Commerce 2's sales partners (3.8.42).
        $propDefs['partner_earnings_start'] = [
            'name' => 'partner_earnings_start',
            'type' => 'groupstart',
            'title' => KText::_('COMMERCE2_PRODUCT_GROUP_EARNINGS', 'Commission and Overage overrides'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 1500000,
        ];

        $propDefs['partner_commission_percent'] = [
            'name' => 'partner_commission_percent', 'nullable' => true, 'dataType' => 'decimal(5,2)',
            'label' => KText::_('COMMERCE2_PRODUCT_LABEL_COMMISSION', 'Commission on this product'),
            'tooltip' => KText::_('COMMERCE2_PRODUCT_TOOLTIP_COMMISSION', 'What a sales partner earns when it sells this product, as a share of its net value. Leave empty to use the partner\'s own percentage or the store\'s. A customer group can be given a different percentage below, and a single partner on the partner\'s record.'),
            'type' => 'number', 'numberType' => 'percent', 'default' => null, 'required' => 0,
            'positionForm' => 1501000,
            'apiTitle' => 'Sales partner commission',
            'apiDescription' => 'Commission a sales partner earns on this product, as a percentage of its net value. Empty = the partner\'s or the store\'s percentage applies. A sales-partner-product row wins over this.',
        ];

        $propDefs['partner_overage_percent'] = [
            'name' => 'partner_overage_percent', 'nullable' => true, 'dataType' => 'decimal(5,2)',
            'label' => KText::_('COMMERCE2_PRODUCT_LABEL_OVERAGE', 'Share of the overage on this product'),
            'tooltip' => KText::_('COMMERCE2_PRODUCT_TOOLTIP_OVERAGE', 'The share a sales partner keeps of what it sells this product for above your price. Leave empty to use the partner\'s own percentage or the store\'s.'),
            'type' => 'number', 'numberType' => 'percent', 'default' => null, 'required' => 0,
            'positionForm' => 1502000,
            'apiTitle' => 'Sales partner overage share',
            'apiDescription' => 'The share of the overage (what a partner sells for above the store\'s price) a sales partner keeps on this product, as a percentage. Empty = the partner\'s or the store\'s percentage applies.',
        ];

        // Only while Commerce is on: the list's screens redirect to Settings > Sales partners otherwise.
        $propDefs['partner_group_rates'] = [
            'name' => 'partner_group_rates',
            'label' => KText::_('COMMERCE2_PRODUCT_LABEL_GROUP_RATES', 'Commission and overage overrides per customer group'),
            'tooltip' => KText::_('COMMERCE2_PRODUCT_TOOLTIP_GROUP_RATES', 'Customer groups whose sales partners earn something other than above on this product. A row here wins over the percentages above; a sales partner\'s own row for this product, on the company\'s record, wins over both.'),
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewProductGroupRates',
            'viewFilters' => [
                ['filterName' => 'productgrouprates.product_id', 'filterValueKey' => 'id'],
            ],
            'foreignKeyField' => 'product_id',
            'parentKeyField' => 'id',
            'positionForm' => 1503000,
            'apiTitle' => 'Per-customer-group rates',
            'apiDescription' => 'This product\'s commission and overage percentages for the sales partners of single customer groups (see product-group-rate).',
            // Defined either way - a record must not change shape with a switch; not shown while off.
            'invisible' => !ConfigboxCommerce2Partner::isEnabled(),
        ];

        $propDefs['partner_earnings_end'] = [
            'name' => 'partner_earnings_end',
            'type' => 'groupend',
            'positionForm' => 1590000,
        ];

        // What a purchasing system recognises the product by. The columns arrive with 3.8.43; they are
        // read by the catalogue (storefront MCP, JSON-LD) and by the PunchOut cart.
        $propDefs['purchasing_start'] = [
            'name' => 'purchasing_start',
            'type' => 'groupstart',
            'title' => KText::_('PRODUCT_GROUP_PURCHASING', 'Identifiers for purchasing systems'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 1600000,
        ];

        $purchasingFields = [
            'gtin' => [14, KText::_('PRODUCT_LABEL_GTIN', 'GTIN / EAN'),
                KText::_('PRODUCT_TOOLTIP_GTIN', 'The global trade item number on the barcode, 8 to 14 digits. Leave empty if the product has none - a made-to-order product often does not.'),
                'GTIN', 'Global Trade Item Number (EAN/UPC), 8 to 14 digits. Published in the catalogue and in the product page\'s structured data.'],
            'mpn' => [70, KText::_('PRODUCT_LABEL_MPN', 'Manufacturer part number'),
                KText::_('PRODUCT_TOOLTIP_MPN', 'The number the manufacturer knows the product by, if it differs from your SKU.'),
                'Manufacturer part number', 'The manufacturer\'s own part number, where it differs from the SKU.'],
            'brand' => [100, KText::_('PRODUCT_LABEL_BRAND', 'Brand'),
                KText::_('PRODUCT_TOOLTIP_BRAND', 'The brand or manufacturer name buyers search for.'),
                'Brand', 'Brand or manufacturer name.'],
            'eclass_code' => [20, KText::_('PRODUCT_LABEL_ECLASS', 'ECLASS code'),
                KText::_('PRODUCT_TOOLTIP_ECLASS', 'The product class in the ECLASS standard, for example 21-01-04-90. Purchasing departments book by it.'),
                'ECLASS code', 'Classification code in the ECLASS standard, e.g. 21-01-04-90.'],
            'unspsc_code' => [20, KText::_('PRODUCT_LABEL_UNSPSC', 'UNSPSC code'),
                KText::_('PRODUCT_TOOLTIP_UNSPSC', 'The product class in the UNSPSC standard, eight digits, for example 56112100.'),
                'UNSPSC code', 'Classification code in the UNSPSC standard, eight digits.'],
            'order_unit' => [3, KText::_('PRODUCT_LABEL_ORDER_UNIT', 'Order unit'),
                KText::_('PRODUCT_TOOLTIP_ORDER_UNIT', 'The unit the product is ordered in, as a UN/ECE code: C62 for a piece, MTR for a metre, SET for a set. Leave empty for a piece.'),
                'Order unit', 'Unit of measure as a UN/ECE Recommendation 20 code (C62 = piece). Empty means piece.'],
        ];

        $purchasingPosition = 1600000;

        foreach ($purchasingFields as $fieldName => $field) {

            $purchasingPosition += 1000;

            $propDefs[$fieldName] = [
                'name' => $fieldName,
                'label' => $field[1],
                'tooltip' => $field[2],
                'type' => 'string',
                // Empty is "has none", stored as NULL (see prepareForStorage) - the columns are nullable.
                'nullable' => true,
                'default' => null,
                'maxLength' => (string) $field[0],
                'required' => 0,
                'positionForm' => $purchasingPosition,
                'apiTitle' => $field[3],
                'apiDescription' => $field[4],
            ];
        }

        $propDefs['purchasing_end'] = [
            'name' => 'purchasing_end',
            'type' => 'groupend',
            'positionForm' => 1690000,
        ];

        // The commission and overage: while empty, the level below applies - the form says which.
        foreach (['partner_commission_percent' => 'commission', 'partner_overage_percent' => 'overage'] as $name => $rate) {
            $propDefs[$name]['inheritedValue'] = ['ConfigboxInheritedValues', 'partnerRate'];
            $propDefs[$name]['inheritLevel'] = 'product';
            $propDefs[$name]['inheritRate'] = $rate;
        }

        // "Use default from settings" says what the store setting is (ConfigboxCacheHelper and the
        // configurator page read the store setting of the same name for it).
        $storeSettingFields = [
            'enable_reviews' => 'enable_reviews_products',
            'page_nav_show_tabs' => null, 'page_nav_show_buttons' => null, 'page_nav_block_on_missing_selections' => null,
            'page_nav_cart_button_last_page_only' => null,
            'pm_show_regular_first' => null, 'pm_show_delivery_options' => null, 'pm_show_payment_options' => null, 'pm_show_net_in_b2c' => null,
            'pm_regular_show_overview' => null, 'pm_regular_show_prices' => null, 'pm_regular_show_categories' => null,
            'pm_regular_show_questions' => null, 'pm_regular_show_questionprices' => null, 'pm_regular_expand_categories' => null,
            'pm_regular_show_taxes' => null,
            'pm_recurring_show_overview' => null, 'pm_recurring_show_prices' => null, 'pm_recurring_show_categories' => null,
            'pm_recurring_show_questions' => null, 'pm_recurring_show_questionprices' => null, 'pm_recurring_expand_categories' => null,
            'pm_recurring_show_taxes' => null,
        ];

        foreach ($storeSettingFields as $name => $setting) {
            if (!isset($propDefs[$name])) {
                continue;
            }
            $propDefs[$name]['inheritedValue'] = ['ConfigboxInheritedValues', 'storeSettingChoice'];
            if ($setting) {
                $propDefs[$name]['inheritSetting'] = $setting;
            }
            // The page overview's "expand" setting has three choices of its own; 3 is the store's.
            if (substr($name, -18) === '_expand_categories') {
                $propDefs[$name]['inheritChoice'] = 3;
            }
        }

        return $propDefs;

    }

    /**
     * @return stdClass[]
     */
    public function getFilterSelectData()
    {
        $languageTag = KText::getLanguageTag();
        $db = KenedoPlatform::getDb();
        $query = "
		SELECT p.id, t.text AS `title`
		FROM `#__cbx_products` AS `p`
		LEFT JOIN `#__cbx_strings` AS t ON 
		    t.key = p.id AND 
		    t.type = '1' AND 
		    t.language_tag = '".$db->getEscaped($languageTag)."'
		ORDER BY t.text
		";
        $db->setQuery($query);
        $records = $db->loadObjectList();
        return $records;
    }

    /**
     * Auto-fills empty URL segments (label) and runs the parent prepare method.
     *
     * @see ConfigboxModelProducts::fillEmptyUrlSegments
     * @param stdClass $data
     * @return bool
     */
    public function prepareForStorage($data)
    {

        // An identifier left empty is no identifier: NULL, as the column had it before the form was
        // saved - not an empty string, which a save without changes would otherwise turn it into.
        foreach (['gtin', 'mpn', 'brand', 'eclass_code', 'unspsc_code', 'order_unit', 'tracking_item_id', 'tracking_item_name', 'tracking_group_id', 'tracking_category', 'tracking_google_category', 'tracking_linkedin_id'] as $identifier) {
            if (property_exists($data, $identifier) && trim((string) $data->$identifier) === '') {
                $data->$identifier = null;
            }
        }

        // In case we got labels (CB for Magento doesn't), auto-fill labels if nec.
        $props = $this->getProperties();
        if (!empty($props['label'])) {

            $typedTags = ConfigboxUrlSegmentHelper::getTypedLanguageTags($data);
            $this->fillEmptyUrlSegments($data);

            // A word that is taken gets a number behind it, as on product lists
            foreach (ConfigboxUrlSegmentHelper::freeSegments(ConfigboxUrlSegmentHelper::TYPE_PRODUCT, $data, $typedTags) as $notice) {
                $this->addStoreNotice($notice);
            }
        }

        // The materials list's revision is the change log's counter, never the form's: the field is
        // shown for information, and whatever was posted is replaced by what the log left there.
        // The status is the operator's, and a change to it is logged after the save (afterStore).
        if (property_exists($data, 'bom_revision') && !$this->isInsert($data)) {

            $data->bom_revision = ConfigboxBomChangesHelper::getRevision($data->id);

            $db = KenedoPlatform::getDb();
            $db->setQuery('SELECT * FROM `#__cbx_products` WHERE `id` = '.intval($data->id));
            $before = $db->loadAssoc() ?: ['bom_status' => ''];
            $this->bomStatusBeforeStore[(int) $data->id] = (string) $before['bom_status'];
            $this->codeSetupBeforeStore[(int) $data->id] = $this->getCodeSetup((object) $before);

        }

        if (property_exists($data, 'configuration_code_generator')) {
            $this->prepareConfigurationCode($data);
        }

        if (property_exists($data, 'visualization_renderer')) {
            $this->prepareVisualization($data);
        }

        if (property_exists($data, 'bom_status') && !in_array($data->bom_status, ['draft', 'active'], true)) {
            $data->bom_status = 'draft';
        }

        return parent::prepareForStorage($data);
    }

    /**
     * Refuses settings of the product's own image renderer it cannot work with.
     *
     * @param stdClass $data
     * @return void
     * @throws KenedoValidationException
     */
    protected function prepareVisualization($data)
    {

        // The field is emptied when another visualization type hides it
        if (trim((string) $data->visualization_renderer) === '') {
            $data->visualization_renderer = ConfigboxVisualization::STORE;
        }

        if (!ConfigboxVisualization::isGenerated($data) || $data->visualization_renderer === ConfigboxVisualization::STORE) {
            return;
        }

        $problem = ConfigboxVisualization::getSetupProblem($data->visualization_renderer, (string) ($data->visualization_settings ?? ''));

        if ($problem !== '') {
            throw $this->refuse('visualization_renderer', $problem);
        }
    }

    /**
     * Checks how the product's configuration code is made: the pattern's placeholders, and the generator's own word on
     * its settings.
     *
     * @param stdClass $data
     * @return void
     * @throws KenedoValidationException
     */
    protected function prepareConfigurationCode($data)
    {

        $none = ConfigboxConfigurationCodeGeneratorRegistry::NONE;
        $data->configuration_code_pattern = isset($data->configuration_code_pattern) ? trim((string) $data->configuration_code_pattern) : '';

        if (trim((string) $data->configuration_code_generator) === '') {
            $data->configuration_code_generator = $none;
        }

        // The first pattern of a product without a generator turns the pattern on. Until 3.8.660 the pattern alone was
        // the switch: imports and API clients that write only the pattern keep working.
        if ($data->configuration_code_generator === $none && $data->configuration_code_pattern !== '') {

            $before = '';

            if (!$this->isInsert($data)) {
                $db = KenedoPlatform::getDb();
                $db->setPreparedQuery('SELECT `configuration_code_pattern` FROM `#__cbx_products` WHERE `id` = :id', ['id' => (int) $data->id]);
                $before = trim((string) $db->loadResult());
            }

            if ($before === '') {
                $data->configuration_code_generator = 'pattern';
            }
        }

        if ($data->configuration_code_generator === 'pattern' && $data->configuration_code_pattern !== '') {

            $questions = !empty($data->id) ? ConfigboxBomHelper::questionsByInternalName((int) $data->id) : [];

            foreach (ConfigboxBomHelper::placeholdersOfPattern($data->configuration_code_pattern) as $placeholder) {
                if (!isset($questions[$placeholder])) {
                    throw $this->refuse('configuration_code_pattern', KText::sprintf('The pattern names %s, which is no question of the product. Use the question\'s internal name.', '{'.$placeholder.'}'));
                }
            }
        }

        $generator = ConfigboxConfigurationCodeGeneratorRegistry::getGenerator($data->configuration_code_generator);

        if ($generator) {

            $problem = $generator->getConfigurationProblem(ConfigboxProviderSettings::readBlob(isset($data->configuration_code_settings) ? (string) $data->configuration_code_settings : ''), $data);

            if ($problem !== '') {
                throw $this->refuse(($data->configuration_code_generator === 'pattern') ? 'configuration_code_pattern' : 'configuration_code_generator', $problem);
            }
        }
    }

    /**
     * @param stdClass $product
     * @return string[] What decides the product's codes, for the change log and the reference configurations
     */
    protected function getCodeSetup($product)
    {
        return [
            'configuration_code_generator' => ConfigboxConfigurationCodes::getGeneratorKey($product),
            'configuration_code_pattern'   => isset($product->configuration_code_pattern) ? (string) $product->configuration_code_pattern : '',
        ];
    }

    /**
     * @var string[] bom_status per product id as it was before the save in flight, for the log
     */
    protected $bomStatusBeforeStore = [];

    /**
     * @var array<int, string[]> getCodeSetup() per product id before the save in flight
     */
    protected $codeSetupBeforeStore = [];

    public function afterStore($id, $wasInsert)
    {

        ConfigboxTrackingIdentifiers::fillEmpty('product', (int) $id);

        if (!$wasInsert && isset($this->bomStatusBeforeStore[(int) $id])) {

            $before = $this->bomStatusBeforeStore[(int) $id];
            unset($this->bomStatusBeforeStore[(int) $id]);

            $db = KenedoPlatform::getDb();
            $db->setQuery('SELECT `bom_status` FROM `#__cbx_products` WHERE `id` = '.intval($id));
            $after = (string) $db->loadResult();

            if ($before !== $after) {
                $summary = ($after === 'active') ? KText::_('Materials list set to ready') : KText::_('Materials list set to in progress');
                ConfigboxBomChangesHelper::recordProductChange($id, $summary, ['bom_status' => $before], ['bom_status' => $after]);
            }

        }

        if (!$wasInsert && isset($this->codeSetupBeforeStore[(int) $id])) {

            $before = $this->codeSetupBeforeStore[(int) $id];
            unset($this->codeSetupBeforeStore[(int) $id]);

            $db = KenedoPlatform::getDb();
            $db->setQuery('SELECT * FROM `#__cbx_products` WHERE `id` = '.intval($id));
            $after = $this->getCodeSetup($db->loadObject() ?? new stdClass());

            if ($before !== $after) {

                if ($after['configuration_code_generator'] === 'pattern') {
                    $summary = KText::sprintf('Configuration code pattern set to %s', $after['configuration_code_pattern']);
                } else {
                    $choices = ConfigboxConfigurationCodeGeneratorRegistry::getChoices();
                    $key = $after['configuration_code_generator'];
                    $summary = sprintf(KText::_('CONFIGURATION_CODE_LOG_GENERATOR', 'Configuration code set to %s'), isset($choices[$key]) ? $choices[$key] : $key);
                }

                ConfigboxBomChangesHelper::recordProductChange($id, $summary, $before, $after);
                ConfigboxBomHelper::runReferencesAfterChange((int) $id);
            }

        }

        return true;

    }

    /**
     * Checks for duplicate URL segments (label) and runs the parent checks.
     *
     * THROWS on refusal, never returns false (exceptions conversion). Callers catch
     * KenedoValidationException; comparing the return value against false is dead code.
     *
     * @see ConfigboxModelProducts::checkForDuplicateUrlSegment
     * @param stdClass $data
     * @param string $context
     * @return true
     * @throws KenedoValidationException carrying one issue per refused field
     */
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

        // Fill the URL segment (label)
        $this->checkForDuplicateUrlSegment($data);

        return true;

    }

    public function canDelete($id)
    {

        $db = KenedoPlatform::getDb();

        // A cascading delete has already taken the pages and panes down by the time the product row
        // itself goes, so a page still standing here is one the cascade did NOT plan to remove - and
        // that is still a reason to refuse. @see KenedoModel::isBeingDeleted
        $query = 'SELECT `id` FROM `#__cbx_pages` WHERE `product_id` = '.intval($id);
        $db->setQuery($query);
        $result = $this->firstIdNotBeingDeleted($db->loadResultList(), 'pages');
        $failure = null;

        // Both reasons are collected before either is reported: a product with pages AND detail panes
        // needs both emptied, and being told about them one at a time is two round trips for nothing.
        if ($result) {
            $failure = new KenedoValidationException(KText::_('Could not delete product because it contains configurator pages.'));
        }

        $query = 'SELECT `id` FROM `#__cbx_product_detail_panes` WHERE `product_id` = '.intval($id);
        $db->setQuery($query);
        $result = $this->firstIdNotBeingDeleted($db->loadResultList(), 'productdetailpanes');
        if ($result) {
            $panes = new KenedoValidationException(KText::_('Could not delete product because it contains product detail panes.'));
            if ($failure === null) {
                $failure = $panes;
            } else {
                $failure->absorb($panes);
            }
        }

        if ($failure !== null) {
            throw $failure;
        } else {
            return true;
        }
    }

    public function afterDelete($id)
    {

        $db = KenedoPlatform::getDb();
        ConfigboxUrlSegmentHelper::forgetFormerSegments(ConfigboxUrlSegmentHelper::TYPE_PRODUCT, (int) $id);

        $query = 'DELETE FROM `#__cbx_xref_list_product` WHERE `product_id` = '.(int)$id;
        $db->setQuery($query);
        $db->query();

        return true;

    }

    /**
     * On product copies, rules, calculation and calc overrides get copied by replacing IDs
     * @param stdClass $data
     * @throws Exception with code KenedoProperty::ERROR_COPY_NOT_POSSIBLE if the record cannot be copied at all
     */
    public function copy($data)
    {
        // A product copy gets calculations of its own. The map of calculations already copied lives for
        // the request: left over from the product before, it handed this copy the earlier copy's
        // calculations (several products copied in one go).
        ConfigboxModelCalculations::$alreadyCopiedCalculations = [];
        // A copy is another product: it gets a Tracking ID and name from its own title when it is first saved
        $data = clone $data;
        $data->tracking_item_id = $data->tracking_item_name = null;
        $id = parent::copy($data);
        $copyIds = self::$copyIds;
        $this->copyRulesAndCalculations($id, $copyIds);

        // The copy's materials list starts as its own: in progress, revision 0 plus one log line
        // saying where it came from. A copied product is a new product, and a list that reads "ready,
        // revision 15" on a product nobody has checked yet would be trusted on the first order.
        $db = KenedoPlatform::getDb();
        $db->setQuery("UPDATE `#__cbx_products` SET `bom_status` = 'draft', `bom_revision` = 0 WHERE `id` = ".intval($id));
        $db->query();
        ConfigboxBomChangesHelper::recordProductChange($id, KText::sprintf('Materials list copied from product ID %s', intval($data->id)), [], ['copied_from' => (int) $data->id]);

        return $id;
    }

    /**
     * Helper method for prepareForStorage().
     * Autofills empty URL Segment fields (property is called label)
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
        $stored = ConfigboxUrlSegmentHelper::getStoredSegments(ConfigboxUrlSegmentHelper::TYPE_PRODUCT, (int) ($data->id ?? 0));

        foreach ($tags as $tag) {

            // Prepare keys for readability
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
                    $autoValue = ConfigboxUrlSegmentHelper::fromMainTitle(ConfigboxUrlSegmentHelper::TYPE_PRODUCT, $data, $tag);
                }

                // If nothing is left of the value, use the current datetime
                if ($autoValue === '') {
                    $autoValue = KenedoTimeHelper::getFormatted('NOW', 'datetime');
                }

                // Set the url segment to the auto value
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

        foreach ($languages as $language) {

            // Prepare url segment value for convenience
            $segmentValue = $data->{KenedoLanguageHelper::getTranslationKey('label', $language->tag)};

            // Search for an existing product URL segment value
            $query = "
			SELECT p.id
			FROM `#__cbx_products` AS p
			LEFT JOIN `#__cbx_strings` AS url_segment ON url_segment.key = p.id AND url_segment.type = 17 AND url_segment.language_tag = '".$db->getEscaped($language->tag)."'
			WHERE p.id != ".intval($data->id)." AND url_segment.text = '".$db->getEscaped($segmentValue)."'
			LIMIT 1";
            $db->setQuery($query);
            $productId = $db->loadResult();

            if ($productId) {
                $productTitle = ConfigboxCacheHelper::getTranslation('#__cbx_strings', 1, (int) $productId);
                throw $this->refuse('label', KText::sprintf('PRODUCTS_FEEDBACK_SEF_SEGMENT_TAKEN', $segmentValue, $productTitle, $language->label));
            }

        }

        return true;

    }

}
