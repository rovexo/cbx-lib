<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Companies;

use KenedoObject;
use KenedoTimeHelper;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Customer\Parties\Parties;
use Rovexo\CbxCore\Customer\Partners\PartnerPeople;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * Creates companies: the organization party and the company record, and - from a customer record - the first
 * person in it.
 */
class NewCompanies
{
    public const TABLE = '#__cbx_company';

    public function __construct(
        protected Database $database,
        protected SchemaReader $schema,
        protected CompanyTypes $types,
        protected Companies $companies,
        protected CompanyCountries $countries,
        protected CompanyCustomerGroups $customerGroups,
        protected CompanyProfiles $profiles,
        protected Parties $parties,
        protected CompanyMemory $memory,
        protected CompanyParties $companyParties,
        protected PartnerPeople $people,
        protected WebhookEmitter $webhooks
    ) {
    }

    /**
     * Creates a company: approved, with the store's prices, allowed to place orders. Tells the webhooks
     * (company.created).
     *
     * @param string $type sales_partner or direct_customer (CompanyTypes)
     * @param object $profile Company columns by name; company_name is needed. What is no column of the companies'
     *                        table, NULL and an empty text are left out. With party_id the company stands on a
     *                        party that is there already; without, an organization party is made for it.
     * @return KenedoObject The row of #__cbx_company
     * @throws KenedoValidationException For a type the store does not have, and for a company without a name
     */
    #[LegacyName('ConfigboxCommerce2Company::create')]
    public function create(string $type, object $profile): KenedoObject
    {
        if (!$this->types->has($type)) {
            throw new KenedoValidationException('"' . $type . '" is not a company type. Use one of: ' . implode(', ', array_keys($this->types->getLabels())) . '.');
        }

        $name = self::toText($profile->company_name ?? null);

        if ($name === '') {
            throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NAME_NEEDED', 'Please enter the company\'s name.'));
        }

        $now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
        $columns = $this->schema->getColumnNames(self::TABLE);

        $company = new \stdClass();

        foreach ((array) $profile as $column => $value) {
            if (isset($columns[$column]) && $value !== null && $value !== '') {
                $company->{$column} = $value;
            }
        }

        if (!empty($company->country_code) && isset($columns['country_id'])) {
            $company->country_id = $this->countries->getIdOfCode(self::toText($company->country_code));
        }

        $company->id = null;
        $company->company_type = $type;
        $company->company_name = mb_substr($name, 0, 255);
        $company->party_id = !empty($profile->party_id) ? self::toInt($profile->party_id) : $this->createOrganizationParty($company);
        $company->status = 'approved';
        $company->pricing_mode = 'inherit';
        $company->may_place_orders = 1;
        $company->customer_disclosure = 'inherit';

        // A sales partner has a customer group; one that comes without gets the store's default
        if ($type === CompanyTypes::SALES_PARTNER && empty($company->customer_group_id)) {
            $company->customer_group_id = $this->customerGroups->getDefaultOfPartner();
        }

        $company->applied_at = $now;
        $company->created_at = $now;
        $company->updated_at = $now;

        $companyId = $this->store($company);

        $this->memory->forget();
        $this->announce($companyId);

        return $this->companies->get($companyId) ?? throw new \RuntimeException('The company that was stored as ' . $companyId . ' is not there.');
    }

    /**
     * Makes a company from what a customer record says about it, and puts the customer's person in it: the one
     * step behind the back office's "Create company" button. Both or nothing.
     *
     * @param int $customerId The id of the customer record (#__cbx_users)
     * @param string $type sales_partner or direct_customer
     * @return KenedoObject The row of #__cbx_company, as it was stored
     * @throws KenedoValidationException For a customer without a website account, one who belongs to a company
     *                                   already, and what create() refuses
     */
    #[LegacyName('ConfigboxCommerce2Company::createForCbUser')]
    public function createForCustomer(int $customerId, string $type = CompanyTypes::DIRECT_CUSTOMER): KenedoObject
    {
        $profile = $this->profiles->getOfCustomer($customerId);

        if ($profile === null || $profile->platform_user_id === 0 || $profile->is_temporary === 1) {
            throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NEEDS_ACCOUNT', 'Only a customer with a shop account can belong to a company. This one has not registered.'));
        }

        // Somebody who has no party yet gets one here
        $personPartyId = (int) $this->parties->getIdOfCustomer($customerId);
        $existing = $this->companies->getOfPerson($personPartyId);

        if ($existing !== null) {
            throw new KenedoValidationException(sprintf(KText::_('COMMERCE2_COMPANY_HAS_ONE', 'This customer belongs to %s already.'), self::toText($existing->company_name ?? null, false)));
        }

        unset($profile->platform_user_id, $profile->is_temporary);

        $company = $this->database->transaction(function () use ($type, $profile, $personPartyId): KenedoObject {
            $company = $this->create($type, $profile);
            $this->addPerson(self::toInt($company->id ?? 0), $personPartyId);

            return $company;
        });

        $this->memory->forget();

        return $company;
    }

    /**
     * Writes the record into the companies' table. Every value goes in as the text it makes (TRUE as '1', FALSE
     * as ''), nothing as NULL; what is no single value (a list) is left out, as is the id.
     *
     * @return int The id the database gave the company
     */
    protected function store(\stdClass $company): int
    {
        $names = [];
        $values = [];

        foreach (get_object_vars($company) as $column => $value) {
            if ($column === 'id' || (!\is_scalar($value) && $value !== null)) {
                continue;
            }

            $names[] = $this->database->quoteName($column);
            $values[] = ($value === null) ? null : (string) $value;
        }

        $company->id = $this->database->insert(
            'INSERT INTO `' . self::TABLE . '` (' . implode(', ', $names) . ') VALUES (' . implode(', ', array_fill(0, \count($values), '?')) . ')',
            $values
        );

        return $company->id;
    }

    /**
     * @param \stdClass $company The company as far as it is known: name, address, contact
     * @return int The id of the organization party that stands for the company on documents
     */
    protected function createOrganizationParty(\stdClass $company): int
    {
        return $this->companyParties->create($company);
    }

    /**
     * Makes a person one of the company's people (the works_at relationship and the user record).
     */
    protected function addPerson(int $companyId, int $personPartyId): void
    {
        $this->people->add($companyId, $personPartyId);
    }

    /**
     * Tells the webhooks that there is a new company.
     */
    protected function announce(int $companyId): void
    {
        $this->webhooks->emit(WebhookEvents::COMPANY_CREATED, $companyId, [], [], 'created');
    }

    /**
     * @return string A text and a number as text; '' for what is none. Without the spaces around it, unless told not to
     */
    protected static function toText(mixed $value, bool $trim = true): string
    {
        $text = \is_scalar($value) ? (string) $value : '';

        return $trim ? trim($text) : $text;
    }

    protected static function toInt(mixed $value): int
    {
        return \is_scalar($value) ? (int) $value : 0;
    }
}
