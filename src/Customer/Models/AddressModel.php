<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Models;

use ConfigboxAddressPlace;
use ConfigboxCommerceEnums;
use ConfigboxCommerceHelper;
use ConfigboxPhoneHelper;
use ConfigboxRecordAddress;
use ConfigboxStorefrontCommerceHelper;
use ConfigboxVatIdValidation;
use ConfigboxWriteAddress;
use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Models\AddressModel as ConfigboxModelAddress;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function array_diff_key;
use function array_filter;
use function array_intersect_key;
use function array_map;
use function array_merge;
use function array_unique;
use function array_values;
use function in_array;
use function mb_strtolower;
use function property_exists;
use function strtoupper;
use function trim;

/**
 * ConfigboxModelAddress — a stored address in a party's address book (1:n off cbx_party).
 *
 * ISO-coded and built for interoperability: `country_code` is ISO 3166-1 alpha-2, `subdivision_code` is
 * ISO 3166-2 — the field set Stripe Tax / address validators / shipping APIs all key on. The ship-to
 * address is the authoritative source for tax determination (not the party's own tax_id).
 *
 * Kenedo-fit (see the spec §0): `country_code`/`subdivision_code` are app-validated (no FK to the legacy geo
 * cascade — the new model is ISO-first); `custom_fields` is engine-owned JSON (no property); the party join
 * is a real single-target join (only one FK to cbx_party, so no alias collision — a plain join is fine here).
  * @method ConfigboxRecordAddress|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordAddress[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteAddress getDataFromRequest()
 */
#[LegacyName('ConfigboxModelAddress')]
class AddressModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'address';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'address';
    }

    public function getTableName()
    {
        return '#__cbx_address';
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
            'positionList' => 10,
            'canSortBy' => true,
            'positionForm' => 10000,
        ];

        // Single FK to cbx_party -> a normal join is safe (no duplicate-target alias problem).
        $propDefs['party_id'] = [
            'name' => 'party_id',
            'label' => KText::_('COMMERCE2_ADDRESS_LABEL_PARTY'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'display_name',
            'modelClass' => 'ConfigboxModelParty',
            'modelMethod' => 'getRecords',
            'required' => 1,
            'positionList' => 20,
            'positionForm' => 20000,
            'apiTitle' => 'Party',
            'apiDescription' => 'The party this address belongs to.',
        ];

        $propDefs['label'] = [
            'name' => 'label', 'nullable' => false,
            'label' => KText::_('COMMERCE2_ADDRESS_LABEL_LABEL'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_ADDRESS_LABEL'),
            'type' => 'string',
            'required' => 0,
            'positionList' => 30,
            'positionForm' => 30000,
            'apiTitle' => 'Label',
            'apiDescription' => 'Short name distinguishing this address from the party\'s others, e.g. `HQ`.',
        ];

        $propDefs['recipient_name'] = [
            'name' => 'recipient_name', 'nullable' => false, 'autocomplete' => 'name',
            'label' => KText::_('COMMERCE2_ADDRESS_LABEL_RECIPIENT'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 40000,
            'apiTitle' => 'Recipient',
            'apiDescription' => 'Name the delivery is addressed to.',
        ];

        $propDefs['organization'] = [
            'name' => 'organization', 'nullable' => false, 'autocomplete' => 'organization',
            'label' => KText::_('Company'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 40100,
            'apiTitle' => 'Company',
            'apiDescription' => 'Company name on the address, when delivering to a business.',
        ];

        $propDefs['line1'] = [
            'name' => 'line1', 'nullable' => false, 'autocomplete' => 'address-line1',
            'label' => KText::_('COMMERCE2_ADDRESS_LABEL_LINE1'),
            'type' => 'string',
            'required' => 0,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'addresses',
            'canSortBy' => true,
            'positionList' => 15,
            'positionForm' => 50000,
            'apiTitle' => 'Address line 1',
            'apiDescription' => 'Street and number.',
        ];

        $propDefs['line2'] = [
            'name' => 'line2', 'nullable' => false, 'autocomplete' => 'address-line2',
            'label' => KText::_('COMMERCE2_ADDRESS_LABEL_LINE2'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 50100,
            'apiTitle' => 'Address line 2',
            'apiDescription' => 'Additional address line.',
        ];

        $propDefs['postal_code'] = [
            'name' => 'postal_code', 'nullable' => false, 'autocomplete' => 'postal-code',
            'label' => KText::_('ZIP Code'),
            'type' => 'string',
            'required' => 0,
            'positionList' => 16,
            'positionForm' => 50200,
            'apiTitle' => 'Postal code',
            'apiDescription' => 'Postal or ZIP code.',
        ];

        $propDefs['city'] = [
            'name' => 'city', 'nullable' => false, 'autocomplete' => 'address-level2',
            'label' => KText::_('City'),
            'type' => 'string',
            'required' => 0,
            'positionList' => 17,
            'positionForm' => 50300,
            'apiTitle' => 'City',
            'apiDescription' => 'City or town name.',
        ];

        $propDefs['country_code'] = [
            'name' => 'country_code', 'nullable' => false, 'autocomplete' => 'country', 'dataType' => 'char(2)',
            'label' => KText::_('Country'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_ADDRESS_COUNTRY_CODE'),
            'type' => 'string',
            'required' => 0,
            'addSearchBox' => true,
            'positionList' => 40,
            'positionForm' => 50400,
        ];

        $propDefs['subdivision_code'] = [
            'name' => 'subdivision_code', 'nullable' => false, 'autocomplete' => 'address-level1',
            'label' => KText::_('COMMERCE2_ADDRESS_LABEL_SUBDIVISION'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_ADDRESS_SUBDIVISION'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 50500,
        ];

        $propDefs['phone'] = [
            'name' => 'phone', 'nullable' => false, 'autocomplete' => 'tel',
            'label' => KText::_('Phone'),
            'type' => 'phone', 'countryField' => 'country_code', 'countryFinder' => ['ConfigboxModelAddress', 'findPhoneCountry'],
            'required' => 0,
            'positionForm' => 60000,
            'apiTitle' => 'Phone',
            'apiDescription' => 'Contact number for this delivery.',
        ];

        $propDefs['email'] = [
            'name' => 'email', 'nullable' => false, 'autocomplete' => 'email',
            'label' => KText::_('Email'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 60100,
            'apiTitle' => 'Email',
            'apiDescription' => 'Contact address for this delivery.',
        ];

        $propDefs['tax_id'] = [
            'name' => 'tax_id', 'nullable' => false,
            'label' => KText::_('COMMERCE2_LABEL_TAX_ID'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_ADDRESS_TAX_ID'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 70000,
        ];

        $propDefs['tax_id_type'] = [
            'name' => 'tax_id_type', 'nullable' => false,
            'label' => KText::_('COMMERCE2_LABEL_TAX_ID_TYPE'),
            'type' => 'dropdown',
            'choices' => ConfigboxCommerceEnums::taxIdType(),
            'defaultlabel' => KText::_('COMMERCE2_SELECT_TAX_ID_TYPE'),
            'required' => 0,
            'positionForm' => 70100,
            'apiTitle' => 'Tax ID type',
            'apiDescription' => 'Which scheme `tax_id` belongs to.',
        ];

        // Timestamps: invisible properties so store()'s base-data loop persists them (filled in prepareForStorage).
        $propDefs['created_at'] = [
            'name' => 'created_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
            'positionForm' => 900000,
            'label' => KText::_('COMMERCE2_LABEL_CREATED_AT', 'Created'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_CREATED_AT', 'When this record was first written. Set once, on insert, and maintained automatically - never send it.'),
        ];
        $propDefs['updated_at'] = [
            'name' => 'updated_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
            'positionForm' => 900100,
            'label' => KText::_('COMMERCE2_LABEL_UPDATED_AT', 'Last changed'),
            'tooltip' => KText::_('COMMERCE2_TOOLTIP_UPDATED_AT', 'When this record was last written. Maintained automatically - never send it.'),
        ];

        // tax_id_validation_* : the VIES check of tax_id, written by ConfigboxVatIdValidation::refreshAddress() after every
        // store(), not user-editable.
        // custom_fields : engine-owned JSON, no property.

        return $propDefs;
    }

    /**
     * The fields a store has added to the address (model_property_customization/address.php), without the stock ones
     * it only changed.
     *
     * @return KenedoProperty[] Keys are the fields' names
     */
    public function getStoreProperties()
    {

        $names = array_diff_key($this->getCustomPropertyDefinitions(), $this->getPropertyDefinitions());

        return array_filter($names ? array_intersect_key($this->getProperties(), $names) : [], function ($property) {
            return $property->getStorageKind() !== 'layout';
        });
    }

    /**
     * Those of the store's own fields that an address form of the storefront has. The definition says so with the key
     * addressForms: a list of forms (checkout: a new address in the Commerce checkout; customer_area: the customer
     * area's address form; partner_area: the address of a sales partner's customer), true for all three. Without the
     * key, or with false, the field is the staff's: in the back office's address form only.
     *
     * @param string $form checkout | customer_area | partner_area
     * @return KenedoProperty[] Keys are the fields' names, ordered by positionForm
     */
    public function getStorePropertiesForForm($form)
    {

        return array_filter($this->getStoreProperties(), function ($property) use ($form) {
            $forms = $property->getPropertyDefinition('addressForms');
            return ($forms === true || in_array($form, (array) $forms, true));
        });
    }

    /**
     * @param stdClass $data
     * @return bool
     */
    public function prepareForStorage($data)
    {

        // Normalise ISO codes to upper case (Stripe/validators expect 'DE', 'US-CA').
        if (!empty($data->country_code)) {
            $data->country_code = strtoupper(trim((string) $data->country_code));
        }
        if (!empty($data->subdivision_code)) {
            $data->subdivision_code = strtoupper(trim((string) $data->subdivision_code));
        }

        // An EU VAT ID typed without its country code gets the address's (Greece: EL) - the tax rules need the prefix
        if (isset($data->tax_id) && trim((string) $data->tax_id) !== '' && !empty($data->country_code)) {
            $data->tax_id = ConfigboxVatIdValidation::completeWithCountry($data->tax_id, $data->country_code);
        }

        ConfigboxCommerceHelper::stampTimestamps($data);

        return parent::prepareForStorage($data);
    }

    /**
     * An address that gets another city, state or country loses the county and city that were chosen for the old place -
     * they would give it that place's tax rate. An address form sets the new ones after storing
     * (ConfigboxStorefrontCommerceHelper::saveAddressForParty()).
     *
     * @param stdClass $data
     * @return bool
     */
    public function store($data)
    {

        $stateId = $this->getStateAfterMove($data);
        $result = parent::store($data);

        if ($result && $stateId !== null) {
            ConfigboxStorefrontCommerceHelper::setAddressRegion((int) $data->id, $stateId, 0);
        }

        // The VAT ID's VIES check, onto the address (a young enough stored answer is used again)
        if ($result && !empty($data->id)) {
            try {
                ConfigboxVatIdValidation::refreshAddress((int) $data->id);
            } catch (Exception $e) {
                KLog::log('VAT ID check of address '.(int) $data->id.' failed: '.$e->getMessage(), 'error');
            }
        }

        return $result;
    }

    /**
     * @param stdClass $data
     * @return int|null the state chosen from the store's list that still holds (0: none does), null where the address
     *                  stays in its place or remembers none
     */
    protected function getStateAfterMove($data)
    {

        if (empty($data->id)) {
            return null;
        }

        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery('SELECT `city`, `country_code`, `subdivision_code`, `custom_fields` FROM `#__cbx_address` WHERE `id` = :id', ['id' => (int) $data->id]);
        $stored = $db->loadObject();
        $region = $stored ? ConfigboxAddressPlace::getRegion($stored->custom_fields) : [];

        if (!$region) {
            return null;
        }

        $changes = function ($key) use ($data, $stored) {
            return property_exists($data, $key) && mb_strtolower(trim((string) $data->$key)) !== mb_strtolower(trim((string) $stored->$key));
        };

        if ($changes('country_code') || $changes('subdivision_code')) {
            return 0;
        }

        return $changes('city') ? (int) ($region['state_id'] ?? 0) : null;
    }

    /**
     * The addresses belonging to a party — the storefront address book. Ownership-scoped by design; the
     * storefront must never list addresses across parties.
     *
     * @param int $partyId
     * @return stdClass[]
     */
    public function getAddressesForParty($partyId)
    {

        $partyId = (int) $partyId;
        if ($partyId === 0) {
            return [];
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT * FROM `#__cbx_address` WHERE `party_id` = '.$partyId.' ORDER BY `label`, `id`');
        $rows = $db->loadObjectList();

        return $rows ? $rows : [];
    }

    /**
     * Authorization guard: whether an address id belongs to a given party - who may change or remove it.
     * Whether a person may order or ask for a quote with it is mayUseAddress().
     *
     * @param int $addressId
     * @param int $partyId
     * @return bool
     */
    public function addressBelongsToParty($addressId, $partyId)
    {

        $addressId = (int) $addressId;
        $partyId = (int) $partyId;
        if ($addressId === 0 || $partyId === 0) {
            return false;
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT COUNT(*) FROM `#__cbx_address` WHERE `id` = '.$addressId.' AND `party_id` = '.$partyId);

        return ((int) $db->loadResult()) > 0;
    }

    /**
     * The addresses a person may order or ask for a quote with: their own first, then their company's. The
     * one list behind the address choices of the cart exit and the checkout, the default addresses
     * (Commerce2FreezeService::defaultAddressIds()), the customer area's company addresses and
     * cbx_shop_list_addresses - and behind the server's check of a chosen address (mayUseAddress()).
     *
     * Using is not changing: a company's address is changed in the company's account, never by this way
     * (addressBelongsToParty() is the rule for that).
     *
     * The event `onConfigboxGetUsableAddresses` (&$addresses, $partyId) lets a store add or withhold some.
     *
     * @param int $partyId the person
     * @return stdClass[] address rows, each with is_company_address (0/1) and its owner's
     *                  default_billing_address_id and default_shipping_address_id
     */
    public function getUsableAddresses($partyId)
    {

        $partyId = (int) $partyId;
        if ($partyId === 0) {
            return [];
        }

        $addresses = [];
        $db = KenedoPlatform::getDb();

        foreach (array_merge([$partyId], $this->getCompanyIdsToUseAddressesOf($partyId)) as $ownerId) {
            $db->setPreparedQuery('SELECT a.*, p.`default_billing_address_id`, p.`default_shipping_address_id`
				FROM `#__cbx_address` AS a
				JOIN `#__cbx_party` AS p ON p.`id` = a.`party_id`
				WHERE a.`party_id` = :owner
				ORDER BY a.`label`, a.`id`', ['owner' => $ownerId]);
            foreach ($db->loadObjectList() ?: [] as $address) {
                $address->is_company_address = ($ownerId === $partyId) ? 0 : 1;
                $addresses[] = $address;
            }
        }

        // An observer may take some out
        KenedoObserver::triggerEvent('onConfigboxGetUsableAddresses', [&$addresses, $partyId]);

        return $this->asList($addresses);
    }

    /**
     * @param array<array-key, stdClass> $addresses With gaps, where an observer took one out
     * @return list<stdClass>
     */
    protected function asList(array $addresses): array
    {
        return array_values($addresses);
    }

    /**
     * Whether a person may order or ask for a quote with an address: one of getUsableAddresses(). The check
     * of an address id that came with a request.
     *
     * @param int $addressId
     * @param int $partyId the person
     * @return bool
     */
    public function mayUseAddress($addressId, $partyId)
    {

        foreach ($addressId ? $this->getUsableAddresses($partyId) : [] as $address) {
            if ((int) $address->id === (int) $addressId) {
                return true;
            }
        }

        return false;
    }

    /**
     * The companies whose addresses a person may use: those the person works at, as a member who is not
     * suspended, of a company the store approved.
     *
     * @param int $partyId
     * @return int[] party ids, the main company first
     */
    protected function getCompanyIdsToUseAddressesOf($partyId)
    {

        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery("SELECT r.`to_party_id`
			FROM `#__cbx_party_relationship` AS r
			JOIN `#__cbx_company` AS c ON c.`party_id` = r.`to_party_id` AND c.`status` = 'approved'
			WHERE r.`from_party_id` = :party AND r.`relation` = 'works_at' AND r.`suspended_at` IS NULL
			AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
			ORDER BY r.`is_primary` DESC, r.`id`", ['party' => (int) $partyId]);

        return array_values(array_unique(array_map('intval', $db->loadResultList() ?: [])));
    }

    /**
     * The country of a phone number where its own address says none (property type `phone`, `countryFinder`).
     *
     * @param stdClass $record
     * @return string ISO code, '' when none is known
     */
    public static function findPhoneCountry($record)
    {
        return empty($record->party_id) ? '' : ConfigboxPhoneHelper::getPartyCountryCode($record->party_id);
    }

}
