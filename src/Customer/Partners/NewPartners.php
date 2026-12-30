<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use ConfigboxCompanyFromRequest;
use KenedoNotFoundException;
use KenedoObject;
use KenedoTimeHelper;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Customer\Companies\CompanyCustomerGroups;
use Rovexo\CbxCore\Customer\Companies\CompanyParties;
use Rovexo\CbxCore\Customer\Companies\CompanyTypes;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;

/**
 * Makes a sales partner out of what a person said about their company when asking for an account - for a
 * request from a company the store does not keep yet.
 *
 * The store then approves the person for it and completes the record: what it holds from here on is the
 * store's data, not the applicant's. The webhooks are told (company.created, with the request's id).
 */
class NewPartners
{
    public const TABLE = '#__cbx_company';

    public function __construct(
        protected Database $database,
        protected PartnerEmployees $employees,
        protected Partners $partners,
        protected CompanyParties $parties,
        protected CompanyCustomerGroups $customerGroups,
        protected PartnerManagers $managers,
        protected PartnerMemory $memory,
        protected WebhookEmitter $webhooks
    ) {
    }

    /**
     * @param int $employeeId The request (#__cbx_company_user)
     * @param string $companyName The name the store wants the company to have; '' for the name as the person typed it
     * @param int $managerId The regional sales manager; 0 for nobody yet
     * @return KenedoObject|null The company, as Partners::get() gives it
     * @throws KenedoValidationException|KenedoNotFoundException
     */
    #[LegacyName('ConfigboxCommerce2Partner::createPartnerForEmployee')]
    public function createFromRequest(int $employeeId, string $companyName = '', int $managerId = 0): ?KenedoObject
    {
        $employee = $this->employees->get($employeeId);

        if ($employee === null) {
            throw new KenedoNotFoundException('There is no sales partner account request with ID ' . $employeeId . '.');
        }

        $request = new Row(get_object_vars($employee));
        $companyName = (trim($companyName) !== '') ? trim($companyName) : trim($request->string('company_name'));

        if ($companyName === '') {
            $label = KText::_('COMMERCE2_PARTNER_FIELD_COMPANY', 'Company name');
            $message = sprintf(KText::_('COMMERCE2_PARTNER_FIELD_MISSING', 'Please fill in: %s.'), $label);

            throw new KenedoValidationException($message, [['field' => 'company_name', 'label' => $label, 'message' => $message]]);
        }

        $now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
        $partner = (object) $this->getRequestValues($employee);

        $partner->id = null;
        $partner->company_type = CompanyTypes::SALES_PARTNER;
        $partner->company_name = mb_substr($companyName, 0, 255);
        $partner->party_id = $this->parties->create($partner);
        $partner->status = Partners::STATUS_APPROVED;
        $partner->pricing_mode = 'inherit';
        $partner->may_place_orders = 1;
        $partner->customer_disclosure = 'inherit';
        // A sales partner has a customer group. The one the applicant's own account is in - so nobody's prices
        // change by being approved - else the store's default group. The store changes it on the company's record.
        $partner->customer_group_id = $this->customerGroups->getDefaultOfPartner([$request->int('party_id')]);
        $partner->applied_at = $now;
        $partner->created_at = $now;
        $partner->updated_at = $now;

        $companyId = $this->store($partner);

        if ($managerId !== 0) {
            $this->managers->assign($companyId, $managerId);
        }

        $this->memory->forget();

        $this->emitCreated($companyId, $request->int('id'));

        return $this->partners->get($companyId);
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
            'INSERT INTO `' . static::TABLE . '` (' . implode(', ', $names) . ') VALUES (' . implode(', ', array_fill(0, \count($values), '?')) . ')',
            $values
        );

        return $company->id;
    }

    /**
     * @param object $employee The request as PartnerEmployees gives it
     * @return array<array-key, mixed> Company column => value from what the person said; what they left empty is
     *                                 not in it
     */
    protected function getRequestValues(object $employee): array
    {
        return (array) ConfigboxCompanyFromRequest::getRequestValues(ApprovalTypes::SALES_PARTNER, $employee);
    }

    /**
     * Tells the webhooks that there is a new company (company.created), and which request it came from.
     */
    protected function emitCreated(int $companyId, int $employeeId): void
    {
        $this->webhooks->emit(WebhookEvents::COMPANY_CREATED, $companyId, [], ['accountRequestId' => $employeeId], 'created');
    }
}
