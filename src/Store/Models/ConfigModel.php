<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Models;

use CbSettings;
use ConfigboxAccountSecurity;
use ConfigboxAdminAssistantHelper;
use ConfigboxAgentAccess;
use ConfigboxAgentCommerce;
use ConfigboxAgentSignature;
use ConfigboxAiModels;
use ConfigboxApprovalRecipients;
use ConfigboxBackOfficePermissions;
use ConfigboxCacheHelper;
use ConfigboxCommerce2CustomerArea;
use ConfigboxCommerce2ManagerScope;
use ConfigboxCommerce2PartnerTeam;
use ConfigboxCommerce2Settings;
use ConfigboxCommerceEnums;
use ConfigboxComplianceRules;
use ConfigboxCustomerWebhooks;
use ConfigboxEInvoice;
use ConfigboxGeocoder;
use ConfigboxGeolocation;
use ConfigboxGeolocationProviderRegistry;
use ConfigboxLicense;
use ConfigboxOss;
use ConfigboxPartnerLocator;
use ConfigboxPaymentUrls;
use ConfigboxQuotePricing;
use ConfigboxSelectionList;
use ConfigboxSignInLockout;
use ConfigboxStorefrontSchemeHelper;
use ConfigboxStoreHelper;
use ConfigboxTaxReport;
use ConfigboxTimeZoneHelper;
use ConfigboxTracking;
use ConfigboxTrackingDestinationRegistry;
use ConfigboxUpdateHelper;
use ConfigboxVatIdValidation;
use ConfigboxVisualization;
use ConfigboxVisualizationRendererRegistry;
use ConfigboxWriteSettings;
use KenedoLanguageHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Agents\WebMcp\WebMcpAccess;
use Rovexo\CbxCore\Catalog\Models\ProductListModel as ConfigboxModelProductList;
use Rovexo\CbxCore\Catalog\Translation\WebAddresses;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\OnlyWhere;
use Rovexo\CbxCore\Framework\Platform\RecordPages;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\SwitchTexts;
use Rovexo\CbxCore\Store\SiteAddress;
use stdClass;

use function array_diff;
use function array_filter;
use function array_keys;
use function array_map;
use function array_merge;
use function count;
use function explode;
use function implode;
use function in_array;
use function max;
use function method_exists;
use function number_format;
use function property_exists;
use function sprintf;
use function str_replace;
use function trim;
use function uasort;

/**
 * @method ConfigboxWriteSettings getDataFromRequest()
 */
#[LegacyName('ConfigboxModelConfig')]
class ConfigModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'config';

    /**
     * The store settings record - a SINGLETON: one row (id 1), seeded at install. Its records are
     * the property-driven ones (the overrides just call parent), so the property definitions do
     * describe them and type generation applies. Create and delete are withheld - see
     * getApiOperations() - and the secret-bearing fields (ai_api_key, maxmind_license_key) are
     * marked apiSensitive, so no API read returns them.
     *
     * @return string
     */
    public function getEntityName()
    {
        return 'settings';
    }

    /**
     * A singleton: reading and updating the one row makes sense, a second row or none does not.
     *
     * @return string[]
     */
    public function getApiOperations()
    {
        return ['list', 'read', 'update'];
    }

    /**
     * The one settings record is not deletable - by anything, not just the API. The store cannot
     * run without it.
     *
     * @param int $id
     * @return bool
     * @throws KenedoValidationException always
     */
    public function canDelete($id)
    {
        throw new KenedoValidationException(KText::_('The settings record cannot be deleted.'));
    }

    public function getTableName()
    {
        return '#__cbx_config';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        // THE ORDER OF THE GROUPS on the Settings screen is the order of their positionForm ranges
        // (each group owns one range [start, end], its fields sit inside it - membership is purely
        // positional, so a number in the wrong range puts a field into the wrong group):
        //
        //   Store basics                          Checkout and payments              AI assistants
        //      10-25    WordPress URLs              570-595   Checkout                 900-1100  AI Configurator Assistant
        //                                           596-599   Order e-mails
        //      30-45    Languages                   600-615   Payment Methods         1110-1210  Customers' AI Assistants
        //      49-49.6  Shop address (Joomla)
        //      46-48    Time zones                  620-640   Shipping                1220-1320  AI Backend Assistant
        //      50-70    Currencies, Taxes, Sal.     645-675   Invoicing              Connections and tracking
        //      75-100   Countries and regions       680-715   Classic checkout        1340-1350  Connectors
        //   Configurator and catalog              Customers and sales partners          1355-1395  Structured Data
        //                                                                           1396-1399  Conversion tracking
        //     105-290   Configurator                720-724   Direct customers        1400-1425  IP Geolocation
        //     295-410   Custom Fields               735-830   Sales partners         Licence and maintenance
        //     415-430   Reviews                     832-838   Customer Groups         1440-1455  Licence key
        //     431-434   Generated images            840-842   Invitations             1460-1485  Maintenance
        //     435-450   Materials lists             845-850   Approvals               1490-1590  Analysis and Debugging
        //   Quotes and prices
        //                                                                          Data protection
        //                                                                           1426-1439  Data protection
        //     455-545   Quotes                      855-857   Customer sign-in
        //     546-555   EU consumer sales (OSS)
        //     556-559   VAT ID check
        //     565-567   Quote and order pages       860-865   Sign-in security
        //
        // FREE FOR ADDITIONS: Quotes 495-540 (price changes), Sales partners 796-804 (between the two
        // nested blocks); for a new group of its own 546-555 and 560-564 (Customer Groups' old range; 556-559 is the VAT ID check's). Sections,
        // gated blocks and feature-off notes: addScreenLayout(), which also owns a few positions inside
        // these ranges (listed there). Reordered into sections 2026-12-13; a new field takes a free number
        // inside its group's range, a new group a range of its own.

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id',
            'type' => 'id',
            'default' => 1,
            'label' => KText::_('ID'),
            'canSortBy' => true,
            'positionList' => 1,
            'positionForm' => 5,
        ];

        $propDefs['wp_urls_start'] = [
            'platforms' => OnlyWhere::HOST_KEEPS_PAGES,
            'name' => 'wp_urls_start',
            'type' => 'groupstart',
            'title' => KText::_('Wordpress URLs'),
            'positionForm' => 10,
        ];

        $propDefs['url_segment_cart'] = [
            'platforms' => OnlyWhere::HOST_KEEPS_PAGES,
            'name' => 'url_segment_cart',
            'label' => KText::_('URL Segment for Cart Page'),
            'tooltip' => KText::_('Enter how the URL to your cart page should be like. Use only characters that can be in a URL'),
            'type' => 'translatable',
            'langType' => 100,
            'required' => 0,
            'positionForm' => 15,
        ];

        $propDefs['url_segment_user'] = [
            'platforms' => OnlyWhere::HOST_KEEPS_PAGES,
            'name' => 'url_segment_user',
            'label' => KText::_('URL Segment for Account Page'),
            'tooltip' => KText::_('Enter how the URL to your account page should be like. Use only characters that can be in a URL'),
            'type' => 'translatable',
            'langType' => 105,
            'required' => 0,
            'positionForm' => 20,
        ];

        $propDefs['wp_urls_end'] = [
            'platforms' => OnlyWhere::HOST_KEEPS_PAGES,
            'name' => 'wp_urls_end',
            'type' => 'groupend',
            'positionForm' => 25,
        ];

        $propDefs['lang_start'] = [
            'name' => 'lang_start',
            'type' => 'groupstart',
            'title' => KText::_('Languages'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 30,
        ];

        $propDefs['language_tag'] = [
            'name' => 'language_tag',
            'label' => KText::_('CBX_DEFAULT_LANGUAGE', 'Default language'),
            'helpText' => KText::_('CBX_DEFAULT_LANGUAGE_HELP', 'In every form this language comes first, and only its texts have to be filled in. Where a translation is missing, your shop shows this language. E-mails use it when the customer\'s language is not known.'),
            'apiTitle' => 'Default language',
            'apiDescription' => 'Language tag of the store\'s default language. A required text must be there in this language; the others may be empty, and the shop then shows this one.',
            'type' => 'join',
            // String-keyed join: without this the join's default dataType (int unsigned) puts the
            // column in the cast map and 'en-GB' loads as 0 - the form then showed whatever option
            // came first and the next save wrote it (the no-op-save language_tag finding).
            'dataType' => 'varchar(5)',

            'required' => 0,
            'propNameKey' => 'tag',
            'propNameDisplay' => 'label',

            'modelClass' => 'ConfigboxModelLanguages',
            'modelMethod' => 'getActiveLanguages',
            'positionForm' => 35,
        ];

        $propDefs['active_languages'] = [
            'name' => 'active_languages',
            'label' => KText::_('Active Languages'),
            'tooltip' => KText::_('CBX_ACTIVE_LANGUAGES_HELP', 'The languages you can enter your texts in. You can choose a language here and translate it before you switch it on in your website.'),
            'type' => 'multiselect',
            'asCheckboxes' => true,
            'required' => 1,

            'activeLanguageHack' => true,

            'modelClass' => 'ConfigboxModelLanguages',
            'modelMethod' => 'getAllLanguages',

            'xrefTable' => '#__cbx_active_languages',
            'fkOwn' => '',
            'fkOther' => 'tag',

            'keyOwn' => 'id',

            'tableOther' => '',
            'keyOther' => 'tag',
            'displayColumnOther' => 'label',

            'positionForm' => 40,
        ];

        $propDefs['lang_end'] = [
            'name' => 'lang_end',
            'type' => 'groupend',
            'positionForm' => 45,
        ];

        $propDefs['timezone_start'] = [
            'name' => 'timezone_start',
            'type' => 'groupstart',
            'title' => KText::_('TIMEZONE_SETTINGS_GROUP', 'Time zones'),
            'notes' => KText::_('TIMEZONE_SETTINGS_GROUP_NOTE', 'Times are kept in UTC and shown in the time zone of the person reading them: the zone they chose in their account, else the zone of their address (set per country and state under Countries and States), else the zone of their browser, else the default below.'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 46,
        ];

        $propDefs['timezone_default'] = ConfigboxTimeZoneHelper::getPropertyDefinition(
            'timezone_default',
            KText::_('TIMEZONE_SETTINGS_DEFAULT', 'Default time zone'),
            KText::_('TIMEZONE_SETTINGS_DEFAULT_HINT', 'Used when nothing else tells the zone of a reader - and for e-mails to the store and to people without an account.'),
            sprintf(KText::_('TIMEZONE_SETTINGS_SAME_AS_WEBSITE', 'Same as the website: %s'), KenedoPlatform::p()->getSiteTimezoneName()),
            47,
            'Default time zone',
            'IANA time zone name (e.g. `Europe/Vienna`) times are shown in when nothing about the reader decides it, and for e-mails to the store. Empty: the website\'s own zone. Stored times are always UTC.'
        );

        $propDefs['timezone_end'] = [
            'name' => 'timezone_end',
            'type' => 'groupend',
            'positionForm' => 48,
        ];

        // Joomla only: its console does not know the site's address, WordPress and Magento keep theirs. @see SiteAddress
        $propDefs['site_address_start'] = [
            'platforms' => OnlyWhere::SHOP_ADDRESS_IS_ASKED,
            'name' => 'site_address_start',
            'type' => 'groupstart',
            'title' => KText::_('CBX_SITE_ADDRESS_GROUP', 'Address of your shop'),
            'notes' => KText::_('CBX_SITE_ADDRESS_GROUP_NOTE', 'Your server sends some e-mails by itself, such as reminders. It does this with scheduled jobs (cron jobs), which run without anybody opening a page of your shop. Such a job cannot see which domain your shop runs on, so tell it here: the links in these e-mails then lead to your shop.'),
            'showNotes' => true,
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 49,
        ];

        $propDefs[SiteAddress::SETTING] = [
            'platforms' => OnlyWhere::SHOP_ADDRESS_IS_ASKED,
            'name' => SiteAddress::SETTING,
            'label' => KText::_('CBX_SITE_ADDRESS', 'Shop address'),
            'helpText' => $this->getSiteAddressHelp(),
            'apiTitle' => 'Shop address',
            'apiDescription' => 'What the links in e-mails sent by scheduled jobs start with, on Joomla, whose command line does not know the site\'s address. An absolute http(s) URL without login, query or fragment, stored without a trailing slash, e.g. `https://www.example.com` or `https://www.example.com/shop`. Empty (default): the address of the last visit where it belongs to the domain of the website in Store information, else that website. `--live-site`, `live_site` in configuration.php and the environment\'s `HTTP_HOST` come before it.',
            'type' => 'string',
            'default' => '',
            'positionForm' => 49.3,
        ];

        $propDefs['site_address_end'] = [
            'platforms' => OnlyWhere::SHOP_ADDRESS_IS_ASKED,
            'name' => 'site_address_end',
            'type' => 'groupend',
            'positionForm' => 49.6,
        ];

        $propDefs['currencies'] = [
            'platforms' => OnlyWhere::CBX_SETS_PRICES,
            'name' => 'currencies',
            'label' => KText::_('Currencies'),
            'hideAdminLabel' => true,
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdmincurrencies',
            'viewFilters' => [],
            'foreignKeyField' => '',
            'parentKeyField' => '',
            'positionForm' => 55,
        ];

        $propDefs['taxclasses'] = [
            'platforms' => OnlyWhere::CBX_SETS_PRICES,
            'name' => 'taxclasses',
            'label' => KText::_('Tax Classes'),
            'hideAdminLabel' => true,
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdmintaxclasses',
            'viewFilters' => [],
            'foreignKeyField' => '',
            'parentKeyField' => '',
            'positionForm' => 60,
        ];

        $propDefs['salutations'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'salutations',
            'label' => KText::_('Salutations'),
            'hideAdminLabel' => true,
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdminsalutations',
            'viewFilters' => [],
            'foreignKeyField' => '',
            'parentKeyField' => '',
            'positionForm' => 65,
        ];

        $propDefs['customer_groups'] = [
            'name' => 'customer_groups',
            'label' => KText::_('Customer Groups'),
            'hideAdminLabel' => true,
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdmincustomergroups',
            'viewFilters' => [],
            'foreignKeyField' => '',
            'parentKeyField' => '',
            'positionForm' => 835,
        ];

        // A group of their own: folded into 'Currencies, Taxes and Customers' the list was the fourth one
        // down and nobody found it. In "Customers and sales partners" (832-838, after Sales partners) since
        // 2026-12-13 - the groups are about who buys, and their prices and payment follow from that.
        $propDefs['customer_groups_start'] = [
            'name' => 'customer_groups_start',
            'type' => 'groupstart',
            'title' => KText::_('Customer Groups'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 832,
        ];

        $propDefs['customer_groups_end'] = [
            'name' => 'customer_groups_end',
            'type' => 'groupend',
            'positionForm' => 838,
        ];

        // Set up once and rarely touched: these were menu entries of their own and are lists here, each
        // group folded until it is opened. (No parent relation - the lists are the store's, see
        // KenedoPropertyChildentries::namesParentRelation().)

        $propDefs['payment_methods_start'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'payment_methods_start',
            'type' => 'groupstart',
            'title' => KText::_('Payment Methods'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 600,
        ];

        $propDefs['payment_methods'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'payment_methods',
            'label' => KText::_('Payment Methods'),
            'hideAdminLabel' => true,
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdminpaymentmethods',
            'viewFilters' => [],
            'foreignKeyField' => '',
            'parentKeyField' => '',
            'positionForm' => 605,
        ];

        // Commerce's own payment providers - what its quotes and orders are paid through. Listed here,
        // under the payment methods, and only while Commerce is switched on: with it off nothing uses
        // them. (Positions compare numerically, so the half step sits between 52 and the group's end.)
        $propDefs['commerce_payment_providers'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'commerce_payment_providers',
            'label' => KText::_('COMMERCE2_PAYMENT_LIST_TITLE'),
            'hideAdminLabel' => true,
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdminpaymentproviders',
            'viewFilters' => [],
            'foreignKeyField' => '',
            'parentKeyField' => '',
            'positionForm' => 610,
            // Defined either way - a record must not change shape with a switch; not shown while off.
            'invisible' => !ConfigboxCommerce2Settings::isEnabled(),
        ];

        // Where payment providers send their messages (webhooks) to, where the site's own address cannot be reached
        // from the internet. @see ConfigboxPaymentUrls::publicWebhookUrl()
        $propDefs[ConfigboxPaymentUrls::PUBLIC_ADDRESS_SETTING] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => ConfigboxPaymentUrls::PUBLIC_ADDRESS_SETTING,
            'label' => KText::_('PAYMENT_PUBLIC_ADDRESS_LABEL', 'Public address for payment messages'),
            'tooltip' => KText::_('PAYMENT_PUBLIC_ADDRESS_TOOLTIP', 'Payment providers tell your shop about a payment by sending a message to your website - Stripe, Mollie and PayPal call it a webhook. Leave this empty and they use the address of your website. Fill it in only when your website cannot be reached from the internet under its own address, for example on a test server behind a firewall or a forwarding service. Enter the address that leads to your website, such as https://pay.example.com or https://example.com/shop. It replaces only the start of the address that payment providers send messages to. Customers still come back to your website at its own address after paying.'),
            'apiTitle' => 'Public address for payment messages',
            'apiDescription' => 'The scheme, host and optional base path that replace the site\'s own in the webhook address ConfigBox hands to payment providers (and shows for registering at them), for a site that the providers cannot reach under its own address. An absolute http(s) URL without query or fragment, stored without a trailing slash, e.g. `https://pay.example.com` or `https://example.com/shop`. Empty (default): the site\'s own address. Return and cancel addresses are not changed.',
            'type' => 'string',
            'default' => '',
            'positionForm' => 612,
        ];

        $propDefs['payment_methods_end'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'payment_methods_end',
            'type' => 'groupend',
            'positionForm' => 615,
        ];

        $propDefs['shipping_start'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'shipping_start',
            'type' => 'groupstart',
            'title' => KText::_('Shipping'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 620,
        ];

        // Delivery methods in the Commerce checkout (Rovexo\CbxCore\Sales\Delivery). Off: the checkout says what
        // 'checkout_delivery_costs' says, as before.
        $propDefs['checkout_delivery_methods'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'checkout_delivery_methods',
            'label' => KText::_('CBX_DELIVERY_SETTING_SWITCH', 'Offer delivery methods in the checkout'),
            'tooltip' => KText::_('CBX_DELIVERY_SETTING_SWITCH_HINT', 'Buyers choose how their order reaches them and pay for it with the order. Off, the checkout says Included or plus shipping, as before.'),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 621,
            'apiTitle' => 'Delivery methods in the checkout',
            'apiDescription' => 'Whether the Commerce checkout offers the store\'s shipping methods for the delivery address and adds the chosen one to the order as a line of its own. Off (the default): the checkout says what `checkout_delivery_costs` says.',
        ];

        $propDefs['checkout_delivery_preselect'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'checkout_delivery_preselect', 'dataType' => 'varchar(16)',
            'label' => KText::_('CBX_DELIVERY_SETTING_PRESELECT', 'Method chosen at first'),
            'tooltip' => KText::_('CBX_DELIVERY_SETTING_PRESELECT_HINT', 'Which delivery method is chosen when the buyer reaches the Delivery section. A pick-up is never chosen for the buyer.'),
            'type' => 'dropdown',
            'choices' => [
                'cheapest' => KText::_('CBX_DELIVERY_SETTING_PRESELECT_CHEAPEST', 'The cheapest delivery'),
                'first' => KText::_('CBX_DELIVERY_SETTING_PRESELECT_FIRST', 'The first in my list'),
                'none' => KText::_('CBX_DELIVERY_SETTING_PRESELECT_NONE', 'None - the buyer must choose'),
            ],
            'default' => 'cheapest',
            'appliesWhen' => ['checkout_delivery_methods' => '1'],
            'positionForm' => 622,
            'apiTitle' => 'Delivery method chosen at first',
            'apiDescription' => 'With `checkout_delivery_methods` on: `cheapest` chooses the cheapest method that is no pick-up, `first` the first in the store\'s order, `none` leaves the choice to the buyer, who must make it.',
        ];

        $propDefs['checkout_delivery_none'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'checkout_delivery_none', 'dataType' => 'varchar(16)',
            'label' => KText::_('CBX_DELIVERY_SETTING_NONE', 'When no method fits the address'),
            'tooltip' => KText::_('CBX_DELIVERY_SETTING_NONE_HINT', 'What happens when none of your methods covers the delivery address. With a quote request the order cannot be placed online. If you take the order, it has no delivery cost yet, and the checkout, the order page and the order e-mail say that you tell the cost before you ship.'),
            'type' => 'dropdown',
            'choices' => [
                'quote' => KText::_('CBX_DELIVERY_SETTING_NONE_QUOTE', 'Offer a quote request and the contact link'),
                'later' => KText::_('CBX_DELIVERY_SETTING_NONE_LATER', 'Take the order and tell the cost later'),
            ],
            'default' => 'quote',
            'appliesWhen' => ['checkout_delivery_methods' => '1'],
            'positionForm' => 623,
            'apiTitle' => 'When no delivery method fits the address',
            'apiDescription' => 'With `checkout_delivery_methods` on, what the checkout does for a delivery address that no method covers: `quote` (the default) refuses the order and offers a quote request and the contact link; `later` takes the order without a delivery line - its `delivery_key` is `later` - and tells the buyer that the delivery cost follows before the goods are shipped.',
        ];

        // "Ready to go?": what the store owner should know before buyers meet the Delivery section
        // (Rovexo\CbxCore\Sales\Delivery\DeliveryReadiness; a store adds lines in onCbxDeliveryReadiness)
        $propDefs['checkout_delivery_check'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'checkout_delivery_check',
            'label' => KText::_('CBX_DELIVERY_CHECK_LABEL', 'Ready to go?'),
            'type' => 'note',
            'noteText' => '',
            'formTemplate' => 'deliverycheck',
            'appliesWhen' => ['checkout_delivery_methods' => '1'],
            'positionForm' => 624,
        ];

        $propDefs['shippers'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'shippers',
            'label' => KText::_('Shippers'),
            'hideAdminLabel' => true,
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdminshippers',
            'viewFilters' => [],
            'foreignKeyField' => '',
            'parentKeyField' => '',
            'positionForm' => 625,
        ];

        $propDefs['shipping_zones'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'shipping_zones',
            'label' => KText::_('Shipping Zones'),
            'hideAdminLabel' => true,
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdminzones',
            'viewFilters' => [],
            'foreignKeyField' => '',
            'parentKeyField' => '',
            'positionForm' => 630,
        ];

        $propDefs['shipping_methods'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'shipping_methods',
            'label' => KText::_('Shipping Methods'),
            'hideAdminLabel' => true,
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdminshippingmethods',
            'viewFilters' => [],
            'foreignKeyField' => '',
            'parentKeyField' => '',
            'positionForm' => 635,
        ];

        $propDefs['shipping_end'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'shipping_end',
            'type' => 'groupend',
            'positionForm' => 640,
        ];

        // Packing and handing over orders (Rovexo\CbxCore\Sales\Shipping\Dispatch)
        $propDefs['dispatch_start'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'dispatch_start',
            'type' => 'groupstart',
            'title' => KText::_('CBX_DISPATCH', 'Dispatch'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 641,
        ];

        $propDefs['dispatch_enabled'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'dispatch_enabled',
            'label' => KText::_('CBX_DISPATCH_SETTING', 'Pack and ship orders in CBX'),
            'tooltip' => KText::_('CBX_DISPATCH_SETTING_TIP', 'Shows Commerce, Dispatch: the orders to ship, pick lists, packing slips and the hand-over. It needs no account with a carrier. Switch it off when another program does this for you.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 642,
            'apiTitle' => 'Pack and ship orders in CBX',
            'apiDescription' => 'Whether the back office has the screen Dispatch (orders to ship, pick lists, packing slips, hand-over). Off for stores that ship with another program.',
        ];

        $propDefs['dispatch_slip_text'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'dispatch_slip_text',
            'label' => KText::_('CBX_DISPATCH_SLIP_TEXT', 'Text on the packing slip'),
            'tooltip' => KText::_('CBX_DISPATCH_SLIP_TEXT_TIP', 'Stands at the end of every packing slip, for example how to return something.'),
            'type' => 'translatable',
            'langType' => 134,
            'required' => 0,
            'options' => 'USE_TEXTAREA',
            'rows' => 3,
            'appliesWhen' => ['dispatch_enabled' => '1'],
            'positionForm' => 643,
            'apiTitle' => 'Text on the packing slip',
            'apiDescription' => 'The store\'s own text at the end of every packing slip, per language.',
        ];

        $propDefs['dispatch_end'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'dispatch_end',
            'type' => 'groupend',
            'positionForm' => 644,
        ];

        // How a line's selections are listed on quote and order pages (ConfigboxSelectionList). Kept in
        // the Commerce settings store, so the field is no column of this table.
        $propDefs['selections_start'] = [
            'name' => 'selections_start',
            'type' => 'groupstart',
            'title' => KText::_('SELECTIONS_SETTINGS_GROUP', 'Quote and order pages'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 565,
        ];

        $propDefs['selections_shown_limit'] = [
            'loadValue' => ['ConfigboxCommerce2SettingsFields', 'load'],
            'storeValue' => ['ConfigboxCommerce2SettingsFields', 'store'],
            'name' => 'selections_shown_limit',
            'label' => KText::_('SELECTIONS_SETTING_LIMIT_LABEL', 'Selections shown before \'Show all\''),
            'tooltip' => KText::_('SELECTIONS_SETTING_LIMIT_HINT', 'A configured item can have many selections. Quote, order and cart pages show this many of them, and a button shows the rest. E-mails show this many and say how many more there are. PDF documents always list every selection. 0 shows all of them everywhere.'),
            'apiTitle' => 'Selections shown before "Show all"',
            'apiDescription' => 'How many of a line\'s selections quote, order and cart pages show before a "Show all" button reveals the rest, 0 to 999 (6 until it is set); 0 shows every selection. Mails show the same number and name how many more there are; PDF documents always list every selection. Kept in the Commerce settings store, not in the settings table.',
            'type' => 'number',
            'numberType' => 'integer',
            'min' => 0,
            'max' => ConfigboxSelectionList::MAX_LIMIT,
            'style' => 'max-width: 8rem;',
            // No 'default' here: loadValue always answers the number in effect (6 while never set), and
            // the shared field template (properties/tmpl/string.php) shows a declared default in place
            // of any empty-looking value - so a stored 0 ("show all") would come back as 6.
            'required' => 1,
            'positionForm' => 566,
        ];

        $propDefs['show_configuration_code'] = [
            'name' => 'show_configuration_code',
            'label' => KText::_('SETTINGS_SHOW_CONFIGURATION_CODE_LABEL', 'Show the configuration code to customers'),
            'tooltip' => KText::_('SETTINGS_SHOW_CONFIGURATION_CODE_TOOLTIP', 'Each item gets its configuration code under its name in the cart, on quote and order pages, on quote, order and invoice PDFs and in e-mails. How the code is made is set on each product. Your staff see it either way.'),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 567,
            'apiTitle' => 'Show configuration codes to customers',
            'apiDescription' => 'Whether the cart, quote and order pages, quote, order and invoice PDFs and the order overview in e-mails show each line\'s configuration code (`1`) or not (`0`). The product\'s `configuration_code_generator` says how the code is made; lines of products without one have none either way.',
        ];

        $propDefs['selections_end'] = [
            'name' => 'selections_end',
            'type' => 'groupend',
            'positionForm' => 568,
        ];

        $propDefs['countries_start'] = [
            'name' => 'countries_start',
            'type' => 'groupstart',
            'title' => KText::_('SETTINGS_GROUP_COUNTRIES', 'Countries and regions'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 75,
        ];

        $propDefs['countries'] = [
            'name' => 'countries',
            'label' => KText::_('Countries'),
            'hideAdminLabel' => true,
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdmincountries',
            'viewFilters' => [],
            'foreignKeyField' => '',
            'parentKeyField' => '',
            'positionForm' => 80,
        ];

        $propDefs['states'] = [
            'name' => 'states',
            'label' => KText::_('States'),
            'hideAdminLabel' => true,
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdminstates',
            'viewFilters' => [],
            'foreignKeyField' => '',
            'parentKeyField' => '',
            'positionForm' => 85,
        ];

        $propDefs['counties'] = [
            'name' => 'counties',
            'label' => KText::_('Counties'),
            'hideAdminLabel' => true,
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdmincounties',
            'viewFilters' => [],
            'foreignKeyField' => '',
            'parentKeyField' => '',
            'positionForm' => 90,
        ];

        $propDefs['cities'] = [
            'name' => 'cities',
            'label' => KText::_('Cities'),
            'hideAdminLabel' => true,
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdmincities',
            'viewFilters' => [],
            'foreignKeyField' => '',
            'parentKeyField' => '',
            'positionForm' => 95,
        ];

        $propDefs['countries_end'] = [
            'name' => 'countries_end',
            'type' => 'groupend',
            'positionForm' => 100,
        ];

        // --- Quotes and sales partners -----------------------------------------------------------------
        //
        // Commerce's store-wide choices, and only while Commerce is switched on: with it off there are
        // no quotes and no sales partners to have settings for.
        //
        // NONE OF THESE IS A COLUMN. They are kept in the Commerce 2 settings (cbx_commerce2_sysvar),
        // read all over the code through ConfigboxCommerce2Settings and its readers, and that stays the
        // one place they live: each field names ConfigboxCommerce2SettingsFields as its 'loadValue' /
        // 'storeValue' (KenedoProperty::usesValueCallbacks), the two composite ones are property types
        // that keep their values the same way. They used to be edited in a box above the quote list and
        // on a "sales partner settings" screen of their own.
        //
        // Quotes is at 455-545 (section Quotes and prices), Sales partners at 735-830 (section Customers
        // and sales partners) - see the table at the top.
        //
        // They are DEFINED either way: the settings record, its schemas and its types must not change shape
        // with a switch (they did, and the artifacts were stale on every store that had Commerce off).
        // With Commerce off the form simply does not show them - 'invisible', which also keeps the
        // client-side appliesWhen from emptying them.
        $commerceKeysBefore = array_keys($propDefs);
        {

            $commerceSetting = [
                'loadValue' => ['ConfigboxCommerce2SettingsFields', 'load'],
                'storeValue' => ['ConfigboxCommerce2SettingsFields', 'store'],
            ];

            $propDefs['quotes_start'] = [
                'name' => 'quotes_start',
                'type' => 'groupstart',
                'title' => KText::_('COMMERCE2_MENU_QUOTES'),
                'toggle' => true,
                'defaultState' => 'closed',
                'notes' => KText::_('QUOTES_SETTINGS_NOTES', 'Who prices quotes that wait for prices is chosen under Permissions, Who handles what.'),
                'positionForm' => 455,
            ];

            $propDefs['quote_pricing_mode'] = $commerceSetting + [
                'name' => 'quote_pricing_mode',
                'label' => KText::_('COMMERCE2_QUOTE_SETTING_PRICING', 'Pricing of new quotes'),
                'tooltip' => KText::_('COMMERCE2_QUOTE_SETTING_HINT', 'Manual pricing: a customer\'s quote arrives here as a price request - the customer sees no prices until you set and release them on the quote. Customers who may not see prices always get their quotes that way. Each sales partner can be set differently on its own record.').' '.KText::_('COMMERCE2_QUOTE_SETTING_HINT_GROUP', 'A customer group can be set differently as well (Prices in quotes).'),
                'apiTitle' => 'Quote pricing mode',
                'apiDescription' => 'How a new quote gets its prices: `auto` (automatic pricing) shows the calculated prices to the customer at once, `on_request` (manual pricing) withholds them until staff set and release them on the quote. A sales partner company can override this on its own record, a customer group with its `quote_pricing_mode`. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'dropdown',
                'choices' => ConfigboxCommerceEnums::quotePricingMode(),
                // Sales partners that may order while their prices come on request are named under it.
                'inheritedValue' => ['ConfigboxInheritedValues', 'storeQuotePricing'],
                'default' => 'auto',
                'required' => 1,
                'positionForm' => 465,
            ];

            $propDefs['quote_validity_days'] = $commerceSetting + [
                'name' => 'quote_validity_days',
                'label' => KText::_('COMMERCE2_QUOTE_SETTING_VALIDITY_LABEL', 'A quote is valid for'),
                'tooltip' => KText::_('COMMERCE2_QUOTE_SETTING_VALIDITY_HINT', 'How many days a new quote can be accepted, counted from the day it is issued. The date is printed on the quote, and after it the quote has expired. Quotes that exist already keep their date.'),
                'apiTitle' => 'Quote validity in days',
                'apiDescription' => 'How many days a newly issued quote stays valid, 1 to 3650. Existing quotes keep the expiry date they were issued with. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'number',
                'numberType' => 'integer',
                'min' => 1,
                'max' => 3650,
                'unit' => KText::_('COMMERCE2_UNIT_DAYS', 'days'),
                'style' => 'max-width: 8rem;',
                'default' => 30,
                'required' => 1,
                'positionForm' => 475,
            ];

            // Manual pricing (3.8.190): who prices the quotes that wait for prices, and who is told.
            $propDefs['quote_pricers_mode'] = $commerceSetting + [
                'name' => 'quote_pricers_mode',
                // Chosen on the screen Permissions, tab Who handles what
                'invisible' => true,
                'label' => KText::_('QUOTE_PRICERS_MODE_LABEL', 'Who prices requested quotes'),
                'tooltip' => KText::_('QUOTE_PRICERS_MODE_HINT', 'Who gets the e-mail about a quote that waits for prices, with a button to its pricing page. Everybody with the permission “Price quotes” can price it there or in the back office; regional sales managers only their own sales partners’ quotes.'),
                'apiTitle' => 'Who prices requested quotes',
                'apiDescription' => 'Who is told about a quote that waits for prices (manual pricing): `manager` = the regional sales manager of the quote\'s sales partner when they may price quotes, else (and for quotes without a sales partner) the accounts in `quote_pricers`; `accounts` = always the accounts in `quote_pricers`. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'dropdown',
                'choices' => ConfigboxQuotePricing::getModeChoices(),
                'default' => ConfigboxQuotePricing::MODE_MANAGER,
                'required' => 1,
                'positionForm' => 480,
            ];

            $propDefs['quote_pricers'] = [
                'name' => 'quote_pricers',
                // Chosen on the screen Permissions, tab Who handles what
                'invisible' => true,
                'label' => KText::_('QUOTE_PRICERS_LABEL', 'People who price quotes'),
                'tooltip' => KText::_('QUOTE_PRICERS_TOOLTIP_ACCOUNTS', 'Add the people who price quotes - any user account of your website. Everybody listed can price, and is put into the website group for quote pricing.'),
                'apiTitle' => 'People who price quotes',
                'apiDescription' => 'Platform user ids of the accounts told about quotes that wait for prices (see `quote_pricers_mode`) - any account of the site; being listed lets the account price quotes and puts it into the website group for quote pricing. On Magento: admin users whose role opens CBX, no customers. Writing replaces the list. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'quotepricers',
                'positionForm' => 485,
            ];

            $propDefs['website_group_pricers'] = [
                'platforms' => OnlyWhere::HOST_HAS_GROUPS,
                'loadValue' => ['ConfigboxCommerce2SettingsFields', 'load'],
                'storeValue' => ['ConfigboxCommerce2SettingsFields', 'store'],
                'type' => 'dropdown',
                'choices' => ['' => KText::_('APPROVALS_WEBSITE_GROUP_NONE', 'None - nobody is put in a group')] + ConfigboxApprovalRecipients::getGroupChoices(),
                'choicesAreSiteData' => true, // this site's own group ids - not in generated schemas
                'searchable' => true,
                'name' => 'website_group_pricers',
                // People who price quotes join the group for approvers
                'invisible' => true,
                'label' => KText::_('QUOTE_PRICERS_WEBSITE_GROUP', 'Website group for quote pricing'),
                'helpText' => KText::_('QUOTE_PRICERS_WEBSITE_GROUP_NOTE', 'People who price quotes are added to this group. It only decides who sees the menu item for pricing quotes.'),
                'tooltip' => KText::_('QUOTE_PRICERS_WEBSITE_GROUP_HINT_ACCOUNTS', 'Everybody you add to People who price quotes is put into this group of your website, and taken out again when you remove them (unless they were in it before). The group\'s access level shows them the page for pricing quotes.'),
                'apiTitle' => 'Website group for quote pricing',
                'apiDescription' => 'The platform group (Joomla user group, WordPress role) the accounts in `quote_pricers` are added to - only for showing them the pricing menu item; being listed is what lets them price. The access level "Quote pricing" includes it. Empty: none. Stored as the system variable setup_platform_group_pricers.',
                'positionForm' => 490,
            ];

            // Line prices of the store's own (3.8.205, ConfigboxLinePrices): whether a pricer, an approver or
            // an administrator may give a quote line a price other than the calculated one.
            $propDefs['quote_own_line_prices'] = $commerceSetting + [
                'name' => 'quote_own_line_prices',
                'label' => KText::_('LINE_PRICES_SETTING', 'Change prices line by line'),
                'tooltip' => KText::_('LINE_PRICES_STAFF_SETTING_HINT', 'Yes: the people who price quotes, and your administrators, can change the price of each line of an open quote - when they release a price request, and later while the quote is open - and give the quote a discount. The calculated price stays on the line next to theirs. No: quotes keep the calculated prices; a price request is released at them.'),
                'apiTitle' => 'Approvers and staff may set their own line prices',
                'apiDescription' => 'Whether pricers, approvers and back-office users may set their own unit price on quote lines and a quote discount (`1`) or quotes always keep the calculated (list) prices (`0`). Default `1`. The list price is kept on each line either way. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'boolean',
                'default' => 1,
                'positionForm' => 495,
            ];

            $propDefs['quotes_end'] = [
                'name' => 'quotes_end',
                'type' => 'groupend',
                'positionForm' => 545,
            ];

            // Order e-mails (ConfigboxCommerce2OrderMail): each mail of a Commerce order on or off, with the store's
            // own subject and text per language. A group of its own at 596-599, after Checkout (section Checkout
            // and payments).
            // Not on Magento: its checkout places the orders and sends their mails (ConfigboxCommerce2OrderMail::isSilent())
            $propDefs['order_mails_start'] = [
                'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
                'name' => 'order_mails_start',
                'type' => 'groupstart',
                'title' => KText::_('ORDER_MAIL_SETTINGS_GROUP', 'Order e-mails'),
                'notes' => hsc(KText::_('ORDER_MAIL_SETTINGS_NOTES', 'The e-mails your customers and you get about an order from the checkout. The customer\'s mails go to the person who placed the order, in their language. Your mails go to the address Email Sales in Store information.')),
                'showNotes' => true,
                'toggle' => true,
                'defaultState' => 'closed',
                'positionForm' => 596,
            ];

            $propDefs['order_mails'] = [
                'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
                'name' => 'order_mails',
                'label' => KText::_('ORDER_MAIL_SETTINGS_LABEL', 'E-mails'),
                'tooltip' => KText::_('ORDER_MAIL_SETTINGS_HINT', 'Switch each e-mail on or off, and write your own subject and text where you want to. A subject or text you leave empty is sent as the built-in one, which shows in grey. The order\'s lines, totals, addresses and payment always follow your text.'),
                'apiTitle' => 'Order e-mails',
                'apiDescription' => 'The e-mails of Commerce orders, per kind (`customer_received`, `customer_paid`, `customer_shipped`, `customer_cancelled`, `store_new_order`, `store_paid`): `{"customer_received": {"enabled": "1", "texts": {"en-GB": {"subject": "...", "text": "..."}}}}`. `enabled` `0` switches a mail off; a kind never set is on. An empty subject or text sends the built-in one. Placeholders {order_number}, {name}, {customer}, {total} and {shop_name} are replaced on sending. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'ordermails',
                'hideAdminLabel' => true,
                'positionForm' => 597,
            ];

            $propDefs['order_mails_end'] = [
                'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
                'name' => 'order_mails_end',
                'type' => 'groupend',
                'positionForm' => 599,
            ];

            $propDefs['sales_partners_start'] = [
                'name' => 'sales_partners_start',
                'type' => 'groupstart',
                'title' => KText::_('COMMERCE2_MENU_SALES_PARTNERS', 'Sales partners'),
                'toggle' => true,
                'defaultState' => 'closed',
                'positionForm' => 735,
            ];

            $propDefs['partners_enabled'] = $commerceSetting + [
                'name' => 'partners_enabled',
                'label' => KText::_('COMMERCE2_PARTNER_SETTINGS_ENABLED_LABEL', 'Turn on sales partners'),
                'tooltip' => KText::_('COMMERCE2_PARTNER_SETTINGS_ENABLED_HINT', 'Sales partners are companies that raise quotes and orders for customers of their own. Switched off, customers cannot apply, the sales partner screens and the map are not shown, and agents are not offered the sales partner tools. Partners, territories and their documents are kept and are back when you switch this on again.'),
                'apiTitle' => 'Sales partners enabled',
                'apiDescription' => 'Whether the store works with sales partners at all (`1`) or not (`0`). Switched off, nobody can apply, the partner screens and tools are withheld, and what is stored about partners is kept. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'boolean',
                'default' => 1,
                'positionForm' => 740,
            ];

            // Everything below is about how the store works with its partners, and shows only while it does.
            // Everything below is about how the store works with its partners, and shows only while it
            // does. Two things follow from hiding them, both because a Kenedo form empties a field it
            // hides and fills one it shows with its default (kenedo.js, setPropertyVisibility):
            // - none of them declares a 'default' - what shows is always what is in effect, and
            //   switching sales partners on must not put a default over a stored choice;
            // - while switched off nothing of them is stored (isDormantPartnerSetting), which needs
            //   `partners_enabled` to keep the lowest position of the group: it is stored first.
            $partnerSetting = $commerceSetting + [
                'appliesWhen' => ['partners_enabled' => '1'],
            ];

            $propDefs['partner_commission_percent'] = $partnerSetting + [
                'name' => 'partner_commission_percent',
                'label' => KText::_('COMMERCE2_PARTNER_LABEL_COMMISSION', 'Commission'),
                'tooltip' => KText::_('COMMERCE2_PARTNER_SETTINGS_COMMISSION_HINT', 'Of the net value of what the partner sells, at your prices.').' '.KText::_('COMMERCE2_PARTNER_SETTINGS_EARNINGS_HINT', 'What a sales partner earns unless something more specific says otherwise. A partner can have percentages of its own, a product too - and a partner can have its own for a single product. The most specific one applies: partner and product, then the product, then the partner, then these.'),
                'apiTitle' => 'Store-wide partner commission (percent)',
                'apiDescription' => 'The commission a sales partner earns on the net value of what it sells at the store\'s prices, in percent (0 to 100), unless the partner, the product or the pair of both carries a rate of its own. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'number',
                'numberType' => 'percent',
                'unit' => '%',
                'style' => 'max-width: 8rem;',
                'positionForm' => 745,
            ];

            $propDefs['partner_overage_percent'] = $partnerSetting + [
                'name' => 'partner_overage_percent',
                'label' => KText::_('COMMERCE2_PARTNER_LABEL_OVERAGE', 'Share of the overage'),
                'tooltip' => KText::_('COMMERCE2_PARTNER_SETTINGS_OVERAGE_HINT', 'Of what the partner sells for above your price - the partner enters its price to the customer on the quote.'),
                'apiTitle' => 'Store-wide partner share of the overage (percent)',
                'apiDescription' => 'The share a sales partner keeps of what it sells for above the store\'s price, in percent (0 to 100), unless the partner, the product or the pair of both carries a rate of its own. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'number',
                'numberType' => 'percent',
                'unit' => '%',
                'style' => 'max-width: 8rem;',
                'positionForm' => 750,
            ];

            // Refunds of a sales partner's orders take its commission back (3.8.960, Sales\Commission\RefundDeductions).
            $propDefs['partner_refund_deduction'] = $partnerSetting + [
                'name' => 'partner_refund_deduction',
                'label' => KText::_('PARTNER_REFUND_DEDUCTION_LABEL', 'Deduct commission after a refund'),
                'tooltip' => KText::_('PARTNER_REFUND_DEDUCTION_HINT', 'Yes: when an order of a sales partner is refunded, in full or in part, the commission and the overage share of what was refunded are deducted from what the partner earns from then on. The deduction carries the date of the refund. No: the partner keeps what it earned. Refunds from before you switch this on are not deducted.'),
                'apiTitle' => 'Deduct commission after a refund',
                'apiDescription' => 'Whether a refund of a sales partner\'s order books a deduction of the commission and the overage share of what was refunded (`1`) or the partner keeps them (`0`, default). Refunds recorded while it is off are not deducted later. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'boolean',
                'positionForm' => 752,
            ];

            $propDefs['partner_customer_disclosure'] = $partnerSetting + [
                'name' => 'partner_customer_disclosure',
                'label' => KText::_('COMMERCE2_PARTNER_SETTINGS_DISCLOSURE_LABEL', 'Partners need to name their customers'),
                'tooltip' => KText::_('COMMERCE2_PARTNER_SETTINGS_DISCLOSURE_HINT', 'Whether a quote or order of a sales partner has to say who it is for. Each partner can be set differently on its own record.'),
                'apiTitle' => 'Partner customer disclosure',
                'apiDescription' => 'Whether a sales partner\'s quote or order has to name the customer it is for: `required` or `optional`. A partner company can override this on its own record. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'dropdown',
                'choices' => ConfigboxCommerceEnums::customerDisclosure(),
                'required' => 1,
                'positionForm' => 755,
            ];

            // A sales partner's employees and supervisors (3.8.265, ConfigboxCommerce2PartnerTeam).
            $propDefs['partner_employee_visibility'] = $partnerSetting + [
                'name' => 'partner_employee_visibility',
                'label' => KText::_('PARTNER_TEAM_SETTING_VISIBILITY_LABEL', 'Employees of a sales partner see'),
                'tooltip' => KText::_('PARTNER_TEAM_SETTING_VISIBILITY_HINT', 'What an employee of a sales partner sees of the company\'s quotes and orders - in the partner area, through API keys and AI agents. Supervisors always see all of them, and the customers are the company\'s for everybody. Each partner can be set differently on its own record. Partners you had before this setting came keep seeing all.'),
                'apiTitle' => 'What a sales partner\'s employees see',
                'apiDescription' => 'The store\'s default for what a sales partner\'s employees (not its supervisors) see: `own` (the quotes and orders they raised or bought themselves) or `all` (every document of the partner). Default `own`. A partner company overrides it with `employee_visibility`. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'dropdown',
                'choices' => ConfigboxCommerce2PartnerTeam::getVisibilityChoices(),
                'required' => 1,
                'positionForm' => 756,
            ];

            $propDefs['partner_colleague_approval'] = $partnerSetting + [
                'name' => 'partner_colleague_approval',
                'label' => KText::_('PARTNER_TEAM_SETTING_APPROVAL_LABEL', 'Approve the colleagues a supervisor invites'),
                'tooltip' => KText::_('PARTNER_TEAM_SETTING_APPROVAL_HINT', 'A supervisor of a sales partner can invite colleagues. No: an invited colleague joins the company as soon as they accept. Yes: after accepting they wait under Account requests until you approve them, like somebody who applied.'),
                'apiTitle' => 'Approve colleagues invited by a supervisor',
                'apiDescription' => 'Whether somebody a sales partner\'s supervisor invited joins at once on accepting (`0`, default) or waits under Account requests for the store\'s approval (`1`). Kept in the Commerce settings store, not in the settings table.',
                'type' => 'boolean',
                'positionForm' => 757,
            ];

            // Whether a sales partner may say what it charges its customers (3.8.205, ConfigboxLinePrices):
            // the store's word, which a customer group and a partner can each overrule.
            $propDefs['partner_line_prices'] = $partnerSetting + [
                'name' => 'partner_line_prices',
                'label' => KText::_('LINE_PRICES_PARTNER_SETTING', 'Sales partners may change prices for their customers'),
                'tooltip' => KText::_('LINE_PRICES_PARTNER_SETTING_HINT', 'Yes: a sales partner can enter its own price per line of a quote - what its customer pays - and earns its share of the overage above your price. A customer group and each sales partner can be set differently; the most specific one counts.'),
                'apiTitle' => 'Sales partners may change prices for their customers',
                'apiDescription' => 'The store\'s word on whether sales partners may set what they charge their customers per quote line (`1`) or not (`0`). Default `1`. A customer group (`partner_line_prices` of the group) and a sales partner company (`partner_line_prices`) can say `allow` or `deny` instead; the most specific level that is not `inherit` decides. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'boolean',
                'positionForm' => 796,
            ];

            $propDefs['partner_territories_enabled'] = $partnerSetting + [
                'name' => 'partner_territories_enabled',
                'label' => KText::_('COMMERCE2_PARTNER_SETTINGS_TERRITORIES_LABEL', 'Enable sales partner territories'),
                'tooltip' => KText::_('COMMERCE2_PARTNER_SETTINGS_TERRITORIES_HINT', 'Switched on, each sales partner can be assigned countries, or single states and provinces, on its record. Two partners may share a territory - you are warned where they do.')
                    .' <a class="ajax-target-link cb-settings-open-map" href="'.hsc(KLink::getRoute('index.php?option=com_configbox&controller=salespartnermap', false)).'">'.KText::_('COMMERCE2_PARTNER_SETTINGS_TERRITORIES_MAP', 'Open the map').'</a>',
                'apiTitle' => 'Sales territories enabled',
                'apiDescription' => 'Whether sales partners are assigned territories - countries, or single states and provinces (`1`) - or not (`0`). Kept in the Commerce settings store, not in the settings table.',
                'type' => 'boolean',
                'positionForm' => 760,
            ];

            $propDefs['partner_notify_emails'] = $partnerSetting + [
                'name' => 'partner_notify_emails',
                'label' => KText::_('COMMERCE2_PARTNER_SETTINGS_NOTIFY', 'Who is notified about a new request'),
                'tooltip' => KText::_('COMMERCE2_PARTNER_SETTINGS_NOTIFY_LABEL', 'E-mail addresses, one per line').'. '.KText::_('COMMERCE2_PARTNER_SETTINGS_NOTIFY_HINT', 'Each of them gets the application by e-mail, with a link to the list where it is approved. Leave empty and nobody is told - new applications then only show in the list.'),
                'apiTitle' => 'Recipients of new partner account requests (before 3.8.150)',
                'apiDescription' => 'Since 3.8.150 the addresses of the accounts in the row `default` of `approval_recipients`, separated by line breaks; writing it sets that row - each address becomes the account with that address, an address of no account is refused (3.8.285). Kept for clients of before - use `approval_recipients`.',
                'type' => 'string',
                'options' => 'USE_TEXTAREA',
                'rows' => 3,
                // Replaced by the recipients in the group Approvals (approval_recipients).
                'invisible' => true,
                'positionForm' => 765,
            ];

            $propDefs['partner_welcome_auto'] = $partnerSetting + [
                'name' => 'partner_welcome_auto',
                'label' => KText::_('COMMERCE2_PARTNER_SETTINGS_WELCOME_AUTO_LABEL', 'Send the welcome e-mail when a company is approved'),
                'tooltip' => KText::_('COMMERCE2_PARTNER_SETTINGS_WELCOME_AUTO_HINT', 'It goes to the company\'s e-mail address and to everybody who signs in for it. Switched off, you send it from the company\'s record when you want to.'),
                'apiTitle' => 'Send the partner welcome e-mail on approval',
                'apiDescription' => 'Whether the welcome e-mail goes out by itself when a company is approved as a sales partner (`1`), or only when staff send it from the company record (`0`). Kept in the Commerce settings store, not in the settings table.',
                'type' => 'boolean',
                'positionForm' => 770,
            ];

            $propDefs['partner_welcome_texts'] = [
                'appliesWhen' => ['partners_enabled' => '1'],
                'name' => 'partner_welcome_texts',
                'label' => KText::_('COMMERCE2_PARTNER_SETTINGS_WELCOME', 'Welcome e-mail'),
                'tooltip' => KText::_('COMMERCE2_PARTNER_SETTINGS_WELCOME_HINT', 'What a company is sent when it becomes a sales partner, in each language of your shop. A subject or text you leave empty is sent as the built-in one, which shows in grey.'),
                'apiTitle' => 'Partner welcome e-mail texts',
                'apiDescription' => 'Subject and body of the sales partner welcome e-mail per active language: `{"en-GB": {"subject": "...", "body": "..."}}`. An empty subject or body sends the built-in text. Placeholders such as {company}, {contact_name}, {portal_url} and {shop_name} are replaced on sending. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'partnerwelcometexts',
                'positionForm' => 775,
            ];

            $propDefs['partner_application_fields'] = [
                'appliesWhen' => ['partners_enabled' => '1'],
                'name' => 'partner_application_fields',
                'label' => KText::_('COMMERCE2_PARTNER_SETTINGS_APPLICATION', 'What the application asks for'),
                'tooltip' => KText::_('COMMERCE2_PARTNER_SETTINGS_APPLICATION_HINT', 'Choose for each piece of company data whether applicants are asked for it, and whether they have to fill it in. The company name is always asked for.'),
                'apiTitle' => 'Partner application fields',
                'apiDescription' => 'Which company data a sales partner application asks for: company field name => `required`, `optional` or `hidden`. A field left out follows its default, and the company name is always required. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'partnerapplicationfields',
                'positionForm' => 780,
            ];

            // The partner area: what the storefront page of a sales partner's people offers. A group of
            // its own inside "Sales partners" (positions 785-795), shown while the store works with
            // partners like everything else in here.
            $propDefs['partner_area_start'] = [
                'appliesWhen' => ['partners_enabled' => '1'],
                'name' => 'partner_area_start',
                'type' => 'groupstart',
                'title' => KText::_('COMMERCE2_PARTNER_SETTINGS_AREA_GROUP', 'Partner area'),
                'notes' => KText::_('COMMERCE2_PARTNER_SETTINGS_AREA_NOTES', 'The page in your shop where the people of a sales partner find their quotes, orders and customers.'),
                'showNotes' => true,
                'toggle' => true,
                'defaultState' => 'opened',
                'positionForm' => 785,
            ];

            $propDefs['partner_area_list_id'] = $partnerSetting + [
                'name' => 'partner_area_list_id', 'nullable' => false, 'dataType' => 'int',
                // On Magento the button leads to the shop's start page (ConfigboxCommerce2Partner::getProductListUrl())
                'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
                'label' => KText::_('COMMERCE2_PARTNER_SETTINGS_AREA_LIST_LABEL', 'Product list for the button Configure a product'),
                'tooltip' => KText::_('COMMERCE2_PARTNER_SETTINGS_AREA_LIST_HINT', 'The overview of the partner area has a button Configure a product. It leads to the product list you choose here. Choose none and it leads to the Product List for continue shopping of the checkout settings. With neither chosen the button is not shown.'),
                'apiTitle' => 'Partner area product list',
                'apiDescription' => 'The id of the product list the partner area\'s "Configure a product" button leads to; 0 for none: the button then leads to the list `continue_list_id`, and is left out when that is empty, too. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'pseudojoin',
                'propNameKey' => 'id',
                'propNameDisplay' => 'title',
                'defaultlabel' => KText::_('COMMERCE2_PARTNER_SETTINGS_AREA_LIST_NONE', 'None - use the list for continue shopping'),
                'modelClass' => 'ConfigboxModelLists',
                'modelMethod' => 'getRecords',
                'required' => 0,
                'positionForm' => 790,
            ];

            $propDefs['partner_area_end'] = [
                'name' => 'partner_area_end',
                'type' => 'groupend',
                'positionForm' => 795,
            ];

            // What the store lets its regional sales managers do for their own sales partners. A group of
            // its own inside "Sales partners" (positions 805-825). One switch each, all on unless the
            // store says otherwise - ConfigboxCommerce2ManagerScope reads and enforces them.
            // On the role for regional sales managers (Permissions, tab Roles) where the host has roles
            $managersHaveRole = Cbx::get(StaffRights::class)->hasRoles();

            $propDefs['manager_may_start'] = [
                'appliesWhen' => ['partners_enabled' => '1'],
                'name' => 'manager_may_start',
                'invisible' => $managersHaveRole,
                'type' => 'groupstart',
                'title' => KText::_('COMMERCE2_MANAGER_MAY_GROUP', 'Regional sales managers may'),
                'notes' => KText::_('COMMERCE2_MANAGER_MAY_NOTES', 'What a regional sales manager who signs in here may do for their own sales partners. Switched off, they still see it and cannot change it. This does not limit administrators.'),
                'showNotes' => true,
                'toggle' => true,
                'defaultState' => 'opened',
                'positionForm' => 805,
            ];

            $managerSwitches = [
                'commission' => 'change a sales partner\'s own commission, on its record and per product',
                'overage' => 'change the share of the overage a sales partner keeps, on its record and per product',
                'conditions' => 'change a sales partner\'s customer group, quote pricing, whether it may place orders and whether it must name its customers',
                'status' => 'suspend a sales partner and set it active again',
                'territories' => 'assign and remove a sales partner\'s territories',
                'invite' => 'send, re-send and withdraw invitations into a sales partner\'s account',
                'security_reset' => 'reset the second sign-in step (authenticator apps, backup codes, passkeys) of a sales partner\'s people; off by default',
            ];

            $managerSwitchPosition = 806;

            foreach ($managerSwitches as $managerSwitch => $managerSwitchAllows) {

                $managerSwitchKey = ConfigboxCommerce2ManagerScope::getSwitchSettingKey($managerSwitch);

                // No 'default', like the other fields of the group: what shows is what is in effect.
                $propDefs[$managerSwitchKey] = $partnerSetting + [
                    'name' => $managerSwitchKey,
                    'invisible' => $managersHaveRole,
                    'label' => ConfigboxCommerce2ManagerScope::getSwitchLabel($managerSwitch),
                    'tooltip' => Cbx::get(SwitchTexts::class)->getHint($managerSwitch),
                    'apiTitle' => 'Regional sales managers may: '.str_replace('_', ' ', $managerSwitch),
                    'apiDescription' => 'Whether a back-office user who is a regional sales manager may '.$managerSwitchAllows.' (`1`) or only sees it (`0`). Applies to the manager\'s own sales partners; administrators are not limited. Kept in the Commerce settings store, not in the settings table.',
                    'type' => 'boolean',
                    'positionForm' => $managerSwitchPosition++,
                ];
            }

            $propDefs['manager_may_end'] = [
                'name' => 'manager_may_end',
                'invisible' => $managersHaveRole,
                'type' => 'groupend',
                'positionForm' => 825,
            ];

            // The dealer locator (ConfigboxPartnerLocator): a group of its own inside "Sales partners"
            // (positions 826-829). `partner_` keys, so they rest while sales partners are switched off.
            // No 'default' on any of them: what shows is what the load callback says is in effect.
            $propDefs['partner_locator_start'] = [
                'appliesWhen' => ['partners_enabled' => '1'],
                'name' => 'partner_locator_start',
                'type' => 'groupstart',
                'title' => KText::_('LOCATOR_SETTINGS_GROUP', 'Dealer locator'),
                'notes' => KText::_('LOCATOR_SETTINGS_NOTES', 'A page of your shop where visitors find your sales partners near them - by country and postal code, or by their own location - see them on a map, and send one a message. It lists the active sales partners that have "Show on the dealer locator" on their record. Switching it on adds a "Find a dealer" entry to the main menu of every language of your shop; the setup checklist on the dashboard names one that is missing.'),
                'showNotes' => true,
                'toggle' => true,
                'defaultState' => 'opened',
                'positionForm' => 826,
            ];

            $propDefs['partner_locator_enabled'] = $partnerSetting + [
                'name' => 'partner_locator_enabled',
                'label' => KText::_('LOCATOR_SETTINGS_ENABLED', 'Turn on the dealer locator'),
                'tooltip' => KText::_('LOCATOR_SETTINGS_ENABLED_HINT', 'Switched off, the page does not exist: its address answers "not found", also when it is opened without a menu item. Your sales partners\' logos and coordinates are kept.'),
                'apiTitle' => 'Dealer locator enabled',
                'apiDescription' => 'Whether the storefront dealer locator page exists (`1`) or answers 404 (`0`, the default). Needs sales partners switched on. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'boolean',
                'positionForm' => 826.1,
            ];

            $locatorSetting = $commerceSetting + [
                'appliesWhen' => ['partners_enabled' => '1', 'partner_locator_enabled' => '1'],
            ];

            $propDefs['partner_locator_map'] = $locatorSetting + [
                'name' => 'partner_locator_map',
                'label' => KText::_('LOCATOR_SETTINGS_MAP', 'Map'),
                'tooltip' => KText::_('LOCATOR_SETTINGS_MAP_HINT', 'The built-in map needs nothing and sends nothing to anybody: a map of the world drawn by your shop, with the borders of countries and states. Google Maps shows streets and places and lets visitors get directions; it needs an API key from the Google Cloud console, and Google receives the visitor\'s IP address when the map loads.'),
                'apiTitle' => 'Dealer locator map',
                'apiDescription' => 'Which map the dealer locator shows: `own` (the built-in SVG world map, the default) or `google` (Google Maps, which needs `partner_locator_google_key`; without a key the built-in map shows). Kept in the Commerce settings store, not in the settings table.',
                'type' => 'dropdown',
                'choices' => ConfigboxPartnerLocator::getMapChoices(),
                'required' => 1,
                'positionForm' => 826.2,
            ];

            $propDefs['partner_locator_google_key'] = $commerceSetting + [
                'appliesWhen' => ['partners_enabled' => '1', 'partner_locator_enabled' => '1', 'partner_locator_map' => ConfigboxPartnerLocator::MAP_GOOGLE],
                'name' => 'partner_locator_google_key',
                'label' => KText::_('LOCATOR_SETTINGS_GOOGLE_KEY', 'Google Maps API key'),
                'tooltip' => KText::_('LOCATOR_SETTINGS_GOOGLE_KEY_HINT', 'A key of the Google Cloud console with the Maps JavaScript API switched on. It is part of the page, so restrict it in the console to your website\'s address. To also find places with Google (Geocoding below), switch on the Geocoding API for a key without that restriction - otherwise places are found with OpenStreetMap.'),
                'apiTitle' => 'Google Maps API key',
                'apiDescription' => 'The Google Maps API key the dealer locator loads Google Maps with, and the Google geocoder asks with. Not secret: it is part of the storefront page - restrict it to the site in the Google Cloud console. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'string',
                'stringLength' => 200,
                'positionForm' => 826.3,
            ];

            $propDefs['partner_locator_geocoder'] = $locatorSetting + [
                'name' => 'partner_locator_geocoder',
                'label' => KText::_('LOCATOR_SETTINGS_GEOCODER', 'Find places with'),
                'tooltip' => KText::_('LOCATOR_SETTINGS_GEOCODER_HINT', 'Where the pins of your sales partners go, and where the postal code a visitor searches for is. Your shop asks the service with the address or postal code only - never with anything about the visitor - and remembers each answer, so the same place is asked for once. Without a service, enter the coordinates of each sales partner on its record; a visitor\'s postal code is then compared with your partners\' postal codes.'),
                'apiTitle' => 'Dealer locator geocoding service',
                'apiDescription' => 'The service that turns addresses and postal codes into coordinates: `osm` (OpenStreetMap Nominatim, the default), `google` (the Google Geocoding API with `partner_locator_google_key`; falls back to OpenStreetMap when Google refuses) or `none` (coordinates are entered by hand; postal codes are matched against the partners\' own). Kept in the Commerce settings store, not in the settings table.',
                'type' => 'dropdown',
                'choices' => ConfigboxGeocoder::getServices(),
                'required' => 1,
                'positionForm' => 826.4,
            ];

            $propDefs['partner_locator_contact'] = $locatorSetting + [
                'name' => 'partner_locator_contact',
                'label' => KText::_('LOCATOR_SETTINGS_CONTACT', 'Visitors can send a sales partner a message'),
                'tooltip' => KText::_('LOCATOR_SETTINGS_CONTACT_HINT', 'Yes: each sales partner on the locator has a contact form. The message goes by e-mail to all of the partner\'s employees whose accounts are not suspended - to the company\'s own e-mail address if it has none. The visitor\'s e-mail address is in the message, so the partner answers them directly.'),
                'apiTitle' => 'Dealer locator contact form',
                'apiDescription' => 'Whether visitors can send a listed sales partner a message from the dealer locator (`1`, the default) or not (`0`). The message goes to every employee of the partner whose account is not suspended, else to the company e-mail. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'boolean',
                'positionForm' => 826.5,
            ];

            $propDefs['partner_locator_end'] = [
                'name' => 'partner_locator_end',
                'type' => 'groupend',
                'positionForm' => 829,
            ];

            $propDefs['sales_partners_end'] = [
                'name' => 'sales_partners_end',
                'type' => 'groupend',
                'positionForm' => 830,
            ];

            // Invitations: a group of its own (positions 840-842), because they are for the employees
            // of sales partners AND for direct customers - there whether or not the store works with partners.
            $propDefs['invitations_start'] = [
                'name' => 'invitations_start',
                'type' => 'groupstart',
                'title' => KText::_('INVITATION_TITLE', 'Invitations'),
                'toggle' => true,
                'defaultState' => 'closed',
                'positionForm' => 840,
            ];

            $propDefs['invitation_validity_days'] = $commerceSetting + [
                'name' => 'invitation_validity_days',
                'label' => KText::_('INVITATION_SETTING_VALIDITY_LABEL', 'Invitation links are valid for'),
                'tooltip' => KText::_('INVITATION_SETTING_VALIDITY_HINT', 'How many days the link in an invitation e-mail can be used, counted from the moment the invitation is sent. After that the person needs a new invitation - use Send again in the list of invitations. Invitations that are out already keep their date.'),
                'apiTitle' => 'Invitation validity in days',
                'apiDescription' => 'How many days the link of a newly sent invitation works, 1 to 90. Invitations already sent keep the expiry they were sent with. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'number',
                'numberType' => 'integer',
                'min' => 1,
                'max' => 90,
                'unit' => KText::_('COMMERCE2_UNIT_DAYS', 'days'),
                'style' => 'max-width: 8rem;',
                'default' => 7,
                'required' => 1,
                'positionForm' => 841,
            ];

            $propDefs['invitations_end'] = [
                'name' => 'invitations_end',
                'type' => 'groupend',
                'positionForm' => 842,
            ];

            // Company accounts of customers who buy for themselves - a group of its own, after the
            // sales partners' section (positions 720-724; positions are scoped to the group they fall into).
            // The group is about direct customers as a whole now: whether the store sells to them at
            // all, then how they get company accounts. Its name stays company_accounts_start - it is
            // what the links that open the group name.
            $propDefs['company_accounts_start'] = [
                'name' => 'company_accounts_start',
                'type' => 'groupstart',
                'title' => KText::_('COMMERCE2_DIRECT_CUSTOMERS_SETTINGS_GROUP', 'Direct customers'),
                'toggle' => true,
                'defaultState' => 'closed',
                'positionForm' => 720,
            ];

            // Stored before the fields it hides (lowest position of the group): see isDormantCustomerSetting().
            $propDefs['customers_enabled'] = $commerceSetting + [
                'name' => 'customers_enabled',
                'label' => KText::_('COMMERCE2_CUSTOMERS_SETTINGS_ENABLED_LABEL', 'Turn on direct customers'),
                'tooltip' => KText::_('COMMERCE2_CUSTOMERS_SETTINGS_ENABLED_HINT', 'Direct customers are people and companies who buy from you themselves, not through a sales partner. Switch this off if you sell through your sales partners only: then nobody is offered a company account, the sign-in page no longer offers to open a customer account, and these settings and their checks on the dashboard are hidden. Customers who have an account keep it, with their quotes and orders, and requests that wait can still be decided.'),
                'apiTitle' => 'Direct customers enabled',
                'apiDescription' => 'Whether the store sells to direct customers - people and companies who buy for themselves, not through a sales partner (`1`) - or through its sales partners only (`0`). Switched off, company accounts are neither set up nor requested any more and the storefront stops offering to open a customer account; existing customers, their companies, quotes and orders stay as they are. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'boolean',
                'default' => 1,
                'positionForm' => 721,
            ];

            // Where the host runs the shop (Magento): its orders in the customer area's Orders tab, or its own page of them
            // (Customer\AccountOrders\AccountOrders)
            $propDefs['customer_area_shop_orders'] = $commerceSetting + [
                'name' => 'customer_area_shop_orders',
                'platforms' => OnlyWhere::HOST_HAS_CHECKOUT,
                'label' => KText::_('COMMERCE2_CUSTOMERS_SETTINGS_SHOP_ORDERS_LABEL', 'Show the shop\'s orders in the customer area'),
                'tooltip' => KText::_('COMMERCE2_CUSTOMERS_SETTINGS_SHOP_ORDERS_HINT', 'Yes: the Orders tab of the customer area lists the orders of the customer\'s shop account, and those of their colleagues in a company account, with the quote each came from. An order opens with the shop\'s own order page inside the customer area. No: the Orders tab opens the shop\'s own page of the customer\'s orders. Choose No if other extensions change the shop\'s orders in a way the list does not show.'),
                'apiTitle' => 'Shop orders in the customer area',
                'apiDescription' => 'Where the host runs the checkout (Magento) only. `1` (default): the customer area\'s Orders tab lists the host\'s orders of the customer\'s account and of their colleagues in the same buying company. `0`: the tab opens the host\'s own page of the account\'s orders. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'boolean',
                'default' => 1,
                'appliesWhen' => ['customers_enabled' => '1'],
                'positionForm' => 721.7,
            ];

            $propDefs['company_accounts_mode'] = $commerceSetting + [
                'name' => 'company_accounts_mode',
                'label' => KText::_('COMMERCE2_COMPANY_SETTINGS_MODE_LABEL', 'Company accounts for direct customers'),
                'tooltip' => KText::_('COMMERCE2_COMPANY_SETTINGS_MODE_HINT', 'A company account lets colleagues order together, with roles, order limits and approvals. Open to everyone: a customer sets it up in the customer area and uses it at once. On request: the customer fills in an application, it waits under Account requests, and the company account exists once you approve it. Company accounts that exist already stay as they are.'),
                'apiTitle' => 'Company accounts for direct customers',
                'apiDescription' => 'How a customer who buys for themselves gets a company account: `open` lets any signed-in customer set one up at once, `request` makes them apply and wait for staff to approve the request in the Account requests queue. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'dropdown',
                'choices' => ConfigboxCommerce2CustomerArea::getModes(),
                // No 'default': the field hides while direct customers are off, and a field the form
                // shows again gets its default put in - over the store's choice. What shows is what
                // the load callback says is in effect ('open' unless set).
                'required' => 1,
                'appliesWhen' => ['customers_enabled' => '1'],
                'positionForm' => 722,
            ];

            $propDefs['company_request_notify_emails'] = $commerceSetting + [
                'name' => 'company_request_notify_emails',
                'label' => KText::_('COMMERCE2_COMPANY_SETTINGS_NOTIFY', 'Who is notified about a new company account request'),
                'tooltip' => KText::_('COMMERCE2_PARTNER_SETTINGS_NOTIFY_LABEL', 'E-mail addresses, one per line').'. '.KText::_('COMMERCE2_COMPANY_SETTINGS_NOTIFY_HINT', 'Each of them gets the request by e-mail, with a link to the list where it is approved. Leave empty and the people notified about sales partner requests are told.'),
                'apiTitle' => 'Recipients of new company account requests (before 3.8.150)',
                'apiDescription' => 'Since 3.8.150 the addresses of the accounts in the row `direct_customer` of `approval_recipients`, separated by line breaks; writing it sets that row (an address of no account is refused, 3.8.285). Empty: those of the row `default` are told. Kept for clients of before - use `approval_recipients`.',
                'type' => 'string',
                'options' => 'USE_TEXTAREA',
                'rows' => 3,
                // Replaced by the recipients in the group Approvals (approval_recipients).
                'invisible' => true,
                'appliesWhen' => ['customers_enabled' => '1', 'company_accounts_mode' => ConfigboxCommerce2CustomerArea::MODE_REQUEST],
                'positionForm' => 723,
            ];

            $propDefs['company_accounts_end'] = [
                'name' => 'company_accounts_end',
                'type' => 'groupend',
                'positionForm' => 724,
            ];

            // Approvals (3.8.150; accounts only since 3.8.285): who decides, and which website groups accounts
            // are put in. Positions 845-851.
            $propDefs['approvals_start'] = [
                'name' => 'approvals_start',
                'type' => 'groupstart',
                'title' => KText::_('WEBSITE_GROUPS_SETTINGS_GROUP', 'Website groups'),
                'notes' => KText::_('WEBSITE_GROUPS_SETTINGS_NOTES', 'The groups of your website that accounts are put into, so that menu items can be shown to them only. Who decides requests is chosen under Permissions, Who handles what.'),
                'toggle' => true,
                'defaultState' => 'closed',
                'positionForm' => 845,
            ];

            $propDefs['approval_recipients'] = [
                'name' => 'approval_recipients',
                // Chosen on the screen Permissions, tab Who handles what
                'invisible' => true,
                'label' => KText::_('APPROVALS_RECIPIENTS_LABEL_ACCOUNTS', 'Who decides'),
                'tooltip' => KText::_('APPROVALS_RECIPIENTS_TOOLTIP_ACCOUNTS', 'Add the people who decide each kind of request - any user account of your website. Everybody listed can approve and decline, and gets an e-mail for each new request; whoever decides first decides.'),
                'apiTitle' => 'Approval recipients',
                'apiDescription' => 'Who decides the store\'s approvals and is told about them, per kind: row => {users}. The row `default` stands for every kind that names nobody of its own (not for `price_release`). Users are platform user ids - any account of the site; being listed lets the account decide, and puts it into the website group for approvers (`website_group_store_approvers`). Groups and e-mail addresses are refused (since 3.8.285). Writing replaces the whole map. Kept in the Commerce settings store, not in the settings table.',
                'type' => 'approvalrecipients',
                'positionForm' => 846,
            ];

            // The website groups accounts are put into (ConfigboxSetupGroups). Not the ConfigBox customer
            // groups, which set prices and payment - named "website group" so they are not confused.
            // Not on Magento: a Magento customer has exactly one customer group, which ConfigBox does
            // not take over.
            $websiteGroup = [
                'platforms' => OnlyWhere::HOST_HAS_GROUPS,
                'loadValue' => ['ConfigboxCommerce2SettingsFields', 'load'],
                'storeValue' => ['ConfigboxCommerce2SettingsFields', 'store'],
                'type' => 'dropdown',
                'choices' => ['' => KText::_('APPROVALS_WEBSITE_GROUP_NONE', 'None - nobody is put in a group')] + ConfigboxApprovalRecipients::getGroupChoices(),
                // The choices are this site's own group ids - generated schemas must not list them.
                'choicesAreSiteData' => true,
                // Joomla has more than ten groups: searchable, and the tree shows as "— " per level.
                'searchable' => true,
            ];

            // The group the people listed above are put into (ConfigboxSetupGroups role store_approvers):
            // only for showing them the Approvals menu item - being listed is what lets them decide. A group with
            // permissions takes nobody who is only listed (ListWebsiteGroups::getKindForNamed()).
            $propDefs['website_group_store_approvers'] = $websiteGroup + [
                'name' => 'website_group_store_approvers',
                'label' => KText::_('APPROVALS_WEBSITE_GROUP_STORE_APPROVERS', 'Website group for approvers'),
                'helpText' => KText::_('WEBSITE_GROUP_STORE_APPROVERS_NOTE', 'People who are named to decide requests or to price quotes are added to this group. If the group has permissions of its own, they join the group “Approvers” instead, which only shows the menu items.'),
                'tooltip' => KText::_('WEBSITE_GROUP_STORE_APPROVERS_HINT', 'Everybody who is named under Permissions, Who handles what, is put into this group of your website, and taken out again when you remove them (unless they were in it before). Give the Approvals menu item the access level of this group.'),
                'apiTitle' => 'Website group for approvers',
                'apiDescription' => 'The platform group (Joomla user group, WordPress role) the accounts listed in `approval_recipients` are added to - only for showing them the Approvals menu item; being listed is what lets them decide. The access level "Approvers" includes it. Empty: none. Stored as the system variable setup_platform_group_store_approvers.',
                'positionForm' => 847,
            ];

            $propDefs['website_group_partners'] = $websiteGroup + [
                'name' => 'website_group_partners',
                'label' => KText::_('APPROVALS_WEBSITE_GROUP_PARTNERS', 'Website group for sales partners'),
                'tooltip' => KText::_('APPROVALS_WEBSITE_GROUP_PARTNERS_HINT', 'The people of your approved sales partners are put into this group of your website when their account is made and when they sign in. Use its access level to show menu items to them only. Not the customer group, which sets prices.'),
                'apiTitle' => 'Website group for sales partners',
                'apiDescription' => 'The platform group (Joomla user group, WordPress role) the people of approved sales partners are added to, on account creation and sign-in. Empty: none. Not a ConfigBox customer group. Stored as the system variable setup_platform_group_partners.',
                'positionForm' => 848,
            ];

            $propDefs['website_group_customers'] = $websiteGroup + [
                'name' => 'website_group_customers',
                'label' => KText::_('APPROVALS_WEBSITE_GROUP_CUSTOMERS', 'Website group for direct customers'),
                'tooltip' => KText::_('APPROVALS_WEBSITE_GROUP_CUSTOMERS_HINT', 'Every other customer account is put into this group of your website when it is made and when they sign in. Not the customer group, which sets prices.'),
                'apiTitle' => 'Website group for direct customers',
                'apiDescription' => 'The platform group direct customers are added to, on account creation and sign-in. Empty: none. Not a ConfigBox customer group. Stored as the system variable setup_platform_group_customers.',
                'positionForm' => 849,
            ];

            $propDefs['website_group_approvers'] = $websiteGroup + [
                'name' => 'website_group_approvers',
                'label' => KText::_('APPROVALS_WEBSITE_GROUP_COMPANY_APPROVERS', 'Website group for company approvers'),
                'tooltip' => KText::_('APPROVALS_WEBSITE_GROUP_COMPANY_APPROVERS_HINT', 'The approvers and administrators of your customers\' companies are put into this group, so the Approvals page can be shown to them for their company\'s orders.'),
                'apiTitle' => 'Website group for company approvers',
                'apiDescription' => 'The platform group company approvers and administrators are added to, on account creation and sign-in; the Approvals menu item\'s access level includes it. Empty: none. Stored as the system variable setup_platform_group_approvers.',
                'positionForm' => 850,
            ];

            $propDefs['approvals_end'] = [
                'name' => 'approvals_end',
                'type' => 'groupend',
                'positionForm' => 851,
            ];

        }

        if (!ConfigboxCommerce2Settings::isEnabled()) {
            foreach (array_diff(array_keys($propDefs), $commerceKeysBefore) as $commerceKey) {
                $propDefs[$commerceKey]['invisible'] = true;
            }
        }

        // --- Sign-in security ----------------------------------------------------------------------------
        //
        // Per kind of account: is a second sign-in step (authenticator app or passkey) optional,
        // recommended after signing in, or required? Kept in the Commerce settings store like the
        // fields above (no column), but NOT a Commerce setting: customers sign in with Commerce off too.
        // Positions 860-865, after Customer sign-in. Defined on every platform (the
        // record keeps its shape). Where the platform has both methods switched off, nothing can be
        // required, and the group says why.
        // @see ConfigboxAccountSecurity
        $signinIsOff = (ConfigboxAccountSecurity::isAvailable() == false);
        $signinNotes = KText::_('SIGNIN_SECURITY_NOTES', 'A passkey or an authenticator app protects an account when somebody else knows its password. Choose for each kind of account whether it is optional, recommended after signing in, or required. With "Required", a password alone is no longer enough: people without a passkey or an app are asked to set one up the next time they sign in.');

        if ($signinIsOff) {
            $signinNotes .= ' '.KText::_('SIGNIN_SECURITY_OFF', 'Passkeys and authenticator apps are switched off on this website, so "Required" cannot be chosen.');
            // By name: the sentence names Joomla's plugins
            if (KenedoPlatform::getName() === 'joomla') {
                $signinNotes .= ' '.KText::_('SIGNIN_SECURITY_OFF_JOOMLA', 'In Joomla, switch on the plugin for passkeys (System - Passkey (Passwordless) Login) or the one for authenticator apps (Multi-factor Authentication - Verification Code).');
            }
        }

        $propDefs['signin_security_start'] = [
            'name' => 'signin_security_start',
            'type' => 'groupstart',
            'title' => KText::_('ACCOUNT_SECURITY_SETTINGS_TITLE', 'Sign-in security'),
            'notes' => $signinNotes,
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 860,
        ];

        $signinFieldTexts = [
            ConfigboxAccountSecurity::KIND_STAFF => [
                KText::_('SIGNIN_SECURITY_STAFF', 'Everybody who works for the store: in the back office and as an approver on the website. Counts for signing in to both.'),
                'People who work for the store, signing in to the back office or on the website. Default `recommended`.',
            ],
            ConfigboxAccountSecurity::KIND_PARTNER => [
                KText::_('ACCOUNT_SECURITY_SETTING_PARTNER_HINT', 'The people of your sales partners - they see their customers\' quotes, orders and addresses.'),
                'People of a sales partner. Default `optional`.',
            ],
            ConfigboxAccountSecurity::KIND_COMPANY => [
                KText::_('ACCOUNT_SECURITY_SETTING_COMPANY_HINT', 'Members of a company account of a customer who buys for themselves.'),
                'Members of a direct customer\'s company account. Default `optional`.',
            ],
            ConfigboxAccountSecurity::KIND_PERSONAL => [
                KText::_('ACCOUNT_SECURITY_SETTING_PERSONAL_HINT', 'Everybody else with a customer account.'),
                'Every other customer account. Default `optional`.',
            ],
        ];

        $signinPosition = 861;
        foreach (ConfigboxAccountSecurity::getKindLabels() as $kind => $kindLabel) {
            $key = ConfigboxAccountSecurity::getPolicySettingKey($kind);
            $choices = ConfigboxAccountSecurity::getPolicies();

            // What was chosen before the methods were switched off stays readable
            if ($signinIsOff && ConfigboxAccountSecurity::getPolicy($kind) !== ConfigboxAccountSecurity::POLICY_REQUIRED) {
                unset($choices[ConfigboxAccountSecurity::POLICY_REQUIRED]);
            }

            $propDefs[$key] = [
                'loadValue' => ['ConfigboxCommerce2SettingsFields', 'load'],
                'storeValue' => ['ConfigboxCommerce2SettingsFields', 'store'],
                'name' => $key,
                'label' => $kindLabel,
                'tooltip' => $signinFieldTexts[$kind][0],
                'apiTitle' => 'Second sign-in step: '.$kind,
                'apiDescription' => 'Whether a second sign-in step (authenticator app or passkey) is `optional` (offered under Account security), `recommended` (suggested after signing in, can be dismissed) or `required` (must be set up before anything else) for this kind of account. '.$signinFieldTexts[$kind][1].' Kept in the Commerce settings store, not in the settings table.',
                'type' => 'dropdown',
                'choices' => $choices,
                'default' => ConfigboxAccountSecurity::getPolicy($kind),
                'required' => 1,
                // A back office with users of its own (Magento) has its own second step: nobody there is staff to the store
                'invisible' => ($kind === ConfigboxAccountSecurity::KIND_STAFF && !Cbx::get(BackOfficeUsers::class)->backOfficeUsersAreStorefrontAccounts()),
                'positionForm' => $signinPosition++,
            ];
        }

        $propDefs['signin_security_end'] = [
            'name' => 'signin_security_end',
            'type' => 'groupend',
            'positionForm' => 865,
        ];

        // Where the host runs checkout (Magento), Countries and regions and Customer Groups exist for Commerce 2 alone -
        // sales partner territories, the partner customer form, partners' price groups - and stay out of
        // the form while it is off. Elsewhere they belong to ConfigBox's own checkout and always show.
        // See docs/internal/specs/commerce2-sales-partners-on-magento-proposal.md, "Settings on Magento".
        if (ConfigboxCommerce2Settings::hostOwnsCheckout() && !ConfigboxCommerce2Settings::isEnabled()) {
            foreach (['customer_groups_start', 'customer_groups', 'customer_groups_end', 'countries_start', 'countries', 'states', 'counties', 'cities', 'countries_end'] as $commerceOnlyKey) {
                if (isset($propDefs[$commerceOnlyKey])) {
                    $propDefs[$commerceOnlyKey]['invisible'] = true;
                }
            }
        }

        // Which sign-in page the storefront uses - its own group between Approvals and Sign-in security (positions
        // 855-857), because it matters with or without Commerce. Read by ConfigboxLoginHelper.
        $propDefs['login_page_start'] = [
            'platforms' => OnlyWhere::HOST_HAS_ACCOUNTS,
            'name' => 'login_page_start',
            'type' => 'groupstart',
            'title' => KText::_('LOGIN_SETTINGS_GROUP', 'Customer sign-in'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 855,
        ];

        $propDefs['login_page'] = [
            'platforms' => OnlyWhere::HOST_HAS_SIGN_IN_PAGE,
            'name' => 'login_page',
            'label' => KText::_('LOGIN_SETTINGS_PAGE_LABEL', 'Sign-in page'),
            'tooltip' => KText::_('LOGIN_SETTINGS_PAGE_HINT', 'Where customers sign in. ConfigBox: the store\'s own sign-in page, which also signs them in to the website, offers Log out to somebody signed in already and links to becoming a sales partner and opening a customer account. Every page that asks for a sign-in leads there and back. The website\'s own: the sign-in page of the website software.'),
            'apiTitle' => 'Sign-in page',
            'apiDescription' => 'Which page customers are sent to when they need to sign in: `configbox` is ConfigBox\'s own sign-in page (view user, layout login), which signs into the host platform too; `platform` is the host platform\'s own login page (Joomla com_users, WordPress wp-login, Magento customer login). Every login link, login redirect and LOGIN_REQUIRED answer follows it. A platform without a login page of its own always uses ConfigBox\'s.',
            'type' => 'dropdown',
            'choices' => [
                'configbox' => KText::_('LOGIN_SETTINGS_PAGE_CONFIGBOX', 'ConfigBox\'s sign-in page'),
                'platform' => KText::_('LOGIN_SETTINGS_PAGE_PLATFORM', 'The website\'s own sign-in page'),
            ],
            'default' => 'configbox',
            'required' => 1,
            'positionForm' => 856,
        ];

        // The lock per account after wrong passwords (ConfigboxSignInLockout) - system variables, no columns.
        // Beside the limit per address (system variable rate_limit_signin, ConfigboxRateLimitHelper).
        $lockoutSetting = [
            'platforms' => OnlyWhere::HOST_HAS_ACCOUNTS,
            'loadValue' => ['ConfigboxSignInLockout', 'loadSetting'],
            'storeValue' => ['ConfigboxSignInLockout', 'storeSetting'],
            'type' => 'number',
            'numberType' => 'integer',
            'style' => 'max-width: 8rem;',
            'required' => 1,
        ];

        $propDefs['signin_lockout_attempts'] = $lockoutSetting + [
            'name' => 'signin_lockout_attempts',
            'label' => KText::_('SIGNIN_LOCKOUT_ATTEMPTS_LABEL', 'Lock an account after'),
            'tooltip' => KText::_('SIGNIN_LOCKOUT_ATTEMPTS_HINT', 'How many wrong passwords lock an account for a while. While it is locked, the right password is refused too; resetting the password ends the lock, and staff can lift it on the customer record. An e-mail address without an account is treated the same way, so nobody learns whether an account exists. 0 switches the lock off. Separate from the limit of sign-in attempts per internet address.'),
            'apiTitle' => 'Wrong passwords that lock an account',
            'apiDescription' => 'How many wrong passwords within signin_lockout_window_minutes lock an account (or an e-mail address without one) for signin_lockout_minutes; the right password is refused while locked, a password reset ends the lock. 0 switches the lock off. 0 to 1000, default 10. Counted per account, beside the per-address rate limit rate_limit_signin. Stored as the system variable signin_lockout_attempts.',
            'unit' => KText::_('SIGNIN_LOCKOUT_UNIT_PASSWORDS', 'wrong passwords'),
            'min' => 0,
            'max' => 1000,
            'default' => ConfigboxSignInLockout::DEFAULT_ATTEMPTS,
            'positionForm' => 856.2,
        ];

        $propDefs['signin_lockout_window_minutes'] = $lockoutSetting + [
            'name' => 'signin_lockout_window_minutes',
            'label' => KText::_('SIGNIN_LOCKOUT_WINDOW_LABEL', 'Within'),
            'tooltip' => KText::_('SIGNIN_LOCKOUT_WINDOW_HINT', 'The wrong passwords lock the account when they come within this time. A right password starts the count over.'),
            'apiTitle' => 'Minutes in which wrong passwords are counted',
            'apiDescription' => 'The wrong passwords counted toward signin_lockout_attempts must come within this many minutes; an older one starts the count over, and a right password resets it. 1 to 1440, default 15. Stored as the system variable signin_lockout_window_minutes.',
            'unit' => KText::_('SIGNIN_LOCKOUT_UNIT_MINUTES', 'minutes'),
            'min' => 1,
            'max' => 1440,
            'default' => ConfigboxSignInLockout::DEFAULT_WINDOW_MINUTES,
            'positionForm' => 856.4,
        ];

        $propDefs['signin_lockout_minutes'] = $lockoutSetting + [
            'name' => 'signin_lockout_minutes',
            'label' => KText::_('SIGNIN_LOCKOUT_MINUTES_LABEL', 'Keep it locked for'),
            'tooltip' => KText::_('SIGNIN_LOCKOUT_MINUTES_HINT', 'How long a locked account cannot sign in with its password. Signing in with a passkey still works.'),
            'apiTitle' => 'Minutes an account stays locked',
            'apiDescription' => 'How long an account locked after wrong passwords refuses every password, the right one included. Passkey sign-in is not affected. 1 to 1440, default 15. Stored as the system variable signin_lockout_minutes.',
            'unit' => KText::_('SIGNIN_LOCKOUT_UNIT_MINUTES', 'minutes'),
            'min' => 1,
            'max' => 1440,
            'default' => ConfigboxSignInLockout::DEFAULT_LOCK_MINUTES,
            'positionForm' => 856.6,
        ];

        $propDefs['login_page_end'] = [
            'platforms' => OnlyWhere::HOST_HAS_ACCOUNTS,
            'name' => 'login_page_end',
            'type' => 'groupend',
            'positionForm' => 857,
        ];

        $propDefs['checkout_group'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'checkout_group',
            'type' => 'groupstart',
            'title' => KText::_('Checkout'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 570,
        ];

        $propDefs['continue_list_id'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'name' => 'continue_list_id',
            'label' => KText::_('Product List for continue shopping'),
            'tooltip' => KText::_('Choose a product list to which customers go when they click continue shopping links.'),
            'type' => 'join',
            'defaultlabel' => KText::_('None'),
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'modelClass' => 'ConfigboxModelLists',
            'modelMethod' => 'getRecords',
            'positionForm' => 575,
        ];

        $propDefs['default_customer_group_id'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'default_customer_group_id',
            'label' => KText::_('Default Customer Group'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'modelClass' => 'ConfigboxModelCustomerGroups',
            'modelMethod' => 'getRecords',
            'required' => 0,
            'tooltip' => KText::_('Choose the customer group a new customer should be put in.'),
            'positionForm' => 580,
        ];

        $propDefs['b2b_show_gross'] = [
            'platforms' => OnlyWhere::CBX_SETS_PRICES,
            'name' => 'b2b_show_gross',
            'label' => KText::_('CONFIG_B2B_SHOW_GROSS', 'Show gross prices to B2B customers too'),
            'tooltip' => KText::_('CONFIG_B2B_SHOW_GROSS_TOOLTIP', 'A customer group in B2B mode sees net prices with the tax added on top. Choose yes to show gross prices, tax included, to those groups as well.'),
            'apiTitle' => 'Show gross prices to B2B customers too',
            'apiDescription' => 'Whether customer groups in B2B mode see gross prices too (`1`) or net prices with the tax added on top (`0`, the default). B2C groups always see gross prices. Decides the displayed price everywhere, including `formatted` in the runtime API.',
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 582,
        ];

        $propDefs['default_country_id'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'default_country_id',
            'label' => KText::_('Default Country'),
            'defaultlabel' => KText::_('No automatic selection'),
            'tooltip' => KText::_('Choose the country a new customer should have, when automatic determination failed or is not available.'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'country_name',
            'modelClass' => 'ConfigboxModelCountries',
            'modelMethod' => 'getRecords',
            'required' => 0,
            'positionForm' => 585,
        ];

        $propDefs['disable_delivery'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'disable_delivery',
            'label' => KText::_('Disable Shipping'),
            'type' => 'boolean',
            'default' => 0,
            'tooltip' => KText::_('Choose yes to disable shipping functionality in the system.'),
            'positionForm' => 590,
        ];

        $propDefs['sku_in_order_record'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'sku_in_order_record',
            'label' => KText::_('Show SKU in checkout record'),
            'type' => 'boolean',
            'default' => 0,
            'tooltip' => KText::_('Choose yes to show the product SKU and SKUs of selected options in the checkout page, order overview in notification emails and the shop manager order overview.'),
            'positionForm' => 685,
        ];

        $propDefs['alternate_shipping_preset'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'alternate_shipping_preset',
            'label' => KText::_('Show delivery address fields by default'),
            'type' => 'boolean',
            'default' => 0,
            'tooltip' => KText::_('Choose yes to show delivery address form by default, customers can select -same as billing- to hide it.'),
            'positionForm' => 695,
        ];

        $propDefs['show_recurring_login_cart'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'show_recurring_login_cart',
            'label' => KText::_('Show recurring customer login'),
            'type' => 'boolean',
            'default' => 1,
            'tooltip' => KText::_('Choose yes to show a login form in forms for quotation requests and save order forms.'),
            'positionForm' => 700,
        ];

        $propDefs['explicit_agreement_terms'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'explicit_agreement_terms',
            'label' => KText::_('Explicit agreement to terms'),
            'type' => 'boolean',
            'default' => 0,
            'tooltip' => KText::_('Choose yes to let the customer agree to the terms and conditions before placing an order.'),
            'positionForm' => 705,
        ];

        $propDefs['explicit_agreement_rp'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'explicit_agreement_rp',
            'label' => KText::_('Explicit agreement to refund policy'),
            'type' => 'boolean',
            'default' => 0,
            'tooltip' => KText::_('Choose yes to let the customer agree to the refund policy before placing an order.'),
            'positionForm' => 710,
        ];

        $propDefs['checkout_group_end'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'checkout_group_end',
            'type' => 'groupend',
            'positionForm' => 595,
        ];

        // The legal checkout layer (ConfigboxLegalAcceptance, ConfigboxWithdrawal): its OWN group in a free position range
        // (760-789) - a Kenedo position sits inside whichever groupstart..groupend range it falls in.
        $propDefs['legal_start'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'legal_start',
            'type' => 'groupstart',
            'title' => KText::_('LEGAL_SETTINGS_GROUP', 'Legal texts and right of withdrawal'),
            'notes' => KText::_('LEGAL_SETTINGS_GROUP_NOTE', 'The texts themselves are in Store information: terms and conditions, privacy notice, withdrawal policy, model withdrawal form and delivery information. They are your own; ConfigBox shows them and records what each customer accepted.'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 616,
        ];

        $propDefs['legal_acceptance_required'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'legal_acceptance_required',
            'label' => KText::_('LEGAL_ACCEPTANCE_REQUIRED_LABEL', 'Customers accept the terms at the checkout'),
            'tooltip' => KText::_('LEGAL_ACCEPTANCE_REQUIRED_TOOLTIP', 'Yes: the checkout shows a checkbox for the terms, the privacy notice and the withdrawal policy, which the customer has to tick to place the order. Each order keeps when it was accepted and which version of the texts.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 616.5,
            'apiTitle' => 'Acceptance of the terms at the checkout',
            'apiDescription' => 'Whether the Commerce checkout asks the customer to tick a box accepting the terms, the privacy notice and the withdrawal policy - checked again on the server when the order is placed. Every order records the acceptance either way, with the versions of the texts accepted.',
        ];

        $propDefs['withdrawal_enabled'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'withdrawal_enabled',
            'label' => KText::_('WITHDRAWAL_ENABLED_LABEL', 'Withdrawal button in the customer area'),
            // The day the EU's button duty applies comes from the country rules (helpers/data/compliance_rules.php)
            'tooltip' => trim(KText::_('WITHDRAWAL_ENABLED_TOOLTIP_PLAIN', 'Yes: a consumer can withdraw from an order with a button on the order page while the withdrawal period lasts.')
                .((($euSince = ConfigboxComplianceRules::getRuleSince('EU', 'withdrawal')) !== '') ? ' '.sprintf(KText::_('WITHDRAWAL_ENABLED_EU_SINCE', 'Required in the EU since %s.'), ConfigboxComplianceRules::formatDay($euSince)) : '')),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 617,
            'apiTitle' => 'Withdrawal button',
            'apiDescription' => 'Whether the customer area offers consumers a "Withdraw from contract" button on their Commerce orders during the withdrawal period (EU Directive 2023/2673).',
        ];

        $propDefs['withdrawal_period_days'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'withdrawal_period_days', 'dataType' => 'smallint unsigned', 'numberType' => 'integer',
            'label' => KText::_('WITHDRAWAL_PERIOD_DAYS_LABEL', 'Withdrawal period'),
            // The least period comes from the country rules of the store's country - none where they have no figure
            'tooltip' => trim(KText::_('WITHDRAWAL_PERIOD_DAYS_TOOLTIP_PLAIN', 'How many days a consumer can withdraw.').' '.ConfigboxComplianceRules::getWithdrawalPeriodHelp()),
            'type' => 'number',
            'unit' => KText::_('days'),
            'default' => 14,
            'positionForm' => 617.5,
            'apiTitle' => 'Withdrawal period',
            'apiDescription' => 'The withdrawal period in days (14 by default).',
        ];

        $propDefs['withdrawal_period_start'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'withdrawal_period_start',
            'label' => KText::_('WITHDRAWAL_PERIOD_START_LABEL', 'The period starts'),
            // When the law of the store's country starts it for goods (helpers/data/compliance_rules.php), and what CBX counts from
            'tooltip' => ConfigboxComplianceRules::getWithdrawalStartHelp(),
            'type' => 'dropdown',
            // The stored values stay: 'delivery' is the start for goods (the day the customer receives them; CBX counts from
            // the day the order is marked as shipped, and before that the customer can withdraw all the same).
            'choices' => [
                'delivery' => KText::_('WITHDRAWAL_PERIOD_START_RECEIPT', 'When the customer receives the goods'),
                'order' => KText::_('WITHDRAWAL_PERIOD_START_PLACED', 'When the order is placed (services, digital content)'),
            ],
            'default' => 'delivery',
            'positionForm' => 618,
            'apiTitle' => 'Start of the withdrawal period',
            'apiDescription' => '`delivery` (for goods - the law starts the period when the customer receives them): counted from the day the order was marked as shipped plus `withdrawal_delivery_days` (before it the period has not started); `order` (for services and digital content): from the day it was placed.',
        ];

        // The store cannot know the day the customer receives the goods: its own estimate of the way there, added to the
        // day the order was marked as shipped (ConfigboxWithdrawal::getDeliveryDays(), event onConfigboxWithdrawalDeliveryDays)
        $propDefs['withdrawal_delivery_days'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'withdrawal_delivery_days', 'dataType' => 'smallint unsigned', 'numberType' => 'integer',
            'label' => KText::_('WITHDRAWAL_DELIVERY_DAYS_LABEL', 'Days for delivery'),
            'tooltip' => ConfigboxComplianceRules::getWithdrawalDeliveryDaysHelp(),
            'type' => 'number',
            'unit' => KText::_('days'),
            'min' => 0,
            'max' => 365,
            'default' => 7,
            'required' => 1,
            'appliesWhen' => ['withdrawal_period_start' => 'delivery'],
            'positionForm' => 618.2,
            'apiTitle' => 'Days for delivery',
            'apiDescription' => 'For goods (`withdrawal_period_start` = `delivery`): the days added to the day an order was marked as shipped before the withdrawal period starts - the store\'s estimate of the way to the customer, 0 to 365 (7 by default). The law starts the period when the customer actually receives the goods and sets no number of days for delivery; choose enough for the slowest delivery. The event `onConfigboxWithdrawalDeliveryDays` can decide it per order.',
        ];

        $propDefs['made_to_spec_default'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'made_to_spec_default',
            'label' => KText::_('MADE_TO_SPEC_DEFAULT_LABEL', 'Products are made to the customer\'s specification'),
            'tooltip' => KText::_('MADE_TO_SPEC_DEFAULT_TOOLTIP', 'The default for products that do not say otherwise. Goods made to the customer\'s specification or clearly personalised have no right of withdrawal: the checkout says so, and the withdrawal leaves them out. Choose yes only if that really holds for your products.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 618.5,
            'apiTitle' => 'Made to specification by default',
            'apiDescription' => 'Whether a product counts as made to the customer\'s specification (no right of withdrawal, Art. 16(c) Directive 2011/83/EU) unless the product says otherwise (`made_to_spec` on the product).',
        ];

        $propDefs['checkout_delivery_costs'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'checkout_delivery_costs',
            'label' => KText::_('CHECKOUT_DELIVERY_COSTS_LABEL', 'Delivery costs in the checkout'),
            'tooltip' => KText::_('CHECKOUT_DELIVERY_COSTS_HINT', 'Orders of the checkout carry no delivery costs of their own. Say whether your prices include delivery, or that delivery costs come on top – then write them in the delivery information (Store information), which the checkout links to.'),
            'type' => 'dropdown',
            'choices' => [
                'included' => KText::_('CHECKOUT_DELIVERY_COSTS_INCLUDED', 'Delivery is included in the prices'),
                'extra' => KText::_('CHECKOUT_DELIVERY_COSTS_EXTRA', 'Delivery costs come on top'),
            ],
            'default' => 'included',
            // Hidden while the checkout offers delivery methods (Settings, Shipping): the delivery line replaces it
            'appliesWhen' => ['checkout_delivery_methods' => '0'],
            'positionForm' => 619,
            'apiTitle' => 'Delivery costs in the checkout',
            'apiDescription' => '`included`: the checkout says delivery is included in the total; `extra`: it says delivery costs come on top and links to the delivery information.',
        ];

        $propDefs['legal_end'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'legal_end',
            'type' => 'groupend',
            'positionForm' => 619.5,
        ];

        // What only the checkout from before Commerce reads. Kept apart so that a store on Commerce
        // is not left guessing which of these still do anything.
        $propDefs['classic_checkout_start'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'classic_checkout_start',
            'type' => 'groupstart',
            'title' => KText::_('Classic checkout'),
            'notes' => KText::_('CONFIG_CLASSIC_CHECKOUT_NOTES', 'These settings apply to the classic checkout and its order records - the one in use while Commerce is switched off. A store that runs on Commerce can leave them as they are.'),
            'showNotes' => true,
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 680,
        ];

        $propDefs['classic_checkout_end'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'classic_checkout_end',
            'type' => 'groupend',
            'positionForm' => 715,
        ];

        $propDefs['invoicestart'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'invoicestart',
            'type' => 'groupstart',
            'title' => KText::_('Invoicing'),
            'toggle' => true,
            'defaultState' => 'closed',
            'notes' => KText::sprintf('Invoice PDF files are stored in the folder %s.', str_replace([DIRECTORY_SEPARATOR, '/', '\\'], '/'.'<wbr>', KenedoPlatform::p()->getDirDataCustomer().'/private/invoices')),
            'positionForm' => 645,
        ];

        $propDefs['enable_invoicing'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'enable_invoicing',
            'label' => KText::_('Enable Invoicing'),
            'type' => 'boolean',
            'default' => '1',
            'tooltip' => KText::_('Choose yes to offer invoices for download by the customer in the customer account page.'),
            'positionForm' => 650,
        ];

        $propDefs['send_invoice'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'send_invoice',
            'label' => KText::_('Send invoice via email'),
            'type' => 'boolean',
            'default' => '1',
            'tooltip' => KText::_('Choose yes to send the invoice to the customer via email. The email is sent as soon as the invoice is released.'),
            'positionForm' => 655,
        ];

        $propDefs['invoice_generation'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'invoice_generation',
            'label' => KText::_('Invoice Generation'),
            'type' => 'dropdown',
            'choices' => [0 => KText::_('Automatic'), 1 => KText::_('Automatic after Clearance'), 2 => KText::_('After Manual Upload')],
            'default' => 0,
            'tooltip' => KText::_('Automatic means that the system generates the invoice and offers it as soon as the order has the status PAID. Automatic after Clearance means that the shop manager has to set clearance in the order details page for the order. After Manual Upload means that the shop manager uploads a PDF before the invoice is offered.'),
            'positionForm' => 660,
        ];

        $propDefs['invoice_number_prefix'] =  [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'invoice_number_prefix',
            'label' => KText::_('Invoice Number Prefix'),
            'tooltip' => KText::_('A text that is prepended to the invoice number.'),
            'default' => '',
            'type' => 'string',
            'positionForm' => 665,
        ];

        $propDefs['invoice_number_start'] =  [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'invoice_number_start',
            'label' => KText::_('Invoice Number Start'),
            'tooltip' => KText::_('The invoice number the system should start with.'),
            'type' => 'number',
            'default' => '1',
            'positionForm' => 670,
        ];

        $propDefs['invoice_payment_days'] =  [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'invoice_payment_days',
            'label' => KText::_('SETTINGS_INVOICE_PAYMENT_DAYS', 'Payment term in days'),
            'tooltip' => KText::_('SETTINGS_INVOICE_PAYMENT_DAYS_HINT', 'How many days a customer has to pay an invoice. The invoice prints the due date when it is not paid yet. Leave it at 0 to ask for payment on receipt.'),
            'type' => 'number',
            'default' => '0',
            'positionForm' => 672,
            'apiTitle' => 'Invoice payment term in days',
            'apiDescription' => 'Days between the invoice date and the due date printed on an invoice of an order that is not paid yet. `0` prints no due date: the invoice asks for payment on receipt.',
        ];

        // Commerce invoices and e-invoicing (package E), stored in #__cbx_config_invoicing (storeExternally).
        // @see ConfigboxCommerceInvoice, ConfigboxEInvoice, docs/admin-guide/orders/issue-invoices.md
        $invoicingExternal = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'storeExternally' => 1,
            'foreignTableName' => '#__cbx_config_invoicing',
            'foreignTableAlias' => 'config_invoicing',
            'foreignTableKey' => 'config_id',
        ];

        $propDefs['commerce_invoice_mode'] = array_merge($invoicingExternal, [
            'name' => 'commerce_invoice_mode',
            'label' => KText::_('SETTINGS_COMMERCE_INVOICE_MODE', 'Invoices for orders'),
            'tooltip' => KText::_('SETTINGS_COMMERCE_INVOICE_MODE_HINT', 'When an order of the checkout gets its invoice. When paid: the invoice is made as soon as the order is paid. By hand: you issue it with the button on the order. Off: the store makes no invoices, for example because your accounting software does.'),
            'type' => 'dropdown',
            'choices' => [
                'paid' => KText::_('SETTINGS_COMMERCE_INVOICE_MODE_PAID', 'When the order is paid'),
                'manual' => KText::_('SETTINGS_COMMERCE_INVOICE_MODE_MANUAL', 'By hand on the order'),
                'off' => KText::_('SETTINGS_COMMERCE_INVOICE_MODE_OFF', 'Off'),
            ],
            'default' => 'paid',
            'positionForm' => 673,
            'apiTitle' => 'Invoices for Commerce orders',
            'apiDescription' => 'When a Commerce order gets its invoice: `paid` as soon as it is paid, `manual` only when the store issues it on the order, `off` never. Commerce invoices share the number series (prefix, start), the payment term and "send invoice via email" with the classic invoices.',
        ]);

        $propDefs['invoiceend'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'invoiceend',
            'type' => 'groupend',
            'positionForm' => 675,
        ];

        // E-invoicing (ConfigboxEInvoice): a group of its own after Invoicing
        $propDefs['einvoicing_start'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'einvoicing_start',
            'type' => 'groupstart',
            'title' => KText::_('SETTINGS_EINVOICING_GROUP', 'E-invoicing'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 676,
        ];

        $propDefs['einvoice_format'] = array_merge($invoicingExternal, [
            'name' => 'einvoice_format',
            'label' => KText::_('SETTINGS_EINVOICE_FORMAT', 'E-invoice format'),
            'tooltip' => KText::_('SETTINGS_EINVOICE_FORMAT_HINT', 'ZUGFeRD works for everyone: a normal PDF that accounting software can also read. Choose XRechnung for German public-sector buyers, Peppol for buyers who receive invoices through the Peppol network. The store makes the file; sending it through Peppol is up to you.'),
            'type' => 'dropdown',
            'choices' => ConfigboxEInvoice::getFormatChoices(),
            'default' => '',
            'positionForm' => 676.2,
            'apiTitle' => 'E-invoice format',
            'apiDescription' => 'The structured invoice made with every invoice (EN 16931): `` none (PDF only), `facturx` (ZUGFeRD / Factur-X EN 16931, the XML inside the PDF/A-3), `xrechnung` (XRechnung 3.0, CII XML), `peppol` (Peppol BIS Billing 3.0, UBL XML), or the key of a format from the customization folder (einvoice_formats/<key>/).',
        ]);

        $propDefs['einvoice_customer_download'] = array_merge($invoicingExternal, [
            'name' => 'einvoice_customer_download',
            'label' => KText::_('SETTINGS_EINVOICE_CUSTOMER_DOWNLOAD', 'Offer the XML download to customers'),
            'tooltip' => KText::_('SETTINGS_EINVOICE_CUSTOMER_DOWNLOAD_HINT', 'Adds E-invoice (XML) next to the invoice PDF on the customer\'s order page.'),
            'type' => 'boolean',
            'default' => '1',
            'positionForm' => 676.4,
            'apiTitle' => 'Offer the e-invoice XML to customers',
            'apiDescription' => 'Whether the customer\'s order page offers the e-invoice XML next to the invoice PDF (`1`) or only the PDF (`0`).',
        ]);

        $propDefs['peppol_participant_id'] = array_merge($invoicingExternal, [
            'name' => 'peppol_participant_id',
            'label' => KText::_('SETTINGS_PEPPOL_PARTICIPANT_ID', 'Your Peppol participant ID'),
            'tooltip' => KText::_('SETTINGS_PEPPOL_PARTICIPANT_ID_HINT', 'Only needed for Peppol, for example 9930:DE123456789 or 0088:4012345000009. The store makes the XML; sending it through an access point is up to you.'),
            'type' => 'string',
            'default' => '',
            'positionForm' => 676.6,
            'apiTitle' => 'Peppol participant ID',
            'apiDescription' => 'The store\'s Peppol endpoint as `<scheme>:<identifier>` (e.g. `9930:DE123456789`), written as the seller\'s EndpointID of Peppol BIS invoices. Without it the seller\'s endpoint is its e-mail address of Store information (scheme EM).',
        ]);

        // What an e-invoice needs from Store information and is not there (the seller's VAT ID, its register number).
        // Its two columns only: these definitions are read while migrating too, before updates add columns the store
        // record's model names (ConfigboxComplianceRules::getStoreCountryIso() says more).
        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery('SELECT `shopuid`, `shopcomreg` FROM `#__cbx_shopdata` WHERE `id` = :id', ['id' => (int) ConfigboxStoreHelper::getStoreId()]);
        $store = $db->loadObject();
        if ($store && (trim((string) $store->shopuid) === '' || trim((string) $store->shopcomreg) === '')) {
            $propDefs['einvoice_store_warning'] = [
                'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
                'name' => 'einvoice_store_warning',
                'type' => 'note',
                'hideAdminLabel' => true,
                'noteText' => hsc(KText::_('SETTINGS_EINVOICE_STORE_MISSING', 'Your VAT ID and company register number are missing in Store Information. E-invoices need them.')),
                'noteStyle' => 'warning',
                'noteLinkUrl' => KLink::getRoute('index.php?option=com_configbox&controller=adminshopdata', false),
                'noteLinkText' => KText::_('SETTINGS_EINVOICE_STORE_MISSING_LINK', 'Add them'),
                'positionForm' => 676.8,
            ];
        }

        $propDefs['einvoicing_end'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'einvoicing_end',
            'type' => 'groupend',
            'positionForm' => 677,
        ];

        $propDefs['reviews_start'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'name' => 'reviews_start',
            'type' => 'groupstart',
            'title' => KText::_('Reviews'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 415,
        ];

        $propDefs['enable_reviews_products'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'name' => 'enable_reviews_products',
            'label' => KText::_('Reviews for Products'),
            'tooltip' => KText::_('Choose yes to to let customers review products. You can override this setting for selected products at the product edit screen.'),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 420,
        ];

        $propDefs['review_notification_email'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'name' => 'review_notification_email',
            'label' => KText::_('Review notification email address'),
            'tooltip' => KText::_('The system sends a notification to this email address when a new review was created.'),
            'default' => '',
            'type' => 'string',
            // Not required: a new store has it empty, and every save of the settings record (the setup assistant's
            // steps store through it) was refused for a reviews field nobody had asked for. Empty means the store's
            // sales address (ConfigboxModelReviews::notifyOnReview()).
            'required' => 0,
            'positionForm' => 425,
        ];

        $propDefs['reviews_end'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'name' => 'reviews_end',
            'type' => 'groupend',
            'positionForm' => 430,
        ];

        $propDefs['configuration_start'] = [
            'name' => 'configuration_start',
            'type' => 'groupstart',
            'title' => KText::_('Configurator'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 105,
        ];

        // Who may configure at all. A store-wide switch rather than a per-product one: a store that
        // sells to account holders does so for every product, and a per-product flag would be one
        // more thing to forget on a new product. Enforced in ConfigboxPermissionHelper::canUseConfigurator().
        $propDefs['configurator_requires_login'] = [
            'name' => 'configurator_requires_login',
            'label' => KText::_('Configurator for signed-in customers only'),
            'tooltip' => KText::_('Choose yes to let only signed-in customers use the configurator. A guest sees a note asking them to sign in instead of the configurator, and the configurator endpoints refuse a guest. Staff in the admin area are never affected.'),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 110,
        ];

        $propDefs['page_nav_show_tabs'] = [
            'name' => 'page_nav_show_tabs',
            'label' => KText::_('Show page navigation using tabs'),
            'tooltip' => KText::_('Choose yes to show page tabs above the page questions.'),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 115,
        ];

        $propDefs['page_nav_show_buttons'] = [
            'name' => 'page_nav_show_buttons',
            'label' => KText::_('Show page navigation with next and previous buttons'),
            'tooltip' => KText::_('Choose yes to show next and previous buttons below the page questions.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 120,
        ];

        $propDefs['page_nav_block_on_missing_selections'] = [
            'name' => 'page_nav_block_on_missing_selections',
            'label' => KText::_('Block continuing if selections are missing'),
            'tooltip' => KText::_('Choose yes to disable the next and finish button if there are required unselected questions on the configurator page. This setting can be overridden for each configuration page.'),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 125,
        ];

        $propDefs['page_nav_cart_button_last_page_only'] = [
            'name' => 'page_nav_cart_button_last_page_only',
            'label' => KText::_('FIELD_LABEL_PRODUCT_CART_BUTTON_LAST_PAGE_ONLY'),
            'tooltip' => KText::_('TOOLTIP_PRODUCT_CART_BUTTON_LAST_PAGE_ONLY'),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 130,
        ];

        $propDefs['show_conversion_table'] = [
            'platforms' => OnlyWhere::CBX_SETS_PRICES,
            'name' => 'show_conversion_table',
            'label' => KText::_('Display conversion table'),
            'tooltip' => KText::_('Choose yes to display a currency conversion table below the currency module.'),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 135,
        ];

        $propDefs['customers_may_switch_currency'] = [
            'name' => 'customers_may_switch_currency',
            'label' => KText::_('CURRENCY_MAY_SWITCH_LABEL', 'Customers may switch currency in the storefront'),
            'tooltip' => KText::_('CURRENCY_MAY_SWITCH_TOOLTIP', 'Yes: the currency switcher is shown, and a customer\'s choice there counts over their preferred currency until they sign in again. No: no switcher - a signed-in customer sees their preferred currency (their company\'s, else their own), everybody else the default currency. Quotes and orders keep the currency they were made in either way.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 137,
            'apiTitle' => 'Customers may switch currency',
            'apiDescription' => 'Whether the storefront offers the currency switcher. Off, a signed-in customer sees their preferred currency (company first, then account) and everybody else the default currency.',
        ];

        $propDefs['defaultprodimage'] =  [
            'readNullable' => true,
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'name' => 'defaultprodimage',
            'label' => KText::_('Default Product Image'),
            'type' => 'image',
            'appendSerial' => 1,
            'allowedExtensions' => ['jpg','jpeg','gif','tif','bmp','png'],
            'allowedMimeTypes' => ['image/pjpeg','image/jpg','image/jpeg','image/gif','image/tif','image/bmp','image/png'],
            'maxFileSizeKb' => '500',
            'filetype' => 'image',
            'dirBase' => KenedoPlatform::p()->getDirDataStore().'/public/default_images',
            'urlBase' => KenedoPlatform::p()->getUrlDataStore().'/public/default_images',
            'filename' => 'default_prod_image',
            'required' => 0,
            'tooltip' => KText::_('The product image to be displayed in lists when no specific image is uploaded.'),
            'positionForm' => 140,
        ];

        $propDefs['use_internal_question_names'] = [
            'name' => 'use_internal_question_names',
            'label' => KText::_('Show internal question names in backend.'),
            'type' => 'boolean',
            'default' => 0,
            'tooltip' => KText::_('Choose yes to show the internal question names in backend listings. Useful if you use duplicate question titles.'),
            'positionForm' => 145,
        ];

        $propDefs['use_internal_answer_names'] = [
            'name' => 'use_internal_answer_names',
            'label' => KText::_('Show internal answer names in backend.'),
            'apiDescription' => 'Whether the admin lists and the calculation editors show answers by their internal name instead of their title.',
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 150,
        ];

        $propDefs['weightunits'] = [
            'readNullable' => true,
            'name' => 'weightunits',
            'label' => KText::_('Weight Unit'),
            'apiDescription' => 'The unit every weight in the store is given in, e.g. kg or lb - product and answer weights, and the weights shipping rates are matched against.',
            'default' => 'kg',
            'type' => 'string',
            'required' => 0,
            'positionForm' => 155,
        ];

        $propDefs['dimensionunits'] = [
            'name' => 'dimensionunits', 'nullable' => false, 'dataType' => 'varchar(16)',
            'label' => KText::_('CBX_DIMENSION_UNIT', 'Length unit'),
            'tooltip' => KText::_('CBX_DIMENSION_UNIT_TOOLTIP', 'The unit of every product size in the store. Changing it does not convert sizes you already entered.'),
            'apiDescription' => 'The unit every size in the store is given in: mm, cm, m, in or ft.',
            'type' => 'dropdown',
            'choices' => ['mm' => 'mm', 'cm' => 'cm', 'm' => 'm', 'in' => 'in', 'ft' => 'ft'],
            'default' => 'cm',
            'positionForm' => 156,
        ];

        $propDefs['page_layout'] = [
            'name' => 'page_layout',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('PAGE_LAYOUT_LABEL', 'Configurator page layout'),
            'tooltip' => KText::_('PAGE_LAYOUT_SETTINGS_TOOLTIP', 'The layout of the configurator pages of every product that does not choose its own (product › Page layout): where the product picture, the configuration overview and the questions go, for desktop, tablet and phone.'),
            'type' => 'pagelayout',
            'allowStoreDefault' => false,
            'nullable' => true,
            'default' => '',
            'tooltipAsText' => true,
            'positionForm' => 157,
            'apiTitle' => 'Default configurator page layout',
            'apiDescription' => 'The configurator page layout of every product whose own `page_layout` is `{"preset":"default"}`: a preset by name, or `custom` with `desktop`, `tablet` and `phone` (see the product field). Empty means the `standard` preset - picture and overview left, questions right.',
        ];

        // What an answer's price says (ConfigboxAnswerSurchargeHelper). The overview, the price bar, the cart
        // and the documents keep the full prices either way.
        // Prices on the product page: the answers' prices and the price bar, a small group of their own
        // after the page layout editor (positions 157.5 to 159.9)
        $propDefs['configurator_prices_start'] = [
            'name' => 'configurator_prices_start',
            'type' => 'groupstart',
            'title' => KText::_('CONFIGURATOR_PRICES_GROUP', 'Prices on the product page'),
            'toggle' => false,
            'defaultState' => 'opened',
            'positionForm' => 157.5,
        ];

        $propDefs['answer_price_display'] = [
            'name' => 'answer_price_display', 'dataType' => 'varchar(16)',
            'label' => KText::_('ANSWER_PRICE_DISPLAY_LABEL', 'Answer prices'),
            'tooltip' => KText::_('ANSWER_PRICE_DISPLAY_TOOLTIP', 'Full price: each answer shows its own price. What it costs more or less: each answer shows the difference to the answer chosen now, such as + € 370.00, and the chosen answer says selected. The overview, the price bar, the cart and all documents always show the full prices.'),
            'type' => 'dropdown',
            'choices' => [
                'full' => KText::_('ANSWER_PRICE_DISPLAY_FULL', 'Full price'),
                'surcharge' => KText::_('ANSWER_PRICE_DISPLAY_SURCHARGE', 'What it costs more or less'),
            ],
            'default' => 'full',
            'positionForm' => 158,
            'apiTitle' => 'Answer prices',
            'apiDescription' => 'What the configurator shows as an answer\'s price. `full` (the default): its own price. `surcharge`: the difference to the answer chosen now ("+ € 370.00", "− € 330.00", "same price"; the chosen answer says "selected"). The overview, the price bar, the cart and all documents keep the full prices. Where a customer may not see prices, neither is shown.',
        ];

        // The price bar's three switches (views/configuratorpage/tmpl/pricebar.php): each adds or removes a
        // class or a part. Defaults: the look before they existed.
        $propDefs['pricebar_sticky'] = [
            'name' => 'pricebar_sticky', 'dataType' => 'varchar(1)',
            'label' => KText::_('PRICEBAR_STICKY_LABEL', 'Price bar stays at the bottom of the screen'),
            'tooltip' => KText::_('PRICEBAR_STICKY_TOOLTIP', 'On: the bar with the price and the buttons stays at the bottom of the screen while customers scroll. Off: it stands in the page after the questions.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 159,
            'apiTitle' => 'Price bar stays at the bottom of the screen',
            'apiDescription' => 'Whether the configurator\'s price bar is fixed to the bottom of the screen (true, the default) or stands in the page flow after the questions.',
        ];

        $propDefs['pricebar_second_line'] = [
            'name' => 'pricebar_second_line', 'dataType' => 'varchar(1)',
            'label' => KText::_('PRICEBAR_SECOND_AMOUNT_LABEL', 'Second amount in the price bar'),
            'tooltip' => KText::_('PRICEBAR_SECOND_AMOUNT_TOOLTIP', 'Where the price bar shows net prices: the gross amount beside them, as in net · € 3,879.40 incl. tax. Off: the net price alone. The word net or incl. tax and the delivery time are always shown. With prices shown incl. tax there is no second amount.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 159.1,
            'apiTitle' => 'Second amount in the price bar',
            'apiDescription' => 'Whether the price bar shows the gross amount beside a net price. The tax statement (net / incl. tax) and the delivery time are shown either way; with gross prices there is no second amount.',
        ];

        $propDefs['pricebar_summary_link'] = [
            'name' => 'pricebar_summary_link', 'dataType' => 'varchar(1)',
            'label' => KText::_('PRICEBAR_SUMMARY_LINK_LABEL', 'View selections link on phones'),
            'tooltip' => KText::_('PRICEBAR_SUMMARY_LINK_TOOLTIP', 'On phones the price bar has a link that scrolls to the list of the customer\'s selections.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 159.2,
            'apiTitle' => 'View selections link on phones',
            'apiDescription' => 'Whether the price bar shows the "View selections" link on phones. It is left out anyway where the page layout hides the overview on a phone.',
        ];

        $propDefs['configurator_prices_end'] = [
            'name' => 'configurator_prices_end',
            'type' => 'groupend',
            'positionForm' => 159.9,
        ];

        // Links to a configuration (ConfigboxConfigurationLinks), a small group of its own at the end of Configurator
        $propDefs['configuration_links_start'] = [
            'name' => 'configuration_links_start',
            'type' => 'groupstart',
            'title' => KText::_('CONFIGURATION_LINKS_GROUP', 'Links to a configuration'),
            'toggle' => false,
            'defaultState' => 'opened',
            'positionForm' => 286,
        ];

        $propDefs['configuration_link_in_url'] = [
            'name' => 'configuration_link_in_url', 'dataType' => 'varchar(1)',
            'label' => KText::_('CONFIGURATION_LINK_IN_URL_LABEL', 'Selections in the address bar'),
            'helpText' => KText::_('CONFIGURATION_LINK_IN_URL_HELP', 'The address in the browser follows the selections, so customers can bookmark or send it.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 286.1,
            'apiTitle' => 'Selections in the address bar',
            'apiDescription' => 'Whether the configurator page keeps the current selections in the browser\'s address, after the #, so that the address opens the same configuration.',
        ];

        $propDefs['configuration_link_button'] = [
            'name' => 'configuration_link_button', 'dataType' => 'varchar(1)',
            'label' => KText::_('CONFIGURATION_LINK_BUTTON_LABEL', '“Copy link” button'),
            'helpText' => KText::_('CONFIGURATION_LINK_BUTTON_HELP', 'Copies a long link that holds the selections itself. It never expires.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 286.2,
            'apiTitle' => 'Copy link button',
            'apiDescription' => 'Whether the configurator shows the button "Copy link", which copies a link that holds all selections and never expires.',
        ];

        $propDefs['configuration_short_links'] = [
            'name' => 'configuration_short_links', 'dataType' => 'varchar(1)',
            'label' => KText::_('CONFIGURATION_SHORT_LINKS_LABEL', '“Create short link” button'),
            'helpText' => KText::_('CONFIGURATION_SHORT_LINKS_HELP', 'Makes a short address for messages and printouts. It works for a limited time. Links that exist already keep working when you switch this off.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 286.3,
            'apiTitle' => 'Short link button',
            'apiDescription' => 'Whether customers and API clients can make short links to a configuration. Existing ones keep working until they expire.',
        ];

        $propDefs['configuration_short_link_days'] = [
            'name' => 'configuration_short_link_days',
            'label' => KText::_('CONFIGURATION_SHORT_LINK_DAYS_LABEL', 'Short links and uploaded files are kept for'),
            'helpText' => KText::_('CONFIGURATION_SHORT_LINK_DAYS_HELP', 'After that a short link opens the product without the selections, and a long link opens without the uploaded file. Links that exist already keep their date.'),
            'type' => 'number',
            'numberType' => 'integer',
            'min' => 1,
            'max' => 3650,
            'unit' => KText::_('COMMERCE2_UNIT_DAYS', 'days'),
            'style' => 'max-width: 8rem;',
            'default' => 28,
            'required' => 1,
            'positionForm' => 286.4,
            'apiTitle' => 'Short link validity in days',
            'apiDescription' => 'How many days a new short link to a configuration works, 1 to 3650 (28 until it is set). Uploaded files that only a link names are kept for the same time. Existing links keep their date.',
        ];

        $propDefs['configuration_links_end'] = [
            'name' => 'configuration_links_end',
            'type' => 'groupend',
            'positionForm' => 287,
        ];

        $propDefs['configuration_end'] = [
            'name' => 'configuration_end',
            'type' => 'groupend',
            'positionForm' => 290,
        ];

        $propDefs['storefront_start'] = [
            'name' => 'storefront_start',
            'type' => 'groupstart',
            'title' => KText::_('STOREFRONT_SETTINGS_GROUP', 'Storefront pages'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 291,
        ];

        $propDefs['storefront_color_scheme'] = [
            'name' => 'storefront_color_scheme',
            'label' => KText::_('STOREFRONT_SCHEME_LABEL', 'Colour scheme of the storefront'),
            'tooltip' => KText::_('STOREFRONT_SCHEME_TOOLTIP', 'The colours of the configurator, product lists, product pages, cart, checkout and order page. Same as the website follows the light or dark mode your website sets, and is light where it sets none. Light and Dark always stay that way, whatever the website does. Same as the visitor\'s device follows the visitor\'s own setting, unless the website sets a mode itself.'),
            'type' => 'dropdown',
            'choices' => [
                ConfigboxStorefrontSchemeHelper::HOST => KText::_('STOREFRONT_SCHEME_HOST', 'Same as the website'),
                ConfigboxStorefrontSchemeHelper::LIGHT => KText::_('STOREFRONT_SCHEME_LIGHT', 'Light'),
                ConfigboxStorefrontSchemeHelper::DARK => KText::_('STOREFRONT_SCHEME_DARK', 'Dark'),
                ConfigboxStorefrontSchemeHelper::DEVICE => KText::_('STOREFRONT_SCHEME_DEVICE', 'Same as the visitor\'s device'),
            ],
            'default' => ConfigboxStorefrontSchemeHelper::HOST,
            'positionForm' => 292,
            'apiTitle' => 'Colour scheme of the storefront',
            'apiDescription' => 'The colour scheme of the storefront pages (configurator, product list, product page, cart, checkout, order page). `host` follows the website\'s `data-bs-theme` and is light without one; `light` and `dark` win over the website; `device` follows the visitor\'s system setting unless the website sets `data-bs-theme`.',
        ];

        $propDefs['product_list_page_size'] = [
            'name' => 'product_list_page_size',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('PRODUCT_LIST_PAGE_SIZE_LABEL', 'Products per page in product lists'),
            'tooltip' => KText::_('PRODUCT_LIST_PAGE_SIZE_TOOLTIP', 'How many products a product list shows at first, and how many more each Show more adds. From 4 to 96. A multiple of 12 fills the rows on every screen size.'),
            'type' => 'number', 'numberType' => 'integer',
            'min' => ConfigboxModelProductList::PAGE_SIZE_MIN,
            'max' => ConfigboxModelProductList::PAGE_SIZE_MAX,
            'default' => ConfigboxModelProductList::PAGE_SIZE_DEFAULT,
            'required' => 1,
            'positionForm' => 293,
            'apiTitle' => 'Products per page in product lists',
            'apiDescription' => 'How many product cards a product list page shows at first, and how many each "Show more" adds (4 to 96).',
        ];

        // The sort choices a product list offers besides its own order ("Recommended", always there), and
        // the order of its category chips (views/productlist).
        $propDefs['product_list_sort_price'] = [
            'name' => 'product_list_sort_price', 'dataType' => 'varchar(1)',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('PRODUCT_LIST_SORT_PRICE_LABEL', 'Customers can sort by price'),
            'tooltip' => KText::_('PRODUCT_LIST_SORT_PRICE_TOOLTIP', 'Offers Price, low to high in the sort field of the product lists. Recommended, the list\'s own order, is always offered. With no sort choice besides it, the sort field is left out.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 293.1,
            'apiTitle' => 'Customers can sort by price',
            'apiDescription' => 'Whether the product lists offer "Price, low to high" as a sort choice. "Recommended" (the list\'s own order) is always offered; with no other choice the sort field is left out.',
        ];

        $propDefs['product_list_sort_name'] = [
            'name' => 'product_list_sort_name', 'dataType' => 'varchar(1)',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('PRODUCT_LIST_SORT_NAME_LABEL', 'Customers can sort by name'),
            'tooltip' => KText::_('PRODUCT_LIST_SORT_NAME_TOOLTIP', 'Offers Name in the sort field of the product lists.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 293.2,
            'apiTitle' => 'Customers can sort by name',
            'apiDescription' => 'Whether the product lists offer "Name" as a sort choice.',
        ];

        $propDefs['product_list_chip_order'] = [
            'name' => 'product_list_chip_order', 'dataType' => 'varchar(16)',
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'label' => KText::_('PRODUCT_LIST_CHIP_ORDER_LABEL', 'Order of the category chips'),
            'tooltip' => KText::_('PRODUCT_LIST_CHIP_ORDER_TOOLTIP', 'The chips above a product list that lead to the other lists. By name: alphabetically. As in the lists: in the order you give the lists under Product lists.'),
            'type' => 'dropdown',
            'choices' => [
                'name' => KText::_('PRODUCT_LIST_CHIP_ORDER_NAME', 'By name'),
                'ordering' => KText::_('PRODUCT_LIST_CHIP_ORDER_ORDERING', 'As in the lists'),
            ],
            'default' => 'name',
            'positionForm' => 293.3,
            'apiTitle' => 'Order of the category chips',
            'apiDescription' => 'The order of a product list\'s category chips. `name` (the default): alphabetical. `ordering`: the product lists\' own order (the lists\' `ordering` field).',
        ];

        $propDefs['storefront_end'] = [
            'name' => 'storefront_end',
            'type' => 'groupend',
            'positionForm' => 294,
        ];

        // Watch out - for M2 the entire group is hidden (by CSS style in assets/css/hosts/magento2-admin.css)
        $propDefs['price_module_start'] = [
            'name' => 'price_module_start',
            'type' => 'groupstart',
            'toggle' => true,
            'defaultState' => 'closed',
            'title' => KText::_('Selection overview on configurator pages'),
            'positionForm' => 160,
        ];

        $propDefs['pm_show_regular_first'] = [
            'name' => 'pm_show_regular_first',
            'label' => KText::_('Overview to show first'),
            'type' => 'dropdown',
            'choices' => [1 => KText::_('Regular Prices'), 0 => KText::_('Recurring Prices')],
            'default' => 1,
            'tooltip' => KText::_('The order in which to show the 2 overviews.'),
            'positionForm' => 165,
        ];

        $propDefs['pm_show_delivery_options'] = [
            'readNullable' => true,
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'name' => 'pm_show_delivery_options',
            'label' => KText::_('Show delivery option'),
            'apiDescription' => 'Whether the price overview on the configurator page shows the delivery (shipping) line. The store default; a product can decide otherwise.',
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 170,
        ];

        $propDefs['pm_show_payment_options'] = [
            'readNullable' => true,
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'name' => 'pm_show_payment_options',
            'label' => KText::_('Show payment option'),
            'apiDescription' => 'Whether the price overview shows the payment line. The store default; a product can decide otherwise.',
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 175,
        ];

        $propDefs['pm_show_net_in_b2c'] = [
            'name' => 'pm_show_net_in_b2c',
            'label' => KText::_('Show net in B2C mode'),
            'apiDescription' => 'Whether the price overview shows net amounts as well in a store that shows gross prices (B2C mode). The store default; a product can decide otherwise.',
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 180,
        ];

        $propDefs['pm_price_module_start_regular'] = [
            'name' => 'price_module_start_regular',
            'type' => 'groupstart',
            'title' => KText::_('Regular Prices'),
            'toggle' => false,
            'defaultState' => 'opened',
            'positionForm' => 185,
        ];

        $propDefs['pm_regular_show_overview'] = [
            'name' => 'pm_regular_show_overview',
            'label' => KText::_('Show overview'),
            'apiDescription' => 'Whether the configurator page shows the price overview of the one-off (regular) prices at all. The store default; a product can decide otherwise.',
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 190,
        ];

        $propDefs['pm_regular_show_prices'] = [
            'name' => 'pm_regular_show_prices',
            'label' => KText::_('Show Prices'),
            'apiDescription' => 'Whether customers see the one-off (regular) prices of the product: on the product and configurator pages, in the cart, in the assistant and in the storefront API. Off: none of them names a figure and the cart has no total; the product can then be quoted, not ordered. The store default; a product can decide otherwise.',
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 195,
        ];

        $propDefs['pm_regular_show_categories'] = [
            'name' => 'pm_regular_show_categories',
            'label' => KText::_('Show Configurator Pages'),
            'apiDescription' => 'Whether the overview of the one-off (regular) prices groups its lines by configurator page. The store default; a product can decide otherwise.',
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 200,
        ];

        $propDefs['pm_regular_show_questions'] = [
            'name' => 'pm_regular_show_questions',
            'label' => KText::_('Show questions'),
            'apiDescription' => 'Whether the overview of the one-off (regular) prices names the question of each selection. The store default; a product can decide otherwise.',
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 205,
        ];

        $propDefs['pm_regular_show_questionprices'] = [
            'name' => 'pm_regular_show_questionprices',
            'label' => KText::_('Show question prices'),
            'apiDescription' => 'Whether customers see what each question and answer adds to the one-off (regular) price, and each configurator page\'s subtotal of it: in the overview, on the answers, in the cart and in the storefront API. Off: the product\'s price and total stay. The store default; a product can decide otherwise.',
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 210,
        ];

        $propDefs['pm_regular_expand_categories'] = [
            'name' => 'pm_regular_expand_categories',
            'label' => KText::_('Expand Configurator Pages'),
            'apiDescription' => 'Whether the page groups in the overview of the one-off (regular) prices start opened. The store default; a product can decide otherwise.',
            'type' => 'dropdown',
            'choices' => [1 => KText::_('All'), 0 => KText::_('No Page'), 2 => KText::_('Active page only')],
            'default' => 2,
            'positionForm' => 215,
        ];

        $propDefs['pm_regular_show_taxes'] = [
            'name' => 'pm_regular_show_taxes',
            'label' => KText::_('Show taxes'),
            'apiDescription' => 'Whether the overview of the one-off (regular) prices shows the tax lines. The store default; a product can decide otherwise.',
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 220,
        ];

        $propDefs['pm_price_module_end_regular'] = [
            'name' => 'price_module_end_regular',
            'type' => 'groupend',
            'positionForm' => 230,
        ];

        $propDefs['pm_price_module_start_recurring'] = [
            'name' => 'price_module_start_recurring',
            'type' => 'groupstart',
            'title' => KText::_('Recurring Prices'),
            'positionForm' => 235,
        ];

        $propDefs['pm_recurring_show_overview'] = [
            'name' => 'pm_recurring_show_overview',
            'label' => KText::_('Show overview'),
            'apiDescription' => 'Whether the configurator page shows the price overview of the recurring prices at all. The store default; a product can decide otherwise.',
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 240,
        ];

        $propDefs['pm_recurring_show_prices'] = [
            'name' => 'pm_recurring_show_prices',
            'label' => KText::_('Show Prices'),
            'apiDescription' => 'Whether customers see the recurring prices of the product: on the product and configurator pages, in the cart, in the assistant and in the storefront API. Off: none of them names a figure. The store default; a product can decide otherwise.',
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 245,
        ];

        $propDefs['pm_recurring_show_categories'] = [
            'name' => 'pm_recurring_show_categories',
            'label' => KText::_('Show Configurator Pages'),
            'apiDescription' => 'Whether the overview of the recurring prices groups its lines by configurator page. The store default; a product can decide otherwise.',
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 250,
        ];

        $propDefs['pm_recurring_show_questions'] = [
            'name' => 'pm_recurring_show_questions',
            'label' => KText::_('Show questions'),
            'apiDescription' => 'Whether the overview of the recurring prices names the question of each selection. The store default; a product can decide otherwise.',
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 255,
        ];

        $propDefs['pm_recurring_show_questionprices'] = [
            'name' => 'pm_recurring_show_questionprices',
            'label' => KText::_('Show question prices'),
            'apiDescription' => 'Whether customers see what each question and answer adds to the recurring price, and each configurator page\'s subtotal of it: in the overview, on the answers, in the cart and in the storefront API. Off: the product\'s price and total stay. The store default; a product can decide otherwise.',
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 260,
        ];

        $propDefs['pm_recurring_expand_categories'] = [
            'name' => 'pm_recurring_expand_categories',
            'label' => KText::_('Expand Configurator Pages'),
            'apiDescription' => 'Whether the page groups in the overview of the recurring prices start opened. The store default; a product can decide otherwise.',
            'type' => 'dropdown',
            'choices' => [1 => KText::_('All'), 0 => KText::_('No Page'), 2 => KText::_('Active page only')],
            'default' => 2,
            'positionForm' => 265,
        ];

        $propDefs['pm_recurring_show_taxes'] = [
            'name' => 'pm_recurring_show_taxes',
            'label' => KText::_('Show taxes'),
            'apiDescription' => 'Whether the overview of the recurring prices shows the tax lines. The store default; a product can decide otherwise.',
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 270,
        ];

        $propDefs['price_module_end_recurring'] = [
            'name' => 'price_module_end_recurring',
            'type' => 'groupend',
            'positionForm' => 280,
        ];

        $propDefs['price_module_end'] = [
            'name' => 'price_module_end',
            'type' => 'groupend',
            'positionForm' => 285,
        ];

        // Who makes the image of products with the visualization type "Generated image" - every platform has these
        $propDefs['visualization_start'] = [
            'name' => 'visualization_start',
            'type' => 'groupstart',
            'toggle' => true,
            'defaultState' => 'closed',
            'title' => KText::_('VISUALIZATION_SETTINGS_GROUP', 'Generated product images'),
            'notes' => hsc(KText::_('VISUALIZATION_SETTINGS_NOTE', 'For products whose visualization is a generated image: a program gets the customer\'s selections and sends back the matching image or 3D model. These settings are for all products; a product can have its own.')),
            'positionForm' => 431,
        ];

        $propDefs += ConfigboxVisualizationRendererRegistry::getPropertyDefinitions(432, 0.01, false);

        $propDefs['visualization_end'] = [
            'name' => 'visualization_end',
            'type' => 'groupend',
            'positionForm' => 434,
        ];

        $propDefs['geolocation_start'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'geolocation_start',
            'type' => 'groupstart',
            'toggle' => true,
            'defaultState' => 'closed',
            'title' => KText::_('IP Geolocation tracking'),
            'notes' => KText::_('Enable IP Geolocation tracking to auto-determine the customer\'s country, state and zip code by IP address.'),
            'positionForm' => 1400,
        ];

        $propDefs['enable_geolocation'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'enable_geolocation',
            'label' => KText::_('Enable IP Geolocation tracking'),
            'apiDescription' => 'Whether a new visitor\'s city, postal code and country are preset from their IP address (through the service in `geolocation_type`), so taxes and delivery can be estimated before they enter an address.',
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 1405,
        ];

        // The order matters: the settings property reads the service chosen before it.
        $propDefs['geolocation_type'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'geolocation_type', 'dataType' => 'varchar(32)',
            'label' => KText::_('SETTINGS_GEOLOCATION_SERVICE', 'Geolocation service'),
            'type' => 'dropdown',
            'choices' => ConfigboxGeolocationProviderRegistry::getChoices(),
            'searchable' => (count(ConfigboxGeolocationProviderRegistry::getChoices()) > 10),
            // A store adds its own (geolocation_providers/<key>.php): not a closed set in the committed schemas
            'choicesAreSiteData' => true,
            'default' => ConfigboxGeolocation::DEFAULT_PROVIDER,
            'tooltip' => KText::_('SETTINGS_GEOLOCATION_SERVICE_HINT', 'Who says where a visitor is. The database file and Cloudflare tell nobody about your visitors; the web services get each visitor\'s IP address.'),
            'positionForm' => 1410,
            'apiTitle' => 'Geolocation service',
            'apiDescription' => 'Which service locates a visitor by IP address: `maxmind_geoip2_db` (database file on the server), `maxmind_geoip2_web`, `ipinfo`, `ip2location`, `cloudflare` (the headers Cloudflare adds) or the key of a provider this store added in its customization folder. Its settings are written as fields `gsetting_<service>_<setting>`.',
        ];

        $propDefs['maxmind_database'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'maxmind_database',
            'label' => KText::_('SETTINGS_MAXMIND_DATABASE', 'Database file'),
            'type' => 'geolocationdatabase',
            'positionForm' => 1410.5,
        ];

        // The chosen service's settings as real form rows; `geolocation_settings` is the blob's one writer. Each
        // service's rows sit in a group of their own (addScreenLayout()), so hiding them empties none.
        $position = 1411;
        foreach (ConfigboxGeolocationProviderRegistry::getProviders() as $providerKey => $provider) {
            $offset = 0.01;
            foreach ($provider->getConfigFields() as $field) {
                $showWhen = [];
                foreach (isset($field['showWhen']) ? (array) $field['showWhen'] : [] as $name => $values) {
                    $showWhen['gsetting_'.$providerKey.'_'.$name] = (array) $values;
                }
                $propDefs['gsetting_'.$providerKey.'_'.$field['name']] = [
                    'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
                    'name' => 'gsetting_'.$providerKey.'_'.$field['name'],
                    'type' => 'providersetting',
                    'settingsRegistry' => 'geolocation',
                    'label' => $field['label'] ?? '',
                    'hideAdminLabel' => (($field['label'] ?? '') === '') ? 1 : 0,
                    'required' => !empty($field['required']) ? 1 : 0,
                    'tooltip' => $field['tooltip'] ?? null,
                    'settingType' => $field['type'],
                    'settingName' => $field['name'],
                    'providerKey' => $providerKey,
                    'choices' => $field['choices'] ?? [],
                    'default' => $field['default'] ?? '',
                    'helpText' => $field['helpText'] ?? '',
                    'appliesWhen' => $showWhen,
                    'positionForm' => $position + $offset,
                ];
                $offset += 0.001;
            }
            $position += 0.1;
        }

        $propDefs['geolocation_settings'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'geolocation_settings', 'nullable' => true, 'dataType' => 'mediumtext',
            'label' => KText::_('SETTINGS_GEOLOCATION_SETTINGS', 'Settings of the geolocation service'),
            'type' => 'geolocationsettings',
            'settingsRegistry' => 'geolocation',
            'positionForm' => 1415,
            // Holds the services' keys. Accepted on writes, never returned by any API read.
            'apiSensitive' => true,
            'apiTitle' => 'Geolocation service settings',
            'apiDescription' => 'The settings of the geolocation services. Write-only: post them as `gsetting_<service>_<setting>` instead of this.',
        ];

        $propDefs['maxmind_user_id'] = [
            'readNullable' => true,
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'maxmind_user_id',
            'label' => KText::_('SETTINGS_MAXMIND_ACCOUNT_ID', 'MaxMind account ID'),
            'tooltip' => KText::_('SETTINGS_MAXMIND_ACCOUNT_ID_HINT', 'The number at the top of Account Information in your MaxMind account. For the web service and for Download from MaxMind; uploading a file needs none.'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 1417,
            'apiTitle' => 'MaxMind account ID',
            'apiDescription' => 'The MaxMind account ID (formerly user ID), used with the licence key by the MaxMind web service and the database download.',
        ];

        $propDefs['maxmind_license_key'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'maxmind_license_key',
            'label' => KText::_('SETTINGS_MAXMIND_LICENCE_KEY', 'MaxMind licence key'),
            'tooltip' => KText::_('SETTINGS_MAXMIND_LICENCE_KEY_HINT', 'Make one in your MaxMind account under Manage License Keys. MaxMind shows it only once.'),
            'type' => 'secret',
            'encrypted' => true,
            'required' => 0,
            'apiSensitive' => true,
            'apiTitle' => 'MaxMind licence key',
            'apiDescription' => 'The licence key of the MaxMind account, for the MaxMind web service and the database download. Accepted on writes, never returned; stored encrypted; empty on an update keeps the stored one.',
            'positionForm' => 1418,
        ];

        $propDefs['geolocation_test'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'geolocation_test',
            'label' => KText::_('SETTINGS_GEOLOCATION_TEST', 'Try it'),
            'type' => 'geolocationtest',
            'positionForm' => 1421,
        ];

        $propDefs['geolocation_end'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'geolocation_end',
            'type' => 'groupend',
            'positionForm' => 1425,
        ];

        $propDefs['sep3'] = [
            'name' => 'sep3',
            'type' => 'groupstart',
            'title' => KText::_('SETTINGS_GROUP_LICENCE_KEY', 'Licence key'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 1440,
        ];

        $propDefs['product_key'] = [
            'readNullable' => true,
            'name' => 'product_key',
            'label' => KText::_('SETTINGS_GROUP_LICENCE_KEY', 'Licence key'),
            'apiTitle' => 'Licence key',
            'apiDescription' => 'The ConfigBox licence key of this store. Accepted on writes, never returned; empty on an update keeps the stored one.',
            'type' => 'secret',
            'required' => 0,
            'apiSensitive' => true,
            'positionForm' => 1445,
        ];

        $propDefs['license_manager_satellites'] = [
            'readNullable' => true,
            'name' => 'license_manager_satellites',
            'label' => KText::_('License Manager Satellites'),
            'apiDescription' => 'Part of the licence check. Leave as shipped.',
            'type' => 'string',
            'required' => 1,
            'invisible' => true,
            'default' => 'licenses.configbox.at',
            'positionForm' => 1450,
        ];

        $propDefs['sep4'] = [
            'name' => 'sep4',
            'type' => 'groupend',
            'positionForm' => 1455,
        ];

        $propDefs['custom_fields_start'] = [
            'name' => 'custom_fields_start',
            'type' => 'groupstart',
            'title' => KText::_('Custom Fields'),
            'notes' => KText::_('Here you can define labels for your custom fields for better identification.'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 295,
        ];

        $propDefs['label_product_custom_1'] = [
            'readNullable' => true,
            'name' => 'label_product_custom_1',
            'label' => KText::sprintf('Label for product custom field %s', 1),
            'apiDescription' => 'The name of the product custom field 1 (`product_custom_1`) in the product form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 300,
        ];

        $propDefs['label_product_custom_2'] = [
            'readNullable' => true,
            'name' => 'label_product_custom_2',
            'label' => KText::sprintf('Label for product custom field %s', 2),
            'apiDescription' => 'The name of the product custom field 2 (`product_custom_2`) in the product form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 305,
        ];

        $propDefs['label_product_custom_3'] = [
            'readNullable' => true,
            'name' => 'label_product_custom_3',
            'label' => KText::sprintf('Label for product custom field %s', 3),
            'apiDescription' => 'The name of the product custom field 3 (`product_custom_3`) in the product form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 310,
        ];

        $propDefs['label_product_custom_4'] = [
            'readNullable' => true,
            'name' => 'label_product_custom_4',
            'label' => KText::sprintf('Label for product custom field %s', 4),
            'apiDescription' => 'The name of the product custom field 4 (`product_custom_4`) in the product form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 315,
        ];

        $propDefs['label_product_custom_5'] = [
            'readNullable' => true,
            'name' => 'label_product_custom_5',
            'label' => KText::sprintf('Label for product custom field %s', 5),
            'apiDescription' => 'The name of the product custom field 5 (`product_custom_5`) in the product form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 320,
        ];

        $propDefs['label_product_custom_6'] = [
            'readNullable' => true,
            'name' => 'label_product_custom_6',
            'label' => KText::sprintf('Label for product custom field %s', 6),
            'apiDescription' => 'The name of the product custom field 6 (`product_custom_6`) in the product form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 325,
        ];

        $propDefs['label_question_custom_1'] = [
            'readNullable' => true,
            'name' => 'label_question_custom_1',
            'label' => KText::sprintf('Label for question custom field %s', 1),
            'apiDescription' => 'The name of the question custom field 1 (`question_custom_1`) in the question form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 330,
        ];

        $propDefs['label_question_custom_2'] = [
            'readNullable' => true,
            'name' => 'label_question_custom_2',
            'label' => KText::sprintf('Label for question custom field %s', 2),
            'apiDescription' => 'The name of the question custom field 2 (`question_custom_2`) in the question form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 335,
        ];

        $propDefs['label_question_custom_3'] = [
            'readNullable' => true,
            'name' => 'label_question_custom_3',
            'label' => KText::sprintf('Label for question custom field %s', 3),
            'apiDescription' => 'The name of the question custom field 3 (`question_custom_3`) in the question form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 340,
        ];

        $propDefs['label_question_custom_4'] = [
            'readNullable' => true,
            'name' => 'label_question_custom_4',
            'label' => KText::sprintf('Label for question custom field %s', 4),
            'apiDescription' => 'The name of the question custom field 4 (`question_custom_4`) in the question form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 345,
        ];

        $propDefs['label_question_custom_translatable_1'] = [
            'readNullable' => true,
            'name' => 'label_question_custom_translatable_1',
            'label' => KText::sprintf('Label for question custom field %s', 5),
            'apiDescription' => 'The name of the translatable question custom field 1 (`question_custom_translatable_1`) in the question form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 350,
        ];

        $propDefs['label_question_custom_translatable_2'] = [
            'readNullable' => true,
            'name' => 'label_question_custom_translatable_2',
            'label' => KText::sprintf('Label for question custom field %s', 6),
            'apiDescription' => 'The name of the translatable question custom field 2 (`question_custom_translatable_2`) in the question form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 355,
        ];

        $propDefs['label_assignment_custom_1'] = [
            'readNullable' => true,
            'name' => 'label_assignment_custom_1',
            'label' => KText::sprintf('Label for Answer Custom Field %s', 1),
            'apiDescription' => 'The name of the answer custom field 1 (`assignment_custom_1`, kept per question an answer is used in) in the answer form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 360,
        ];

        $propDefs['label_assignment_custom_2'] = [
            'readNullable' => true,
            'name' => 'label_assignment_custom_2',
            'label' => KText::sprintf('Label for Answer Custom Field %s', 2),
            'apiDescription' => 'The name of the answer custom field 2 (`assignment_custom_2`, kept per question an answer is used in) in the answer form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 365,
        ];

        $propDefs['label_assignment_custom_3'] = [
            'readNullable' => true,
            'name' => 'label_assignment_custom_3',
            'label' => KText::sprintf('Label for Answer Custom Field %s', 3),
            'apiDescription' => 'The name of the answer custom field 3 (`assignment_custom_3`, kept per question an answer is used in) in the answer form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 370,
        ];

        $propDefs['label_assignment_custom_4'] = [
            'readNullable' => true,
            'name' => 'label_assignment_custom_4',
            'label' => KText::sprintf('Label for Answer Custom Field %s', 4),
            'apiDescription' => 'The name of the answer custom field 4 (`assignment_custom_4`, kept per question an answer is used in) in the answer form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 375,
        ];

        $propDefs['label_option_custom_1'] = [
            'readNullable' => true,
            'name' => 'label_option_custom_1',
            'label' => KText::sprintf('Label for global answer custom field %s', 1),
            'apiDescription' => 'The name of the global answer custom field 1 (`option_custom_1`, one value for the answer wherever it is used) in the answer form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 380,
        ];

        $propDefs['label_option_custom_2'] = [
            'readNullable' => true,
            'name' => 'label_option_custom_2',
            'label' => KText::sprintf('Label for global answer custom field %s', 2),
            'apiDescription' => 'The name of the global answer custom field 2 (`option_custom_2`, one value for the answer wherever it is used) in the answer form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 385,
        ];

        $propDefs['label_option_custom_3'] = [
            'readNullable' => true,
            'name' => 'label_option_custom_3',
            'label' => KText::sprintf('Label for global answer custom field %s', 3),
            'apiDescription' => 'The name of the global answer custom field 3 (`option_custom_3`, one value for the answer wherever it is used) in the answer form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 390,
        ];

        $propDefs['label_option_custom_4'] = [
            'readNullable' => true,
            'name' => 'label_option_custom_4',
            'label' => KText::sprintf('Label for global answer custom field %s', 4),
            'apiDescription' => 'The name of the global answer custom field 4 (`option_custom_4`, one value for the answer wherever it is used) in the answer form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 395,
        ];

        $propDefs['label_option_custom_5'] = [
            'readNullable' => true,
            'name' => 'label_option_custom_5',
            'label' => KText::sprintf('Label for global answer custom field %s', 5),
            'apiDescription' => 'The name of the global answer custom field 5 (`option_custom_5`, one value for the answer wherever it is used) in the answer form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 400,
        ];

        $propDefs['label_option_custom_6'] = [
            'readNullable' => true,
            'name' => 'label_option_custom_6',
            'label' => KText::sprintf('Label for global answer custom field %s', 6),
            'apiDescription' => 'The name of the global answer custom field 6 (`option_custom_6`, one value for the answer wherever it is used) in the answer form. Empty keeps the field under its generic name.',
            'default' => '',
            'type' => 'string',
            'positionForm' => 405,
        ];

        $propDefs['custom_fields_end'] = [
            'name' => 'custom_fields_end',
            'type' => 'groupend',
            'positionForm' => 410,
        ];

        // Watch out - for M2 the entire group is hidden (by CSS style in assets/css/hosts/magento2-admin.css)
        $propDefs['maintenance_start'] = [
            'name' => 'maintenance_start',
            'type' => 'groupstart',
            'title' => KText::_('Maintenance'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 1460,
        ];

        $propDefs['usertime'] = [
            'readNullable' => true,
            'name' => 'usertime',
            'label' => KText::_('User Lifetime'),
            'type' => 'string',
            'unit' => KText::_('Hours'),
            'tooltip' => KText::_('Time for unregistered users without orders before deletion'),
            'required' => 1,
            'default' => 24,
            'positionForm' => 1465,
        ];

        $propDefs['unorderedtime'] = [
            'readNullable' => true,
            'name' => 'unorderedtime',
            'label' => KText::_('Unordered Orders Lifetime'),
            'type' => 'string',
            'unit' => KText::_('Hours'),
            'tooltip' => KText::_('Time for unordered orders before deletion'),
            'required' => 1,
            'default' => 24,
            'positionForm' => 1470,
        ];

        $propDefs['intervals'] = [
            'readNullable' => true,
            'name' => 'intervals',
            'label' => KText::_('Maintenance Intervals'),
            'type' => 'string',
            'unit' => KText::_('Hours'),
            'tooltip' => KText::_('Intervals to run the maintenance scripts'),
            'required' => 1,
            'default' => 24,
            'positionForm' => 1475,
        ];

        $propDefs['labelexpiry'] = [
            'readNullable' => true,
            'name' => 'labelexpiry',
            'label' => KText::_('Old Alias Lifetime'),
            'type' => 'string',
            'unit' => KText::_('Days'),
            'tooltip' => KText::_('How long old aliases should be remembered. Recommended time is the interval of search engine indexings. If you are not sure, use 21 days.'),
            'default' => 28,
            'required' => 1,
            'positionForm' => 1480,
        ];

        $propDefs['maintenance_end'] = [
            'name' => 'maintenance_end',
            'type' => 'groupend',
            'positionForm' => 1485,
        ];

        // Materials lists (BOM). Its own group in the free range between Maintenance and Connectors.
        $propDefs['materials_start'] = [
            'name' => 'materials_start',
            'type' => 'groupstart',
            'title' => KText::_('Materials lists'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 435,
        ];

        $propDefs['bom_email_status'] = [
            'name' => 'bom_email_status', 'nullable' => false, 'dataType' => 'int',
            'label' => KText::_('Send the materials list to the shop manager at this order status'),
            'tooltip' => KText::_('The purchasing list, every line per position and the cut list are attached as CSV files to the shop manager notification of this status. Never means no attachment. Only orders of products whose list is ready carry materials.'),
            'type' => 'pseudojoin',
            'isPseudoJoin' => true,
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('Never'),
            'modelClass' => 'ConfigboxModelOrderrecord',
            'modelMethod' => 'getOrderStatuses',
            'default' => 0,
            'required' => 0,
            'positionForm' => 440,
            'apiTitle' => 'Materials list email status',
            'apiDescription' => 'The order status at which the shop manager notification carries the materials list as CSV attachments; 0 for never.',
        ];

        $propDefs['bom_push_status'] = [
            'name' => 'bom_push_status', 'nullable' => false, 'dataType' => 'int',
            'label' => KText::_('Hand the materials list to the ERP at this order status'),
            'tooltip' => KText::_('At this status the frozen materials of the order are pushed to every active part source that can take orders - a REST source with a push URL. Never means the hand-over button on the order is the only way. Each push is recorded on the order.'),
            'type' => 'pseudojoin',
            'isPseudoJoin' => true,
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('Never'),
            'modelClass' => 'ConfigboxModelOrderrecord',
            'modelMethod' => 'getOrderStatuses',
            'default' => 0,
            'required' => 0,
            'positionForm' => 445,
            'apiTitle' => 'Materials push status',
            'apiDescription' => 'The order status at which the frozen materials list is pushed to every part source that can take orders; 0 for manual pushes only.',
        ];

        $propDefs['materials_end'] = [
            'name' => 'materials_end',
            'type' => 'groupend',
            'positionForm' => 450,
        ];

        $propDefs['connectors_start'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'connectors_start',
            'type' => 'groupstart',
            'title' => KText::_('Connectors'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 1340,
        ];

        $propDefs['connectors'] =  [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'connectors',
            'label' => KText::_('Connectors'),
            'hideAdminLabel' => true,
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdminconnectors',
            'viewFilters' => [],
            'foreignKeyField' => '',
            'parentKeyField' => '',
            'positionForm' => 1345,
        ];

        $propDefs['connectors_end'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'connectors_end',
            'type' => 'groupend',
            'positionForm' => 1350,
        ];

        $propDefs['structureddata_start'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'name' => 'structureddata_start',
            'type' => 'groupstart',
            'toggle' => true,
            'defaultState' => 'closed',
            'title' => KText::_('SD_TITLE'),
            'notes' => KText::_('SD_TITLE_NOTES'),
            'positionForm' => 1355,
        ];

        $propDefs['structureddata'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'name' => 'structureddata',
            'label' => KText::_('SD_USE'),
            'tooltip' => KText::_('SD_USE_TOOLTIP'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 1360,
        ];

        $propDefs['structureddata_in'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'name' => 'structureddata_in',
            'label' => KText::_('SD_USE_IN'),
            'tooltip' => KText::_('SD_USE_IN_TOOLTIP'),
            'type' => 'dropdown',
            'choices' => [
                'configurator' => KText::_('SD_USE_IN_OPTION_CONFIGURATOR'),
                'product' => KText::_('SD_USE_IN_OPTION_PRODUCT'),
            ],
            'default' => 'configurator',
            'appliesWhen' => [
                'structureddata' => [1],
            ],
            'positionForm' => 1365,
        ];

        $propDefs['structureddata_end'] = [
            'platforms' => OnlyWhere::CBX_SHOWS_PRODUCTS,
            'name' => 'structureddata_end',
            'type' => 'groupend',
            'positionForm' => 1395,
        ];

        // ---------------------------------------------------------------------------------------
        // CONVERSION TRACKING (1396-1399, section `connections`). Stored in #__cbx_config_tracking
        // (storeExternally). @see ConfigboxTracking
        // ---------------------------------------------------------------------------------------

        $trackingExternal = [
            'storeExternally' => 1,
            'foreignTableName' => '#__cbx_config_tracking',
            'foreignTableAlias' => 'config_tracking',
            'foreignTableKey' => 'config_id',
        ];

        $propDefs['tracking_start'] = [
            'name' => 'tracking_start',
            'type' => 'groupstart',
            'title' => KText::_('TRACKING_SETTINGS_GROUP', 'Conversion tracking'),
            'notes' => hsc(KText::_('TRACKING_SETTINGS_NOTES', 'What visitors do in your store - from looking at a product to paying - as signals for Google Tag Manager, Google Analytics 4 and your advertising accounts.')),
            'showNotes' => true,
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 1396,
        ];

        $propDefs['tracking_enabled'] = array_merge($trackingExternal, [
            'name' => 'tracking_enabled',
            'label' => KText::_('TRACKING_ENABLED_LABEL', 'Track conversions'),
            'tooltip' => KText::_('TRACKING_ENABLED_TOOLTIP', 'Sends a signal for every step a visitor takes in your store. Which of your tags react to them is decided in Google Tag Manager.'),
            'type' => 'boolean',
            'default' => '0',
            'positionForm' => 1396.1,
            'apiTitle' => 'Conversion tracking',
            'apiDescription' => 'Whether the storefront pushes events into the dataLayer and records them.',
        ]);

        $propDefs['tracking_gtm_container_id'] = array_merge($trackingExternal, [
            'name' => 'tracking_gtm_container_id',
            'label' => KText::_('TRACKING_GTM_CONTAINER_ID_LABEL', 'Tag Manager container ID'),
            'tooltip' => KText::_('TRACKING_GTM_CONTAINER_ID_TOOLTIP', 'Starts with GTM-. You find it at the top of your container in Google Tag Manager.'),
            'type' => 'string',
            'default' => '',
            'appliesWhen' => ['tracking_enabled' => '1'],
            'positionForm' => 1396.2,
            'apiTitle' => 'GTM container ID',
            'apiDescription' => 'Google Tag Manager web container, `GTM-...`.',
        ]);

        $propDefs['tracking_gtm_load'] = array_merge($trackingExternal, [
            'name' => 'tracking_gtm_load',
            'label' => KText::_('TRACKING_GTM_LOADER_LABEL', 'Who loads Tag Manager'),
            'tooltip' => KText::_('TRACKING_GTM_LOADER_TOOLTIP', 'Choose your website if an extension, your theme or your agency has added Tag Manager. The store then loads nothing and uses what is there. Loaded twice, every action counts twice.'),
            'type' => 'radio',
            'choices' => [
                '0' => KText::_('TRACKING_GTM_LOADER_WEBSITE', 'My website does already'),
                '1' => KText::_('TRACKING_GTM_LOADER_STORE', 'The store, on its pages'),
            ],
            'default' => '0',
            'appliesWhen' => ['tracking_enabled' => '1'],
            'positionForm' => 1396.3,
            'apiTitle' => 'Load GTM',
            'apiDescription' => '`1`: ConfigBox adds the Tag Manager base code itself. `0`: the website has it already and nothing is loaded.',
        ]);

        $propDefs['tracking_data_layer'] = array_merge($trackingExternal, [
            'name' => 'tracking_data_layer',
            'label' => KText::_('TRACKING_DATA_LAYER_LABEL', 'Name of the data layer'),
            'tooltip' => KText::_('TRACKING_DATA_LAYER_TOOLTIP', 'Leave it at dataLayer, unless the Tag Manager code on your website uses another name.'),
            'type' => 'string',
            'default' => 'dataLayer',
            'appliesWhen' => ['tracking_enabled' => '1'],
            'positionForm' => 1396.35,
            'apiTitle' => 'Data layer name',
            'apiDescription' => 'The JavaScript variable events are pushed to, `dataLayer` by default.',
        ]);

        $propDefs['tracking_consent_default'] = array_merge($trackingExternal, [
            'name' => 'tracking_consent_default',
            'label' => KText::_('TRACKING_CONSENT_DEFAULT_LABEL', 'Start with consent denied'),
            'tooltip' => KText::_('TRACKING_CONSENT_DEFAULT_TOOLTIP', 'Tells Google that nothing is allowed until your cookie banner says so (consent mode). Leave it off if your banner does that itself - most do.'),
            'type' => 'boolean',
            'default' => '0',
            'appliesWhen' => ['tracking_enabled' => '1', 'tracking_gtm_load' => '1'],
            'positionForm' => 1396.4,
            'apiTitle' => 'Set consent default',
            'apiDescription' => 'Whether ConfigBox sends the consent mode default (all denied) before Tag Manager loads.',
        ]);

        $propDefs['tracking_measurement_id'] = array_merge($trackingExternal, [
            'name' => 'tracking_measurement_id',
            'label' => KText::_('TRACKING_MEASUREMENT_ID_LABEL', 'GA4 Measurement ID'),
            'tooltip' => KText::_('TRACKING_MEASUREMENT_ID_TOOLTIP', 'Starts with G-. You find it in Google Analytics under Admin, Data streams, your web stream.'),
            'type' => 'string',
            'default' => '',
            'appliesWhen' => ['tracking_enabled' => '1'],
            'positionForm' => 1396.5,
            'apiTitle' => 'GA4 Measurement ID',
            'apiDescription' => 'The GA4 web stream, `G-...`.',
        ]);

        $propDefs['tracking_ga4_sender'] = array_merge($trackingExternal, [
            'name' => 'tracking_ga4_sender',
            'label' => KText::_('TRACKING_GA4_SENDER_LABEL', 'Who reports to Google Analytics'),
            'tooltip' => KText::_('TRACKING_GA4_SENDER_TOOLTIP', 'From the browser is the usual way. From the server also counts purchases of customers who never come back from the payment page. Your advertising tags work in the browser either way.'),
            'type' => 'radio',
            'choices' => [
                'browser' => KText::_('TRACKING_SENDER_BROWSER', 'The visitor\'s browser, through Tag Manager'),
                'server' => KText::_('TRACKING_SENDER_SERVER', 'Your store\'s server'),
            ],
            'default' => 'browser',
            'appliesWhen' => ['tracking_enabled' => '1'],
            'positionForm' => 1396.6,
            'apiTitle' => 'GA4 sender',
            'apiDescription' => '`browser` or `server`. Never both: Google would count twice.',
        ]);

        $propDefs['tracking_destination'] = array_merge($trackingExternal, [
            'name' => 'tracking_destination',
            'label' => KText::_('TRACKING_DESTINATION_LABEL', 'Send to'),
            'tooltip' => KText::_('TRACKING_DESTINATION_TOOLTIP', 'Your own server-side Tag Manager container can pass the events on to Meta, Pinterest and others.'),
            'type' => 'dropdown',
            'choices' => ConfigboxTrackingDestinationRegistry::getChoices(),
            'openChoices' => true,
            'default' => 'ga4',
            'appliesWhen' => ['tracking_enabled' => '1', 'tracking_ga4_sender' => 'server'],
            'positionForm' => 1396.7,
            'apiTitle' => 'Server destination',
            'apiDescription' => '`ga4`, `server_gtm` or a store\'s own destination.',
        ]);

        $propDefs['tracking_api_secret'] = array_merge($trackingExternal, [
            'name' => 'tracking_api_secret',
            'label' => KText::_('TRACKING_API_SECRET_LABEL', 'Measurement Protocol API secret'),
            'tooltip' => KText::_('TRACKING_API_SECRET_TOOLTIP', 'Create it in Google Analytics under Admin, Data streams, your web stream, Measurement Protocol API secrets.'),
            'type' => 'secret',
            'encrypted' => true,
            'apiSensitive' => true,
            'default' => '',
            'appliesWhen' => ['tracking_enabled' => '1', 'tracking_ga4_sender' => 'server', 'tracking_destination' => 'ga4'],
            'positionForm' => 1396.8,
            'apiTitle' => 'GA4 API secret',
            'apiDescription' => 'Accepted on writes, never returned; stored encrypted; empty on an update keeps the stored one.',
        ]);

        $propDefs['tracking_ga4_region'] = array_merge($trackingExternal, [
            'name' => 'tracking_ga4_region',
            'label' => KText::_('TRACKING_GA4_REGION_LABEL', 'Google servers'),
            'tooltip' => KText::_('TRACKING_GA4_REGION_TOOLTIP', 'Which of Google\'s servers take the events first.'),
            'type' => 'radio',
            'choices' => [
                'global' => KText::_('TRACKING_REGION_GLOBAL', 'Worldwide'),
                'eu' => KText::_('TRACKING_REGION_EU', 'In the EU'),
            ],
            'default' => 'global',
            'appliesWhen' => ['tracking_enabled' => '1', 'tracking_ga4_sender' => 'server', 'tracking_destination' => 'ga4'],
            'positionForm' => 1396.9,
            'apiTitle' => 'GA4 region',
            'apiDescription' => '`global` or `eu` collection endpoint.',
        ]);

        $propDefs['tracking_server_url'] = array_merge($trackingExternal, [
            'name' => 'tracking_server_url',
            'label' => KText::_('TRACKING_SERVER_URL_LABEL', 'Address of your container'),
            'tooltip' => KText::_('TRACKING_SERVER_URL_TOOLTIP', 'The full address your container\'s Measurement Protocol client listens on, for example https://data.example.com/mp/collect.'),
            'type' => 'string',
            'default' => '',
            'appliesWhen' => ['tracking_enabled' => '1', 'tracking_ga4_sender' => 'server', 'tracking_destination' => 'server_gtm'],
            'positionForm' => 1397,
            'apiTitle' => 'Server container URL',
            'apiDescription' => 'Full https address of the server-side GTM container\'s Measurement Protocol client.',
        ]);

        $propDefs['tracking_offline_purchase'] = array_merge($trackingExternal, [
            'name' => 'tracking_offline_purchase',
            'label' => KText::_('TRACKING_OFFLINE_PURCHASE_LABEL', 'Count orders without online payment'),
            'tooltip' => KText::_('TRACKING_OFFLINE_PURCHASE_TOOLTIP', 'For bank transfer, cash and orders on account. Orders paid online always count when the payment arrives.'),
            'type' => 'radio',
            'choices' => [
                'placed' => KText::_('TRACKING_OFFLINE_PLACED', 'When the order is placed'),
                'paid' => KText::_('TRACKING_OFFLINE_PAID', 'When you mark it as paid'),
            ],
            'default' => 'paid',
            'appliesWhen' => ['tracking_enabled' => '1'],
            'positionForm' => 1397.1,
            'apiTitle' => 'Offline purchases',
            'apiDescription' => 'When an order without online payment becomes a `purchase` event: `placed` or `paid`.',
        ]);

        $propDefs['tracking_log_enabled'] = array_merge($trackingExternal, [
            'name' => 'tracking_log_enabled',
            'label' => KText::_('TRACKING_LOG_ENABLED_LABEL', 'Keep a record of the events'),
            'tooltip' => KText::_('TRACKING_LOG_ENABLED_TOOLTIP', 'Lets you look up every event in the back office. Without the visitor\'s consent to statistics, an event is kept without anything that points to a person.'),
            'type' => 'boolean',
            'default' => '1',
            'appliesWhen' => ['tracking_enabled' => '1'],
            'positionForm' => 1397.2,
            'apiTitle' => 'Event record',
            'apiDescription' => 'Whether events stay in the store\'s own table.',
        ]);

        $propDefs['tracking_log_days'] = array_merge($trackingExternal, [
            'name' => 'tracking_log_days',
            'label' => KText::_('TRACKING_LOG_DAYS_LABEL', 'Keep events for'),
            'tooltip' => KText::_('TRACKING_LOG_DAYS_TOOLTIP', 'Older events are removed. 0 keeps them for good.'),
            'type' => 'number',
            'numberType' => 'integer',
            'unit' => KText::_('days'),
            'default' => 180,
            'appliesWhen' => ['tracking_enabled' => '1'],
            'positionForm' => 1397.3,
            'apiTitle' => 'Event retention (days)',
            'apiDescription' => 'Events older than this are removed by the clean-up. 0 keeps them.',
        ]);

        $propDefs['tracking_end'] = [
            'name' => 'tracking_end',
            'type' => 'groupend',
            'positionForm' => 1399,
        ];

        // ---------------------------------------------------------------------------------------
        // DATA PROTECTION (1426-1439, section `privacy`). Stored in #__cbx_config_privacy
        // (storeExternally). @see ConfigboxPrivacy, docs/admin-guide/settings/data-protection-gdpr.md
        // ---------------------------------------------------------------------------------------

        $privacyExternal = [
            'storeExternally' => 1,
            'foreignTableName' => '#__cbx_config_privacy',
            'foreignTableAlias' => 'config_privacy',
            'foreignTableKey' => 'config_id',
        ];

        $propDefs['privacy_start'] = [
            'name' => 'privacy_start',
            'type' => 'groupstart',
            'title' => KText::_('PRIVACY_SETTINGS_GROUP', 'Data protection'),
            'notes' => hsc(KText::_('PRIVACY_SETTINGS_NOTES', 'How the store handles your customers\' personal data: cookie consent, your privacy policy, log files and the record of who in your team opened customer data. Customer data is never deleted by itself – only when you anonymise a customer on request.')),
            'showNotes' => true,
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 1426,
        ];

        $propDefs['consent_required'] = array_merge($privacyExternal, [
            'name' => 'consent_required',
            'label' => KText::_('PRIVACY_CONSENT_REQUIRED_LABEL', 'Wait for cookie consent'),
            'tooltip' => KText::_('PRIVACY_CONSENT_REQUIRED_TOOLTIP', 'Google Analytics, Google Maps and videos from other sites load only after the visitor agreed in your cookie banner. Your banner tells the store through the cbx:consent event – see the guide Data protection (GDPR). Switched off, they load straight away, as before.'),
            'type' => 'boolean',
            'default' => '1',
            'positionForm' => 1427,
            'apiTitle' => 'Wait for cookie consent',
            'apiDescription' => 'When on, statistics (Google Analytics), external media and maps load only after the visitor granted the matching category through the configbox/consent module (window event cbx:consent).',
        ]);

        // Which privacy policy the checkout, the AI assistant's notice and "Your data" link to (ConfigboxPrivacyLinks)
        $propDefs['privacy_policy_source'] = array_merge($privacyExternal, [
            'name' => 'privacy_policy_source',
            'label' => KText::_('PRIVACY_POLICY_SOURCE_LABEL', 'Privacy policy page'),
            'tooltip' => KText::_('PRIVACY_POLICY_SOURCE_TOOLTIP', 'Checkout, chat notice and Your data all link to the page chosen here. Default: the site\'s own page when there is one. If the one you choose is not there, the next one that exists is used, and the dashboard tells you.'),
            'type' => 'radio',
            'choices' => [
                'site'  => KText::_('PRIVACY_POLICY_SOURCE_SITE', 'The site\'s own privacy page'),
                'store' => KText::_('PRIVACY_POLICY_SOURCE_STORE_CBX', 'CBX’s privacy text (Store information)'),
                'url'   => KText::_('PRIVACY_POLICY_SOURCE_URL', 'An address of my own'),
            ],
            'default' => 'store',
            'nullable' => true,
            'positionForm' => 1427.5,
            'apiTitle' => 'Privacy policy page',
            'apiDescription' => 'Which privacy policy is linked: `site` (the host site\'s own privacy page, where the platform names one - WordPress), `store` (the privacy notice of Store information, page privacypolicy) or `url` (privacy_policy_url). An empty choice falls back to the next one that exists; NULL means the site\'s page where there is one, else the store\'s text.',
        ]);

        $propDefs['privacy_policy_url'] = array_merge($privacyExternal, [
            'name' => 'privacy_policy_url',
            'label' => KText::_('PRIVACY_POLICY_URL_LABEL', 'Privacy policy address'),
            'tooltip' => KText::_('PRIVACY_POLICY_URL_TOOLTIP', 'The web address of your own privacy policy page, starting with https://.'),
            'type' => 'string',
            'default' => '',
            'appliesWhen' => ['privacy_policy_source' => 'url'],
            'positionForm' => 1428,
            'apiTitle' => 'Privacy policy URL',
            'apiDescription' => 'Absolute URL of the store\'s own privacy policy, linked when privacy_policy_source is `url`.',
        ]);

        $propDefs['trusted_proxies'] = array_merge($privacyExternal, [
            'name' => 'trusted_proxies', 'dataType' => 'text', 'nullable' => true,
            'label' => KText::_('PRIVACY_TRUSTED_PROXIES_LABEL', 'Trusted proxies'),
            'tooltip' => KText::_('PRIVACY_TRUSTED_PROXIES_TOOLTIP', 'Only if your website runs behind a load balancer or a CDN: the IP addresses or ranges (like 10.0.0.0/8) of those servers, separated by commas or line breaks. The store then takes the visitor\'s address from the X-Forwarded-For header they add. Empty, it uses the address the web server sees and ignores such headers, which anybody can fake.'),
            'type' => 'string',
            'default' => '',
            // After the board's fields: only for a site behind a load balancer or CDN
            'positionForm' => 1435,
            'apiTitle' => 'Trusted proxies',
            'apiDescription' => 'IP addresses or CIDR ranges of reverse proxies whose X-Forwarded-For header is believed. Empty: REMOTE_ADDR only.',
        ]);

        $propDefs['log_retention_days'] = array_merge($privacyExternal, [
            'name' => 'log_retention_days',
            'label' => KText::_('PRIVACY_LOG_RETENTION_LABEL', 'Keep log files for (days)'),
            'tooltip' => KText::_('PRIVACY_LOG_RETENTION_TOOLTIP', 'The store\'s log files (errors, payments, warnings) can contain e-mail addresses and IP addresses. A log file is started anew when it gets too big, and old ones are removed after this many days. 0 keeps them for good.'),
            'type' => 'number',
            'default' => 90,
            'positionForm' => 1430,
            'apiTitle' => 'Log file retention (days)',
            'apiDescription' => 'Rotated log files older than this are removed by the daily clean-up. 0 keeps them.',
        ]);

        $propDefs['log_max_size_mb'] = array_merge($privacyExternal, [
            'name' => 'log_max_size_mb',
            'label' => KText::_('PRIVACY_LOG_SIZE_LABEL', 'Start a new log file at (MB)'),
            'tooltip' => KText::_('PRIVACY_LOG_SIZE_TOOLTIP', 'A log file that reaches this size is put aside with the date in its name and a new one is started. 0 never starts a new one.'),
            'type' => 'number',
            'default' => 20,
            'positionForm' => 1431,
            'apiTitle' => 'Log file size limit (MB)',
            'apiDescription' => 'Size at which a log file is rotated. 0 never rotates by size.',
        ]);

        $propDefs['staff_audit_enabled'] = array_merge($privacyExternal, [
            'name' => 'staff_audit_enabled',
            'label' => KText::_('PRIVACY_STAFF_AUDIT_LABEL', 'Record who opens customer data'),
            'tooltip' => KText::_('PRIVACY_STAFF_AUDIT_TOOLTIP', 'Writes down who in your team opened, changed, downloaded or anonymised a customer\'s data, and when. You find the list under Settings, Staff activity.'),
            'type' => 'boolean',
            'default' => '1',
            'positionForm' => 1432,
            'apiTitle' => 'Staff activity log',
            'apiDescription' => 'Whether back-office access to customer records is logged (the staff activity log: who looked at or changed which record, and when).',
        ]);

        $propDefs['staff_audit_retention_days'] = array_merge($privacyExternal, [
            'name' => 'staff_audit_retention_days',
            'label' => KText::_('PRIVACY_STAFF_AUDIT_KEEP_LABEL', 'Keep that record for'),
            'tooltip' => KText::_('PRIVACY_STAFF_AUDIT_KEEP_TOOLTIP', 'Older entries are removed. 0 keeps them for good.'),
            'type' => 'number',
            'numberType' => 'integer',
            'unit' => KText::_('days'),
            'default' => 0,
            'positionForm' => 1433,
            'apiTitle' => 'Staff activity retention (days)',
            'apiDescription' => 'Staff activity entries older than this are removed by the daily clean-up. 0 keeps them.',
        ]);

        $propDefs['order_retention_years'] = array_merge($privacyExternal, [
            'name' => 'order_retention_years',
            'label' => KText::_('PRIVACY_ORDER_RETENTION_KEEP_LABEL', 'Keep orders for'),
            'numberType' => 'integer',
            'unit' => KText::_('PRIVACY_UNIT_YEARS', 'years'),
            // How long, by the country rules of the store's country (their line names the figures, or says to ask)
            'tooltip' => trim(KText::_('PRIVACY_ORDER_RETENTION_TOOLTIP_PLAIN', 'Orders and invoices are business records that tax law makes you keep. When you anonymise a customer, their orders within this time stay as they are; older ones are anonymised too. Nothing is ever removed by itself.').' '.ConfigboxComplianceRules::getRetention()['note']),
            'type' => 'number',
            'default' => 10,
            'positionForm' => 1434,
            'apiTitle' => 'Order retention (years)',
            'apiDescription' => 'Orders younger than this keep their personal data when a customer is anonymised (statutory retention of business records).',
        ]);

        $propDefs['privacy_end'] = [
            'name' => 'privacy_end',
            'type' => 'groupend',
            'positionForm' => 1439,
        ];

        $propDefs['debugging_start'] = [
            'name' => 'debugging_start',
            'type' => 'groupstart',
            'toggle' => true,
            'defaultState' => 'closed',
            'title' => KText::_('CONFIG_DEBUGGING_GROUP_TITLE'),
            'positionForm' => 1490,
        ];

        $propDefs['enable_performance_tracking'] = [
            'name' => 'enable_performance_tracking',
            'label' => KText::_('CONFIG_DEBUGGING_SELECTION_CALL_PROFILING_LABEL'),
            'tooltip' => KText::_('CONFIG_DEBUGGING_SELECTION_CALL_PROFILING_TOOLTIP'),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 1500,
        ];

        $propDefs['use_minified_js'] = [
            'name' => 'use_minified_js',
            'label' => KText::_('CONFIG_DEBUGGING_MINIFIED_JS_LABEL'),
            'apiDescription' => 'Whether the storefront loads the minified scripts. Turn off only to debug scripts.',
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 1510,
        ];

        $propDefs['use_minified_css'] = [
            'name' => 'use_minified_css',
            'label' => KText::_('CONFIG_DEBUGGING_MINIFIED_CSS_LABEL'),
            'apiDescription' => 'Whether the storefront loads the minified stylesheets. Turn off only to debug styles.',
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 1520,
        ];

        $propDefs['use_assets_cache_buster'] = [
            'name' => 'use_assets_cache_buster',
            'label' => KText::_('CONFIG_DEBUGGING_USE_ASSETS_CACHE_BUSTER_LABEL'),
            'tooltip' => KText::_('CONFIG_DEBUGGING_USE_ASSETS_CACHE_BUSTER_TOOLTIP'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 1530,
        ];

        $propDefs['add_requirejs_onload'] = [
            'readNullable' => true,
            'name' => 'add_requirejs_onload',
            'label' => KText::_('CONFIG_LABEL_REQUIREJS_LOADING_METHOD'),
            'tooltip' => KText::_('CONFIG_TOOLTIP_REQUIREJS_LOADING_METHOD'),
            'type' => 'dropdown',
            'choices' => [0 => KText::_('CONFIG_OPTION_IMMEDIATELY'), 1 => KText::_('CONFIG_OPTION_ONLOAD')],
            'default' => 1,
            'positionForm' => 1540,
        ];

        $propDefs['debugging_end'] = [
            'name' => 'debugging_end',
            'type' => 'groupend',
            'positionForm' => 1590,
        ];

        // ---------------------------------------------------------------------------------------
        // The AI configurator assistant. Everything about the chat advisor that drives the
        // configurator lives here, stored in its OWN table (#__cbx_config_ai) through
        // storeExternally - a feature's settings belong to the feature, not in the wide config row.
        // @see ConfigboxChatAdvisorHelper, docs/internal/specs/com_configbox_chat_advisor_spec.md
        // ---------------------------------------------------------------------------------------

        $aiExternal = [
            'storeExternally' => 1,
            'foreignTableName' => '#__cbx_config_ai',
            'foreignTableAlias' => 'config_ai',
            'foreignTableKey' => 'config_id',
        ];

        // ---------------------------------------------------------------------------------------
        // AI PROVIDERS: one key per provider, each with its Check key button and what the provider
        // does with the data. The models are chosen per feature below (chat, analysis, back office),
        // each from any provider whose key is here - so the keys come first. Endpoints are code
        // (ConfigboxAiModels), never a setting. A provider none of whose models has passed acceptance
        // yet keeps its field (the schema does not change with it) but the field is invisible.
        // ---------------------------------------------------------------------------------------

        $propDefs['ai_providers_start'] = [
            'name' => 'ai_providers_start',
            'type' => 'groupstart',
            'title' => KText::_('AI_PROVIDERS_GROUP', 'AI providers'),
            'notes' => hsc(KText::_('AI_PROVIDERS_NOTES', 'The AI assistants send what visitors and your team write to the provider of the model you choose for them. Where that provider processes and keeps it is a data protection decision that is yours to make: read the note under each key, and check with your data protection officer. A key you enter here is stored encrypted and never reaches the browser - keep it secret, anyone with it can spend on your account.')),
            'showNotes' => true,
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 870,
        ];

        $offeredProviders = ConfigboxAiModels::getOfferedProviders();
        $keyPosition = 871;

        foreach (ConfigboxAiModels::getProviders() as $providerId => $provider) {

            $propDefs[$provider['keySetting']] = array_merge($aiExternal, [
                'name' => $provider['keySetting'],
                'label' => sprintf(KText::_('AI_PROVIDER_KEY_LABEL', '%s API key'), $provider['name']),
                'tooltip' => sprintf(KText::_('AI_PROVIDER_KEY_TOOLTIP', 'Get it from your account with %s at %s'), $provider['name'], $provider['consoleUrl']),
                'helpText' => ConfigboxAiModels::getDataNote($providerId),
                'type' => 'secret',
                'encrypted' => true,
                'default' => '',
                'apiSensitive' => true,
                'apiTitle' => $provider['name'].' API key',
                'apiDescription' => 'The API key of the AI provider '.$provider['name'].', used by every AI feature whose model is one of its. Accepted on writes, never returned; stored encrypted; empty on an update keeps the stored one.',
                'keyCheck' => [
                    'controller' => 'adminconfig',
                    'task' => 'checkAiKey',
                    'params' => ['provider' => $providerId],
                ],
                // Not offered until one of its models passed acceptance (ConfigboxAiModels: verified).
                'invisible' => !isset($offeredProviders[$providerId]),
                'positionForm' => $keyPosition++,
            ]);

        }

        $propDefs['ai_providers_end'] = [
            'name' => 'ai_providers_end',
            'type' => 'groupend',
            'positionForm' => 899,
        ];

        // Translating the catalogue with the store's own key (Rovexo\CbxCore\Catalog\Translation\TranslationModel).
        // An agent of the store that translates over MCP brings its own model.
        $propDefs['ai_translation_start'] = [
            'name' => 'ai_translation_start',
            'type' => 'groupstart',
            'title' => KText::_('CBX_TRANSLATE_SETTINGS', 'Translations'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 899.1,
        ];

        $propDefs['ai_translation_model'] = array_merge($aiExternal, [
            'name' => 'ai_translation_model',
            'label' => KText::_('CBX_TRANSLATE_SETTINGS_MODEL', 'Provider and model for translations'),
            'tooltip' => KText::_('CBX_TRANSLATE_SETTINGS_MODEL_HINT', 'Translates your catalogue when you let CBX do it. If your own AI agent translates, it uses its own model and this setting does not matter.'),
            'type' => 'dropdown',
            // Empty is a choice of its own: the settings row is there before anybody opens this group
            'choices' => [
                '' => KText::_('Recommended - currently Claude Sonnet 5'),
            ] + ConfigboxAiModels::getChoices(ConfigboxAiModels::USE_TRANSLATION, [
                'claude-sonnet-5' => KText::_('AI_MODEL_NOTE_RECOMMENDED', 'recommended'),
                'claude-haiku-4-5-20251001' => KText::_('AI_MODEL_NOTE_CHEAPEST', 'cheapest'),
                'claude-opus-5' => KText::_('AI_MODEL_NOTE_MOST_CAPABLE', 'most capable, most expensive'),
            ]),
            'searchable' => true,
            'helpText' => KText::_('CBX_TRANSLATE_SETTINGS_MODEL_HELP', 'Needs the key of the model\'s provider under AI providers. The provider receives the texts of your catalogue.'),
            'default' => '',
            'apiTitle' => 'Model for translations',
            'apiDescription' => 'The AI model that translates the catalogue when CBX does it itself. Empty is the recommended one. An agent that translates over MCP uses its own model.',
            'positionForm' => 899.2,
        ]);

        $propDefs['ai_translation_end'] = [
            'name' => 'ai_translation_end',
            'type' => 'groupend',
            'positionForm' => 899.3,
        ];

        $propDefs['ai_start'] = [
            'name' => 'ai_start',
            'type' => 'groupstart',
            'title' => KText::_('AI Configurator Assistant'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 900,
        ];

        // TWO SWITCHES, ONE CONFIGURATION. The two assistants answer different questions - this one
        // helps get ONE product's configuration right, the one below helps decide WHICH product - so
        // a store can want either without the other. Everything else (key, model, persona, house
        // rules, rate limit, journal) stays a single setting; two of each would be two things to keep
        // in step for no benefit.
        $propDefs['ai_advisor_enabled'] = array_merge($aiExternal, [
            'name' => 'ai_advisor_enabled',
            'label' => KText::_('Enable the configurator advisor'),
            'tooltip' => KText::_('Shows the advisor panel on configurator pages, where it helps the visitor configure the product they are on - and on the cart, so a conversation is not abandoned when a configuration is added. It also needs an API key below - without one the panel stays hidden.'),
            'type' => 'boolean',
            'default' => '0',
            'positionForm' => 910,
        ]);

        $propDefs['ai_catalog_advisor_enabled'] = array_merge($aiExternal, [
            'name' => 'ai_catalog_advisor_enabled',
            'label' => KText::_('Enable the product finder on product list and product pages'),
            'tooltip' => KText::_('Shows the advisor panel on product list and product pages, where it helps the visitor work out WHICH product suits them and then takes them to its configurator or adds it to the cart. It knows your whole catalog, not just the products on the list being viewed. Uses the same key, model and persona as the setting above; needs an API key either way.'),
            'type' => 'boolean',
            'default' => '0',
            'positionForm' => 915,
        ]);

        $propDefs['ai_advisor_corner'] = array_merge($aiExternal, [
            'name' => 'ai_advisor_corner',
            'label' => KText::_('AI_ADVISOR_CORNER_LABEL', 'Corner of the product advisor'),
            'tooltip' => KText::_('AI_ADVISOR_CORNER_TOOLTIP', 'Where the button that opens the advisor stands, on every page that has it. The chat window opens from the same corner. Visitors can move the window to the other side; they then keep their side. On a phone the chat opens from the bottom edge, whichever corner the button is in.'),
            'type' => 'dropdown',
            'choices' => [
                'bottom_right' => KText::_('AI_ADVISOR_CORNER_BOTTOM_RIGHT', 'Bottom right'),
                'bottom_left' => KText::_('AI_ADVISOR_CORNER_BOTTOM_LEFT', 'Bottom left'),
                'top_right' => KText::_('AI_ADVISOR_CORNER_TOP_RIGHT', 'Top right'),
                'top_left' => KText::_('AI_ADVISOR_CORNER_TOP_LEFT', 'Top left'),
            ],
            'default' => 'bottom_right',
            'apiTitle' => 'Corner of the product advisor',
            'apiDescription' => 'The corner of the window in which the product advisor\'s button floats on the product list, the product page, the configurator and the cart, and from which its chat window opens: `bottom_right` (default), `bottom_left`, `top_right` or `top_left`. A visitor who moved the window to the other side keeps that side.',
            'positionForm' => 920,
        ]);

        $propDefs['ai_model'] = array_merge($aiExternal, [
            'name' => 'ai_model',
            'label' => KText::_('Model'),
            'tooltip' => KText::_('Smaller models are cheaper and faster; larger ones follow instructions more reliably and give better advice.'),
            'type' => 'dropdown',
            // From ConfigboxAiModels: only the models that do everything the chat needs. The provider's
            // key goes in the AI providers group, where its data-protection note is.
            'choices' => ConfigboxAiModels::getChoices(ConfigboxAiModels::USE_CHAT, [
                'claude-sonnet-5' => KText::_('AI_MODEL_NOTE_RECOMMENDED', 'recommended'),
                'claude-haiku-4-5-20251001' => KText::_('AI_MODEL_NOTE_HAIKU_CHAT', 'cheapest; less reliable when the visitor and the chat disagree, and files fewer wishlist items'),
                'claude-opus-5' => KText::_('AI_MODEL_NOTE_MOST_CAPABLE', 'most capable, most expensive'),
            ]),
            'searchable' => true,
            'helpText' => KText::_('AI_MODEL_PROVIDER_HELP', 'Needs the key of the model\'s provider under AI providers. The provider receives what visitors write - read its note there about where the data is processed.'),
            'default' => 'claude-sonnet-5',
            'positionForm' => 930,
        ]);

        $propDefs['ai_analysis_model'] = array_merge($aiExternal, [
            'name' => 'ai_analysis_model',
            'label' => KText::_('Model for the journal analysis'),
            'tooltip' => KText::_('Used for the per-conversation lessons and the Insights reports. These run rarely and their quality decides what the team works on, so a bigger model than the chat one usually pays off.'),
            'type' => 'dropdown',
            'choices' => ConfigboxAiModels::getChoices(ConfigboxAiModels::USE_ANALYSIS, [
                'claude-sonnet-5' => KText::_('AI_MODEL_NOTE_RECOMMENDED', 'recommended'),
                'claude-opus-5' => KText::_('AI_MODEL_NOTE_DEEPEST', 'deepest analysis'),
                'claude-haiku-4-5-20251001' => KText::_('AI_MODEL_NOTE_CHEAPEST', 'cheapest'),
            ]),
            'searchable' => true,
            'helpText' => KText::_('AI_MODEL_PROVIDER_HELP_ANALYSIS', 'May be another provider than the chat\'s, and needs that provider\'s key under AI providers. It reads whole conversations - read the provider\'s note there about where the data is processed.'),
            'default' => 'claude-sonnet-5',
            'positionForm' => 935,
        ]);

        $propDefs['ai_persona'] = array_merge($aiExternal, [
            'name' => 'ai_persona',
            'label' => KText::_('Persona'),
            'tooltip' => KText::_('How the assistant carries itself: a neutral advisor, a sales agent that moves towards the purchase, or a technical consultant.'),
            'type' => 'dropdown',
            'choices' => [
                'advisor' => KText::_('Advisor (helpful, neutral)'),
                'sales' => KText::_('Sales agent (enthusiastic, closes)'),
                'consultant' => KText::_('Technical consultant (precise)'),
            ],
            'default' => 'advisor',
            'positionForm' => 940,
        ]);

        // TRANSLATABLE, and not a column — a VISITOR reads this. It is the first message in the chat
        // panel, so on a multilingual store a single string meant a German visitor was greeted in
        // English the moment an owner set one (the built-in default is KText, so only a customised
        // greeting was affected, which is why it went unnoticed). The same test the rest of this
        // feature's settings pass: who reads it? A person, in their own language, so it is per
        // language. Contrast ai_house_rules and agent_house_rules directly below/above, which a MODEL
        // reads and which are deliberately single-language.
        // The old `ai_greeting` column is left in place and unread; 3.8.24 copied its value across.
        $propDefs['ai_greeting'] = [
            'name' => 'ai_greeting',
            'label' => KText::_('Greeting'),
            'tooltip' => KText::_('The first message in the panel, in each language you run. Leave empty for the built-in greeting, which is already translated.'),
            'type' => 'translatable',
            'langType' => 131,
            'required' => 0,
            'options' => 'USE_TEXTAREA',
            'rows' => 2,
            'positionForm' => 950,
        ];

        // EU AI Act Art. 50 / GDPR: the panel always says it is an AI and who processes the messages
        // (views/chatadvisor/tmpl/notice.php). This adds a click to agree before the first message.
        $propDefs['ai_ask_consent'] = array_merge($aiExternal, [
            'name' => 'ai_ask_consent',
            'label' => KText::_('AI_ASK_CONSENT_LABEL', 'Ask visitors to agree before the first message'),
            'tooltip' => KText::_('AI_ASK_CONSENT_TOOLTIP', 'The assistant always tells visitors that they are talking to an AI, which company processes their messages, and links your privacy policy. Switch this on if your data protection officer wants an explicit click to agree before a visitor can send anything.'),
            'helpText' => KText::_('AI_ASK_CONSENT_HELP', 'Shows “I agree” in the chat until the visitor has agreed.'),
            'type' => 'boolean',
            'default' => '0',
            // Right under the model and its note on where the data goes (board AdminPrivacy): the two belong together
            'positionForm' => 931,
            'apiTitle' => 'Ask for consent before the first message',
            'apiDescription' => 'When on, the chat advisor shows an "I agree" step before a visitor can send the first message; the server refuses messages sent without it.',
        ]);

        $propDefs['ai_house_rules'] = array_merge($aiExternal, [
            'name' => 'ai_house_rules', 'dataType' => 'text', 'nullable' => true,
            'label' => KText::_('House rules for the assistant'),
            'tooltip' => KText::_('Your own instructions, added to the assistant\'s briefing - shop-specific facts, what to emphasise, what never to promise. One per line.'),
            'type' => 'string',
            'options' => 'USE_TEXTAREA',
            'rows' => 5,
            'positionForm' => 960,
        ]);

        $propDefs['ai_may_add_to_cart'] = array_merge($aiExternal, [
            'name' => 'ai_may_add_to_cart',
            'label' => KText::_('Assistant may add the configuration to the cart'),
            'tooltip' => KText::_('With this off the assistant advises and selects, but the visitor completes the purchase themselves.'),
            'type' => 'boolean',
            'default' => '1',
            'positionForm' => 970,
        ]);

        $propDefs['ai_may_drive_page'] = array_merge($aiExternal, [
            'name' => 'ai_may_drive_page',
            'label' => KText::_('Assistant may navigate the configurator'),
            'tooltip' => KText::_('Lets the assistant switch configurator pages and scroll to a question - useful when a visitor asks to be shown something.'),
            'type' => 'boolean',
            'default' => '1',
            'positionForm' => 980,
        ]);

        $propDefs['ai_may_edit_cart'] = array_merge($aiExternal, [
            'name' => 'ai_may_edit_cart',
            'label' => KText::_('Assistant may change the cart'),
            'tooltip' => KText::_('Lets the assistant change a line item\'s quantity, remove it, copy it, or reopen it for editing when the visitor asks - the same things the buttons on the cart page do. It always asks before removing anything, and it can never touch a cart that has become an order.'),
            'type' => 'boolean',
            'default' => '1',
            'positionForm' => 985,
        ]);

        $propDefs['ai_may_assist_checkout'] = array_merge($aiExternal, [
            'name' => 'ai_may_assist_checkout',
            'label' => KText::_('Assistant may help in the checkout'),
            'tooltip' => KText::_('Shows the assistant in the checkout and on the quote request. It fills in the contact details, the addresses and the payment method from what the visitor writes, and sends a quote request after the visitor agreed. Accepting the terms and placing the order stay with the visitor. What is said there is not kept in the journal.'),
            'type' => 'boolean',
            'default' => '1',
            'positionForm' => 987,
            'apiTitle' => 'Assistant may help in the checkout',
            'apiDescription' => 'When on, the chat advisor is also shown in the Commerce checkout and on the quote request page, where it fills in the form from what the visitor writes. It never accepts the terms or places an order. Conversations there are not journaled.',
        ]);

        $propDefs['ai_rate_limit_per_hour'] = array_merge($aiExternal, [
            'name' => 'ai_rate_limit_per_hour',
            'label' => KText::_('Messages per visitor per hour'),
            'tooltip' => KText::_('A lid on API spend. A visitor who reaches it is asked to wait a while.'),
            'type' => 'number',
            'default' => 60,
            'positionForm' => 990,
        ]);

        $propDefs['ai_journal_enabled'] = array_merge($aiExternal, [
            'name' => 'ai_journal_enabled',
            'label' => KText::_('Keep the diagnostic journal'),
            'tooltip' => KText::_('Records every conversation with its reasoning, actions and outcomes for the Chat Advisor journal. Turning it off blinds the journal and the lessons-learned analysis.'),
            'type' => 'boolean',
            'default' => '1',
            'positionForm' => 1000,
        ]);

        $propDefs['ai_journal_to_file'] = array_merge($aiExternal, [
            'name' => 'ai_journal_to_file',
            'label' => KText::_('Also write the journal to a log file'),
            'tooltip' => KText::_('The journal lives in the database; this additionally mirrors each turn into custom_chatadvisor.log for grepping. Off by default.'),
            'type' => 'boolean',
            'default' => '0',
            'positionForm' => 1010,
        ]);

        $propDefs['ai_journal_retention_days'] = array_merge($aiExternal, [
            'name' => 'ai_journal_retention_days',
            'label' => KText::_('Delete journalled conversations after (days)'),
            'tooltip' => KText::_('The journal stores what visitors typed, so it should not be kept forever. Conversations older than this are deleted, with their turns and events, when the scheduled analysis runs. 0 keeps everything, which is the default so nothing is ever deleted without being asked for.'),
            'type' => 'string',
            'default' => '0',
            'positionForm' => 1015,
        ]);

        $propDefs['ai_auto_analyze'] = array_merge($aiExternal, [
            'name' => 'ai_auto_analyze',
            'label' => KText::_('Analyse finished conversations'),
            'tooltip' => KText::_('Lets the scheduled task write the lessons-learned review (one API call per conversation). Turn off to analyse only on demand from the journal.'),
            'type' => 'boolean',
            'default' => '1',
            'positionForm' => 1020,
        ]);

        // Who receives the recommendations the journal analysis produces. The Insights report
        // already writes each section for a specific reader; these are the people those readers
        // actually are, so the Recommendations screen can mail them. An unset contact only
        // disables that screen's send button - nothing else depends on it.
        $contacts = [
            'catalog' => [
                KText::_('Catalog & marketing contact'),
                KText::_('Receives the product-explanation findings: what visitors asked about your products that your catalog does not answer.'),
                1030,
            ],
            'product_owner' => [
                KText::_('Product owner contact'),
                KText::_('Receives the requests visitors made that the shop could not fulfil - the demand signal.'),
                1035,
            ],
            'developers' => [
                KText::_('Developer contact'),
                KText::_('Receives the likely-bug findings, each with a ready-made brief for an issue tracker or a coding agent.'),
                1040,
            ],
            'vendor' => [
                KText::_('Software vendor contact'),
                KText::_('Receives the feature proposals - capabilities the assistant lacked that would have served your visitors.'),
                1045,
            ],
            'team' => [
                KText::_('Team contact for unhappy visitors'),
                KText::_('Receives the frustrated-visitor findings. Often the shop owner or whoever owns customer experience.'),
                1050,
            ],
        ];

        foreach ($contacts as $suffix => $contact) {

            // Replaced by user accounts (recommendation_recipients, 3.8.290) - kept invisible so the
            // column and an old API client still read; nothing sends to these addresses any more.
            $propDefs['ai_contact_'.$suffix.'_name'] = array_merge($aiExternal, [
                'name' => 'ai_contact_'.$suffix.'_name',
                'label' => $contact[0].' '.KText::_('- name'),
                'tooltip' => $contact[1].' '.KText::_('The name is only used to address the email; the address below is what decides whether it can be sent.'),
                'type' => 'string',
                'default' => '',
                'invisible' => true,
                'positionForm' => $contact[2],
                'apiTitle' => 'Contact name (before 3.8.290)',
                'apiDescription' => 'No longer used: since 3.8.290 the recommendations of this group go to the user accounts in `recommendation_recipients`. Kept for reading.',
            ]);

            $propDefs['ai_contact_'.$suffix.'_email'] = array_merge($aiExternal, [
                'name' => 'ai_contact_'.$suffix.'_email',
                'label' => $contact[0].' '.KText::_('- email address'),
                'tooltip' => $contact[1].' '.KText::_('Leave empty if nobody should be mailed for this group - the recommendations stay readable in the admin either way.'),
                'type' => 'string',
                'default' => '',
                'invisible' => true,
                'positionForm' => $contact[2] + 1,
                'apiTitle' => 'Contact e-mail (before 3.8.290)',
                'apiDescription' => 'No longer used: since 3.8.290 the recommendations of this group go to the user accounts in `recommendation_recipients` (an address of an account was converted to it). Kept for reading.',
            ]);

        }

        // Who works on the recommendations (3.8.290, ConfigboxRecommendationWorkflow): a supervisor who
        // hands them out, or each group's people directly. Kept in the Commerce settings store.
        $recommendationSetting = [
            'loadValue' => ['ConfigboxRecommendationWorkflow', 'loadSetting'],
            'storeValue' => ['ConfigboxRecommendationWorkflow', 'storeSetting'],
        ];

        $propDefs['recommendation_supervised'] = $recommendationSetting + [
            'name' => 'recommendation_supervised',
            // Chosen on the screen Permissions, tab Who handles what
            'invisible' => true,
            'label' => KText::_('RECOMMENDATION_SETTING_SUPERVISED', 'Route all recommendations through a supervisor'),
            'tooltip' => KText::_('RECOMMENDATION_SETTING_SUPERVISED_TIP', 'On: new recommendations go to the supervisor only. They dismiss them or hand them to somebody with a deadline, and complete them when the work is ready for review. Off: each group\'s people below get theirs directly and take, work on and complete them themselves.'),
            'type' => 'boolean',
            'default' => '0',
            'positionForm' => 1030,
            'apiTitle' => 'Recommendations go through a supervisor',
            'apiDescription' => '1: new recommendations go to `recommendation_supervisor` only, who dismisses or assigns them (with a deadline) and completes what is ready for review. 0: each audience\'s accounts in `recommendation_recipients` get theirs directly. Needs a supervisor to take effect.',
        ];

        $propDefs['recommendation_supervisor'] = $recommendationSetting + [
            'name' => 'recommendation_supervisor',
            // Chosen on the screen Permissions, tab Who handles what
            'invisible' => true,
            'label' => KText::_('RECOMMENDATION_SETTING_SUPERVISOR', 'Supervisor'),
            'tooltip' => KText::_('RECOMMENDATION_SETTING_SUPERVISOR_TIP', 'One person who sees every recommendation first, hands them out and completes them. Super Users and people with the permission to see all recommendations can stand in for them.'),
            'type' => 'account',
            'backOfficeHint' => true,
            'defaultlabel' => KText::_('ACCOUNT_PICK_NOBODY', 'Nobody'),
            'appliesWhen' => ['recommendation_supervised' => '1'],
            'positionForm' => 1031,
            'apiTitle' => 'Recommendation supervisor',
            'apiDescription' => 'The platform user id of the one account every new recommendation goes to while `recommendation_supervised` is 1. Any account of the site; 0 for nobody.',
        ];

        $propDefs['recommendation_recipients'] = [
            'name' => 'recommendation_recipients',
            // Chosen on the screen Permissions, tab Who handles what
            'invisible' => true,
            'label' => KText::_('RECOMMENDATION_SETTING_RECIPIENTS', 'Who acts on what visitors ask for'),
            'tooltip' => KText::_('RECOMMENDATION_SETTING_RECIPIENTS_TIP', 'Per group of recommendations, the people who act on them - any user account of your website.'),
            'type' => 'recommendationrecipients',
            'positionForm' => 1033,
            'apiTitle' => 'Recommendation recipients',
            'apiDescription' => 'Per audience (catalog, product-owner, developers, team), the accounts that get its recommendations: audience => {users: [platform user ids]}. Without a supervisor they see, take, work on and complete them and get a daily e-mail of new ones; with one they are who the supervisor hands them to. The software vendor\'s recommendations go to the Insights Hub relay, not to people. Writing replaces the whole map. Kept in the Commerce settings store.',
        ];

        // The vendor relay: sends the backlog's vendor-stakeholder recommendations (feature
        // proposals, capability gaps - WITH their visitor quotes) to the software vendor's
        // collection endpoint after each analysis sweep. Strictly opt-in: conversation quotes
        // never leave the install without the operator's explicit say-so.
        $propDefs['ai_vendor_relay'] = array_merge($aiExternal, [
            'name' => 'ai_vendor_relay',
            'label' => KText::_('Send vendor recommendations to the software vendor'),
            'tooltip' => KText::_('After each analysis run, sends the recommendations addressed to the software vendor - feature proposals and capability gaps, including the visitor quotes that back them - to the endpoint below. Each send also names this site\'s address and its usage totals (orders, conversations, products), so the vendor can weigh a request against the size of the shop. This helps the vendor build what your visitors actually asked for. Off by default; nothing leaves this site until you turn it on.'),
            'type' => 'boolean',
            'default' => '0',
            'positionForm' => 1060,
        ]);

        // While the relay is off, the vendor's recommendations wait for somebody to read them, edit them
        // and send them by hand (ConfigboxRecommendationVendorSend).
        $propDefs['recommendation_vendor_reviewer'] = $recommendationSetting + [
            'name' => 'recommendation_vendor_reviewer',
            // Chosen on the screen Permissions, tab Who handles what
            'invisible' => true,
            'label' => KText::_('RECOMMENDATION_SETTING_VENDOR_REVIEWER', 'Who reviews what goes to the software vendor'),
            'tooltip' => KText::_('RECOMMENDATION_SETTING_VENDOR_REVIEWER_TIP', 'While the recommendations are not sent automatically, they wait in the list for this person. They can change the text, take out what visitors said, and send each one to the software vendor or keep it back. Nobody chosen: the supervisor does it.'),
            'type' => 'account',
            'backOfficeHint' => true,
            'defaultlabel' => KText::_('RECOMMENDATION_SETTING_VENDOR_REVIEWER_NOBODY', 'The supervisor'),
            'appliesWhen' => ['ai_vendor_relay' => '!1'],
            'positionForm' => 1060.5,
            'apiTitle' => 'Vendor recommendation reviewer',
            'apiDescription' => 'While `ai_vendor_relay` is 0, the account that reviews, edits and sends the software vendor\'s recommendations by hand. 0: the supervisor (when `recommendation_supervised` is 1), else Super Users and holders of the permission to see all recommendations.',
        ];

        $propDefs['ai_vendor_relay_url'] = array_merge($aiExternal, [
            'name' => 'ai_vendor_relay_url',
            'label' => KText::_('Vendor endpoint URL'),
            'tooltip' => KText::_('Where the vendor recommendations are sent - an https:// address. Leave at the default unless the vendor tells you otherwise.'),
            'type' => 'string',
            'default' => 'https://insights.cbx-configurator.com',
            'positionForm' => 1062,
        ]);

        // Quotes as their own switch. Turning the relay on has always meant sending the visitor
        // wording that backs each recommendation, so this defaults ON and exists to let a store
        // relay WITHOUT it - the recommendations still go, stripped of the customers' own words.
        // What actually left is recorded per recommendation in the relay log, because the setting
        // and the last send disagree the moment someone changes this.
        $propDefs['ai_vendor_relay_verbatim'] = array_merge($aiExternal, [
            'name' => 'ai_vendor_relay_verbatim',
            'label' => KText::_('Include the visitor quotes'),
            'tooltip' => KText::_('Sends the visitors\' own words alongside each recommendation - what someone actually typed when they hit the gap, and the question that sums it up. Without them the vendor still gets the recommendation and the numbers behind it, but not the wording that makes the case. Turn this off if your privacy policy does not cover sharing customer wording with the software vendor; recommendations already sent are then sent again without it, which replaces the wording the vendor holds.'),
            'type' => 'boolean',
            'default' => '1',
            'positionForm' => 1064,
        ]);

        $propDefs['ai_end'] = [
            'name' => 'ai_end',
            'type' => 'groupend',
            'positionForm' => 1100,
        ];

        // ---------------------------------------------------------------------------------------
        // The agentic storefront - a CUSTOMER'S OWN assistant shopping this store over MCP. Stored
        // in its own table (#__cbx_config_storefront_mcp) through storeExternally, for the
        // same reason the AI group above is: a feature's settings belong to the feature rather than
        // to an ever-widening config row.
        //
        // Not to be confused with the AI group above, which configures the advisor panel on YOUR
        // storefront pages - your model, your prompt, your bill. This group configures the door
        // customers connect their own assistants to. Nor with the back-office MCP server, which is
        // a separate scope area and is not configurable here at all.
        //
        // @see ConfigboxStorefrontMcpHelper  the tools and the runtime read of these settings
        // @see docs/technical/com_configbox_storefront_mcp.md
        // ---------------------------------------------------------------------------------------

        $agentExternal = [
            'storeExternally' => 1,
            'foreignTableName' => '#__cbx_config_storefront_mcp',
            'foreignTableAlias' => 'config_storefront_mcp',
            'foreignTableKey' => 'config_id',
        ];

        $propDefs['agent_start'] = [
            'name' => 'agent_start',
            'type' => 'groupstart',
            'title' => KText::_('Customers\' AI Assistants (Agentic Storefront)'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 1110,
        ];

        $propDefs['agent_enabled'] = array_merge($agentExternal, [
            'name' => 'agent_enabled',
            'label' => KText::_('Let customers connect their own AI assistant'),
            'tooltip' => KText::_('Opens this store to a customer\'s own AI assistant, which can then browse your catalog, configure products through your rules and fill that customer\'s cart. Turning it off closes the door for everyone: existing connections stop working on their next call, and no new one can be granted. It does not affect the assistant on your own configurator pages, nor an AI assistant you connect to the back office.'),
            'type' => 'boolean',
            'default' => '1',
            'positionForm' => 1120,
        ]);

        // Kept in the Commerce settings store (key/value), like the quote and sales partner settings:
        // no column, and the same switch reads on every platform. @see ConfigboxAgentAccess
        $agentKeyValue = [
            'loadValue' => ['ConfigboxCommerce2SettingsFields', 'load'],
            'storeValue' => ['ConfigboxCommerce2SettingsFields', 'store'],
        ];

        // Before 3.8.95 one setting `agent_access_mode` held it for everybody; the migration copied it
        // into the three, and it is still read where none was ever written.
        // Who may use an agent, per kind of customer: what the cascade starts with (ConfigboxAgentAccess::
        // resolveChain()). A customer group, a company, a sales partner and the person can each say
        // otherwise - the most specific one that says something decides.
        $cascadeTooltip = KText::_('AGENT_CASCADE_TOOLTIP', 'How it is decided: this store setting comes first. A customer group, then the customer\'s company or sales partner, then the customer\'s own record can each say something else - the most specific one that says something decides. "As the level above" leaves it to the level before. On request means: not until a request is approved; approving one allows it for that person. The field of each level shows the whole chain and who decides.');

        $propDefs['agent_access_personal'] = $agentKeyValue + [
            'name' => 'agent_access_personal',
            'label' => KText::_('AGENT_ACCESS_PERSONAL_LABEL', 'AI agents for personal accounts'),
            'tooltip' => KText::_('AGENT_ACCESS_PERSONAL_HINT', 'People with an account of their own who neither belong to a company account nor work for a sales partner.').' '.$cascadeTooltip,
            'apiTitle' => 'AI agents for personal accounts',
            'apiDescription' => 'What the decision whether an AI agent may act for a customer starts with, for customers who neither belong to an approved company account nor work for an approved sales partner: `everyone` (always allowed), `on_request` (not until a request is approved) or `none` (not allowed). The customer group (`agent_access`), the company or sales partner (`agent_access`) and the customer (`agent_use`) can each say otherwise; the most specific one that says something decides. Kept in the Commerce settings store (key `agent_access_personal`; before 3.8.95 `agent_access_mode` for everybody).',
            'type' => 'dropdown',
            'choices' => ConfigboxAgentAccess::getModes(),
            'default' => 'everyone',
            'required' => 1,
            // The levels below that say otherwise, under the field (ConfigboxInheritedValues::agentStore()).
            'inheritedValue' => ['ConfigboxInheritedValues', 'agentStore'],
            'agentKind' => 'personal',
            'positionForm' => 1125,
        ];

        $propDefs['agent_access_company'] = $agentKeyValue + [
            'name' => 'agent_access_company',
            'label' => KText::_('AGENT_ACCESS_COMPANY_LABEL', 'AI agents for company accounts'),
            'tooltip' => KText::_('AGENT_ACCESS_COMPANY_HINT', 'The members of an approved company account - a company that buys from you for itself.').' '.$cascadeTooltip,
            'apiTitle' => 'AI agents for company accounts',
            'apiDescription' => 'The same as `agent_access_personal`, for the members of an approved company account (a direct-customer company). Kept in the Commerce settings store (key `agent_access_company`).',
            'type' => 'dropdown',
            'choices' => ConfigboxAgentAccess::getModes(),
            'default' => 'everyone',
            'required' => 1,
            // The levels below that say otherwise, under the field (ConfigboxInheritedValues::agentStore()).
            'inheritedValue' => ['ConfigboxInheritedValues', 'agentStore'],
            'agentKind' => 'company',
            'positionForm' => 1126,
        ];

        $propDefs['agent_access_partners'] = $agentKeyValue + [
            'name' => 'agent_access_partners',
            'label' => KText::_('AGENT_ACCESS_PARTNERS_LABEL', 'AI agents for sales partners'),
            'tooltip' => KText::_('AGENT_ACCESS_PARTNERS_HINT2', 'The people who work for one of your approved sales partners, in their partner area. Their requests can go to their regional sales manager - see who decides requests below.').' '.$cascadeTooltip,
            'apiTitle' => 'AI agents for sales partners',
            'apiDescription' => 'The same as `agent_access_personal`, for the people of an approved sales partner. Kept in the Commerce settings store (key `agent_access_partners`).',
            'type' => 'dropdown',
            'choices' => ConfigboxAgentAccess::getModes(),
            // No 'default' (unlike its two siblings): the field hides while sales partners are off
            // (addScreenLayout), and a field the form shows again gets its default put in - over the
            // store's choice. What shows is what the load callback says is in effect ('everyone' unless set).
            'required' => 1,
            // The levels below that say otherwise, under the field (ConfigboxInheritedValues::agentStore()).
            'inheritedValue' => ['ConfigboxInheritedValues', 'agentStore'],
            'agentKind' => 'partner',
            'positionForm' => 1127,
        ];

        $propDefs['agent_allow_anonymous'] = array_merge($agentExternal, [
            'name' => 'agent_allow_anonymous',
            'label' => KText::_('Allow browsing without a customer account'),
            'tooltip' => KText::_('Lets an assistant that is not signed in as anybody look at your catalog - products and their structure, priced exactly as your default customer group is allowed to see them (Customer Groups decides that, including whether prices are shown at all). It is READ-ONLY and always will be: everyone browsing anonymously shares one account, so configuring or using a cart would let them see each other\'s work. Turn this off to require a signed-in customer for everything.'),
            'type' => 'boolean',
            'default' => '1',
            'positionForm' => 1130,
        ]);

        $propDefs['agent_may_use_cart'] = array_merge($agentExternal, [
            'name' => 'agent_may_use_cart',
            'label' => KText::_('Assistants may use the customer\'s cart'),
            'tooltip' => KText::_('With this off an assistant can still browse and configure, and tell the customer what a configuration costs, but adding to the cart and everything after it - quantities, copying a line, removing one, saving a cart - is withheld. The customer finishes in the shop themselves.'),
            'type' => 'boolean',
            'default' => '1',
            'positionForm' => 1140,
        ]);

        // Translatable rather than a column: a CUSTOMER reads this, in their own browser, at the
        // moment they decide whether to trust an assistant with their account. The house rules
        // below are deliberately NOT translatable - see their tooltip.
        $propDefs['agent_consent_note'] = [
            'name' => 'agent_consent_note',
            'label' => KText::_('Extra note on the consent screen'),
            'tooltip' => KText::_('Shown to the customer on the screen where they approve an assistant, under the standard explanation of what it will be able to do. Leave empty for the standard text alone. This one is per language, because a customer reads it.'),
            'type' => 'translatable',
            'langType' => 130,
            'required' => 0,
            // Prose a customer reads, not a URL segment: the single-line input the other translatable
            // settings use truncates it to a few words in the form.
            'options' => 'USE_TEXTAREA',
            'rows' => 3,
            'positionForm' => 1150,
        ];

        $propDefs['agent_house_rules'] = array_merge($agentExternal, [
            'name' => 'agent_house_rules', 'dataType' => 'text', 'nullable' => true,
            'label' => KText::_('House rules for customers\' assistants'),
            'tooltip' => KText::_('Your own instructions, added to the briefing every connecting assistant receives - shop-specific facts, what to emphasise, what never to promise. One per line. Applies on top of the "Advice for AI assistants" you can set per product. Deliberately not per language: an assistant reads this, not a customer, and it applies your instructions whatever language it then speaks. Write "answer in the customer\'s language" here if that is what you want. A change reaches an assistant on its NEXT connection, not mid-conversation.'),
            'type' => 'string',
            'options' => 'USE_TEXTAREA',
            'rows' => 5,
            'positionForm' => 1160,
        ]);

        // `dataType` on both: the storage type is not inferred from the property type, and a `number`
        // with none declared publishes as decimal(20,4) over what are INT UNSIGNED columns. Same trap
        // `ai_agent_advice` hit with varchar-over-TEXT. (`ai_rate_limit_per_hour` above still has it —
        // pre-existing, left alone rather than swept into this change.)
        //
        // `min` on both, so the form REFUSES a zero with a sentence instead of the runtime quietly
        // substituting the default. Zero is the value an operator reaches for meaning "no limit", and
        // it would mean the opposite here: connections that expire the instant they are issued, and an
        // activity list pruned empty on every write. There is no "forever" to offer, so the tooltips
        // say what to type instead.
        $propDefs['agent_connection_days'] = array_merge($agentExternal, [
            'name' => 'agent_connection_days', 'dataType' => 'int unsigned',
            'label' => KText::_('Days a connection lasts'),
            'tooltip' => KText::_('How long an assistant stays connected after the customer approves it. It renews quietly while in use, so this is really "how long an unused connection survives before the customer has to approve it again". The customer can always turn one off sooner from their account page. Must be at least 1; for one that effectively never lapses, use a large number such as 3650.'),
            'type' => 'number',
            'min' => 1,
            'default' => 30,
            'positionForm' => 1170,
        ]);

        // THE AGENT ACTIVITY LOG - what is written down of what assistants do, and for how long.
        // Unlike the two figures above, 0 is a real answer here: it means "for good".
        $propDefs['agent_log_level'] = array_merge($agentExternal, [
            'apiTitle' => 'Agent activity: what is recorded',
            'apiDescription' => 'Which actions of AI agents are written to the agent activity log: 1 = what binds somebody (orders, quotes, approvals, account requests, deletions), 2 = also what changes something (default: the cart, configurations started, addresses, back-office records), 3 = everything, also each configurator selection and every look-up (product details, information, lists, the cart). What the lists then SHOW is chosen by each reader in their "Show" menu.',
            'name' => 'agent_log_level', 'dataType' => 'tinyint unsigned',
            'label' => KText::_('AGENTLOG_SETTING_LEVEL', 'What is recorded of what assistants do'),
            'tooltip' => KText::_('AGENTLOG_SETTING_LEVEL_TOOLTIP_2', 'Every action of an AI assistant can be written to the agent activity list, which you read under Agent activity and each customer reads in their account. The first choice records only what binds somebody: an order placed, a quote requested or accepted, an approval, a request for a company account, a customer saved, a record deleted. The second adds what changes something without binding anybody: the cart, a configuration started or built from a code, an address, a record written in the back office. The third adds each single configurator selection and every look-up - product lists, product details, information and documents, the cart, orders and quotes looked at - which is a lot; choose it while you look into something. Refused and failed attempts are recorded by the same rule. What a list shows of what is recorded, each reader chooses in its Show menu.'),
            'type' => 'dropdown',
            'choices' => [
                1 => KText::_('AGENTLOG_SETTING_RECORD_1', 'Orders, quotes, approvals, account requests and deletions only'),
                2 => KText::_('AGENTLOG_SETTING_RECORD_2', 'Also cart changes, configurations started and other changes'),
                3 => KText::_('AGENTLOG_SETTING_RECORD_3', 'Everything, also each configurator selection and every look-up'),
            ],
            'default' => 2,
            'positionForm' => 1180,
        ]);

        // WHAT ASSISTANTS TELL YOU - the feedback before adding to the cart, and the agent journal.
        // @see ConfigboxAgentJournalHelper
        $propDefs['agent_feedback_required'] = array_merge($agentExternal, [
            'apiTitle' => 'Agent feedback before adding to the cart',
            'apiDescription' => 'Whether an AI agent has to say how configuring went before it adds a configuration to the cart or asks for a quote. `1` (default): the adding tools refuse a call without a `feedback` object (ease 1-5, foundWhatWasNeeded yes/partly/no, problems, missing, confidence 1-5). `0`: the argument is optional.',
            'name' => 'agent_feedback_required',
            'label' => KText::_('AGENTJOURNAL_SETTING_FEEDBACK', 'Ask AI agents for feedback before they add to the cart or a quote'),
            'tooltip' => KText::_('AGENTJOURNAL_SETTING_FEEDBACK_TOOLTIP', 'An assistant that wants to add a configuration to the cart, or turn a cart into a quote, first has to say how configuring went - how easy it was, whether the product had what was asked for, what got in its way, what was missing and how sure it is. Without that the step is refused and the assistant is told what to send, so it costs the assistant one more sentence and, the first time, one more attempt. The customer sees nothing of it and nothing about the cart or the price changes. You read the answers under AI Assistant, Conversations, and they feed your insights and recommendations. Be aware that these are an AI model\'s own words about its experience - useful for finding unclear questions and rules, not a customer survey. Turned off, assistants may still send feedback but do not have to.'),
            'type' => 'boolean',
            'default' => '1',
            'positionForm' => 1191,
        ]);

        $propDefs['agent_journal_enabled'] = array_merge($agentExternal, [
            'apiTitle' => 'Agent journal',
            'apiDescription' => 'Whether sessions of AI agents are journalled next to the visitor conversations: per connection and day the counts, the feedback, the problems the agent reported and the refused or failed calls the agent activity log did not keep. `1` (default) or `0`. Turned off, the tool `cbx_shop_report_problem` is refused and nothing is collected.',
            'name' => 'agent_journal_enabled',
            'label' => KText::_('AGENTJOURNAL_SETTING_JOURNAL', 'Keep a journal of what goes wrong for AI agents'),
            'tooltip' => KText::_('AGENTJOURNAL_SETTING_JOURNAL_TOOLTIP', 'For each connected assistant and day, the store notes how many steps it took, what was refused or failed, where it went in circles, the feedback it gave and the problems it reported. You find these sessions under AI Assistant, Conversations, next to the conversations visitors had with your own assistant, and the regular review turns them into insights and recommendations - with your own AI key, like the review of conversations. Stored is what the assistant did and wrote, the name of the connection and the customer account it acted for; no contents of orders or addresses. Sessions are deleted after the number of days set for journalled conversations. Turned off, nothing of this is collected and assistants cannot report problems.'),
            'type' => 'boolean',
            'default' => '1',
            'positionForm' => 1192,
        ]);

        $propDefs['agent_order_approval'] = $agentKeyValue + [
            'name' => 'agent_order_approval',
            'label' => KText::_('AGENT_ORDER_APPROVAL_LABEL', 'Orders placed by AI agents are'),
            'tooltip' => KText::_('AGENT_ORDER_APPROVAL_HINT', 'Accepted automatically: an order an assistant places is an order right away, like one a customer places. Held until you approve them: it waits as a quote under Orders, Agent orders waiting for approval, and becomes an order when you approve it. You and the customer get an e-mail. A limit the customer set for the assistant comes first - the order reaches you after the customer approved it. Orders customers place themselves are not affected.'),
            'apiTitle' => 'Orders placed by AI agents',
            'apiDescription' => 'What happens to an order an AI agent places: `auto` - it is accepted like any order; `hold` - it waits as a quote until staff approve it. Kept in the Commerce settings store, not in the settings table.',
            'type' => 'dropdown',
            'choices' => ConfigboxAgentAccess::getOrderApprovalModes(),
            'default' => 'auto',
            'required' => 1,
            'positionForm' => 1196,
        ];

        // Where the host shop runs checkout (Magento): may an agent's order become a host order by itself?
        // Without these three the agent prepares a quote and the customer completes the purchase in the
        // shop (ConfigboxCommerce2Settings::agentsMayPlaceHostOrders()).
        $hostOrderSetting = [
            'platforms' => OnlyWhere::HOST_HAS_CHECKOUT,
            'loadValue' => ['ConfigboxCommerce2SettingsFields', 'load'],
            'storeValue' => ['ConfigboxCommerce2SettingsFields', 'store'],
        ];

        $propDefs['agent_host_orders'] = $hostOrderSetting + [
            'name' => 'agent_host_orders',
            'label' => KText::_('AGENT_HOST_ORDERS_LABEL', 'AI agents may place shop orders'),
            'tooltip' => KText::_('AGENT_HOST_ORDERS_HINT', 'Yes: when an assistant accepts a quote, it becomes a shop order right away (or when you approve it, if agent orders are held), paid with the offline payment method and sent with the shipping method below. No: the assistant prepares the quote, and the customer completes the purchase in the shop.'),
            'apiTitle' => 'AI agents may place shop orders',
            'apiDescription' => 'Magento only. `1`: a quote an AI agent accepts becomes a Magento order by itself (at staff approval when agent orders are held), with `agent_host_payment_method` and `agent_host_shipping_method`; it needs both, and the customer a Magento account. `0` (default): the agent prepares a quote and the customer checks out in the shop. Kept in the Commerce settings store, not in the settings table.',
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 1197,
        ];

        $propDefs['agent_host_payment_method'] = $hostOrderSetting + [
            'name' => 'agent_host_payment_method',
            'label' => KText::_('AGENT_HOST_PAYMENT_LABEL', 'Payment method for agent orders'),
            'tooltip' => KText::_('AGENT_HOST_PAYMENT_HINT', 'One of the shop\'s payment methods that need no customer at the screen: purchase order, bank transfer, check / money order. Card and other online payments need the customer and cannot be used.'),
            'apiTitle' => 'Payment method for agent orders',
            'apiDescription' => 'Magento only. The code of an enabled offline payment method (`purchaseorder`, `banktransfer`, `checkmo`, `cashondelivery`) used for orders AI agents place. The quote\'s customer reference becomes the purchase order number. Kept in the Commerce settings store.',
            'type' => 'dropdown',
            'choices' => method_exists(KenedoPlatform::p(), 'getHostAgentPaymentMethods') ? ['' => KText::_('AGENT_HOST_METHOD_NONE', 'None')] + KenedoPlatform::p()->getHostAgentPaymentMethods() : ['' => ''],
            'choicesAreSiteData' => true, // the host shop's own payment/shipping methods - not in generated schemas
            'default' => '',
            'appliesWhen' => ['agent_host_orders' => '1'],
            'positionForm' => 1198,
        ];

        $propDefs['agent_host_shipping_method'] = $hostOrderSetting + [
            'name' => 'agent_host_shipping_method',
            'label' => KText::_('AGENT_HOST_SHIPPING_LABEL', 'Shipping method for agent orders'),
            'tooltip' => KText::_('AGENT_HOST_SHIPPING_HINT', 'The shipping method agent orders are sent with. Shops whose customers choose a pickup point or a delivery slot should leave agent orders off.'),
            'apiTitle' => 'Shipping method for agent orders',
            'apiDescription' => 'Magento only. The carrier_method code (e.g. `flatrate_flatrate`) used for orders AI agents place. Kept in the Commerce settings store.',
            'type' => 'dropdown',
            'choices' => method_exists(KenedoPlatform::p(), 'getHostAgentShippingMethods') ? ['' => KText::_('AGENT_HOST_METHOD_NONE', 'None')] + KenedoPlatform::p()->getHostAgentShippingMethods() : ['' => ''],
            'choicesAreSiteData' => true, // the host shop's own payment/shipping methods - not in generated schemas
            'default' => '',
            'appliesWhen' => ['agent_host_orders' => '1'],
            'positionForm' => 1199,
        ];

        // The same for the purchase orders of purchasing systems (PunchOut), with methods of their own
        // (ConfigboxCommerce2Settings::purchaseOrdersBecomeHostOrders()).
        $propDefs['punchout_host_orders'] = $hostOrderSetting + [
            'name' => 'punchout_host_orders',
            'label' => KText::_('PUNCHOUT_HOST_ORDERS_LABEL', 'Purchase orders become shop orders'),
            'tooltip' => KText::_('PUNCHOUT_HOST_ORDERS_HINT', 'Yes: a purchase order a customer\'s purchasing system sends for a transferred cart becomes a shop order right away, at the prices that were transferred, with the payment and shipping method below. No: purchase orders are refused, and the carts still go back to the purchasing system.'),
            'apiTitle' => 'Purchase orders from purchasing systems become shop orders',
            'apiDescription' => 'Magento only. `1`: a cXML OrderRequest for a PunchOut cart becomes a Magento order, with `punchout_host_payment_method` and `punchout_host_shipping_method`; it needs both. `0` (default): an OrderRequest is answered 450. Kept in the Commerce settings store, not in the settings table.',
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 1199.1,
        ];

        $propDefs['punchout_host_payment_method'] = $hostOrderSetting + [
            'name' => 'punchout_host_payment_method',
            'label' => KText::_('PUNCHOUT_HOST_PAYMENT_LABEL', 'Payment method for purchase orders'),
            'tooltip' => KText::_('PUNCHOUT_HOST_PAYMENT_HINT', 'One of the shop\'s payment methods that need no customer at the screen. "Purchase Order" keeps the customer\'s order number with the payment.'),
            'apiTitle' => 'Payment method for purchase orders',
            'apiDescription' => 'Magento only. The code of an enabled offline payment method used for the orders purchasing systems send; with `purchaseorder` the order number of the purchasing system is the purchase order number. Kept in the Commerce settings store.',
            'type' => 'dropdown',
            'choices' => $propDefs['agent_host_payment_method']['choices'],
            'choicesAreSiteData' => true, // the host shop's own payment/shipping methods - not in generated schemas
            'default' => '',
            'appliesWhen' => ['punchout_host_orders' => '1'],
            'positionForm' => 1199.2,
        ];

        $propDefs['punchout_host_shipping_method'] = $hostOrderSetting + [
            'name' => 'punchout_host_shipping_method',
            'label' => KText::_('PUNCHOUT_HOST_SHIPPING_LABEL', 'Shipping method for purchase orders'),
            'tooltip' => KText::_('PUNCHOUT_HOST_SHIPPING_HINT', 'The shipping method these orders are sent with. The purchasing system sees the prices of the cart only: what this method costs is added to the shop order and is not part of the purchase order.'),
            'apiTitle' => 'Shipping method for purchase orders',
            'apiDescription' => 'Magento only. The carrier_method code (e.g. `freeshipping_freeshipping`) used for the orders purchasing systems send. Its cost comes on top of the purchase order\'s total. Kept in the Commerce settings store.',
            'type' => 'dropdown',
            'choices' => $propDefs['agent_host_shipping_method']['choices'],
            'choicesAreSiteData' => true, // the host shop's own payment/shipping methods - not in generated schemas
            'default' => '',
            'appliesWhen' => ['punchout_host_orders' => '1'],
            'positionForm' => 1199.3,
        ];

        $propDefs['agent_notify_emails'] = $agentKeyValue + [
            'name' => 'agent_notify_emails',
            'label' => KText::_('AGENT_NOTIFY_LABEL', 'Who is told about requests and waiting agent orders'),
            'tooltip' => KText::_('AGENT_NOTIFY_HINT', 'E-mail addresses, one per line. Each of them gets an e-mail when a customer asks to use an AI agent and when an agent order waits for your approval. Leave empty to use the addresses that are told about new sales partner requests.'),
            'apiTitle' => 'Recipients of AI agent requests and waiting agent orders (before 3.8.150)',
            'apiDescription' => 'Since 3.8.150 the addresses of the accounts in the row `ai_agent` of `approval_recipients`, separated by line breaks; writing it sets the rows `ai_agent`, `agent_order` and `machine_access` (an address of no account is refused, 3.8.285). Empty: those of the row `default` are told. Kept for clients of before - use `approval_recipients`.',
            'type' => 'string',
            'options' => 'USE_TEXTAREA',
            'rows' => 3,
            // Replaced by the recipients in the group Approvals (approval_recipients).
            'invisible' => true,
            'positionForm' => 1200,
        ];

        $propDefs['agent_request_approver'] = $agentKeyValue + [
            'name' => 'agent_request_approver',
            // Chosen on the screen Permissions, tab Who handles what
            'invisible' => true,
            'label' => KText::_('AGENT_APPROVER_LABEL', 'Who decides requests to use an AI agent'),
            'tooltip' => KText::_('AGENT_APPROVER_HINT', 'Store staff: the addresses above are told, and staff decide under Account requests. The customer\'s regional sales manager: the manager of the customer\'s company is told by e-mail, sees the request in their own Account requests and decides it there - for a sales partner\'s people the manager of the sales partner, for a direct customer the manager of their company. Where the company has no regional sales manager, or the manager no e-mail address, the request goes to the addresses above, and staff decide. Staff can always decide every request. A manager also needs the permission to approve and decline account requests (Sales partners, Regional sales managers may).'),
            'apiTitle' => 'Who decides requests to use an AI agent',
            'apiDescription' => 'Who is told about a request to use an AI agent and decides it: `staff` (default) - the recipients in `agent_notify_emails`; `manager` - the regional sales manager of the account\'s company (falls back to `staff` where the company has none or the manager has no e-mail address). Kept in the Commerce settings store, not in the settings table.',
            'type' => 'dropdown',
            'choices' => ConfigboxAgentAccess::getApprovers(),
            'default' => 'staff',
            'required' => 1,
            'positionForm' => 1201,
        ];

        // Webhooks customers and sales partners set up themselves in the AI agents tab, for whoever may
        // use AI agents and API keys. @see ConfigboxCustomerWebhooks
        $propDefs['customer_webhooks'] = $agentKeyValue + [
            'name' => 'customer_webhooks',
            'label' => KText::_('CWH_SETTING_LABEL', 'Customers and sales partners may set up webhooks'),
            'tooltip' => KText::_('CWH_SETTING_HINT', 'Yes: in the AI agents tab of their account, everybody who may use AI agents and API keys can have their own software told about their quotes and orders - quote created, sent with prices, accepted, expired, orders placed, shipped and paid, approvals. Each delivery carries only what that account sees in its own area. They go only to https addresses on the public internet. No: the webhooks customers made stop getting deliveries, and none can be added. Your own webhooks under Automation are not affected. You see the customers\' webhooks under Automation, Customer webhooks, and can pause or delete each.'),
            'apiTitle' => 'Customer webhooks',
            'apiDescription' => 'Whether customers and sales partner people may register their own webhooks (AI agents tab, /cbx-api/v1/my/webhooks). `1` (default) or `0`. Needs the account to be allowed AI agents and API keys too. Off, their webhooks get no deliveries and none can be added. Kept in the Commerce settings store, not in the settings table.',
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 1209.2,
        ];

        $propDefs['customer_webhooks_max'] = $agentKeyValue + [
            'name' => 'customer_webhooks_max',
            // loadValue hands it over as a string ("5"), and the API has always served it so.
            'readType' => 'string',
            'label' => KText::_('CWH_SETTING_MAX_LABEL', 'Webhooks per person'),
            'tooltip' => KText::_('CWH_SETTING_MAX_HINT', 'How many webhooks one person may have. Each webhook gets its own copy of every event it chose, so a small number keeps the work for your server small.'),
            'apiTitle' => 'Customer webhooks per person',
            'apiDescription' => 'How many webhooks one customer or sales partner person may have, 1 to 50. Default 5. Kept in the Commerce settings store, not in the settings table.',
            'type' => 'number',
            'numberType' => 'integer',
            'min' => 1,
            'max' => ConfigboxCustomerWebhooks::MAX_MAX,
            'default' => ConfigboxCustomerWebhooks::DEFAULT_MAX,
            'appliesWhen' => ['customer_webhooks' => '1'],
            'positionForm' => 1209.3,
        ];
        $propDefs['agent_activity_retention_days'] = array_merge($agentExternal, [
            'apiTitle' => 'Agent activity: days kept',
            'apiDescription' => 'How many days entries of the agent activity log are kept before the clean-up removes them. 0 keeps them for good. Default 90.',
            'name' => 'agent_activity_retention_days', 'dataType' => 'int unsigned',
            'label' => KText::_('AGENTLOG_SETTING_RETENTION', 'Keep agent activity for this many days'),
            'tooltip' => KText::_('AGENTLOG_SETTING_RETENTION_TOOLTIP', 'Entries older than this are removed by the regular clean-up, from your list and from the customers. Shorter keeps less about your customers, longer answers what an assistant did last quarter. 0 keeps them for good. Quotes and orders themselves are not touched by this.'),
            'type' => 'number',
            'min' => 0,
            'default' => 90,
            'positionForm' => 1185,
        ]);

        $propDefs['agent_log_detail_retention_days'] = array_merge($agentExternal, [
            'apiTitle' => 'Agent activity: days the finest entries are kept',
            'apiDescription' => 'How many days the entries only the third recording choice writes (single configurator selections, previews, look-ups) are kept. 0 keeps them as long as the rest; never longer than the rest. Default 14.',
            'name' => 'agent_log_detail_retention_days', 'dataType' => 'int unsigned',
            'label' => KText::_('AGENTLOG_SETTING_DETAIL_RETENTION', 'Agent activity data retention time'),
            'tooltip' => KText::_('AGENTLOG_SETTING_DETAIL_RETENTION_TOOLTIP', 'Applies to the finest entries only - each selection, previews and everything an assistant merely looked at. There are many of them and they are rarely asked about after a few days, so they can go sooner than the rest. 0 keeps them as long as everything else.'),
            'type' => 'number',
            'unit' => KText::_('COMMERCE2_UNIT_DAYS', 'days'),
            'min' => 0,
            'default' => 14,
            'positionForm' => 1190,
        ]);

        // THE AGENT COMMERCE PROTOCOLS - checkouts by AI agent platforms (ACP, UCP; AP2 mandates) and the
        // agent signatures of Visa, Mastercard and Web Bot Auth. All off by default. @see ConfigboxAgentCommerce
        // Where the host routes /.well-known/acp.json, /.well-known/ucp and /cbx-api/acp|ucp/....
        $agentCommercePlatforms = ['platforms' => OnlyWhere::HOST_ROUTES_ENDPOINTS];
        // Paying with a credential: not where the host runs checkout (ConfigboxAgentPaymentHandlers).
        $agentPaymentPlatforms = ['platforms' => OnlyWhere::CBX_HAS_CHECKOUT];

        $hostCheckout = ConfigboxCommerce2Settings::hostOwnsCheckout();

        $propDefs['acp_enabled'] = $agentCommercePlatforms + $agentKeyValue + [
            'name' => 'acp_enabled',
            'label' => KText::_('AGENTCOM_SETTING_ACP', 'Agentic Commerce Protocol (ACP)'),
            'tooltip' => $hostCheckout
                ? KText::_('AGENTCOM_SETTING_ACP_HINT_HOST', 'The checkout protocol of OpenAI and Stripe. On: platforms can open checkouts for a customer account they linked, the store publishes /.well-known/acp.json and a product feed, and orders are placed as shop orders on invoice with a purchase order number.')
                : KText::_('AGENTCOM_SETTING_ACP_HINT', 'The checkout protocol of OpenAI and Stripe. On: platforms can open checkouts for a customer account they linked, the store publishes /.well-known/acp.json and a product feed, orders can be placed on invoice with a purchase order number, and agents pay by card through the payment providers that take delegated payments (see Payment methods for AI agents below).'),
            'apiTitle' => 'Agentic Commerce Protocol',
            'apiDescription' => '`1`: the ACP endpoints answer (/.well-known/acp.json, /cbx-api/acp/checkout_sessions, the product feed). `0` (default): they answer 404. Kept in the Commerce settings store.',
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 1201.5,
        ];

        $propDefs['ucp_enabled'] = $agentCommercePlatforms + $agentKeyValue + [
            'name' => 'ucp_enabled',
            'label' => KText::_('AGENTCOM_SETTING_UCP', 'Universal Commerce Protocol (UCP)'),
            'tooltip' => $hostCheckout
                ? KText::_('AGENTCOM_SETTING_UCP_HINT_HOST', 'The commerce protocol of Google and partners. On: the store publishes its business profile at /.well-known/ucp with its signing key, platforms check out for a linked customer account, the store\'s payment terms are offered, and orders are placed as shop orders on invoice.')
                : KText::_('AGENTCOM_SETTING_UCP_HINT', 'The commerce protocol of Google and partners. On: the store publishes its business profile at /.well-known/ucp with its signing key, platforms check out for a linked customer account, the store\'s payment terms are offered, orders are placed on invoice, and agents pay with Google Pay, Stripe or card network tokens through the payment providers that take them (see Payment methods for AI agents below).'),
            'apiTitle' => 'Universal Commerce Protocol',
            'apiDescription' => '`1`: the UCP endpoints answer (/.well-known/ucp, /cbx-api/ucp/checkout-sessions, /cbx-api/ucp/orders). `0` (default): they answer 404. Kept in the Commerce settings store.',
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 1202,
        ];

        $propDefs['ap2_enabled'] = $agentCommercePlatforms + $agentKeyValue + [
            'name' => 'ap2_enabled',
            'label' => KText::_('AGENTCOM_SETTING_AP2', 'Require AP2 mandates for UCP checkouts'),
            'tooltip' => KText::_('AGENTCOM_SETTING_AP2_HINT', 'Agent Payments Protocol. On: the store signs every checkout it offers, and a checkout is completed only with the buyer\'s checkout mandate for exactly that offer - the proof that the agent was allowed to buy. The mandate is kept with the order.'),
            'apiTitle' => 'AP2 checkout mandates',
            'apiDescription' => '`1`: UCP checkouts carry ap2.merchant_authorization and completing needs ap2.checkout_mandate (AP2 v0.2). `0` (default): no mandates. Kept in the Commerce settings store.',
            'type' => 'boolean',
            'default' => 0,
            'appliesWhen' => ['ucp_enabled' => '1'],
            'positionForm' => 1203,
        ];

        $propDefs['agent_invoice_for'] = $agentCommercePlatforms + $agentKeyValue + [
            'name' => 'agent_invoice_for',
            'label' => KText::_('AGENTCOM_SETTING_INVOICE_FOR', 'Who may buy on invoice through these protocols'),
            'tooltip' => KText::_('AGENTCOM_SETTING_INVOICE_FOR_HINT', 'An agent completes a checkout with the buyer\'s purchase order number; the order is invoiced to the account. Choose which accounts may do that. The others can prepare a checkout, and complete the order in the shop.'),
            'apiTitle' => 'Invoice through agent commerce protocols',
            'apiDescription' => '`companies` (default: company and sales partner accounts), `everyone`, or `nobody`. Kept in the Commerce settings store.',
            'type' => 'dropdown',
            'choices' => ConfigboxAgentCommerce::getInvoiceAudiences(),
            'default' => ConfigboxAgentCommerce::INVOICE_COMPANIES,
            'positionForm' => 1204,
        ];

        $propDefs['agent_payment_terms'] = $agentCommercePlatforms + $agentKeyValue + [
            'name' => 'agent_payment_terms',
            'label' => KText::_('AGENTCOM_SETTING_TERMS', 'Payment terms announced to agents'),
            'tooltip' => KText::_('AGENTCOM_SETTING_TERMS_HINT', 'What the protocols tell an agent about when an invoice is due. Your invoices themselves are not changed by this.'),
            'apiTitle' => 'Payment terms for agent commerce',
            'apiDescription' => '`immediate`, `net_15`, `net_30` (default), `net_60` or `net_90`. Announced in ACP checkouts and as UCP payment terms; a longer term an agent asks for is refused. Kept in the Commerce settings store.',
            'type' => 'dropdown',
            'choices' => ConfigboxAgentCommerce::getPaymentTermChoices(),
            'default' => 'net_30',
            'positionForm' => 1205,
        ];

        // Delegated payments: an agent pays with a credential the buyer granted it (ACP shared payment
        // token, Google Pay token, card network agent token). WHICH handlers are offered is derived from
        // the published payment providers (ConfigboxAgentPaymentHandlers), never configured here; these
        // switches only narrow it. Positions 1205.x: the group's integer slots are all taken.
        $propDefs['agent_card_payments'] = $agentPaymentPlatforms + $agentKeyValue + [
            'name' => 'agent_card_payments',
            'label' => KText::_('AGENTPAY_SETTING_ENABLED', 'AI agents may pay'),
            'tooltip' => KText::_('AGENTPAY_SETTING_ENABLED_HINT', 'On: an agent completing a checkout can pay with a payment credential the buyer gave it - a card token, Google Pay or a card network agent token - through your payment providers that take them. The order is placed and charged at once. Off: agents can only order on invoice.'),
            'apiTitle' => 'Agent payments',
            'apiDescription' => '`1` (default): ACP and UCP offer the payment handlers derived from the published payment providers that charge delegated credentials, and completing a checkout with one charges it. `0`: only invoice is offered. Kept in the Commerce settings store.',
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 1205.1,
        ];

        $propDefs['agent_network_tokens'] = $agentPaymentPlatforms + $agentKeyValue + [
            'name' => 'agent_network_tokens',
            'label' => KText::_('AGENTPAY_SETTING_NETWORK_TOKENS', 'Card network agent tokens'),
            'tooltip' => KText::_('AGENTPAY_SETTING_NETWORK_TOKENS_HINT', 'Visa Intelligent Commerce and Mastercard Agent Pay give an agent a card token with a one-time cryptogram. Your store receives the token itself and passes it to the payment provider, which brings your server into PCI DSS scope (SAQ D). Turn it on only when your payment provider has enabled network tokens for your account.'),
            'apiTitle' => 'Card network agent tokens',
            'apiDescription' => '`1`: UCP offers a `<store>.network_token` handler when a published payment provider charges network tokens. `0` (default): not offered. Kept in the Commerce settings store.',
            'type' => 'boolean',
            'default' => 0,
            'appliesWhen' => ['agent_card_payments' => '1'],
            'positionForm' => 1205.2,
        ];

        $propDefs['google_pay_merchant_id'] = $agentPaymentPlatforms + $agentKeyValue + [
            'name' => 'google_pay_merchant_id',
            'label' => KText::_('AGENTPAY_SETTING_GPAY_MERCHANT', 'Google Pay merchant ID'),
            'tooltip' => KText::_('AGENTPAY_SETTING_GPAY_MERCHANT_HINT', 'From the Google Pay and Wallet Console. Google Pay needs it in live mode; in test mode it can stay empty.'),
            'apiTitle' => 'Google Pay merchant ID',
            'apiDescription' => 'The merchant id announced in the UCP com.google.pay handler (merchant_info.merchant_id). Optional in test mode. Kept in the Commerce settings store.',
            'type' => 'string',
            'size' => 40,
            'appliesWhen' => ['agent_card_payments' => '1'],
            'positionForm' => 1205.3,
        ];

        $propDefs['agent_signatures'] = $agentCommercePlatforms + $agentKeyValue + [
            'name' => 'agent_signatures',
            'label' => KText::_('AGENTCOM_SETTING_SIGNATURES', 'Signed AI agents'),
            'tooltip' => KText::_('AGENTCOM_SETTING_SIGNATURES_HINT', 'Visa Trusted Agent Protocol, Mastercard Agent Pay and Web Bot Auth (ChatGPT, Cloudflare) sign an agent\'s requests, so the store can tell which agent is calling. Checked: a valid signature is recorded in the agent activity log and on the checkout, a bad one is refused. Required: checkouts through ACP and UCP are refused without a valid signature.'),
            'apiTitle' => 'Agent signatures',
            'apiDescription' => '`off` (default), `verify` (check signed requests, refuse bad ones, record the agent) or `require` (ACP and UCP checkouts need a valid RFC 9421 signature). Kept in the Commerce settings store.',
            'type' => 'dropdown',
            'choices' => ConfigboxAgentSignature::getModes(),
            'default' => ConfigboxAgentSignature::MODE_OFF,
            'positionForm' => 1206,
        ];

        $propDefs['agent_key_directories'] = $agentCommercePlatforms + $agentKeyValue + [
            'name' => 'agent_key_directories',
            'label' => KText::_('AGENTCOM_SETTING_DIRECTORIES', 'Agent key directories you trust'),
            'tooltip' => KText::_('AGENTCOM_SETTING_DIRECTORIES_HINT', 'One https address per line: where the keys of the agents you recognise are published, for example https://chatgpt.com/.well-known/http-message-signatures-directory, the key directory Mastercard or Visa gave you ({keyid} in an address is replaced with the key asked for). Keys are only ever fetched from these addresses.'),
            'apiTitle' => 'Trusted agent key directories',
            'apiDescription' => 'https URLs of JWK sets (Web Bot Auth key directories, UCP profiles), one per line; {keyid} is replaced with the key id for a store with one address per key. Only these are fetched. Kept in the Commerce settings store.',
            'type' => 'string',
            'options' => 'USE_TEXTAREA',
            'rows' => 3,
            'appliesWhen' => ['agent_signatures' => ['verify', 'require']],
            'positionForm' => 1207,
        ];

        $propDefs['agent_commerce_setup'] = $agentCommercePlatforms + [
            'name' => 'agent_commerce_setup',
            'label' => KText::_('AGENTCOM_SETTING_SETUP', 'Addresses for agent platforms'),
            'type' => 'agentcommercesetup',
            'apiTitle' => 'Agent commerce addresses',
            'apiDescription' => 'Layout only: the discovery documents and endpoints of the agent commerce protocols.',
            'positionForm' => 1208,
        ];

        // The trial of WebMCP: the assistant built into the visitor's browser gets tools from the configurator page
        // itself. A switch of its own, off by default, and independent of "Let customers connect their own AI
        // assistant" - nothing connects here. @see Rovexo\CbxCore\Agents\WebMcp\WebMcpAccess
        $propDefs['webmcp_enabled'] = array_merge($agentExternal, [
            'name' => 'webmcp_enabled',
            'label' => KText::_('SETTINGS_WEBMCP_ENABLED_LABEL', 'Offer the configurator page to the assistant in the visitor\'s browser'),
            'tooltip' => KText::_('SETTINGS_WEBMCP_ENABLED_HINT', 'Experimental. Some browsers try out WebMCP: a page tells the assistant in the browser what it can do there. With this on, that assistant can read the configuration, choose answers and add to the cart, on the page the visitor is looking at. The visitor sees every change and is asked before other answers are changed and before something goes into the cart. The assistant cannot reach quotes, orders, payment, addresses or uploads. "Assistants may use the customer\'s cart" applies here too. In browsers without WebMCP nothing changes.'),
            'apiTitle' => 'Offer the configurator page to the assistant in the visitor\'s browser (experimental)',
            'apiDescription' => 'Whether the configurator page registers its tools with the browser (WebMCP, an experiment of the browsers\' makers), so that the assistant in the visitor\'s browser can read the configuration, choose answers and add to the cart. `0` by default. Needs the add-on `ai`; does not depend on `agent_enabled`. The cart tool also needs `agent_may_use_cart`.',
            'type' => 'boolean',
            'default' => '0',
            'positionForm' => 1209.65,
        ]);

        $propDefs['webmcp_trial_tokens'] = array_merge($agentExternal, [
            'name' => 'webmcp_trial_tokens', 'dataType' => 'text', 'nullable' => true,
            'label' => KText::_('SETTINGS_WEBMCP_TOKENS_LABEL', 'Your trial tokens'),
            'tooltip' => KText::_('SETTINGS_WEBMCP_TOKENS_HINT', 'One per line. While WebMCP is a trial, a browser offers it to its visitors only on websites that have registered with the browser\'s maker and show the token they got. You register your own domain there; CBX registers nothing for you. Without a token it works only in browsers where WebMCP was switched on by hand.'),
            'apiTitle' => 'Trial tokens for WebMCP',
            'apiDescription' => 'The store\'s own origin trial tokens for WebMCP, one per line. The configurator page shows them to the browser. Public by nature: they are bound to the store\'s domain.',
            'type' => 'string',
            'options' => 'USE_TEXTAREA',
            'rows' => 3,
            'appliesWhen' => ['webmcp_enabled' => '1'],
            'positionForm' => 1209.7,
        ]);

        $propDefs['agent_end'] = [
            'name' => 'agent_end',
            'type' => 'groupend',
            'positionForm' => 1210,
        ];

        // ---------------------------------------------------------------------------------------
        // The back-office authoring assistant - the panel in the ADMIN that builds catalogs when an
        // admin describes them. Its own table (#__cbx_config_admin_assistant, migration
        // 3.8.34) for the same reason as the two groups above.
        //
        // It is none of the three neighbours it could be confused with: the AI group configures the
        // advisor panel your CUSTOMERS see, the agent group configures the door customers connect
        // their OWN assistants to, and the back-office MCP server is reached with a token and is not
        // configurable here at all. This one is the assistant YOU talk to, inside your own admin.
        //
        // The Anthropic key is deliberately not repeated here - the field in the AI group above is
        // the store's one key, and both assistants read it.
        //
        // Its own position range (3700+) rather than fields appended to the AI group: a propdef
        // positioned inside another group's groupstart..groupend range renders inside THAT group,
        // which for a collapsed group means a setting nobody can find.
        //
        // @see ConfigboxAdminAssistantHelper
        // @see docs/internal/specs/com_configbox_authoring_assistant_proposal.md
        // ---------------------------------------------------------------------------------------

        $adminAssistantExternal = [
            'storeExternally' => 1,
            'foreignTableName' => '#__cbx_config_admin_assistant',
            'foreignTableAlias' => 'config_admin_assistant',
            'foreignTableKey' => 'config_id',
        ];

        $propDefs['ai_admin_start'] = [
            'name' => 'ai_admin_start',
            'type' => 'groupstart',
            'title' => KText::_('AI_BACKEND_ASSISTANT_TITLE', 'AI Backend Assistant'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 1220,
        ];

        $propDefs['ai_admin_enabled'] = array_merge($adminAssistantExternal, [
            'name' => 'ai_admin_enabled',
            'label' => KText::_('Enable the authoring assistant'),
            'tooltip' => KText::_('Adds an assistant panel to every ConfigBox admin screen. Describe a product and it builds it - pages, questions, answers, rules and prices - showing each step and opening what it just changed. It writes to your live store immediately and there is no undo, so it is off until you switch it on. It also needs the key of the provider of its model, under AI providers. Only users who may manage ConfigBox can see or use it.'),
            'type' => 'boolean',
            'default' => '0',
            'positionForm' => 1230,
        ]);

        $propDefs['ai_admin_model'] = array_merge($adminAssistantExternal, [
            'name' => 'ai_admin_model',
            'label' => KText::_('Model'),
            'tooltip' => KText::_('Building a product is long work with many steps in a row. Smaller models lose the thread of a twenty-step build more often; the setting is here for simple catalogs and for trying.'),
            'type' => 'dropdown',
            // AN EMPTY VALUE IS A REAL CHOICE, and it is listed as one. The settings row exists on every
            // install before anyone opens this group, so the column starts empty - and an edit form
            // renders what it loaded, never the declared default, which showed "- none selected -"
            // for a store that was in fact running Sonnet. getSettings() has always read empty as the
            // recommended model; this says so in the form.
            'choices' => [
                '' => KText::_('Recommended - currently Claude Sonnet 5'),
            ] + ConfigboxAiModels::getChoices(ConfigboxAiModels::USE_ADMIN, [
                'claude-sonnet-5' => KText::_('AI_MODEL_NOTE_RECOMMENDED', 'recommended'),
                'claude-haiku-4-5-20251001' => KText::_('AI_MODEL_NOTE_HAIKU_ADMIN', 'cheapest; least reliable over long builds'),
                'claude-opus-5' => KText::_('AI_MODEL_NOTE_MOST_CAPABLE', 'most capable, most expensive'),
            ]),
            'searchable' => true,
            'helpText' => KText::_('AI_MODEL_PROVIDER_HELP_ADMIN', 'Only models that can also read the images you attach are listed. Needs the key of the model\'s provider under AI providers.'),
            'default' => 'claude-sonnet-5',
            'positionForm' => 1240,
        ]);

        // One level per permission area (AssistantLimit): the assistant does what the person may do, and no more than this
        $propDefs['ai_admin_areas'] = array_merge($adminAssistantExternal, [
            'name' => 'ai_admin_areas',
            'label' => KText::_('AI_ADMIN_AREAS', 'What the assistant may do'),
            'tooltip' => KText::_('AI_ADMIN_AREAS_TOOLTIP', 'The assistant never does more than the person who talks to it may do. Here you limit it further, for each area. What it reads goes to the AI provider. The system, PHP code and the export of personal data are never open to it.'),
            'type' => 'arealevels',
            'withoutAreas' => \Rovexo\CbxCore\Assistant\BackOffice\AssistantLimit::CLOSED_AREAS,
            'default' => \Rovexo\CbxCore\Assistant\BackOffice\AssistantLimit::DEFAULT,
            'positionForm' => 1250,
            'apiTitle' => 'What the back-office assistant may do',
            'apiDescription' => 'Comma-separated permissions (`catalog:manage,orders:view`): the most the back-office assistant may do in each area. It never does more than the person it works for may do. An area that is missing is closed to it; `none` closes every area.',
        ]);

        $propDefs['ai_admin_decisions'] = array_merge($adminAssistantExternal, [
            'name' => 'ai_admin_decisions',
            'label' => KText::_('AI_ADMIN_DECISIONS', 'Decide on requests and price quotes'),
            'tooltip' => KText::_('AI_ADMIN_DECISIONS_TOOLTIP', 'Works only for people who may decide or price quotes themselves, and the assistant asks them before every decision.'),
            'type' => 'boolean',
            'default' => '0',
            'positionForm' => 1255,
            'apiTitle' => 'The assistant may decide on requests and price quotes',
            'apiDescription' => 'Whether the back-office assistant may decide on account requests and orders of AI agents and set, release or refuse the prices of quotes, for people who may do that themselves. It asks for a yes before every decision.',
        ]);

        $propDefs['ai_admin_follow_along'] = array_merge($adminAssistantExternal, [
            'name' => 'ai_admin_follow_along',
            'label' => KText::_('Let the assistant move your screen'),
            'tooltip' => KText::_('While the assistant works, your admin screen follows it to whatever it has just built or changed, so you watch the work happen in the real interface instead of reading about it. Each step is listed with a link either way, and the panel has its own switch for this that you can flip mid-conversation.'),
            'type' => 'boolean',
            'default' => '1',
            'positionForm' => 1260,
        ]);

        $propDefs['ai_admin_max_tokens'] = array_merge($adminAssistantExternal, [
            'name' => 'ai_admin_max_tokens',
            'label' => KText::_('Maximum reply length'),
            'tooltip' => KText::_('In tokens, roughly three quarters of a word each. It caps ONE step of the assistant\'s work, not the whole job - and a step is a short plan plus the records it writes, so this needs far more room than a chat reply. Too low and a step is cut off before it produces anything, which ends the work with nothing done.'),
            'type' => 'number',
            'default' => '8000',
            'positionForm' => 1270,
        ]);

        $propDefs['ai_admin_snapshot_keep'] = array_merge($adminAssistantExternal, [
            'name' => 'ai_admin_snapshot_keep',
            'label' => KText::_('Safety copies to keep per product'),
            'tooltip' => KText::_('Before the assistant changes a product that already exists, it exports the whole product to a package you can import back. One is kept per conversation turn that touches the product, and older ones are deleted once there are more than this. Packages you exported yourself from the Product Transfer screen are never touched.'),
            'type' => 'number',
            'default' => '10',
            'positionForm' => 1280,
        ]);

        $propDefs['ai_admin_end'] = [
            'name' => 'ai_admin_end',
            'type' => 'groupend',
            'positionForm' => 1320,
        ];

        $propDefs['ai_admin_apps_start'] = [
            'name' => 'ai_admin_apps_start',
            'type' => 'groupstart',
            'title' => KText::_('SETTINGS_STAFF_KEYS_GROUP', 'Keys and Claude apps of your staff'),
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 1322,
        ];

        $propDefs['ai_admin_apps_allowed'] = array_merge($adminAssistantExternal, [
            'name' => 'ai_admin_apps_allowed',
            'label' => KText::_('ASSISTANT_APP_SETTING', 'Administrators may connect their own Claude app'),
            'tooltip' => KText::_('ASSISTANT_APP_SETTING_TOOLTIP', 'Each app works with the rights of the person who connected it. The store needs no key for this. Turning it off disconnects nobody, but every app stops until it is on again.'),
            'apiTitle' => 'Administrators may connect their own Claude app',
            'apiDescription' => 'Whether administrators may connect Claude Code or the Claude app to the back office. A connected app works as the administrator\'s account. Off stops every connected app until it is on again.',
            'type' => 'boolean',
            'default' => '1',
            'positionForm' => 1325,
        ]);

        $propDefs['personal_keys_allowed'] = array_merge($adminAssistantExternal, [
            'name' => 'personal_keys_allowed',
            'label' => KText::_('SETTINGS_PERSONAL_KEYS', 'Staff may have personal keys'),
            'tooltip' => KText::_('SETTINGS_PERSONAL_KEYS_TOOLTIP', 'For their own scripts and AI tools. A personal key never does more than its owner may do. Turning it off deletes no key, but every personal key stops until it is on again.'),
            'apiTitle' => 'Staff may have personal keys',
            'apiDescription' => 'Whether staff may make API keys that work with their own rights. Off stops every personal key until it is on again.',
            'type' => 'boolean',
            'default' => '1',
            'positionForm' => 1328,
        ]);

        $propDefs['ai_admin_apps_end'] = [
            'name' => 'ai_admin_apps_end',
            'type' => 'groupend',
            'positionForm' => 1331,
        ];

        // Sales to consumers in other EU countries (ConfigboxOss): the One-Stop Shop, keeping gross prices, and the EU
        // VAT rate table. A group of its own at 546-555 (section Quotes and prices), every platform - it decides the tax
        // of Commerce documents on Magento too.
        if (ConfigboxTaxReport::isOffered() && ConfigboxUpdateHelper::tableFieldExists('#__cbx_config', 'oss_mode')) {

            $propDefs['oss_start'] = [
                'name' => 'oss_start',
                'type' => 'groupstart',
                'title' => KText::_('OSS_SETTINGS_GROUP_OSS', 'One-Stop Shop (OSS)'),
                'notes' => hsc(sprintf(KText::_('OSS_SETTINGS_NOTES_SHORT_AMOUNT', 'Sell to consumers in other EU countries with their VAT rate and report it in one quarterly return. The dashboard shows how far you are from the %s threshold; Orders › VAT reports has the figures for the return.'), ConfigboxOss::getThresholdLabel())),
                'showNotes' => true,
                'toggle' => true,
                'defaultState' => 'closed',
                'positionForm' => 546,
            ];

            // The board's Yes/No (oss_registered): Yes = registered, No = the EUR 10,000 threshold decides. A store still
            // on "not set up" (the rate entered for the delivery country, as before 3.8.406) keeps the three-way choice
            // instead, so that saving the settings never changes how it is taxed; once it chose, it gets the Yes/No.
            $ossNotSetUp = (ConfigboxOss::getStoredMode() === ConfigboxOss::MODE_OFF);

            $propDefs['oss_mode'] = [
                'name' => 'oss_mode',
                'label' => KText::_('OSS_SETTING_MODE_REGISTERED', 'Are you registered for the One-Stop Shop?'),
                'tooltip' => sprintf(KText::_('OSS_SETTING_MODE_HINT_AMOUNT', 'Registered for the One-Stop Shop: always the VAT of the customer\'s country. Not registered: your own VAT until your sales to consumers in other EU countries pass %s in the current or the previous year, then the customer\'s. As entered: the rate set for the customer\'s country, as before – nothing is counted.'), ConfigboxOss::getThresholdLabel()),
                'type' => 'dropdown',
                'choices' => ConfigboxOss::getModeChoices(),
                'default' => ConfigboxOss::MODE_OFF,
                'invisible' => !$ossNotSetUp,
                'positionForm' => 547,
                'apiTitle' => 'VAT on EU distance sales',
                'apiDescription' => 'Which VAT a sale to a consumer in another EU member state is charged. `registered`: the store is registered for the One-Stop Shop - the destination country\'s rate (from `oss_registered_since` on, when set). `threshold`: the store\'s own rate until its cross-border consumer sales pass EUR 10,000 in the current or previous calendar year, then the destination\'s. `off` (default): the rate entered for the delivery country, as before 3.8.406. The settings form shows registered/threshold as the Yes/No `oss_registered` once the store left `off`.',
            ];

            $propDefs['oss_registered'] = [
                'name' => 'oss_registered',
                'label' => KText::_('OSS_SETTING_WE_ARE_REGISTERED', 'We are registered for the One-Stop Shop'),
                'tooltip' => sprintf(KText::_('OSS_SETTING_REGISTERED_YES_NO_HINT_AMOUNT', 'Yes: always the VAT of the customer\'s country. No: your own VAT until your sales to consumers in other EU countries pass %s in the current or the previous year, then the customer\'s.'), ConfigboxOss::getThresholdLabel()),
                'type' => 'boolean',
                'default' => 0,
                'invisible' => $ossNotSetUp,
                'loadValue' => ['ConfigboxOss', 'loadRegisteredSetting'],
                'readType' => 'integer',
                'storeValue' => ['ConfigboxOss', 'storeRegisteredSetting'],
                'positionForm' => 547.2,
                'apiTitle' => 'Registered for the One-Stop Shop',
                'apiDescription' => 'The settings form\'s Yes/No over `oss_mode`: true = `registered`, false = `threshold`. Writing false leaves a store on `off` as it is.',
            ];

            if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_config', 'oss_registered_since')) {
                $propDefs['oss_registered_since'] = [
                    'name' => 'oss_registered_since',
                    'dataType' => 'date',
                    'label' => KText::_('OSS_SETTING_REGISTERED_SINCE', 'Registered since'),
                    'tooltip' => sprintf(KText::_('OSS_SETTING_REGISTERED_SINCE_HINT_AMOUNT', 'The day your registration took effect. Before it, the %s threshold decides as if you were not registered. Leave it empty if you were registered all along.'), ConfigboxOss::getThresholdLabel()),
                    'type' => 'datetime',
                    'required' => 0,
                    // The form's condition follows which of the two fields it shows (see above); the API's is the
                    // stored value, the same in both cases - and the generated types must not follow a store's setting
                    'appliesWhen' => $ossNotSetUp ? ['oss_mode' => ConfigboxOss::MODE_REGISTERED] : ['oss_registered' => '1'],
                    'apiAppliesWhen' => ['oss_mode' => ConfigboxOss::MODE_REGISTERED],
                    'positionForm' => 547.5,
                    'apiTitle' => 'Registered for OSS since',
                    'apiDescription' => 'The day (Y-m-d) the store\'s One-Stop Shop registration took effect, or null. Before that day a store with `oss_mode` registered is taxed like `threshold`.',
                ];
            }

            $propDefs['oss_keep_gross'] = [
                'name' => 'oss_keep_gross',
                'label' => KText::_('OSS_SETTING_KEEP_GROSS_SAME', 'Keep gross prices the same in every EU country'),
                'tooltip' => KText::_('OSS_SETTING_KEEP_GROSS_HINT', 'For prices entered without VAT: a consumer in another EU country pays the same price including VAT as one in your country – the net price is lowered or raised by the difference in the VAT rates. Where the VAT there is higher than yours you earn less on the sale, where it is lower you earn more. Off: the net price stays and the gross price follows the VAT of the country.'),
                'type' => 'boolean',
                'default' => 0,
                'positionForm' => 548,
                'apiTitle' => 'Keep EU consumer gross prices',
                'apiDescription' => 'Whether consumers in other EU states pay the same gross price as at home (net prices adjusted by (1 + home rate) / (1 + destination rate)); the store\'s margin changes by that factor. Only for prices entered net, and only where the destination country\'s rate is charged.',
            ];

            // One heading, not two: the embedded list names itself in its toolbar (titleInListToolbar, this label), the
            // field draws no label of its own, and the hint becomes the list's toolbar text (tooltipAsText)
            $propDefs['eu_vat_rates'] = [
                'name' => 'eu_vat_rates',
                'label' => KText::_('EU_VAT_RATES_TITLE', 'EU VAT rates'),
                'tooltip' => KText::_('EU_VAT_RATES_HINT', 'The VAT rates of the EU countries, supplied with ConfigBox and kept up to date by its updates. A tax class uses them when you choose its EU VAT rate. A rate you enter for a country under tax classes always comes first.'),
                'hideAdminLabel' => true,
                'titleInListToolbar' => true,
                'tooltipAsText' => true,
                'type' => 'childentries',
                'viewClass' => 'ConfigboxViewAdmineuvatrates',
                'viewFilters' => [],
                'foreignKeyField' => '',
                'parentKeyField' => '',
                'positionForm' => 550,
            ];

            // The rates as each tax class uses them, with the class's own rate per country (view admintaxclasseurates)
            $propDefs['eu_vat_rates_per_class'] = [
                'name' => 'eu_vat_rates_per_class',
                'type' => 'note',
                'noteText' => hsc(KText::_('TAX_CLASS_EU_RATES_SETTINGS_NOTE', 'Which of these rates a tax class charges, and a rate of the class\'s own for a country where you know better:')),
                'noteLinkUrl' => KLink::getRoute('index.php?option=com_configbox&controller=admintaxclasseurates', false),
                'noteLinkText' => KText::_('TAX_CLASS_EU_RATES_OPEN', 'EU rates per tax class'),
                'positionForm' => 552,
            ];

            $propDefs['oss_end'] = [
                'name' => 'oss_end',
                'type' => 'groupend',
                'positionForm' => 555,
            ];
        }

        // The VAT ID check (ConfigboxVatIdValidation): what happens when VIES cannot confirm a VAT ID, and how long a
        // confirmation is used again. A group of its own at 556-559 (section Quotes and prices); every platform - the
        // check decides the tax of Commerce documents on Magento too.
        $propDefs['vat_id_check_start'] = [
            'name' => 'vat_id_check_start',
            'type' => 'groupstart',
            'title' => KText::_('VAT_ID_SETTINGS_GROUP', 'VAT ID check'),
            'notes' => hsc(KText::_('VAT_ID_SETTINGS_NOTES', 'A delivery to a business in another EU country is VAT-free only when the customer\'s VAT ID is valid. The shop asks the EU\'s VIES service and keeps its answer with the order. With your own VAT ID in Store information, VIES also gives a consultation number – the proof that you checked.')),
            'showNotes' => true,
            'toggle' => true,
            'defaultState' => 'closed',
            'positionForm' => 556,
        ];

        $propDefs['vat_id_unverified_policy'] = [
            'name' => 'vat_id_unverified_policy',
            'label' => KText::_('VAT_ID_SETTING_POLICY', 'When VIES cannot be reached'),
            'tooltip' => KText::_('VAT_ID_SETTING_POLICY_HINT', 'Sometimes VIES or a member state\'s service does not answer. Charge VAT: the order is charged VAT as for a private customer and marked "VAT ID not verified" – the safe choice. Leave VAT out: the order is VAT-free and marked; if VIES later says the VAT ID is not valid, you owe the VAT. Either way the VAT ID is checked again by the scheduled job. A VAT ID that VIES says is not valid is always charged VAT.'),
            'type' => 'dropdown',
            'choices' => ConfigboxVatIdValidation::getPolicyChoices(),
            'default' => ConfigboxVatIdValidation::POLICY_CHARGE,
            'positionForm' => 557,
            'apiTitle' => 'Policy for VAT IDs that cannot be verified',
            'apiDescription' => 'What happens to a delivery that would be VAT-free (intra-Community supply) when VIES gives no answer for the buyer\'s VAT ID. `charge` (default): VAT is charged and the document is flagged as not verified. `accept`: no VAT, the document is flagged. An ID VIES reports invalid is always charged VAT.',
        ];

        $propDefs['vat_id_check_days'] = [
            'name' => 'vat_id_check_days',
            'label' => KText::_('VAT_ID_SETTING_DAYS', 'Check a confirmed VAT ID again after (days)'),
            'tooltip' => KText::_('VAT_ID_SETTING_DAYS_HINT', 'A VAT ID that VIES confirmed is not asked about again for this many days. An order placed after that checks it again first. 30 is a common choice.'),
            'type' => 'number',
            'default' => '30',
            'positionForm' => 558,
            'apiTitle' => 'Days a VAT ID confirmation is used',
            'apiDescription' => 'How many days a valid VIES answer for a VAT ID is used again before the ID is checked anew (also when a quote or an order is placed). 1-365; `0` or empty means 30.',
        ];

        $propDefs['vat_id_check_end'] = [
            'name' => 'vat_id_check_end',
            'type' => 'groupend',
            'positionForm' => 559,
        ];

        // Fields that sat outside any group get one, so every field of the form lines up with the
        // grouped ones (a loose field and a grouped field are indented differently).
        // Every list in it is Joomla / WordPress / standalone only (Magento owns currencies, tax classes,
        // salutations and customer groups), so the group is too - on Magento it would be an empty,
        // clickable heading.
        $propDefs['reference_lists_start'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'reference_lists_start',
            'type' => 'groupstart',
            'title' => KText::_('Currencies, Taxes and Salutations'),
            'toggle' => true,
            'defaultState' => 'opened',
            // Positions are shared by every group of the form: this one starts after Languages and
            // ends before Countries and regions. Overlapping a neighbour nests it inside.
            'positionForm' => 50,
        ];

        $propDefs['reference_lists_end'] = [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'reference_lists_end',
            'type' => 'groupend',
            'positionForm' => 70,
        ];

        $this->addComplianceProperties($propDefs);

        $this->addScreenLayout($propDefs);

        return $propDefs;

    }

    /**
     * The legal and tax switches that are settings of their own (package S, ConfigboxComplianceRules), the store's
     * answers of the setup assistant's "Your country and the law", and the group the switches show in. Defined at
     * 5000-5099; addComplianceSection() moves the group to the front of the screen and every switch into it.
     *
     * @param array<array<string, mixed>> $propDefs
     * @return void
     */
    protected function addComplianceProperties(&$propDefs)
    {

        // The country line and the disclaimer, a card of their own above the switches (template compliancesummary -
        // overridable like every property template)
        $propDefs['compliance_intro_start'] = [
            'name' => 'compliance_intro_start',
            'type' => 'groupstart',
            'title' => '',
            'groupClass' => 'cb-compliance-intro-group',
            'positionForm' => 4990,
        ];

        $propDefs['compliance_summary'] = [
            'name' => 'compliance_summary',
            'type' => 'note',
            'noteText' => '',
            'formTemplate' => 'compliancesummary',
            'hideAdminLabel' => true,
            'positionForm' => 4991,
        ];

        $propDefs['compliance_intro_end'] = [
            'name' => 'compliance_intro_end',
            'type' => 'groupend',
            'positionForm' => 4999,
        ];

        $propDefs['compliance_start'] = [
            'name' => 'compliance_start',
            'type' => 'groupstart',
            'title' => KText::_('COMPLIANCE_SETTINGS_GROUP', 'Legal and tax features'),
            'notes' => KText::_('COMPLIANCE_SETTINGS_GROUP_NOTE', 'Turning one off hides its screens and stops what it does. Nothing is deleted: switch it on again and everything is back as it was.'),
            'showNotes' => true,
            'groupClass' => 'cb-compliance-switches-group',
            'positionForm' => 5000,
        ];

        $switch = ['type' => 'boolean', 'formTemplate' => 'complianceswitch', 'hideAdminLabel' => true];

        $propDefs['eu_b2b_exemption'] = $switch + [
            'name' => 'eu_b2b_exemption',
            'label' => KText::_('COMPLIANCE_FEATURE_EU_B2B', 'VAT-free sales to businesses in other EU countries'),
            'default' => 1,
            'positionForm' => 5030,
            'apiTitle' => 'VAT-free sales to businesses in other EU countries',
            'apiDescription' => 'Whether a delivery to a business in another EU member state is VAT-free (Article 138 Directive 2006/112/EC) when VIES confirms its VAT ID - for a store established in the EU. `0`: every EU business pays VAT like a consumer, no VIES check is made, the recheck job and the EC Sales List rest; stored checks stay on their documents.',
        ];

        $propDefs['oss_enabled'] = $switch + [
            'name' => 'oss_enabled',
            'label' => KText::_('COMPLIANCE_FEATURE_OSS', 'EU One-Stop Shop'),
            'default' => 0,
            // Where the host shop taxes its own orders (Magento) there is no One-Stop Shop of ours to switch
            'invisible' => !ConfigboxOss::isOffered(),
            'positionForm' => 5031,
            'apiTitle' => 'EU One-Stop Shop',
            'apiDescription' => 'Whether the One-Stop Shop rules apply (`oss_mode` says how). `0`: as with `oss_mode` off - the delivery country\'s rate as entered; `oss_mode` is kept for switching back on. Switching on while `oss_mode` is off sets it to `threshold`.',
        ];

        $propDefs['tax_exemptions_enabled'] = $switch + [
            'name' => 'tax_exemptions_enabled',
            'label' => KText::_('COMPLIANCE_FEATURE_EXEMPTIONS', 'Tax-exempt customers'),
            'default' => 0,
            // Where the host shop taxes its own orders (Magento) the exemptions' screen is not offered, so neither is
            // its switch - the same ConfigboxTaxReport::isOffered() as the menu and the controller
            'invisible' => !ConfigboxTaxReport::isOffered(),
            'positionForm' => 5040,
            'apiTitle' => 'Tax-exempt customers',
            'apiDescription' => 'Whether customers\' and customer groups\' tax exemptions (entity tax-exemption) apply. `0`: tax is charged to everybody, the exemptions are kept, their screen and fields are hidden.',
        ];

        $propDefs['commerce_invoices_enabled'] = $switch + [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'commerce_invoices_enabled',
            'label' => KText::_('COMPLIANCE_FEATURE_INVOICES', 'Invoices for checkout orders'),
            'default' => 1,
            'positionForm' => 5050,
            'apiTitle' => 'Invoices for checkout orders',
            'apiDescription' => 'Whether Commerce orders get invoices (`commerce_invoice_mode` says when). `0`: no new invoices, `commerce_invoice_mode` is kept; existing invoices stay downloadable. Switching on while the mode is `off` sets it to `paid`.',
        ];

        $propDefs['einvoices_enabled'] = $switch + [
            'platforms' => OnlyWhere::CBX_HAS_CHECKOUT,
            'name' => 'einvoices_enabled',
            'label' => KText::_('COMPLIANCE_FEATURE_EINVOICES', 'E-invoices'),
            'default' => 0,
            'positionForm' => 5051,
            'apiTitle' => 'E-invoices',
            'apiDescription' => 'Whether invoices get an e-invoice file (`einvoice_format` says which). Needs `commerce_invoices_enabled`. `0`: no XML is made, `einvoice_format` is kept; stored e-invoices stay downloadable. Switching on without a format sets `facturx`.',
        ];

        // The store's answers - asked in the setup assistant, shown on top of the switches
        $propDefs['buyer_types'] = [
            'name' => 'buyer_types',
            'label' => KText::_('COMPLIANCE_BUYERS_LABEL', 'Who buys from you?'),
            'type' => 'dropdown',
            'choices' => [
                ConfigboxComplianceRules::BUYERS_CONSUMERS => KText::_('COMPLIANCE_BUYERS_CONSUMERS', 'Consumers'),
                ConfigboxComplianceRules::BUYERS_BUSINESSES => KText::_('COMPLIANCE_BUYERS_BUSINESSES', 'Businesses'),
                ConfigboxComplianceRules::BUYERS_BOTH => KText::_('COMPLIANCE_BUYERS_BOTH', 'Both'),
            ],
            'default' => ConfigboxComplianceRules::BUYERS_BOTH,
            'invisible' => true,
            'positionForm' => 5090,
            'apiTitle' => 'Who buys from the store',
            'apiDescription' => '`consumers`, `businesses` or `both` - the answer to the setup assistant\'s "Who buys from you?". The legal and tax recommendations read it; the checkout shows the buyer-type choice only for `both`. Not the price display (net or gross), which the customer groups decide.',
        ];

        $propDefs['delivery_areas'] = [
            'name' => 'delivery_areas',
            'label' => KText::_('COMPLIANCE_DELIVERY_LABEL', 'Where do you deliver?'),
            'type' => 'string',
            'default' => '',
            'invisible' => true,
            'positionForm' => 5091,
            'apiTitle' => 'Where the store delivers',
            'apiDescription' => 'Comma-separated: `home` (the store\'s own country - for Canada and the US its province or state), `region` (other EU countries for an EU store, other provinces or states), `world` (beyond). Empty while never answered.',
        ];

        $propDefs['compliance_end'] = [
            'name' => 'compliance_end',
            'type' => 'groupend',
            'positionForm' => 5099,
        ];
    }

    /**
     * The section "Legal and tax" (package S): the switches, each drawn as a row (template complianceswitch) with what
     * the rules say for the store's country, then the groups of those features - moved here from their sections, each
     * hidden behind its one-line note while its switch is off.
     *
     * Moving is by position: every definition inside a moved group's range (start..end) is shifted in front of the
     * first section, in the order of $moved. A store's own field (model_property_customization) is merged after this
     * and keeps its number - to put one into a moved group, give it a number in the group's moved range
     * (COMPLIANCE_POSITION_BASE + index * 500 + offset in the group).
     *
     * @param array<array<string, mixed>> $propDefs
     * @return void
     */
    protected function addComplianceSection(&$propDefs)
    {

        $onlyWhere = Cbx::get(OnlyWhere::class);
        $available = [];
        foreach ($propDefs as $name => $definition) {
            if ($onlyWhere->fits($definition['platforms'] ?? null)) {
                $available[] = (string) $name;
            }
        }

        $recommendations = ConfigboxComplianceRules::getRecommendations(null, null, null, $available);
        $groups = ConfigboxComplianceRules::getGroups();
        $features = ConfigboxComplianceRules::getFeatures();
        $iso = ConfigboxComplianceRules::getStoreCountryIso();
        $countryName = ConfigboxComplianceRules::getCountryName($iso);

        $position = 5010;
        $groupShown = [];

        foreach ($groups as $groupKey => $groupTitle) {
            foreach ($features as $key => $feature) {

                if ($feature['group'] !== $groupKey) {
                    continue;
                }

                $recommendation = isset($recommendations[$key]) ? $recommendations[$key] : null;
                $isBuiltIn = ($feature['setting'] === '');

                // A built-in row shows where the rules list it; the two that apply everywhere always
                if ($isBuiltIn && !$recommendation && !in_array($key, ['privacy_tools', 'accessibility'], true)) {
                    continue;
                }

                if ($isBuiltIn) {
                    $name = 'compliance_row_'.$key;
                    $propDefs[$name] = [
                        'name' => $name,
                        'type' => 'note',
                        'noteText' => '',
                        'formTemplate' => 'complianceswitch',
                        'hideAdminLabel' => true,
                    ];
                } else {
                    $name = $feature['setting'];
                    if (!isset($propDefs[$name])) {
                        continue;
                    }
                    $propDefs[$name]['formTemplate'] = 'complianceswitch';
                    $propDefs[$name]['hideAdminLabel'] = true;
                    // The row's own line says what the feature does; the field's help text would stand loose under the row
                    unset($propDefs[$name]['helpText']);
                    // Not a switch of this store (EU-only outside the EU, an add-on not in the licence): kept, not shown
                    if (!ConfigboxComplianceRules::isSwitchable($key, $iso, $available)) {
                        $propDefs[$name]['invisible'] = true;
                        $propDefs[$name]['positionForm'] = $position;
                        $position += 1;
                        continue;
                    }
                }

                $parent = $feature['parent'];
                $parentTitle = ($parent !== '' && isset($features[$parent])) ? $features[$parent]['title'] : '';
                $dependents = [];
                foreach (ConfigboxComplianceRules::getDependents($key) as $dependent) {
                    if (isset($features[$dependent]) && ConfigboxComplianceRules::isSwitchable($dependent, $iso, $available)) {
                        $dependents[$dependent] = ['setting' => $features[$dependent]['setting'], 'title' => $features[$dependent]['title']];
                    }
                }

                $level = $recommendation ? $recommendation['level'] : ($isBuiltIn ? ConfigboxComplianceRules::LEVEL_BUILTIN : '');

                $propDefs[$name]['positionForm'] = $position;
                $propDefs[$name]['complianceRow'] = [
                    'feature' => $key,
                    'title' => $feature['title'],
                    'text' => $feature['text'],
                    'builtIn' => $isBuiltIn,
                    'level' => $level,
                    'badge' => $recommendation ? $recommendation['badge'] : (($level !== '') ? ConfigboxComplianceRules::getLevelLabel($level) : ''),
                    'required' => ($level === ConfigboxComplianceRules::LEVEL_REQUIRED),
                    'groupTitle' => isset($groupShown[$groupKey]) ? '' : $groupTitle,
                    'parent' => $parent,
                    'parentSetting' => ($parent !== '') ? (string) $features[$parent]['setting'] : '',
                    'parentTitle' => $parentTitle,
                    'dependents' => $dependents,
                    'requiredText' => ($level === ConfigboxComplianceRules::LEVEL_REQUIRED && $recommendation) ? ConfigboxComplianceRules::getRequiredText($recommendation, $countryName) : '',
                    'countryName' => $countryName,
                    'offDetail' => $this->getComplianceOffDetail($key),
                ];

                $groupShown[$groupKey] = true;
                $position += 1;
            }
        }

        // The groups of the features: each hidden behind the one-line note while its switch is off (the switches sit
        // at the top now, so the notes say why a group is empty)
        $offNote = KText::_('SETTINGS_FEATURE_OFF_NOTE', 'Switched off. The settings for it show when you switch it on – what you set before is kept.');
        $addBlock = function ($name, $start, $end, $switch, $notePosition) use (&$propDefs, $offNote) {
            if (!isset($propDefs[$switch])) {
                return;
            }
            $propDefs[$name.'_off_note'] = [
                'name' => $name.'_off_note', 'type' => 'note', 'noteText' => hsc($offNote), 'hideAdminLabel' => true,
                'appliesWhen' => [$switch => '!1'], 'positionForm' => $notePosition,
            ];
            $propDefs[$name.'_start'] = ['name' => $name.'_start', 'type' => 'groupstart', 'title' => '', 'groupClass' => 'cb-field-group--plain', 'appliesWhen' => [$switch => '1'], 'positionForm' => $start];
            $propDefs[$name.'_end'] = ['name' => $name.'_end', 'type' => 'groupend', 'positionForm' => $end];
            foreach (['platforms'] as $copy) {
                if (isset($propDefs[$switch][$copy])) {
                    $propDefs[$name.'_off_note'][$copy] = $propDefs[$name.'_start'][$copy] = $propDefs[$name.'_end'][$copy] = $propDefs[$switch][$copy];
                }
            }
        };

        if (isset($propDefs['legal_start'])) {
            $addBlock('withdrawal_settings', 617.2, 618.7, 'withdrawal_enabled', 617.1);
        }
        if (isset($propDefs['oss_start'])) {
            $addBlock('oss_settings', 546.5, 548.9, 'oss_enabled', 546.4);
        }
        if (isset($propDefs['vat_id_check_start'])) {
            $addBlock('vat_id_settings', 556.2, 558.9, 'eu_b2b_exemption', 556.1);
        }
        // Invoices off: the group shows the off note alone - also the classic checkout's "Enable Invoicing" goes behind
        // it, so that the feature has one control, the switch (its values are kept)
        if (isset($propDefs['invoicestart'])) {
            $addBlock('commerce_invoice_settings', 649.6, 674.6, 'commerce_invoices_enabled', 649.5);
        }
        if (isset($propDefs['einvoicing_start'])) {
            $addBlock('einvoice_settings', 676.1, 676.9, 'einvoices_enabled', 676.05);
        }
        if (isset($propDefs['privacy_start'])) {
            $addBlock('staff_audit_settings', 1432.9, 1433.1, 'staff_audit_enabled', 1432.8);
        }

        // Move the groups in front of the first section, in this order
        $moved = [
            ['compliance_intro_start', 'compliance_end'],
            ['legal_start', 'legal_end'],
            ['oss_start', 'oss_end'],
            ['vat_id_check_start', 'vat_id_check_end'],
            ['invoicestart', 'invoiceend'],
            ['einvoicing_start', 'einvoicing_end'],
            ['privacy_start', 'privacy_end'],
        ];

        $ranges = [];
        foreach ($moved as $index => $pair) {
            if (isset($propDefs[$pair[0]]['positionForm'], $propDefs[$pair[1]]['positionForm'])) {
                $ranges[] = [(float) $propDefs[$pair[0]]['positionForm'], (float) $propDefs[$pair[1]]['positionForm'], self::COMPLIANCE_POSITION_BASE + $index * 500];
            }
        }

        foreach ($propDefs as $name => $definition) {
            if (!isset($definition['positionForm'])) {
                continue;
            }
            $at = (float) $definition['positionForm'];
            foreach ($ranges as $range) {
                if ($at >= $range[0] && $at <= $range[1]) {
                    $propDefs[$name]['positionForm'] = $range[2] + ($at - $range[0]);
                    break;
                }
            }
        }
    }

    /**
     * @param int $count
     * @return string The count with the language's thousands mark (1,284 / 1.284)
     */
    protected function formatCount($count)
    {
        return number_format((int) $count, 0, '', KText::getDigitGroupingSymbol());
    }

    /** Where the section "Legal and tax" starts (negative: in front of every other group) */
    public const COMPLIANCE_POSITION_BASE = -10000;

    /**
     * What the dialog for switching a feature off says stays (the switches screen's script shows it).
     *
     * @param string $feature
     * @return string '' for nothing to add
     */
    protected function getComplianceOffDetail($feature)
    {
        switch ($feature) {
            // One text per count: none says nothing about what stays, one and many each have their own sentence
            case 'invoices':
                $count = (int) ConfigboxComplianceRules::countInvoices();
                if ($count === 0) {
                    return KText::_('COMPLIANCE_OFF_DETAIL_INVOICES_NONE', 'No new invoices will be made.');
                }
                if ($count === 1) {
                    return KText::_('COMPLIANCE_OFF_DETAIL_INVOICES_ONE', 'No new invoices will be made. The invoice you have, its number and file stay, and the customer can still download it.');
                }
                return sprintf(KText::_('COMPLIANCE_OFF_DETAIL_INVOICES_MANY', 'No new invoices will be made. The %s invoices you have, their numbers and files stay, and customers can still download them.'), $this->formatCount($count));
            case 'tax_exemptions':
                $count = (int) ConfigboxComplianceRules::countValidExemptions();
                if ($count === 0) {
                    return '';
                }
                if ($count === 1) {
                    return KText::_('COMPLIANCE_OFF_DETAIL_EXEMPTIONS_ONE', 'One customer or customer group has a valid exemption certificate. It pays tax again from now on; the certificate is kept.');
                }
                return sprintf(KText::_('COMPLIANCE_OFF_DETAIL_EXEMPTIONS_MANY', '%s customers and customer groups have a valid exemption certificate. They pay tax again from now on; the certificates are kept.'), $this->formatCount($count));
            case 'withdrawal':
                return KText::_('COMPLIANCE_OFF_DETAIL_WITHDRAWAL', 'Consumers will no longer see it on their orders. Withdrawals already declared stay on their orders.');
            case 'eu_b2b_exemption':
                return KText::_('COMPLIANCE_OFF_DETAIL_EU_B2B', 'Every business in another EU country pays VAT like a consumer. The VAT ID checks already made stay on their documents.');
            case 'oss':
                return KText::_('COMPLIANCE_OFF_DETAIL_OSS', 'The rate entered for the delivery country applies again. Your One-Stop Shop settings and past returns are kept.');
        }
        return '';
    }

    /**
     * The Settings screen's layout on top of the fields: the sections the groups are gathered in,
     * the blocks that show only while their feature is switched on, and the one-line notes that say
     * so while it is off. Nothing here stores anything - every entry is a 'groupstart', 'groupend' or
     * 'note' (form chrome only), plus appliesWhen on three fields of other groups.
     *
     * HIDE, NOT DISABLE. A feature that is off hides what belongs to it, with a note in its place. A
     * hidden GROUP keeps its fields' values (kenedo.js only empties a FIELD it hides), so a block
     * is gated by wrapping it in a plain group with the appliesWhen - never by an appliesWhen on
     * each field, which would empty the field on the switch's change and store the blank on save.
     * The three single fields that are gated in another group (sales partners' website group,
     * sign-in step and AI agent access) are callback-stored and skip storing while sales partners
     * are off (ConfigboxCommerce2SettingsFields::isDormantPartnerSetting).
     *
     * The positions below are inside the ranges of the groups they belong to (see the table at the
     * top of getPropertyDefinitions); a wrapper's range must not reach over a field of its group that
     * has to stay visible.
     *
     * @param array<array<string, mixed>> $propDefs
     * @return void
     * @see docs/technical/com_configbox_settings_screen.md
     */
    protected function addScreenLayout(&$propDefs)
    {

        $offNote = KText::_('SETTINGS_FEATURE_OFF_NOTE', 'Switched off. The settings for it show when you switch it on – what you set before is kept.');

        $note = function ($name, $position, $appliesWhen, $text) {
            return [
                'name' => $name,
                'type' => 'note',
                'noteText' => hsc($text),
                'hideAdminLabel' => true,
                'appliesWhen' => $appliesWhen,
                'positionForm' => $position,
            ];
        };

        $block = function ($name, $start, $end, $appliesWhen, $title = '', $notes = '') use (&$propDefs) {
            $groupStart = [
                'name' => $name.'_start',
                'type' => 'groupstart',
                'title' => $title,
                'positionForm' => $start,
            ];
            if ($title === '') {
                $groupStart['groupClass'] = 'cb-field-group--plain';
            } else {
                $groupStart['toggle'] = true;
                $groupStart['defaultState'] = 'opened';
            }
            if ($appliesWhen) {
                $groupStart['appliesWhen'] = $appliesWhen;
            }
            if ($notes !== '') {
                $groupStart['notes'] = hsc($notes);
                $groupStart['showNotes'] = true;
            }
            $propDefs[$name.'_start'] = $groupStart;
            $propDefs[$name.'_end'] = ['name' => $name.'_end', 'type' => 'groupend', 'positionForm' => $end];
        };

        // --- Feature switches and what they hide --------------------------------------------------

        // Reviews: the notification address only matters with reviews on.
        $propDefs['reviews_off_note'] = $note('reviews_off_note', 421, ['enable_reviews_products' => '!1'], $offNote);
        $block('reviews_on', 422, 428, ['enable_reviews_products' => '1']);

        // Invoicing: everything after the switch.
        $propDefs['invoicing_off_note'] = $note('invoicing_off_note', 651, ['enable_invoicing' => '!1'], $offNote);
        $block('invoicing_on', 652, 674, ['enable_invoicing' => '1']);

        // Direct customers and sales partners: their fields were gated before (field by field, with
        // the dormant-setting guards); what was missing is saying why they are gone.
        $propDefs['customers_off_note'] = $note(
            'customers_off_note',
            721.5,
            ['customers_enabled' => '!1'],
            KText::_('SETTINGS_CUSTOMERS_OFF_NOTE', 'You sell through your sales partners only. The settings for direct customers show when you switch them on - what you set before is kept.')
        );
        $propDefs['partners_off_note'] = $note(
            'partners_off_note',
            741,
            ['partners_enabled' => '!1'],
            KText::_('SETTINGS_PARTNERS_OFF_NOTE', 'Sales partners are switched off. Their terms, texts and the other settings show when you switch them on - what you set before is kept.')
        );

        foreach (['website_group_partners', 'signin_second_step_partner', 'agent_access_partners'] as $partnerKey) {
            if (isset($propDefs[$partnerKey])) {
                $propDefs[$partnerKey]['appliesWhen'] = ['partners_enabled' => '1'];
            }
        }

        // AI configurator assistant: the journal's own settings, and the vendor relay's address.
        // The rest of the group is NOT gated: the persona, greeting and rules serve the configurator
        // assistant and the product finder alike (two switches - appliesWhen cannot say "either"), and
        // the API key serves every AI feature, the back-office assistant included.
        $block('ai_journal', 995, 1055, [], KText::_('SETTINGS_AI_JOURNAL_GROUP', 'Conversation journal and recommendations'));
        $propDefs['ai_journal_off_note'] = $note('ai_journal_off_note', 1001, ['ai_journal_enabled' => '!1'], $offNote);
        $block('ai_journal_on', 1002, 1022, ['ai_journal_enabled' => '1']);
        $block('ai_vendor_relay', 1058, 1066, [], KText::_('SETTINGS_AI_RELAY_GROUP', 'Vendor recommendations'));
        $propDefs['ai_vendor_relay_off_note'] = $note('ai_vendor_relay_off_note', 1061, ['ai_vendor_relay' => '!1'], $offNote);
        $block('ai_vendor_relay_on', 1061.5, 1065, ['ai_vendor_relay' => '1']);

        // Customers' AI assistants: everything after the switch - the protocols need it too
        // (ConfigboxAgentCommerce::isEnabled). In four blocks, so the group reads in parts.
        $propDefs['agent_off_note'] = $note(
            'agent_off_note',
            1120.5,
            ['agent_enabled' => '!1'],
            KText::_('SETTINGS_AGENTS_OFF_NOTE', 'Customers cannot connect AI assistants, and agent platforms cannot check out. The settings for it show when you switch it on - what you set before is kept.')
        );
        $block('agent_on', 1121, 1209.5, ['agent_enabled' => '1']);
        $block('agent_who', 1122, 1172, [], KText::_('SETTINGS_AGENT_WHO_GROUP', 'Who may connect, and what assistants may do'));
        $block('agent_activity', 1175, 1193, [], KText::_('SETTINGS_AGENT_ACTIVITY_GROUP', 'Activity and journal'));
        $block('agent_orders', 1194, 1201.2, [], KText::_('SETTINGS_AGENT_ORDERS_GROUP', 'Orders placed by AI agents'));
        $block('agent_platforms', 1201.3, 1209, [], KText::_('SETTINGS_AGENT_PLATFORMS_GROUP', 'Agent platforms (ACP, UCP)'));
        $propDefs['agent_platforms_start']['platforms'] = $propDefs['agent_platforms_end']['platforms'] = OnlyWhere::HOST_ROUTES_ENDPOINTS;
        $block('agent_webhooks', 1209.1, 1209.4, [], KText::_('SETTINGS_AGENT_WEBHOOKS_GROUP', 'Webhooks of customers and sales partners'));
        $block('webmcp', 1209.6, 1209.8, [], KText::_('SETTINGS_WEBMCP_GROUP', 'The assistant in the visitor\'s browser (experimental)'));
        // Switched on without a (valid) method is closed too, which appliesWhen cannot tell: then the note stays.
        $propDefs['agent_platforms_host_note'] = $note(
            'agent_platforms_host_note',
            1201.4,
            ConfigboxCommerce2Settings::agentsMayPlaceHostOrders() ? ['agent_host_orders' => '!1'] : [],
            KText::_('SETTINGS_AGENT_PLATFORMS_HOST_NOTE', 'Agent platforms can check out only while AI agents may place shop orders: switch that on under Orders placed by AI agents, with a payment and a shipping method.')
        );
        $propDefs['agent_platforms_host_note']['platforms'] = OnlyWhere::HOST_HAS_CHECKOUT;

        // The back-office assistant: everything after the switch.
        $propDefs['ai_admin_off_note'] = $note('ai_admin_off_note', 1231, ['ai_admin_enabled' => '!1'], $offNote);
        $block('ai_admin_on', 1232, 1318, ['ai_admin_enabled' => '1']);

        // IP geolocation: everything after the switch.
        $propDefs['geolocation_off_note'] = $note('geolocation_off_note', 1406, ['enable_geolocation' => '!1'], $offNote);
        $block('geolocation_on', 1407, 1423, ['enable_geolocation' => '1']);
        // What belongs to one service shows while it is chosen - in groups, which keep their fields' values when hidden.
        $block('geolocation_database', 1410.4, 1410.6, ['geolocation_type' => ['maxmind_geoip2_db']]);
        $position = 1411;
        foreach (array_keys(ConfigboxGeolocationProviderRegistry::getProviders()) as $providerKey) {
            $block('geolocation_service_'.$providerKey, $position, $position + 0.09, ['geolocation_type' => [$providerKey]]);
            $position += 0.1;
        }
        $block('geolocation_maxmind_account', 1416, 1419, ['geolocation_type' => ['maxmind_geoip2_db', 'maxmind_geoip2_web']]);

        // --- The licence (ConfigboxLicense) -------------------------------------------------------
        // The groups of an add-on the licence lacks are hidden, with one note in their place that says
        // so and leads to the licence screen. Hidden, never left out: the definitions stay (the settings
        // API, the schemas and the generated types keep them), the values are kept and still accepted -
        // they are data, with no effect while the add-on is off.
        $licenceGroups = [
            ConfigboxLicense::ADDON_PORTAL => ['sales_partners'],
            ConfigboxLicense::ADDON_AI => ['ai', 'agent', 'ai_admin'],
            ConfigboxLicense::ADDON_BOM => ['materials'],
        ];

        foreach ($licenceGroups as $addon => $groups) {

            if (ConfigboxLicense::has($addon)) {
                continue;
            }

            foreach ($groups as $i => $group) {

                if (!isset($propDefs[$group.'_start'])) {
                    continue;
                }

                $propDefs[$group.'_start']['invisible'] = true;

                if ($i > 0) {
                    continue;
                }

                $notice = ConfigboxLicense::getNotLicensedNotice($addon);
                $propDefs[$group.'_licence_note'] = $note($group.'_licence_note', $propDefs[$group.'_start']['positionForm'] - 0.01, [], $notice['title'].'. '.KText::_('LICENCE_SETTINGS_NOTE', 'Its settings show when it is in your licence - what you set before is kept.'));
                $propDefs[$group.'_licence_note']['noteLinkUrl'] = ConfigboxLicense::getLicenceScreenLink();
                $propDefs[$group.'_licence_note']['noteLinkText'] = KText::_('LICENCE_OPEN_SCREEN', 'Licence and add-ons');
                if (isset($propDefs[$group.'_start']['platforms'])) {
                    $propDefs[$group.'_licence_note']['platforms'] = $propDefs[$group.'_start']['platforms'];
                }
            }
        }

        // Classic checkout: its settings stay where they are while Commerce is on (a store may go back),
        // with one line at the top that says they are not used. Commerce's mode is no field of this form,
        // so appliesWhen cannot see it - the note is there or not from here. On = evaluation or live
        // (Martin: shown while Commerce mode is on).
        $propDefs['classic_checkout_live_note'] = $note(
            'classic_checkout_live_note',
            681,
            [],
            KText::_('SETTINGS_CLASSIC_CHECKOUT_LIVE_NOTE', 'Not used: the new Commerce checkout is switched on. These settings apply only to the classic checkout.')
        );
        $propDefs['classic_checkout_live_note']['platforms'] = OnlyWhere::CBX_HAS_CHECKOUT;
        $propDefs['classic_checkout_live_note']['invisible'] = !ConfigboxCommerce2Settings::isEnabled();
        if (ConfigboxBackOfficePermissions::mayOpenController('commerce2switch')) {
            $propDefs['classic_checkout_live_note']['noteLinkUrl'] = KLink::getRoute('index.php?option=com_configbox&controller=commerce2switch', false);
            $propDefs['classic_checkout_live_note']['noteLinkText'] = KText::_('SETTINGS_CLASSIC_CHECKOUT_LIVE_LINK', 'Commerce switch');
        }

        // --- Legal and tax (package S): the switches, and the groups of their features moved to the front ----
        $this->addComplianceSection($propDefs);

        // --- Sections ------------------------------------------------------------------------------
        //
        // Each section starts at the group named here and runs to the next section's group. Its
        // heading goes above the first group of it that shows on this platform, so a section never
        // loses its heading to a WordPress-only or Commerce-only group - and a section with no group
        // to show has none.

        $commerceOff = !ConfigboxCommerce2Settings::isEnabled();
        $commerceNote = '';
        if ($commerceOff) {
            $commerceNote = hsc(KText::_('SETTINGS_COMMERCE_OFF_NOTE', 'Quotes, sales partners, direct customers, invitations and approvals belong to Commerce, which is switched off. Their settings show here when you switch it on.'));
            if (ConfigboxBackOfficePermissions::mayOpenController('commerce2switch')) {
                $commerceNote .= ' <a class="cb-form-section-note-link" href="'.hsc(KLink::getRoute('index.php?option=com_configbox&controller=commerce2switch', false)).'">'.hsc(KText::_('SETTINGS_COMMERCE_OFF_LINK', 'Switch on Commerce')).'</a>';
            }
        }

        $sections = self::getScreenSections();

        $notes = [
            'selling' => $commerceNote,
            'customers' => $commerceNote,
        ];

        $topLevelGroups = [];
        $sorted = $propDefs;
        uasort($sorted, fn (array $a, array $b): int => $this->sortProperties($a, $b));
        $depth = 0;
        foreach ($sorted as $key => $propDef) {
            if ($propDef['type'] == 'groupstart') {
                if ($depth == 0) {
                    $topLevelGroups[] = $key;
                }
                $depth++;
            } elseif ($propDef['type'] == 'groupend') {
                $depth = max(0, $depth - 1);
            }
        }

        $sectionOfGroup = [];
        $current = '';
        $firstGroups = [];
        foreach ($sections as $sectionKey => $section) {
            $firstGroups[$section['firstGroup']] = $sectionKey;
        }
        foreach ($topLevelGroups as $groupKey) {
            if (isset($firstGroups[$groupKey])) {
                $current = $firstGroups[$groupKey];
            }
            $sectionOfGroup[$groupKey] = $current;
        }

        $onlyWhere = Cbx::get(OnlyWhere::class);
        $headed = [];
        foreach ($topLevelGroups as $groupKey) {
            $sectionKey = $sectionOfGroup[$groupKey];
            if ($sectionKey === '' || isset($headed[$sectionKey])) {
                continue;
            }
            $groupDef = $propDefs[$groupKey];
            $onPlatform = $onlyWhere->fits($groupDef['platforms'] ?? null);
            if (!$onPlatform || !empty($groupDef['invisible'])) {
                continue;
            }
            $headed[$sectionKey] = true;
            $propDefs[$groupKey]['sectionKey'] = $sectionKey;
            $propDefs[$groupKey]['sectionTitle'] = $sections[$sectionKey]['title'];
            $propDefs[$groupKey]['sectionIntro'] = $sections[$sectionKey]['intro'];
            if (!empty($notes[$sectionKey])) {
                $propDefs[$groupKey]['sectionNote'] = $notes[$sectionKey];
            }
        }

    }

    /**
     * The sections of the Settings screen, in order: key => title, intro and the group each starts
     * with. The keys are what the section headings carry (data-section, id cb-form-section-<key>).
     *
     * @return array<string, array<string, string>>
     */
    public static function getScreenSections()
    {
        return [
            'legal' => [
                'title' => KText::_('SETTINGS_SECTION_LEGAL', 'Legal and tax'),
                'intro' => KText::_('SETTINGS_SECTION_LEGAL_INTRO', 'What the law and your tax office ask of your store, and which of it you use.'),
                'firstGroup' => 'compliance_intro_start',
            ],
            'basics' => [
                'title' => KText::_('SETTINGS_SECTION_BASICS', 'Store basics'),
                'intro' => KText::_('SETTINGS_SECTION_BASICS_INTRO', 'Languages, time zones, currencies and taxes, and the countries you sell to.'),
                'firstGroup' => 'wp_urls_start',
            ],
            'catalog' => [
                'title' => KText::_('SETTINGS_SECTION_CATALOG', 'Configurator and catalog'),
                'intro' => KText::_('SETTINGS_SECTION_CATALOG_INTRO', 'How the configurator behaves, and what your products, questions and answers carry.'),
                'firstGroup' => 'configuration_start',
            ],
            'selling' => [
                'title' => KText::_('SETTINGS_SECTION_SELLING', 'Quotes and prices'),
                'intro' => KText::_('SETTINGS_SECTION_SELLING_INTRO', 'How quotes get their prices, and what the quote and order pages show.'),
                'firstGroup' => 'quotes_start',
            ],
            'checkout' => [
                'title' => KText::_('SETTINGS_SECTION_CHECKOUT', 'Checkout and payments'),
                'intro' => KText::_('SETTINGS_SECTION_CHECKOUT_INTRO', 'Checkout, payment methods, shipping and invoices.'),
                'firstGroup' => 'checkout_group',
            ],
            'customers' => [
                'title' => KText::_('SETTINGS_SECTION_CUSTOMERS', 'Customers and sales partners'),
                'intro' => KText::_('SETTINGS_SECTION_CUSTOMERS_INTRO', 'Who buys from you and how they get their accounts: direct customers, sales partners, the customer groups that decide prices and payment, invitations, approvals and signing in.'),
                'firstGroup' => 'company_accounts_start',
            ],
            'ai' => [
                'title' => KText::_('SETTINGS_SECTION_AI', 'AI assistants'),
                'intro' => KText::_('SETTINGS_SECTION_AI_INTRO', 'The assistant on your configurator pages, your customers\' own AI assistants, and the assistant in the back office.'),
                'firstGroup' => 'ai_providers_start',
            ],
            'connections' => [
                'title' => KText::_('SETTINGS_SECTION_CONNECTIONS', 'Connections and tracking'),
                'intro' => KText::_('SETTINGS_SECTION_CONNECTIONS_INTRO', 'Other systems you connect, search engines and analytics, and where your visitors come from.'),
                'firstGroup' => 'connectors_start',
            ],
            'advanced' => [
                'title' => KText::_('SETTINGS_SECTION_ADVANCED', 'Licence and maintenance'),
                'intro' => KText::_('SETTINGS_SECTION_ADVANCED_INTRO', 'Your licence key, clean-up of old data, and tools for looking into problems.'),
                'firstGroup' => 'sep3',
            ],
        ];
    }

    /**
     * Tidies what goes into the settings record: the public address for payment messages is stored trimmed and without a
     * trailing slash.
     *
     * @param stdClass $data
     * @return bool
     */
    public function prepareForStorage($data)
    {
        $key = ConfigboxPaymentUrls::PUBLIC_ADDRESS_SETTING;
        if (isset($data->$key)) {
            $data->$key = ConfigboxPaymentUrls::normalizePublicAddress($data->$key);
        }
        if (isset($data->{SiteAddress::SETTING})) {
            $data->{SiteAddress::SETTING} = Cbx::get(SiteAddress::class)->normalize((string) $data->{SiteAddress::SETTING});
        }
        $this->prepareVisualization($data);
        $this->prepareComplianceSwitches($data);
        return parent::prepareForStorage($data);
    }

    /**
     * @return string What to enter as the shop's address, and what applies while the field is empty
     */
    protected function getSiteAddressHelp()
    {

        $help = KText::_('CBX_SITE_ADDRESS_HELP', 'Enter it with https://, for example https://www.example.com. If your shop is in a folder, add the folder: https://www.example.com/shop. Change it when your shop moves to another domain.');
        $address = Cbx::get(SiteAddress::class)->getWithoutSetting();

        if ($address !== '') {
            $help .= ' '.sprintf(KText::_('CBX_SITE_ADDRESS_EMPTY', 'While the field is empty, the links use this address: %s'), $address);
        }

        return $help;
    }

    /**
     * Refuses settings of the image renderer it cannot work with. Settings nobody has touched are fine: most stores have
     * no generated images.
     *
     * @param stdClass $data
     * @return void
     * @throws KenedoValidationException
     */
    protected function prepareVisualization($data)
    {

        if (!property_exists($data, 'visualization_renderer')) {
            return;
        }

        if (trim((string) $data->visualization_renderer) === '') {
            $data->visualization_renderer = ConfigboxVisualization::DEFAULT_RENDERER;
        }

        $problem = ConfigboxVisualization::getSetupProblem($data->visualization_renderer, (string) ($data->visualization_settings ?? ''), true);

        if ($problem !== '') {
            throw KenedoValidationException::forProperty($this->getProperties()['visualization_renderer'], $problem);
        }
    }

    /**
     * The switches of OSS, invoices and e-invoices and their modes say the same: switched on while the mode is off sets
     * the mode's usual choice; the mode set to off switches the feature off (the mode is kept when only the switch goes
     * off - switching on again brings it back). The store's answers are tidied.
     *
     * @param stdClass $data
     * @return void
     */
    protected function prepareComplianceSwitches($data)
    {

        $pairs = [
            // switch => mode setting, its off value, the value switching on sets
            'oss_enabled' => ['oss_mode', 'off', 'threshold'],
            'commerce_invoices_enabled' => ['commerce_invoice_mode', 'off', 'paid'],
            'einvoices_enabled' => ['einvoice_format', '', 'facturx'],
        ];

        foreach ($pairs as $switch => $mode) {

            $modeKey = $mode[0];
            $modeGiven = isset($data->$modeKey);
            $switchGiven = isset($data->$switch);

            if (!$modeGiven && !$switchGiven) {
                continue;
            }

            $switchValue = (string) ($switchGiven ? $data->$switch : $this->getStoredSetting($switch));
            $modeValue = (string) ($modeGiven ? $data->$modeKey : $this->getStoredSetting($modeKey));

            if ($switchValue === '1' && $modeValue === $mode[1]) {
                // The mode was set to off just now: that switches it off; else switching on picks the usual mode
                if ($modeGiven && (string) $this->getStoredSetting($modeKey) !== $mode[1]) {
                    $data->$switch = '0';
                } else {
                    $data->$modeKey = $mode[2];
                }
            }
        }

        if (isset($data->delivery_areas)) {
            $data->delivery_areas = implode(',', ConfigboxComplianceRules::cleanDeliveryAreas($data->delivery_areas));
        }
    }

    /**
     * @param string $key
     * @return string The setting as stored now
     */
    protected function getStoredSetting($key)
    {
        return (string) CbSettings::getInstance()->get($key, '');
    }

    /**
     * Stores, then records the legal and tax switches that changed (ConfigboxComplianceRules::recordChanges()) - with
     * the features whose "I have checked with my adviser" was ticked in the switches screen's dialog
     * (request: compliance_acknowledged, comma-separated feature keys).
     *
     * @param stdClass $data
     * @return bool
     */
    public function store($data)
    {

        $before = [];
        foreach (ConfigboxComplianceRules::getFeatures() as $feature) {
            if ($feature['setting'] !== '') {
                $before[$feature['setting']] = $this->getStoredSetting($feature['setting']);
            }
        }

        // A copy: storing takes the side tables' fields off $data (cookie consent, the staff record, the AI chat's consent)
        $submitted = clone $data;

        $languagesBefore = KenedoLanguageHelper::getActiveLanguageTags();

        $result = parent::store($data);

        // A language that became active: products nobody translated can be opened in it
        if (Cbx::get(WebAddresses::class)->complete() > 0) {
            ConfigboxCacheHelper::purgeCache();
        }

        Cbx::get(SiteAddress::class)->forget();

        KenedoLanguageHelper::forgetActiveLanguages();
        $languagesNow = KenedoLanguageHelper::getActiveLanguageTags();

        // The host may keep a page per product, page and list in each active language (WordPress' hidden posts)
        if (Cbx::container()->has(RecordPages::class) && (array_diff($languagesBefore, $languagesNow) || array_diff($languagesNow, $languagesBefore))) {
            ConfigboxCacheHelper::purgeCache();
            Cbx::get(RecordPages::class)->renewPages();
        }

        $acknowledged = array_filter(array_map('trim', explode(',', (string) KRequest::getString('compliance_acknowledged', ''))));
        ConfigboxComplianceRules::recordChanges($before, $submitted, $acknowledged);

        return $result;
    }

    /**
     * Validates as usual, and refuses a public address for payment messages that is no absolute http(s) address or has
     * a query or fragment, or a WebMCP trial token that is none - on every surface that saves the settings (the form,
     * the CLI, the API).
     *
     * @param stdClass $data
     * @param string $context
     * @return true
     * @throws KenedoValidationException
     */
    public function validateData($data, $context = '')
    {

        $failure = null;
        try {
            parent::validateData($data, $context);
        } catch (KenedoValidationException $e) {
            $failure = $e;
        }

        $key = ConfigboxPaymentUrls::PUBLIC_ADDRESS_SETTING;
        $properties = $this->getProperties();
        if (isset($data->$key) && isset($properties[$key])) {
            $issue = '';
            ConfigboxPaymentUrls::normalizePublicAddress($data->$key, $issue);
            if ($issue !== '') {
                $refusal = KenedoValidationException::forProperty($properties[$key], $issue);
                if ($failure === null) {
                    $failure = $refusal;
                } else {
                    $failure->absorb($refusal);
                }
            }
        }

        $siteAddress = trim((string) ($data->{SiteAddress::SETTING} ?? ''));
        if ($siteAddress !== '' && isset($properties[SiteAddress::SETTING]) && !Cbx::get(SiteAddress::class)->isValid($siteAddress)) {
            $refusal = KenedoValidationException::forProperty($properties[SiteAddress::SETTING], KText::_('CBX_SITE_ADDRESS', 'Shop address').': '.KText::_('CBX_SITE_ADDRESS_INVALID', 'Enter the full address with https:// at the start, for example https://www.example.com, and nothing after ? or #.'));
            if ($failure === null) {
                $failure = $refusal;
            } else {
                $failure->absorb($refusal);
            }
        }

        if (isset($data->tracking_data_layer, $properties['tracking_data_layer']) && trim((string) $data->tracking_data_layer) !== '' && !ConfigboxTracking::isValidDataLayerName(trim((string) $data->tracking_data_layer))) {
            $refusal = KenedoValidationException::forProperty($properties['tracking_data_layer'], KText::_('TRACKING_DATA_LAYER_INVALID', 'Use letters, digits and underscores only, and no digit at the start.'));
            if ($failure === null) {
                $failure = $refusal;
            } else {
                $failure->absorb($refusal);
            }
        }

        // While WebMCP is off its token field is hidden, and what stands in it must not stop the save
        $tokens = isset($data->webmcp_trial_tokens) ? $data->webmcp_trial_tokens : $this->getStoredSetting('webmcp_trial_tokens');
        $webMcpOn = (string) (isset($data->webmcp_enabled) ? $data->webmcp_enabled : $this->getStoredSetting('webmcp_enabled')) === '1';
        if ($webMcpOn && (isset($data->webmcp_trial_tokens) || isset($data->webmcp_enabled)) && isset($properties['webmcp_trial_tokens'])) {
            $lines = Cbx::get(WebMcpAccess::class)->getLinesWithoutToken((string) $tokens);
            if ($lines) {
                $refusal = KenedoValidationException::forProperty($properties['webmcp_trial_tokens'], sprintf(KText::_('SETTINGS_WEBMCP_TOKENS_INVALID', 'Your trial tokens: line %s is not a token. Copy each token whole from the browser\'s maker and put one on each line.'), implode(', ', $lines)));
                if ($failure === null) {
                    $failure = $refusal;
                } else {
                    $failure->absorb($refusal);
                }
            }
        }

        // A legal and tax feature that needs another cannot be on while that one is off - on every surface
        foreach (ConfigboxComplianceRules::getFeatures() as $feature) {

            if ($feature['setting'] === '' || $feature['parent'] === '' || !isset($properties[$feature['setting']])) {
                continue;
            }

            $parent = ConfigboxComplianceRules::getFeature($feature['parent']);
            $setting = $feature['setting'];
            $parentSetting = $parent ? $parent['setting'] : '';

            if ($parentSetting === '' || (!isset($data->$setting) && !isset($data->$parentSetting))) {
                continue;
            }

            $on = (string) (isset($data->$setting) ? $data->$setting : $this->getStoredSetting($setting)) === '1';
            $parentOn = (string) (isset($data->$parentSetting) ? $data->$parentSetting : $this->getStoredSetting($parentSetting)) === '1';

            if ($on && !$parentOn) {
                $refusal = KenedoValidationException::forProperty($properties[$setting], sprintf(KText::_('COMPLIANCE_NEEDS_PARENT', 'Needs “%s”. Switch that on first.'), $parent['title']));
                if ($failure === null) {
                    $failure = $refusal;
                } else {
                    $failure->absorb($refusal);
                }
            }
        }

        if ($failure !== null) {
            throw $failure;
        }

        return true;
    }

    /**
     * @return array<array-key, array<string, mixed>> The buttons
     */
    public function getDetailsTasks()
    {
        $tasks = [];
        $tasks[] = ['title' => KText::_('Save'), 	'task' => 'apply', 'primary' => true];
        return $tasks;
    }

}
