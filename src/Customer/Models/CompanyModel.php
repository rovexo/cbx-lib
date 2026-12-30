<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Models;

use Commerce2CommissionService;
use ConfigboxAgentAccess;
use ConfigboxApiRepresentation;
use ConfigboxBackOfficeAccounts;
use ConfigboxCommerce2Company;
use ConfigboxCommerce2CustomerArea;
use ConfigboxCommerce2ManagerScope;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2PartnerTeam;
use ConfigboxCommerce2Settings;
use ConfigboxCommerceEnums;
use ConfigboxCommerceHelper;
use ConfigboxCompanyFromRequest;
use ConfigboxDocumentCurrency;
use ConfigboxGroupAssignment;
use ConfigboxLinePrices;
use ConfigboxPartnerLocator;
use ConfigboxPhoneHelper;
use ConfigboxQuotePricing;
use ConfigboxRecordCompany;
use ConfigboxWebhookEvents;
use ConfigboxWriteCompany;
use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Models\CompanyModel as ConfigboxModelCompany;
use Rovexo\CbxCore\Customer\Models\RegionalSalesManagersModel as ConfigboxModelRegionalSalesManagers;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use stdClass;

use function abs;
use function array_diff_key;
use function array_merge;
use function filter_var;
use function implode;
use function number_format;
use function preg_match;
use function preg_replace;
use function property_exists;
use function rtrim;
use function sprintf;
use function strtoupper;
use function trim;

/**
 * ConfigboxModelCompany — a company the store lets raise quotes and orders for customers of its own.
 *
 * One row per company. The row holds BOTH halves of the relationship:
 *   - what the company says about itself (name, contact, address, …) - the application, and
 *   - what the store decided about it (status, price group, quote pricing, commission, …).
 *
 * THE APPLICATION IS THESE PROPERTIES. A property that carries an `applicationField` entry is part of
 * the company profile: the storefront application form is rendered from those properties, the
 * sales-partner settings say for each one whether it is asked for and whether it is required, and the
 * assistant tool accepts them by name. So a customization that needs one more answer from applicants
 * adds a column and a property with `applicationField` (customization/model_property_customization/
 * company.php) - form, settings, back office and API follow without further code.
 *
 *   'applicationField' => array(
 *       'section' => company | address | contact | about   (where on the form)
 *       'input'   => text | email | tel | url | textarea | country
 *       'width'   => 12 | 6 | 4 | 3                         (columns of 12)
 *       'default' => required | optional | hidden            (until the store says otherwise)
 *       'locked'  => true                                    (cannot be switched off - the company name)
 *       'formLabel' => '…'                                   (a shorter label under the section heading)
 *   )
 *
 * A record is a company the store keeps: its staff add it here (or when approving a person who asks
 * for an account from a company that is not kept yet) and maintain it. Nobody applies for a company.
 * The fields marked `applicationField` are ALSO what a person is asked about their company when they
 * ask for an account - what they answer stays with their request (cbx_company_user), as
 * information for whoever approves them; this record is the authoritative data.
 *
 * A changed `status` pauses the company or takes it back: store() hands it to
 * ConfigboxCommerce2Partner::setStatus(), so the form, the entity API and an admin assistant stamp the
 * same fields and fire the same `partner.decided` webhook.
 *
 * @see ConfigboxCommerce2Partner
 * @see docs/internal/specs/com_configbox_agentic_procurement_spec.md
 *
 * @method ConfigboxRecordCompany|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordCompany[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteCompany getDataFromRequest()
 */
#[LegacyName('ConfigboxModelCompany')]
class CompanyModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'company';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'company';
    }

    public function getTableName()
    {
        return '#__cbx_company';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id', 'type' => 'id', 'default' => 0, 'label' => KText::_('ID'),
            'positionList' => 10, 'canSortBy' => true, 'positionForm' => 100,
        ];

        $propDefs['party_id'] = [
            'name' => 'party_id', 'nullable' => true, 'dataType' => 'int unsigned', 'signed' => false, 'numberType' => 'integer',
            'type' => 'number', 'default' => null, 'required' => 0, 'invisible' => true,
            'label' => KText::_('COMMERCE2_PARTNER_LABEL_PARTY', 'Company party'),
            'apiTitle' => 'Company party',
            'apiDescription' => 'The organization party that stands for the company on quotes and orders. Created with the record; its people are the parties that work at it. Read-only.',
        ];

        // ------------------------------------------------------------------------------------------
        // The company
        // ------------------------------------------------------------------------------------------

        $propDefs['company_start'] = [
            'name' => 'company_start', 'type' => 'groupstart',
            'title' => KText::_('COMMERCE2_PARTNER_GROUP_COMPANY', 'The company'),
            'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 1000,
        ];

        $propDefs['company_name'] = self::profileField(
            'company_name',
            KText::_('COMMERCE2_PARTNER_FIELD_COMPANY', 'Company name'),
            1100,
            ['section' => 'company', 'input' => 'text', 'width' => 12, 'default' => 'required', 'locked' => true],
            'Company name',
            'The company\'s name, as it is printed on its quotes and orders.'
        );
        $propDefs['company_name']['required'] = 1;
        $propDefs['company_name']['nullable'] = false;
        $propDefs['company_name']['default'] = '';
        $propDefs['company_name']['positionList'] = 20;
        $propDefs['company_name']['canSortBy'] = true;
        $propDefs['company_name']['addSearchBox'] = true;
        $propDefs['company_name']['makeEditLink'] = true;
        $propDefs['company_name']['component'] = 'com_configbox';
        $propDefs['company_name']['controller'] = 'companies';

        $propDefs['company_type'] = [
            'name' => 'company_type', 'dataType' => 'varchar(16)',
            'label' => KText::_('COMMERCE2_COMPANY_LABEL_TYPE', 'Type'),
            'tooltip' => KText::_('COMMERCE2_COMPANY_TOOLTIP_TYPE', 'Direct customer: the company buys from you for itself. Sales partner: the company sells your products on - it gets a partner code, its own prices and conditions, commission, territories and its own customers. Those settings only show for sales partners.'),
            'type' => 'dropdown',
            'choices' => ConfigboxCommerce2Company::getTypes(),
            'default' => ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER,
            'required' => 1, 'nullable' => false,
            'addDropdownFilter' => true, 'canSortBy' => true,
            'positionList' => 22,
            'positionForm' => 1050,
            'apiTitle' => 'Company type',
            'apiDescription' => 'What the company is to the store: `direct_customer` buys for itself, `sales_partner` sells the store\'s products on. The partner settings (partner code, pricing mode, customer disclosure, commission, overage, product rates, regional sales manager, territories) only mean something for a `sales_partner`; they are ignored for a `direct_customer`.',
        ];

        // While the store has direct customers switched off, the list's filter offers no "Direct customer"
        // (the companies stay, labelled as they are).
        if (ConfigboxCommerce2Settings::isEnabled() && ConfigboxCommerce2CustomerArea::isEnabled() == false) {
            $propDefs['company_type']['filterChoices'] = array_diff_key(ConfigboxCommerce2Company::getTypes(), [ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER => true]);
        }

        $propDefs['partner_code'] = [
            'name' => 'partner_code', 'nullable' => true, 'dataType' => 'varchar(64)',
            'label' => KText::_('COMMERCE2_PARTNER_LABEL_CODE', 'Partner code'),
            'tooltip' => KText::_('COMMERCE2_PARTNER_TOOLTIP_CODE', 'Your own code for this company - the number or short name it has in your ERP, price lists or contracts. No two sales partners share one. Leave empty if you do not use codes.'),
            'type' => 'string', 'default' => null, 'required' => 0, 'stringLength' => 64,
            'positionList' => 25, 'canSortBy' => true, 'addSearchBox' => true,
            'positionForm' => 1060,
            'apiTitle' => 'Partner code',
            'apiDescription' => 'The store\'s own code for the company (its ERP or contract number). Unique among the sales partners; empty when the store does not use codes.',
        ];

        $propDefs['company_email'] = self::profileField(
            'company_email',
            KText::_('COMMERCE2_PARTNER_FIELD_EMAIL', 'Company e-mail'),
            1200,
            ['section' => 'company', 'input' => 'email', 'width' => 6, 'default' => 'optional'],
            'Company e-mail',
            'The company\'s general e-mail address. The welcome e-mail goes here too.'
        );

        $propDefs['company_phone'] = self::profileField(
            'company_phone',
            KText::_('COMMERCE2_PARTNER_FIELD_PHONE', 'Phone'),
            1300,
            ['section' => 'company', 'input' => 'tel', 'width' => 6, 'default' => 'optional'],
            'Company phone',
            'The company\'s phone number.'
        );
        $propDefs['company_phone'] = array_merge($propDefs['company_phone'], [
            'type' => 'phone', 'countryField' => 'country_code', 'countryFinder' => ['ConfigboxModelCompany', 'findPhoneCountry'], 'maxLength' => 60,
        ]);

        $propDefs['website'] = self::profileField(
            'website',
            KText::_('COMMERCE2_PARTNER_FIELD_WEBSITE', 'Website'),
            1150,
            ['section' => 'company', 'input' => 'url', 'width' => 6, 'default' => 'optional'],
            'Website',
            'The company\'s website.'
        );

        $propDefs['tax_id'] = self::profileField(
            'tax_id',
            KText::_('COMMERCE2_PARTNER_FIELD_TAX_ID', 'VAT ID'),
            1500,
            ['section' => 'company', 'input' => 'text', 'width' => 6, 'default' => 'optional'],
            'VAT ID',
            'The company\'s VAT identification number.'
        );

        $propDefs['registration_number'] = self::profileField(
            'registration_number',
            KText::_('COMMERCE2_PARTNER_FIELD_REGISTRATION', 'Company registration number'),
            1550,
            ['section' => 'company', 'input' => 'text', 'width' => 6, 'default' => 'hidden'],
            'Registration number',
            'The company\'s number in its commercial register.'
        );

        $propDefs['buyer_reference'] = self::profileField(
            'buyer_reference',
            KText::_('BUYER_REFERENCE_LABEL', 'Buyer reference (Leitweg-ID)'),
            1560,
            ['section' => 'company', 'input' => 'text', 'width' => 6, 'default' => 'optional'],
            'Buyer reference',
            'EN 16931 BT-10: the reference the company wants on its e-invoices; for German public-sector buyers the Leitweg-ID that XRechnung requires. An order can carry its own.'
        );
        $propDefs['buyer_reference']['tooltip'] = KText::_('BUYER_REFERENCE_COMPANY_TOOLTIP', 'The reference this company wants on its e-invoices - for German public authorities the Leitweg-ID. Printed on its invoices and written into XRechnung and Peppol e-invoices.');

        $propDefs['sales_region'] = self::profileField(
            'sales_region',
            KText::_('COMMERCE2_PARTNER_FIELD_REGION', 'Where do you sell'),
            1600,
            ['section' => 'about', 'input' => 'text', 'width' => 12, 'default' => 'hidden'],
            'Sales region',
            'The region or market the company sells in.'
        );

        $propDefs['company_end'] = ['name' => 'company_end', 'type' => 'groupend', 'positionForm' => 1690];

        // ------------------------------------------------------------------------------------------
        // Where it is
        // ------------------------------------------------------------------------------------------

        $propDefs['address_start'] = [
            'name' => 'address_start', 'type' => 'groupstart',
            'title' => KText::_('COMMERCE2_COMPANY_GROUP_ADDRESS', 'Address'),
            'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 1700,
        ];

        $propDefs['address_line1'] = self::profileField(
            'address_line1',
            KText::_('COMMERCE2_PARTNER_FIELD_STREET', 'Street and number'),
            1710,
            ['section' => 'address', 'input' => 'text', 'width' => 12, 'default' => 'optional'],
            'Street',
            'First line of the company\'s address.'
        );

        $propDefs['address_line2'] = self::profileField(
            'address_line2',
            KText::_('COMMERCE2_PARTNER_FIELD_ADDRESS2', 'Address line 2'),
            1720,
            ['section' => 'address', 'input' => 'text', 'width' => 12, 'default' => 'hidden'],
            'Address line 2',
            'Second line of the company\'s address.'
        );

        $propDefs['postal_code'] = self::profileField(
            'postal_code',
            KText::_('COMMERCE2_PARTNER_FIELD_ZIP', 'Postal code'),
            1730,
            ['section' => 'address', 'input' => 'text', 'width' => 3, 'default' => 'optional'],
            'Postal code',
            'Postal code of the company\'s address.'
        );

        $propDefs['city'] = self::profileField(
            'city',
            KText::_('COMMERCE2_PARTNER_FIELD_CITY', 'City'),
            1740,
            ['section' => 'address', 'input' => 'text', 'width' => 5, 'default' => 'optional'],
            'City',
            'City of the company\'s address.'
        );

        $propDefs['country_code'] = self::profileField(
            'country_code',
            KText::_('COMMERCE2_PARTNER_FIELD_COUNTRY_NAME', 'Country'),
            1750,
            ['section' => 'address', 'input' => 'country', 'width' => 4, 'default' => 'optional'],
            'Country',
            'Country of the company\'s address, as a two-letter ISO code (AT, DE, …).'
        );

        // The form chooses the country from the store's list (country_id); the code follows it. It stays
        // a field of the account request, and what the API and the map read.
        $propDefs['country_code']['invisible'] = true;

        $propDefs['country_id'] = [
            'name' => 'country_id', 'nullable' => true, 'dataType' => 'int unsigned',
            'label' => KText::_('COMMERCE2_PARTNER_FIELD_COUNTRY_NAME', 'Country'),
            'type' => 'countryselect',
            'stateFieldName' => 'state_id',
            'defaultlabel' => KText::_('Choose Country'),
            'default' => null, 'required' => 0,
            'positionForm' => 1750,
            'apiTitle' => 'Country (reference)',
            'apiDescription' => 'The country of the company\'s address, as the id of a country in the store\'s list. Kept in step with `country_code`: set either one.',
        ];

        $propDefs['state_id'] = [
            'name' => 'state_id', 'nullable' => true, 'dataType' => 'int unsigned',
            'label' => KText::_('COMMERCE2_COMPANY_FIELD_STATE', 'State or province'),
            'type' => 'stateselect',
            'countryFieldName' => 'country_id',
            'countyFieldName' => 'county_id',
            'default' => null, 'required' => 0,
            'positionForm' => 1760,
            'apiTitle' => 'State or province',
            'apiDescription' => 'The state or province of the company\'s address, as the id of a state of the chosen country. Empty when the country has none or none was chosen.',
        ];

        $propDefs['county_id'] = [
            'name' => 'county_id', 'nullable' => true, 'dataType' => 'int unsigned',
            'label' => KText::_('COMMERCE2_COMPANY_FIELD_COUNTY', 'County'),
            'type' => 'countyselect',
            'stateFieldName' => 'state_id',
            'default' => null, 'required' => 0,
            'positionForm' => 1770,
            'apiTitle' => 'County',
            'apiDescription' => 'The county of the company\'s address, as the id of a county of the chosen state. Only where the store keeps counties for that state.',
        ];

        $propDefs['address_end'] = ['name' => 'address_end', 'type' => 'groupend', 'positionForm' => 1790];

        // ------------------------------------------------------------------------------------------
        // Who the store talks to
        // ------------------------------------------------------------------------------------------

        $propDefs['contact_start'] = [
            'name' => 'contact_start', 'type' => 'groupstart',
            'title' => KText::_('COMMERCE2_PARTNER_FIELD_CONTACT', 'Contact person'),
            'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 1800,
        ];

        // Under the group's heading the short label says enough; `settingsLabel` is what the field is
        // called where it stands on its own (the account request settings, a refused request).
        $propDefs['contact_first_name'] = self::profileField(
            'contact_first_name',
            KText::_('COMMERCE2_LABEL_FIRST_NAME', 'First name'),
            1810,
            ['section' => 'contact', 'input' => 'text', 'width' => 6, 'default' => 'optional', 'formLabel' => KText::_('COMMERCE2_LABEL_FIRST_NAME', 'First name'), 'settingsLabel' => KText::_('COMMERCE2_PARTNER_FIELD_CONTACT_FIRST', 'Contact person: first name')],
            'Contact first name',
            'First name of the person the store talks to at the company.'
        );

        $propDefs['contact_last_name'] = self::profileField(
            'contact_last_name',
            KText::_('COMMERCE2_LABEL_LAST_NAME', 'Last name'),
            1820,
            ['section' => 'contact', 'input' => 'text', 'width' => 6, 'default' => 'optional', 'formLabel' => KText::_('COMMERCE2_LABEL_LAST_NAME', 'Last name'), 'settingsLabel' => KText::_('COMMERCE2_PARTNER_FIELD_CONTACT_LAST', 'Contact person: last name')],
            'Contact last name',
            'Last name of the person the store talks to at the company.'
        );

        $propDefs['contact_role'] = self::profileField(
            'contact_role',
            KText::_('COMMERCE2_PARTNER_FIELD_ROLE', 'Position'),
            1830,
            ['section' => 'contact', 'input' => 'text', 'width' => 12, 'default' => 'hidden'],
            'Contact position',
            'The contact person\'s position at the company.'
        );

        $propDefs['contact_end'] = ['name' => 'contact_end', 'type' => 'groupend', 'positionForm' => 1890];

        // ------------------------------------------------------------------------------------------
        // The dealer locator (ConfigboxPartnerLocator): whether and how the partner shows on the
        // storefront's "find a dealer" page. Its own group in the free range after Contact person
        // (positions are group-scoped).
        // ------------------------------------------------------------------------------------------

        $propDefs['locator_start'] = [
            'name' => 'locator_start', 'type' => 'groupstart',
            'title' => KText::_('LOCATOR_COMPANY_GROUP', 'Dealer locator'),
            'notes' => ConfigboxPartnerLocator::getCompanyGroupNote(),
            'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 2000,
        ];

        $propDefs['locator_listed'] = [
            'name' => 'locator_listed', 'dataType' => 'tinyint(1) unsigned',
            'label' => KText::_('LOCATOR_COMPANY_LISTED', 'Show on the dealer locator'),
            'tooltip' => KText::_('LOCATOR_COMPANY_LISTED_HINT', 'Yes: visitors of your shop find this sales partner on the dealer locator page, with its address, phone, website and logo, and can send it a message. A suspended sales partner is never shown, whatever this says.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 2010,
            'apiTitle' => 'Shown on the dealer locator',
            'apiDescription' => 'Whether the sales partner is listed on the storefront dealer locator (`1`, default) or left off it (`0`). Only approved (not suspended) sales partners are listed either way, and only while the store has the dealer locator switched on.',
        ];

        $propDefs['logo'] = [
            'name' => 'logo', 'nullable' => true,
            'label' => KText::_('LOCATOR_COMPANY_LOGO', 'Logo'),
            'tooltip' => KText::_('LOCATOR_COMPANY_LOGO_HINT', 'Shown on the sales partner\'s details in the dealer locator. PNG, JPG, WebP or GIF; a PNG or WebP with a transparent background looks best. It is scaled down to fit 480 x 240 pixels without cropping - small logos are not enlarged.'),
            'type' => 'image',
            'appendSerial' => 1,
            'allowedExtensions' => ['png', 'jpg', 'jpeg', 'webp', 'gif'],
            'allowedMimeTypes' => ['image/png', 'image/x-png', 'image/jpeg', 'image/pjpeg', 'image/jpg', 'image/webp', 'image/gif'],
            'maxFileSizeKb' => '4000',
            'dirBase' => KenedoPlatform::p()->getDirDataStore().'/public/partner_logos',
            'urlBase' => KenedoPlatform::p()->getUrlDataStore().'/public/partner_logos',
            'options' => 'FILENAME_TO_RECORD_ID',
            // What the locator shows: fitted into 480 x 240 (twice the size it is shown at, for sharp
            // screens), never enlarged, never cropped; WebP keeps a transparent background.
            'mutations' => [
                'locator' => ['mode' => 'fit', 'params' => ['width' => 480, 'height' => 240, 'outputFormat' => 'webp', 'outputQuality' => 88]],
            ],
            'required' => 0,
            'positionForm' => 2020,
            'apiTitle' => 'Logo',
            'apiDescription' => 'The sales partner\'s logo, shown on its details in the storefront dealer locator. The file name of the original upload; the resized copy the locator shows (at most 480 x 240 pixels, WebP) is `logo_locator_href`.',
        ];

        $propDefs['latitude'] = [
            'name' => 'latitude', 'nullable' => true, 'dataType' => 'decimal(9,6)',
            'label' => KText::_('LOCATOR_COMPANY_LATITUDE', 'Latitude'),
            'tooltip' => KText::_('LOCATOR_COMPANY_COORDINATES_HINT', 'Where the pin goes on the map. Found from the address when you save, unless you enter both numbers yourself - then they are kept, even when the address changes. Empty both to have them looked up again. Decimal degrees, e.g. 48.3069 and 14.2858.'),
            'type' => 'number', 'numberType' => 'decimal', 'decimals' => 6, 'signed' => true, 'min' => -90, 'max' => 90,
            'default' => null, 'required' => 0,
            'style' => 'max-width: 11rem;',
            'positionForm' => 2030,
            'apiTitle' => 'Latitude',
            'apiDescription' => 'Latitude of the partner\'s pin on the dealer locator, in decimal degrees (WGS 84). Looked up from the address on saving unless set together with `longitude`; a pair that was set is kept (`geo_source` `manual`). Send both empty to have them looked up again.',
        ];

        $propDefs['longitude'] = [
            'name' => 'longitude', 'nullable' => true, 'dataType' => 'decimal(9,6)',
            'label' => KText::_('LOCATOR_COMPANY_LONGITUDE', 'Longitude'),
            'tooltip' => KText::_('LOCATOR_COMPANY_COORDINATES_HINT', 'Where the pin goes on the map. Found from the address when you save, unless you enter both numbers yourself - then they are kept, even when the address changes. Empty both to have them looked up again. Decimal degrees, e.g. 48.3069 and 14.2858.'),
            'type' => 'number', 'numberType' => 'decimal', 'decimals' => 6, 'signed' => true, 'min' => -180, 'max' => 180,
            'default' => null, 'required' => 0,
            'style' => 'max-width: 11rem;',
            'positionForm' => 2040,
            'apiTitle' => 'Longitude',
            'apiDescription' => 'Longitude of the partner\'s pin on the dealer locator, in decimal degrees (WGS 84). See `latitude`.',
        ];

        $propDefs['geo_source'] = [
            'name' => 'geo_source', 'nullable' => true, 'dataType' => 'varchar(16)',
            'label' => KText::_('LOCATOR_COMPANY_GEO_SOURCE', 'Coordinates from'),
            'type' => 'string', 'default' => null, 'required' => 0,
            'invisible' => true,
            'positionForm' => 2050,
            'apiTitle' => 'Coordinates from',
            'apiDescription' => 'How `latitude` and `longitude` came about: `manual` (entered - kept when the address changes), `osm` or `google` (looked up from the address), empty while there are none. Read-only.',
        ];

        $propDefs['geo_hash'] = [
            'name' => 'geo_hash', 'nullable' => true, 'dataType' => 'char(40)',
            'label' => 'geo_hash',
            'type' => 'string', 'default' => null, 'required' => 0,
            'invisible' => true,
            'positionForm' => 2060,
            'apiTitle' => 'Address fingerprint',
            'apiDescription' => 'A hash of the address the coordinates were looked up for; a changed address is looked up again. Read-only.',
        ];

        $propDefs['locator_end'] = ['name' => 'locator_end', 'type' => 'groupend', 'positionForm' => 2490];

        $propDefs['application_note'] = self::profileField(
            'application_note',
            KText::_('COMMERCE2_PARTNER_FIELD_NOTE', 'Tell us about your company'),
            2500,
            ['section' => 'about', 'input' => 'textarea', 'width' => 12, 'default' => 'optional'],
            'Application note',
            'Asked of a person who requests a sales partner account; their answer is kept with the request. Not used on the company record.'
        );
        $propDefs['application_note']['options'] = 'USE_TEXTAREA';
        $propDefs['application_note']['rows'] = 3;
        // A question of the account request, not a fact about the company.
        $propDefs['application_note']['invisible'] = true;

        // ------------------------------------------------------------------------------------------
        // Who signs in for the company
        // ------------------------------------------------------------------------------------------
        $propDefs['people_start'] = [
            'name' => 'people_start', 'type' => 'groupstart',
            'title' => KText::_('COMMERCE2_COMPANY_GROUP_PEOPLE', 'Employees'),
            'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 2910,
            'notes' => KText::_('COMMERCE2_COMPANY_GROUP_PEOPLE_NOTES', 'The people who sign in for this company. Add somebody by picking their user account.'),
        ];

        $propDefs['people'] = [
            'name' => 'people',
            'label' => KText::_('COMMERCE2_COMPANY_GROUP_PEOPLE', 'Employees'),
            'hideAdminLabel' => true,
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewCompanyUsers',
            'viewFilters' => [
                ['filterName' => 'companyusers.company_id', 'filterValueKey' => 'id'],
            ],
            'foreignKeyField' => 'company_id',
            'parentKeyField' => 'id',
            // The rows are taken care of by ConfigboxCommerce2Partner, not by the record's walks.
            'deleteWithParent' => false,
            'copyWithParent' => false,
            'exportWithParent' => false,
            'positionForm' => 2920,
            'apiTitle' => 'Employees',
            'apiDescription' => 'The people who sign in for the company.',
        ];

        $propDefs['people_end'] = ['name' => 'people_end', 'type' => 'groupend', 'positionForm' => 2990];

        // ------------------------------------------------------------------------------------------
        // Active or paused, and who looks after it
        // ------------------------------------------------------------------------------------------

        $propDefs['decision_start'] = [
            'name' => 'decision_start', 'type' => 'groupstart',
            'title' => KText::_('COMMERCE2_PARTNER_GROUP_STATUS', 'Status'),
            'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 3000,
        ];

        $propDefs['status'] = [
            'name' => 'status', 'dataType' => 'varchar(16)',
            'label' => KText::_('Status'),
            'tooltip' => KText::_('COMMERCE2_PARTNER_TOOLTIP_COMPANY_STATUS', 'Active: the employees of this company work in the partner area. Suspended: the company is paused - its employees cannot raise quotes or orders, and nothing is lost. Their partner area then says that the account is paused, with the message you can enter below; no e-mail is sent. Whether a person may work for the company is decided per person, under Account requests.'),
            'type' => 'dropdown',
            'choices' => ConfigboxCommerceEnums::companyStatus(),
            'default' => 'approved',
            'addDropdownFilter' => true,
            'canSortBy' => true,
            'positionList' => 30,
            'positionForm' => 3100,
            'apiTitle' => 'Status',
            'apiDescription' => 'Whether the company is active (`approved`) or paused (`suspended`). Only the employees of an active partner can keep customers and raise documents for them. A company is not applied for or approved - the store keeps it; what is approved is each employee. Writing a new status stamps `decided_at` and fires the `partner.decided` webhook.',
        ];

        // A sales partner asked to change its company details and that waits for the store
        // (ConfigboxCommerce2CompanyChange keeps it in step). The list marks the company and filters by
        // it; the form shows the request above the fields instead.
        $propDefs['change_requested'] = [
            'name' => 'change_requested', 'dataType' => 'tinyint(1)',
            'label' => KText::_('COMPANY_CHANGE_LIST_LABEL', 'Change requested'),
            'type' => 'dropdown',
            'choices' => [
                '0' => KText::_('COMPANY_CHANGE_LIST_NO', 'No change requested'),
                '1' => KText::_('COMPANY_CHANGE_LIST_YES', 'Change requested'),
            ],
            'default' => 0,
            'invisible' => true,
            'addDropdownFilter' => true,
            'listValue' => ['ConfigboxModelCompany', 'getChangeRequestedListValue'],
            'positionList' => 32,
            'apiTitle' => 'Change requested',
            'apiDescription' => 'Read-only. 1 while the sales partner has asked to change its company details and the store has not decided yet; the request itself is decided in the company form (saving applies it) or declined.',
        ];

        $propDefs['decision_note'] = [
            'name' => 'decision_note', 'nullable' => true,
            'label' => KText::_('COMMERCE2_PARTNER_LABEL_DECISION_NOTE', 'Message shown to the suspended company'),
            'tooltip' => KText::_('COMMERCE2_PARTNER_TOOLTIP_COMPANY_NOTE', 'While the company is suspended, its employees see this text in their partner area in the shop, under the notice that the account is paused - say why, or what happens next. Nothing is sent: suspending a company sends no e-mail. The text is removed when you set the company back to Active.'),
            // Read only while the company is suspended, so asked for only then.
            'appliesWhen' => ['company_type' => ConfigboxCommerce2Company::TYPE_SALES_PARTNER, 'status' => 'suspended'],
            'type' => 'string', 'options' => 'USE_TEXTAREA', 'rows' => 3,
            'required' => 0,
            'positionForm' => 3200,
            'apiTitle' => 'Message to the suspended company',
            'apiDescription' => 'The store\'s message to a suspended sales partner: its employees see it in the storefront partner area (and get it as `messageFromStore` from the storefront tools) while the company is `suspended`. No e-mail is sent. Cleared when the status goes back to `approved`.',
        ];

        $propDefs['regional_sales_manager_id'] = [
            'name' => 'regional_sales_manager_id', 'nullable' => true,
            'label' => KText::_('COMMERCE2_TITLE_REGIONAL_SALES_MANAGER', 'Regional sales manager'),
            'tooltip' => KText::_('COMMERCE2_PARTNER_TOOLTIP_MANAGER', 'Who looks after this company at your end. Every sales partner should have one - the list and the map say where one is missing. You keep the people to choose from under Sales partners > Regional sales managers.'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'display_name',
            'modelClass' => 'ConfigboxModelRegionalSalesManagers',
            'modelMethod' => 'getRecords',
            'defaultlabel' => KText::_('COMMERCE2_PARTNER_MANAGER_NONE', 'Nobody yet'),
            'required' => 0,
            // The list filters by manager - and by having none, which is how the partners nobody
            // looks after yet are found.
            'addDropdownFilter' => true,
            'filterChoices' => ['ConfigboxModelCompany', 'getManagerFilterChoices'],
            'filterWhere' => ['ConfigboxModelCompany', 'getManagerFilterWhere'],
            'positionList' => 35,
            'positionForm' => 3300,
            'apiTitle' => 'Regional sales manager',
            'apiDescription' => 'The regional sales manager who looks after the partner (see regional-sales-manager). Empty = nobody is assigned yet.',
        ];

        $propDefs['decision_end'] = ['name' => 'decision_end', 'type' => 'groupend', 'positionForm' => 3400];

        // A regional sales manager reads who looks after the company and what kind it is; both are
        // the store's to decide (ConfigboxCommerce2ManagerScope::assertMayStore() keeps them anyway).
        if (ConfigboxCommerce2ManagerScope::isRestricted()) {
            $propDefs['regional_sales_manager_id']['lockedAfterStore'] = true;
            $propDefs['company_type']['lockedAfterStore'] = true;
        }

        // ------------------------------------------------------------------------------------------
        // Where the sales partner sells (shown while the store works with sales territories)
        // ------------------------------------------------------------------------------------------

        $propDefs['territories_start'] = [
            'name' => 'territories_start', 'type' => 'groupstart',
            'title' => KText::_('COMMERCE2_PARTNER_GROUP_TERRITORIES', 'Sales territories'),
            'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 3500,
        ];

        $propDefs['territories'] = [
            'name' => 'territories',
            'label' => KText::_('COMMERCE2_PARTNER_GROUP_TERRITORIES', 'Sales territories'),
            'tooltip' => KText::_('COMMERCE2_PARTNER_TOOLTIP_TERRITORIES', 'Where this sales partner sells: whole countries, or single states and provinces. Choose a country - and a state or province if it only sells in part of the country - and assign it. Two sales partners may share a territory; you are told when they do. What you assign or remove here is kept when you save the company.'),
            'type' => 'salesterritories',
            'required' => 0,
            'positionForm' => 3510,
            'apiTitle' => 'Sales territories',
            'apiDescription' => 'The sales partner\'s territories, as a list of codes: a two-letter ISO country code for a whole country (`AT`), an ISO 3166-2 code for a state or province (`AT-7`, `US-CA`). Writing the list replaces the partner\'s territories; leaving the field out keeps them. Ignored for a `direct_customer` and while the store has sales territories switched off. An overlap with another partner is allowed.',
        ];

        $propDefs['territories_end'] = ['name' => 'territories_end', 'type' => 'groupend', 'positionForm' => 3590];

        // ------------------------------------------------------------------------------------------
        // Conditions
        // ------------------------------------------------------------------------------------------

        $propDefs['conditions_start'] = [
            'name' => 'conditions_start', 'type' => 'groupstart',
            'title' => KText::_('COMMERCE2_PARTNER_GROUP_CONDITIONS', 'Prices and conditions'),
            'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 4000,
        ];

        $propDefs['customer_group_id'] = [
            'name' => 'customer_group_id', 'nullable' => true,
            'label' => KText::_('Customer Group'),
            'tooltip' => KText::_('COMMERCE2_COMPANY_TOOLTIP_GROUP', 'The customer group everybody who signs in for this company is in - it decides their prices and discounts, whatever group their own account has. A sales partner must have one. A direct customer can do without: each of its people then keeps the customer group of their own account.'),
            'type' => 'join', 'isPseudoJoin' => true,
            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'modelClass' => 'ConfigboxModelCustomerGroups',
            'modelMethod' => 'getRecords',
            // The empty choice: what it means for a direct customer. A sales partner has no such choice -
            // the form (assets/javascript/companyRecord.js) reads the two keys below, asks for a group
            // instead and marks the field as required; validateData() refuses a partner without one.
            'defaultlabel' => KText::_('COMMERCE2_COMPANY_GROUP_OWN', 'No group for the company - each person keeps their own'),
            'defaultlabelWhenRequired' => KText::_('COMMERCE2_PARTNER_GROUP_CHOOSE', 'Choose a customer group'),
            'requiredForCompanyType' => ConfigboxCommerce2Company::TYPE_SALES_PARTNER,
            'required' => 0,
            'positionForm' => 4100,
            'apiTitle' => 'Customer group',
            'apiDescription' => 'The customer group everybody who signs in for the company gets, which decides their prices. REQUIRED for a `sales_partner`: creating or updating one without a group is refused. Optional for a `direct_customer`: empty leaves each person in the group of their own account.',
        ];

        $propDefs['pricing_mode'] = [
            'name' => 'pricing_mode', 'dataType' => 'varchar(16)',
            'label' => KText::_('COMMERCE2_PARTNER_LABEL_PRICING', 'Pricing'),
            'tooltip' => KText::_('COMMERCE2_PARTNER_TOOLTIP_PRICING', 'Automatic pricing: a quote this company raises shows its prices at once, from the product\'s pricing. Manual pricing: the quote arrives here as a price request without prices - the company sees them once somebody in the back office has set and released them (Commerce > Quotes, open the quote, Release prices to the customer). Global setting: whatever Settings > Commerce says, shown in parentheses. A person whose customer group may not see prices always gets a price request, whatever is chosen here.').' '.KText::_('COMMERCE2_PARTNER_TOOLTIP_PRICING_GROUP', 'Where the company\'s customer group has Prices in quotes of its own, that comes before the global setting.'),
            'type' => 'dropdown',
            'choices' => ConfigboxCommerceEnums::salesPartnerPricingMode(),
            'default' => 'inherit',
            'positionForm' => 4200,
            'apiTitle' => 'Quote pricing',
            'apiDescription' => 'How this partner\'s quotes get their prices: `auto` (calculated at once), `on_request` (released by the store), `inherit` (the customer group\'s `quote_pricing_mode`, else the store\'s setting).',
        ];

        $propDefs['may_place_orders'] = [
            'name' => 'may_place_orders', 'dataType' => 'tinyint(1)',
            'label' => KText::_('COMMERCE2_PARTNER_LABEL_MAY_ORDER', 'May place orders'),
            'tooltip' => KText::_('COMMERCE2_PARTNER_TOOLTIP_MAY_ORDER', 'Whether the company can order - directly or by accepting a quote. Switched off, it can only raise quotes; turning one into an order is then done here.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 4300,
            'apiTitle' => 'May place orders',
            'apiDescription' => 'Whether the partner can place orders and accept quotes. When off it can only raise quotes.',
        ];

        $propDefs['customer_disclosure'] = [
            'name' => 'customer_disclosure', 'dataType' => 'varchar(16)',
            'label' => KText::_('COMMERCE2_PARTNER_LABEL_DISCLOSURE', 'Sales partner must name its customers'),
            'tooltip' => KText::_('COMMERCE2_PARTNER_TOOLTIP_DISCLOSURE', 'A sales partner sells on, so each of its quotes and orders is for a customer of its own. Must name the customer: the company has to pick one of the customers it keeps here (or add the customer first) - a quote or order without one is refused, and you always see who it is for. May keep the customer to itself: naming a customer is optional - a quote or order raised without one goes through and is marked as being for an undisclosed customer. Global setting: whatever Settings > Commerce says, shown in parentheses.'),
            'type' => 'dropdown',
            'choices' => ConfigboxCommerceEnums::salesPartnerCustomerDisclosure(),
            'default' => 'inherit',
            'positionForm' => 4400,
            'apiTitle' => 'Customer disclosure',
            'apiDescription' => 'Whether the partner must name the customer a document is for: `required`, `optional` (it may raise documents for a customer it does not disclose), or `inherit` (the store\'s setting).',
        ];

        // What this sales partner's ordinary employees see - their own quotes and orders, or every one of the
        // company's; its supervisors always see all (ConfigboxCommerce2PartnerTeam).
        $propDefs['employee_visibility'] = [
            'name' => 'employee_visibility', 'dataType' => 'varchar(16)',
            'label' => KText::_('PARTNER_TEAM_VISIBILITY_LABEL', 'Employees see'),
            'tooltip' => KText::_('PARTNER_TEAM_VISIBILITY_TOOLTIP', 'What the employees of this sales partner see in the partner area, through their API keys and their AI agents. Only their own: the quotes and orders they raised themselves. All: every quote and order of the company. Supervisors always see all of them. The customers are the company\'s and every employee sees them. Global setting: whatever Settings > Sales partners says, shown in parentheses.'),
            'type' => 'dropdown',
            'choices' => ConfigboxCommerce2PartnerTeam::getPartnerVisibilityChoices(),
            'default' => 'inherit',
            'positionForm' => 4410,
            'apiTitle' => 'What employees see',
            'apiDescription' => 'What the partner\'s employees (not its supervisors) see: `own` (the quotes and orders they raised or bought themselves), `all` (every document of the partner), `inherit` (the store setting `partner_employee_visibility`). Partners that existed before 3.8.265 were set to `all`.',
        ];

        // Whether this sales partner may change prices for its customers - the most specific level of the
        // cascade store > customer group > sales partner (ConfigboxLinePrices::resolvePartnerRule()).
        $propDefs['partner_line_prices'] = [
            'name' => 'partner_line_prices', 'dataType' => 'varchar(16)', 'nullable' => true,
            'label' => KText::_('LINE_PRICES_PARTNER_LABEL', 'May change prices for its customers'),
            'tooltip' => KText::_('LINE_PRICES_PARTNER_TOOLTIP', 'Whether this sales partner can enter its own price per quote line - what its customer pays. As the level above: what its customer group says, else the store setting.'),
            'type' => 'dropdown',
            'choices' => ConfigboxLinePrices::getChoices(),
            'default' => 'inherit',
            'required' => 0,
            'positionForm' => 4430,
            'apiTitle' => 'May change prices for its customers',
            'apiDescription' => 'The sales partner\'s own level in whether it may set what it charges its customers per quote line: `inherit` - its customer group\'s `partner_line_prices`, else the store setting; `allow`; `deny`. The most specific level that is not `inherit` decides. Read for sales partners only.',
        ];

        // The company's (or sales partner's) word on AI agents for its people - one level of the cascade
        // (ConfigboxAgentAccess::resolveChain()); the form shows the levels around it under the field.
        $propDefs['agent_access'] = [
            'name' => 'agent_access', 'dataType' => 'varchar(16)', 'nullable' => true,
            'label' => KText::_('AGENT_COMPANY_LABEL', 'AI agent use'),
            'tooltip' => KText::_('AGENT_COMPANY_TOOLTIP', 'Whether AI agents may act for the people of this company. How it is decided: the store setting for company accounts (or for sales partners) comes first, then the company\'s customer group, then this field, then each person\'s own record. The most specific level that says something decides; "As the level above" leaves it to the levels before. Always allowed and Not allowed here count whatever the store and the customer group say; a person\'s own record can still say otherwise.'),
            'type' => 'dropdown',
            'choices' => ConfigboxAgentAccess::getOverrideChoices(),
            'inheritedValue' => ['ConfigboxInheritedValues', 'agentCompany'],
            'default' => 'inherit',
            'required' => 0,
            'positionForm' => 4450,
            'apiTitle' => 'AI agent use',
            'apiDescription' => 'The company\'s (or sales partner\'s) level in the decision whether an AI agent may act for its people: `inherit` - as the levels above say (the store setting `agent_access_company` or `agent_access_partners`, then the customer group\'s `agent_access`); `everyone` - allowed; `on_request` - not until a request is approved; `none` - not allowed. Each person\'s own `agent_use` can say otherwise; the most specific level that is not `inherit` decides. Read only while the company is approved.',
        ];

        // The currency the company's people see prices in, in the storefront and on new quotes.
        $propDefs['preferred_currency_id'] = ConfigboxDocumentCurrency::getPreferenceProperty(
            4460,
            KText::_('CURRENCY_PREFERRED_COMPANY_TOOLTIP', 'The currency everybody who signs in for this company sees prices in - in the catalog, the configurator, the cart and on new quotes. Store default: the currency the store shows anyone. Only enabled currencies can be chosen; one the store disables later counts as the store default.'),
            'ID of the currency (GET /currencies) the company\'s people see prices and new quotes in; null for the store\'s default currency. Only an enabled currency is accepted; one disabled later counts as null. The commerce REST API (/v1/companies, /v1/parties) also takes the ISO code as `preferredCurrency`.'
        );

        // Also asked in the sales partner application - where the store has more than one currency.
        if (ConfigboxDocumentCurrency::storeHasChoice()) {
            $propDefs['preferred_currency_id']['applicationField'] = ['section' => 'company', 'input' => 'currency', 'width' => 6, 'default' => 'optional'];
        }

        $propDefs['conditions_end'] = ['name' => 'conditions_end', 'type' => 'groupend', 'positionForm' => 4900];

        // ------------------------------------------------------------------------------------------
        // What the partner earns
        // ------------------------------------------------------------------------------------------

        $propDefs['earnings_start'] = [
            'name' => 'earnings_start', 'type' => 'groupstart',
            'title' => KText::_('COMMERCE2_PARTNER_GROUP_EARNINGS', 'Commission and overage'),
            'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 5000,
        ];

        $propDefs['override_commission'] = [
            'name' => 'override_commission', 'dataType' => 'tinyint(1)',
            'label' => KText::_('COMMERCE2_PARTNER_LABEL_OVERRIDE_COMMISSION', 'Override the global commission'),
            'tooltip' => sprintf(KText::_('COMMERCE2_PARTNER_TOOLTIP_OVERRIDE_COMMISSION', 'No: the company earns the global commission from Settings, currently %s %%. Yes: it earns the percentage you enter here instead. A product can still have a percentage of its own.'), self::storeRate('commissionPercent')),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 5050,
            'apiTitle' => 'Own commission',
            'apiDescription' => 'Whether the partner has a commission of its own (`commission_percent`). Off, the store\'s default applies. Turned on by itself when a percentage is sent without it.',
        ];

        $propDefs['commission_percent'] = [
            'name' => 'commission_percent', 'nullable' => true, 'dataType' => 'decimal(5,2)',
            'label' => KText::_('COMMERCE2_PARTNER_LABEL_COMMISSION', 'Commission'),
            'tooltip' => KText::_('COMMERCE2_PARTNER_TOOLTIP_COMMISSION', 'The share of the net value of what this company sells that it earns. A product can have a percentage of its own, which then applies instead - unless this company has one for that very product, below.'),
            'type' => 'number', 'numberType' => 'percent', 'default' => null, 'required' => 0,
            'positionList' => 40,
            'positionForm' => 5100,
            'apiTitle' => 'Commission',
            'apiDescription' => 'The partner\'s commission, as a percentage of the net value of what it sells. Empty = the store\'s default. A product\'s own percentage wins over this one; a `sales-partner-product` row wins over both.',
        ];

        $propDefs['override_overage'] = [
            'name' => 'override_overage', 'dataType' => 'tinyint(1)',
            'label' => KText::_('COMMERCE2_PARTNER_LABEL_OVERRIDE_OVERAGE', 'Override the global share of the overage'),
            'tooltip' => sprintf(KText::_('COMMERCE2_PARTNER_TOOLTIP_OVERRIDE_OVERAGE', 'Overage is what the company sells for above your price. No: the company keeps the global share of it from Settings, currently %s %%. Yes: it keeps the share you enter here instead.'), self::storeRate('overagePercent')),
            'type' => 'boolean',
            'default' => 0,
            'positionForm' => 5150,
            'apiTitle' => 'Own overage share',
            'apiDescription' => 'Whether the partner has an overage share of its own (`overage_percent`). Off, the store\'s default applies. Turned on by itself when a percentage is sent without it.',
        ];

        $propDefs['overage_percent'] = [
            'name' => 'overage_percent', 'nullable' => true, 'dataType' => 'decimal(5,2)',
            'label' => KText::_('COMMERCE2_PARTNER_LABEL_OVERAGE', 'Share of the overage'),
            'tooltip' => KText::_('COMMERCE2_PARTNER_TOOLTIP_OVERAGE', 'Overage is what the company sells for above your price. This is the share of it the company keeps. Products and this company\'s products can differ, as with the commission.'),
            'type' => 'number', 'numberType' => 'percent', 'default' => null, 'required' => 0,
            'positionForm' => 5200,
            'apiTitle' => 'Overage share',
            'apiDescription' => 'The share of the overage (what the partner sells for above the store\'s price) that the partner keeps, as a percentage. Empty = the store\'s default. Same precedence as the commission.',
        ];

        $propDefs['product_rates'] = [
            'name' => 'product_rates',
            'label' => KText::_('COMMERCE2_PARTNER_LABEL_PRODUCT_OVERRIDES', 'Commission and overage overrides per product'),
            'tooltip' => KText::_('COMMERCE2_PARTNER_TOOLTIP_PRODUCT_RATES', 'Products on which this company earns something other than above. A row here wins over the product\'s own percentages.'),
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewSalesPartnerProducts',
            'viewFilters' => [
                ['filterName' => 'salespartnerproducts.sales_partner_id', 'filterValueKey' => 'id'],
            ],
            'foreignKeyField' => 'sales_partner_id',
            'parentKeyField' => 'id',
            'positionForm' => 5300,
            'apiTitle' => 'Per-product rates',
            'apiDescription' => 'This partner\'s own commission and overage percentages for single products (see sales-partner-product).',
        ];

        $propDefs['earnings_end'] = ['name' => 'earnings_end', 'type' => 'groupend', 'positionForm' => 5900];

        // ------------------------------------------------------------------------------------------
        // The customers the company keeps - one list for all of its employees
        // ------------------------------------------------------------------------------------------

        $propDefs['customers_start'] = [
            'name' => 'customers_start', 'type' => 'groupstart',
            'title' => KText::_('COMMERCE2_PARTNER_GROUP_CUSTOMERS', 'Sales partner customers'),
            'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 6000,
        ];

        $propDefs['customers'] = [
            'name' => 'customers',
            'label' => KText::_('COMMERCE2_PARTNER_LABEL_CUSTOMERS', 'Customers'),
            'tooltip' => KText::_('COMMERCE2_PARTNER_TOOLTIP_CUSTOMERS', 'The customers this company raises quotes and orders for. They belong to the company - every one of its employees works with the same list, and it stays when an employee leaves. A customer has no login of its own.'),
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewParties',
            'viewFilters' => [
                ['filterName' => 'party.owner_agent_party_id', 'filterValueKey' => 'party_id'],
            ],
            'foreignKeyField' => 'owner_agent_party_id',
            'parentKeyField' => 'party_id',
            'positionForm' => 6100,
            'apiTitle' => 'Customers',
            'apiDescription' => 'The customers the partner keeps: party records without a login whose `owner_agent_party_id` is the partner\'s own party (`party_id`). Shared by all of the partner\'s employees.',
        ];

        $propDefs['customers_end'] = ['name' => 'customers_end', 'type' => 'groupend', 'positionForm' => 6900];

        // ------------------------------------------------------------------------------------------
        // Written by the system
        // ------------------------------------------------------------------------------------------

        $propDefs['applied_at'] = [
            'name' => 'applied_at', 'nullable' => true,
            'label' => KText::_('COMMERCE2_PARTNER_LABEL_ADDED_AT', 'Added'),
            'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
            'canSortBy' => true,
            'positionList' => 60,
            'apiTitle' => 'Added at',
            'apiDescription' => 'When the store added the company (UTC).',
        ];

        $propDefs['decided_at'] = [
            'name' => 'decided_at', 'nullable' => true,
            'label' => KText::_('COMMERCE2_PARTNER_LABEL_STATUS_SINCE', 'Status since'),
            'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
            'apiTitle' => 'Status changed at',
            'apiDescription' => 'When the store last changed the status (UTC).',
        ];

        $propDefs['decided_by_user_id'] = [
            'name' => 'decided_by_user_id', 'nullable' => true, 'dataType' => 'int unsigned', 'signed' => false, 'numberType' => 'integer',
            'type' => 'number', 'default' => null, 'required' => 0, 'invisible' => true,
            'apiTitle' => 'Decided by',
            'apiDescription' => 'The host user id of whoever last changed the status. Empty when done from the CLI or with an API key.',
        ];

        $propDefs['welcome_sent_at'] = [
            'name' => 'welcome_sent_at', 'nullable' => true, 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
            'label' => KText::_('COMMERCE2_PARTNER_LABEL_WELCOME_SENT', 'Welcome e-mail sent'),
            'apiTitle' => 'Welcome e-mail sent at',
            'apiDescription' => 'When the welcome e-mail last went out (UTC). Empty when none was sent.',
        ];

        $propDefs['created_at'] = [
            'name' => 'created_at', 'nullable' => true, 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
            'apiTitle' => 'Created at',
            'apiDescription' => 'When the record was created (UTC).',
        ];

        $propDefs['updated_at'] = [
            'name' => 'updated_at', 'nullable' => true, 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
            'apiTitle' => 'Updated at',
            'apiDescription' => 'When the record was last changed (UTC).',
        ];

        // What only a sales partner has. A direct customer's record does not show these, and nothing reads
        // them for one: ConfigboxCommerce2Partner looks at companies of the sales partner type only.
        $partnerOnly = [
            'partner_code', 'sales_region', 'regional_sales_manager_id', 'pricing_mode', 'may_place_orders', 'customer_disclosure', 'employee_visibility', 'partner_line_prices',
            'territories_start', 'territories', 'territories_end',
            'earnings_start', 'override_commission', 'commission_percent', 'override_overage', 'overage_percent', 'product_rates', 'earnings_end',
            'customers_start', 'customers', 'customers_end',
            'locator_start', 'locator_listed', 'logo', 'latitude', 'longitude', 'locator_end',
        ];

        foreach ($partnerOnly as $name) {
            $propDefs[$name]['appliesWhen'] = ['company_type' => ConfigboxCommerce2Company::TYPE_SALES_PARTNER];
        }

        // A percentage is asked for once its switch says the company has one of its own.
        $propDefs['commission_percent']['appliesWhen']['override_commission'] = '1';
        $propDefs['overage_percent']['appliesWhen']['override_overage'] = '1';

        // What applies while the company has no rate of its own - the switch says it, the percentage
        // shows it as its placeholder (ConfigboxInheritedValues::partnerRate()).
        foreach (['override_commission' => 'commission', 'commission_percent' => 'commission', 'override_overage' => 'overage', 'overage_percent' => 'overage'] as $name => $rate) {
            $propDefs[$name]['inheritedValue'] = ['ConfigboxInheritedValues', 'partnerRate'];
            $propDefs[$name]['inheritLevel'] = 'partner';
            $propDefs[$name]['inheritRate'] = $rate;
        }

        // A customer group without prices overrules the company's quote pricing; the field says so.
        $propDefs['pricing_mode']['inheritedValue'] = ['ConfigboxInheritedValues', 'partnerPricingMode'];

        // Allowed to order while the prices come on request: it cannot order after all - the field warns.
        $propDefs['may_place_orders']['inheritedValue'] = ['ConfigboxInheritedValues', 'partnerMayOrder'];

        // What the store does not let its regional sales managers change shows as text, with a hint.
        ConfigboxCommerce2ManagerScope::lockPropertyDefinitions($this->getTableName(), $propDefs);

        return $propDefs;
    }

    /**
     * The country of the company's phone number where its address says none (property type `phone`, `countryFinder`).
     *
     * @param stdClass $record
     * @return string ISO code, '' when none is known
     */
    public static function findPhoneCountry($record)
    {
        return empty($record->party_id) ? '' : ConfigboxPhoneHelper::getPartyCountryCode($record->party_id);
    }

    /**
     * One property of the company profile: an optional text column that is also a field of the
     * application (see the class comment for `applicationField`).
     *
     * @param string $name
     * @param string $label
     * @param int    $positionForm
     * @param array<string, mixed> $applicationField
     * @param string $apiTitle
     * @param string $apiDescription
     * @return array<string, mixed>
     */
    protected static function profileField($name, $label, $positionForm, array $applicationField, $apiTitle, $apiDescription)
    {

        return [
            'name' => $name, 'nullable' => true,
            'label' => $label,
            'type' => 'string', 'default' => null, 'required' => 0,
            'positionForm' => $positionForm,
            'applicationField' => $applicationField,
            'apiTitle' => $apiTitle,
            'apiDescription' => $apiDescription,
        ];
    }

    /**
     * The sales partners, for the "Sales partner" filter of the quotes and the orders list.
     *
     * @return string[] filter value (company id) => label
     */
    public static function getSalesPartnerFilterChoices()
    {

        $options = ['all' => KText::_('COMMERCE2_FILTER_SALES_PARTNER_ALL', 'All sales partners')];

        $db = KenedoPlatform::getDb();
        $db->setQuery("SELECT `id`, `company_name` FROM `#__cbx_company` WHERE `company_type` = '".ConfigboxCommerce2Company::TYPE_SALES_PARTNER."' AND ".ConfigboxCommerce2ManagerScope::getPartnerCondition('`id`').' ORDER BY `company_name`');

        foreach ((array) $db->loadObjectList() as $row) {
            $options[(int) $row->id] = (string) $row->company_name;
        }

        return $options;
    }

    /**
     * A sales partner's customers, quotes or orders in their own list, narrowed to that partner by the
     * list's own filter - so the list shows the filter as chosen and it can be lifted there.
     *
     * @param string $what    customers | quotes | orders
     * @param stdClass $company A cbx_company row (id, party_id)
     * @return string The address, before routing
     */
    public static function getFilteredListLink($what, $company)
    {

        switch ($what) {
            case 'customers':
                return 'index.php?option=com_configbox&controller=parties&filter_party$owner_agent_party_id='.(int) $company->party_id;
            case 'quotes':
                return ConfigboxQuotePricing::getListLink(['partner' => (int) $company->id]);
            default:
                return 'index.php?option=com_configbox&controller=salesorders&filter_salesorder$sales_partner_id='.(int) $company->id;
        }
    }

    /**
     * The list's regional sales manager filter: everybody, the companies without one, each manager.
     *
     * @return string[] filter value => label
     */
    public static function getManagerFilterChoices()
    {

        $options = [
            'all'  => KText::_('COMMERCE2_COMPANY_FILTER_MANAGER_ALL', 'All regional sales managers'),
            'none' => KText::_('COMMERCE2_COMPANY_FILTER_MANAGER_NONE', 'Without a regional sales manager'),
        ];

        foreach (ConfigboxModelRegionalSalesManagers::getChoices() as $managerId => $name) {
            $options[(int) $managerId] = $name;
        }

        return $options;
    }

    /**
     * The condition for the filter value that is not a manager. Only sales partners have a manager, so
     * "without" means the sales partners nobody looks after - not every direct customer as well.
     *
     * @param string $value      none
     * @param string $tableAlias
     * @return string|null
     */
    public static function getManagerFilterWhere($value, $tableAlias)
    {

        if ($value !== 'none') {
            return null;
        }

        $alias = '`'.preg_replace('/[^A-Za-z0-9_]/', '', $tableAlias).'`';

        return '('.$alias.'.`regional_sales_manager_id` IS NULL AND '.$alias.".`company_type` = '".ConfigboxCommerce2Company::TYPE_SALES_PARTNER."')";
    }

    /**
     * @param string $which commissionPercent | overagePercent
     * @return string The store's own percentage, as it is said in a text
     */
    protected static function storeRate($which)
    {
        $rates = Commerce2CommissionService::getStoreRates();
        return rtrim(rtrim(number_format((float) $rates[$which], 2, '.', ''), '0'), '.');
    }

    public function getListingTasks()
    {
        // No "Delete": a partner's customers and documents hang off it - one the store is done with is
        // suspended. No "Copy": a company exists once.
        // The bulk actions on the selected rows: customer group, website groups (ConfigboxGroupAssignment).
        return array_merge(
            // "Add", like every list's first button (the toolbar's look comes with the task's name).
            [['title' => KText::_('Add'), 'task' => 'add', 'primary' => true]],
            ConfigboxGroupAssignment::getListingTasks()
        );
    }

    public function getDefaultListSort()
    {
        return ['applied_at', 'DESC'];
    }

    public function canDelete($id)
    {
        throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_NO_DELETE', 'A sales partner cannot be deleted - its customers, quotes and orders belong to it. Set it to Suspended instead.'));
    }

    public function prepareForStorage($data)
    {

        ConfigboxCommerceHelper::stampTimestamps($data);

        foreach (['customer_group_id', 'regional_sales_manager_id', 'commission_percent', 'overage_percent'] as $field) {
            if (isset($data->$field) && trim((string) $data->$field) === '') {
                $data->$field = null;
            }
        }

        if (empty($data->customer_group_id)) {
            $data->customer_group_id = null;
        }

        if (empty($data->regional_sales_manager_id)) {
            $data->regional_sales_manager_id = null;
        }

        if (isset($data->country_code)) {
            $data->country_code = (trim((string) $data->country_code) !== '') ? strtoupper(trim((string) $data->country_code)) : null;
        }

        $this->alignCountry($data);
        $this->alignOwnRates($data);

        // No code is NULL, not '': the column is unique.
        if (property_exists($data, 'partner_code')) {
            $data->partner_code = (trim((string) $data->partner_code) !== '') ? trim((string) $data->partner_code) : null;
        }

        return parent::prepareForStorage($data);
    }

    /**
     * The country is kept twice - as a reference into the store's list (what the form chooses) and as
     * its two-letter code (what the account request, the API and the map use). Whichever of the two
     * was changed leads; a state or county that is not of the chosen country or state goes.
     *
     * @param stdClass $data
     * @return void
     */
    protected function alignCountry($data)
    {

        $db = KenedoPlatform::getDb();
        $old = null;

        if (!empty($data->id)) {
            $db->setQuery('SELECT `country_id`, `country_code` FROM `#__cbx_company` WHERE `id` = '.(int) $data->id);
            $old = $db->loadObject();
        }

        $oldId = ($old && $old->country_id) ? (int) $old->country_id : 0;
        $oldCode = $old ? strtoupper((string) $old->country_code) : '';

        $hasId = property_exists($data, 'country_id');
        $hasCode = property_exists($data, 'country_code');
        $newId = $hasId ? (int) $data->country_id : $oldId;
        $newCode = $hasCode ? strtoupper((string) $data->country_code) : $oldCode;

        if ($hasId && $newId !== $oldId) {
            $data->country_id = $newId ? $newId : null;
            $data->country_code = ConfigboxCommerce2Company::getCountryCodeForId($newId);
        } elseif ($hasCode && $newCode !== $oldCode) {
            $data->country_id = ConfigboxCommerce2Company::getCountryIdForCode($newCode);
        } elseif ($hasCode && $newCode !== '' && !$newId) {
            // A code without its reference: a row written before the reference existed.
            $data->country_id = ConfigboxCommerce2Company::getCountryIdForCode($newCode);
        }

        $countryId = !empty($data->country_id) ? (int) $data->country_id : 0;

        if (!empty($data->state_id)) {
            $db->setQuery('SELECT `country_id` FROM `#__cbx_states` WHERE `id` = '.(int) $data->state_id);
            if ((int) $db->loadResult() !== $countryId || !$countryId) {
                $data->state_id = null;
            }
        }

        if (!empty($data->county_id)) {
            $db->setQuery('SELECT `state_id` FROM `#__cbx_counties` WHERE `id` = '.(int) $data->county_id);
            if (empty($data->state_id) || (int) $db->loadResult() !== (int) $data->state_id) {
                $data->county_id = null;
            }
        }
    }

    /**
     * A company's own commission and overage share: the switch decides, the percentage follows.
     * Switched off, the percentage goes. A percentage that is new while the switch stays off turns the
     * switch on.
     *
     * @param stdClass $data
     * @return void
     * @throws KenedoValidationException
     */
    protected function alignOwnRates($data)
    {

        $old = null;

        if (!empty($data->id)) {
            $db = KenedoPlatform::getDb();
            $db->setQuery('SELECT `override_commission`, `commission_percent`, `override_overage`, `overage_percent` FROM `#__cbx_company` WHERE `id` = '.(int) $data->id);
            $old = $db->loadObject();
        }

        foreach (['override_commission' => 'commission_percent', 'override_overage' => 'overage_percent'] as $switch => $field) {

            $oldSwitch = ($old && !empty($old->$switch)) ? 1 : 0;
            $oldFigure = ($old && $old->$field !== null) ? (float) $old->$field : null;

            $hasSwitch = property_exists($data, $switch) && $data->$switch !== null && $data->$switch !== '';
            $newSwitch = $hasSwitch ? (!empty($data->$switch) ? 1 : 0) : $oldSwitch;

            $hasFigure = property_exists($data, $field) && $data->$field !== null && trim((string) $data->$field) !== '';
            $figureChanged = $hasFigure && ($oldFigure === null || abs((float) $data->$field - $oldFigure) > 0.00001);

            // A new figure while the switch was left alone: whoever sent it means it (an API client
            // that sets the percentage, a record that is saved whole with the switch as it was).
            if ($newSwitch === $oldSwitch && $newSwitch === 0 && $figureChanged) {
                $newSwitch = 1;
            }

            $data->$switch = $newSwitch;

            if ($newSwitch === 0) {
                $data->$field = null;
            }
        }
    }

    public function validateData($data, $context = '')
    {

        parent::validateData($data, $context);

        foreach (['status' => 'companyStatus', 'pricing_mode' => 'salesPartnerPricingMode', 'customer_disclosure' => 'salesPartnerCustomerDisclosure'] as $field => $enum) {
            if (isset($data->$field) && ConfigboxCommerceEnums::isValid($enum, $data->$field) == false) {
                throw new KenedoValidationException('"'.$data->$field.'" is not valid for '.$field.'. Use one of: '.implode(', ', ConfigboxCommerceEnums::keys($enum)).'.');
            }
        }

        if (isset($data->employee_visibility) && !isset(ConfigboxCommerce2PartnerTeam::getPartnerVisibilityChoices()[(string) $data->employee_visibility])) {
            throw new KenedoValidationException('"'.$data->employee_visibility.'" is not valid for employee_visibility. Use one of: inherit, own, all.');
        }

        // A sales partner's people get their prices from the company's customer group: there has to be one.
        $type = isset($data->company_type) ? (string) $data->company_type : ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER;

        if ($type === ConfigboxCommerce2Company::TYPE_SALES_PARTNER && empty($data->customer_group_id)) {
            $properties = $this->getProperties();
            throw KenedoValidationException::forProperty($properties['customer_group_id'], KText::_('COMMERCE2_PARTNER_GROUP_MISSING', 'Choose the customer group of this sales partner. It decides the prices its employees get.'));
        }

        if (isset($data->company_email) && trim((string) $data->company_email) !== '' && filter_var(trim((string) $data->company_email), FILTER_VALIDATE_EMAIL) === false) {
            throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_EMAIL_INVALID', 'That e-mail address is not valid.'));
        }

        // The locator's pin: both coordinates or neither (neither = look them up from the address).
        $hasLat = isset($data->latitude) && trim((string) $data->latitude) !== '';
        $hasLng = isset($data->longitude) && trim((string) $data->longitude) !== '';
        if ($hasLat !== $hasLng) {
            $properties = $this->getProperties();
            throw KenedoValidationException::forProperty($properties[$hasLat ? 'longitude' : 'latitude'], KText::_('LOCATOR_COMPANY_COORDINATES_BOTH', 'Enter both latitude and longitude, or leave both empty to have them found from the address.'));
        }

        if (isset($data->country_code) && trim((string) $data->country_code) !== '' && !preg_match('/^[A-Za-z]{2}$/', trim((string) $data->country_code))) {
            throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_COUNTRY_INVALID', 'The country is a two-letter code, like AT or DE.'));
        }

        foreach (['override_commission' => 'commission_percent', 'override_overage' => 'overage_percent'] as $switch => $field) {
            if (!empty($data->$switch) && (!isset($data->$field) || trim((string) $data->$field) === '')) {
                throw new KenedoValidationException(($switch === 'override_commission')
                    ? KText::_('COMMERCE2_PARTNER_OWN_COMMISSION_MISSING', 'Enter the commission this company earns, or set Override the global commission to No.')
                    : KText::_('COMMERCE2_PARTNER_OWN_OVERAGE_MISSING', 'Enter the share of the overage this company keeps, or set Override the global share of the overage to No.'));
            }
        }

        if (isset($data->partner_code) && trim((string) $data->partner_code) !== '') {

            $db = KenedoPlatform::getDb();
            $db->setPreparedQuery(
                'SELECT `company_name` FROM `#__cbx_company` WHERE `partner_code` = :code AND `id` != :id LIMIT 1',
                ['code' => trim((string) $data->partner_code), 'id' => (int) (isset($data->id) ? $data->id : 0)]
            );
            $taken = $db->loadResult();

            if ($taken !== null && $taken !== false) {
                throw new KenedoValidationException(sprintf(KText::_('COMMERCE2_PARTNER_CODE_TAKEN', 'The partner code %1$s is the code of %2$s already. Every sales partner has its own.'), trim((string) $data->partner_code), $taken));
            }
        }

        return true;
    }

    /**
     * Stores the record.
     *
     * A NEW record is the store adding a company: the organization party is created with it, and it
     * is active unless the store says suspended. A changed status is not just a column: it goes
     * through ConfigboxCommerce2Partner::setStatus() - the row is stored with the status it had, and
     * that then moves it.
     *
     * @param stdClass $data
     * @return bool
     */
    public function store($data)
    {

        // Before the status is read below: a regional sales manager who may not change it (or the
        // conditions, the earnings ...) gets the stored values back, or is refused.
        ConfigboxCommerce2ManagerScope::assertMayChangeFields($this, $data);

        $newStatus = isset($data->status) ? (string) $data->status : '';
        $postedNote = isset($data->decision_note) ? (string) $data->decision_note : '';
        $before = !empty($data->id) ? ConfigboxApiRepresentation::get('company', (int) $data->id) : null;
        $oldStatus = '';
        $oldRow = null;
        $db = KenedoPlatform::getDb();

        if (!empty($data->id)) {
            $db->setQuery('SELECT * FROM `#__cbx_company` WHERE `id` = '.(int) $data->id);
            $oldRow = $db->loadObject();
            $oldStatus = $oldRow ? (string) $oldRow->status : '';
        }

        if ($oldRow) {
            // These are the system's to write; a form or an API payload does not carry them faithfully.
            $data->status = $oldStatus;
            $data->party_id = $oldRow->party_id;
            $data->application_note = $oldRow->application_note;
            $data->applied_at = $oldRow->applied_at;
            $data->decided_at = $oldRow->decided_at;
            $data->decided_by_user_id = $oldRow->decided_by_user_id;
            $data->welcome_sent_at = $oldRow->welcome_sent_at;
            $data->created_at = $oldRow->created_at;
            $data->change_requested = isset($oldRow->change_requested) ? (int) $oldRow->change_requested : 0;
            // The message belongs to a suspension: setStatus() below writes or clears it when the status
            // moves. The form posts the field whatever the status (hidden, it posts what is left in it),
            // so it is taken from the form only while the company stays suspended - otherwise a second
            // save of a company just set active (a double click on Save, a repeated API call) stored
            // that leftover again instead of no message.
            if (!($oldStatus === ConfigboxCommerce2Partner::STATUS_SUSPENDED && $newStatus === ConfigboxCommerce2Partner::STATUS_SUSPENDED)) {
                $data->decision_note = $oldRow->decision_note;
            }
        } else {
            $oldStatus = ConfigboxCommerce2Partner::STATUS_APPROVED;
            $data->status = $oldStatus;
            $data->party_id = ConfigboxCommerce2Partner::createOrganizationParty($data);
            $data->application_note = null;
            $data->applied_at = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
            $data->decided_at = null;
            $data->decided_by_user_id = null;
            $data->welcome_sent_at = null;
            $data->change_requested = 0;
            // Written by setStatus() below if the company starts out suspended.
            $data->decision_note = null;
        }

        // Where the locator's pin goes: a pair entered by hand is kept; emptied, it is looked up again.
        ConfigboxPartnerLocator::prepareCoordinates($data, $oldRow);

        if (parent::store($data) == false) {
            return false;
        }

        ConfigboxCommerce2Partner::flushCache();

        // Looked up from the address (after storing - the address is what was just saved). Never in
        // the way of saving: a geocoder that cannot answer leaves the coordinates as they are.
        ConfigboxPartnerLocator::refreshCoordinates((int) $data->id);

        try {

            // Documents read the party: it follows what the record says about the company.
            ConfigboxCommerce2Partner::syncOrganizationParty((int) $data->id);

            // A sales partner's employees carry no role, a direct customer's people do: a changed type reaches them.
            ConfigboxCommerce2Company::applyTypeToUsers((int) $data->id);

            if ($newStatus !== '' && $newStatus !== $oldStatus) {
                // The message is for a company that is paused; one that is active again has none.
                $note = ($newStatus === ConfigboxCommerce2Partner::STATUS_SUSPENDED) ? $postedNote : '';
                // The back-office user (on Magento an admin user; the storefront's customer is nobody there)
                ConfigboxCommerce2Partner::setStatus((int) $data->id, $newStatus, $note, (int) ConfigboxBackOfficeAccounts::getCurrentUserId());
            } else {
                // The group may have changed: the company's employees follow.
                ConfigboxCommerce2Partner::applyCustomerGroup((int) $data->id);
            }

        } catch (Exception $e) {
            throw new KenedoValidationException($e->getMessage());
        }

        if ($before === null) {
            // Made by approving an account request: the event names it.
            $requestId = ConfigboxCompanyFromRequest::getCurrentRequestId();
            ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::COMPANY_CREATED, (int) $data->id, [], $requestId ? ['accountRequestId' => $requestId] : [], 'created');
        } else {
            // The status has its own event (setStatus() fired it); the rest is company.updated.
            $changes = ConfigboxWebhookEvents::diff($before, ConfigboxApiRepresentation::get('company', (int) $data->id), ['updatedAt', 'status', 'decidedAt', 'decisionNote']);
            if ($changes) {
                ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::COMPANY_UPDATED, (int) $data->id, $changes);
            }
        }

        return true;
    }

    /**
     * The companies list's "Change requested" cell: a badge while a change waits, else nothing.
     *
     * @param stdClass $record
     * @return string HTML
     */
    public static function getChangeRequestedListValue($record)
    {
        return !empty($record->change_requested)
            ? '<span class="badge text-bg-primary cb-company-change-requested">'.hsc(KText::_('COMPANY_CHANGE_LIST_YES', 'Change requested')).'</span>'
            : '';
    }

}
