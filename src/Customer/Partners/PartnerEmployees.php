<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use KenedoObject;
use KenedoTimeHelper;
use Rovexo\CbxCore\Customer\Companies\CompanyTypes;
use Rovexo\CbxCore\Customer\Parties\Parties;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ScopeConditions;

/**
 * The people who ask for, and have, a sales partner account: one row of `#__cbx_company_user` per person.
 *
 * A person asks for a sales partner account and says which company they work for - that is informative, kept
 * as typed. The store approves the PERSON and says which company they belong to. The row is their request, and
 * their standing once the store decided.
 *
 * A row is the table's columns plus `display_name`, `email` (the person; the address of their customer record
 * where the party has none), `partner_name`, `partner_code` (their company, once approved) and `info` (what they
 * said about their company when asking, field name => value).
 *
 * The record of a person is remembered for the request (PartnerMemory::forget()).
 */
class PartnerEmployees
{
    /** @var array<int, KenedoObject|null> Party id of a person => their record; null for a person without one */
    protected array $ofPeople = [];

    public function __construct(
        protected Database $database,
        protected Parties $parties,
        protected Partners $partners,
        protected ScopeConditions $scopeConditions
    ) {
    }

    /**
     * The record of a person: their request, or their standing once the store decided.
     */
    #[LegacyName('ConfigboxCommerce2Partner::getEmployee')]
    public function getOfPerson(int $personPartyId): ?KenedoObject
    {
        if ($personPartyId === 0) {
            return null;
        }

        if (!\array_key_exists($personPartyId, $this->ofPeople)) {
            $this->ofPeople[$personPartyId] = $this->load('e.`party_id` = :party', ['party' => $personPartyId])[0] ?? null;
        }

        return $this->ofPeople[$personPartyId];
    }

    /**
     * A record by its id - read anew each time.
     */
    #[LegacyName('ConfigboxCommerce2Partner::getEmployeeById')]
    public function get(int $employeeId): ?KenedoObject
    {
        return $this->load('e.`id` = :id', ['id' => $employeeId])[0] ?? null;
    }

    /**
     * @return list<KenedoObject> The requests that wait for the store's decision, the oldest first. A regional
     *                            sales manager gets the requests from their partners' territories.
     */
    #[LegacyName('ConfigboxCommerce2Partner::getPendingEmployees')]
    public function getPending(): array
    {
        return $this->load("e.`status` = 'pending' AND " . $this->getRequestCondition());
    }

    /**
     * Whether a record is of a request for a company account to buy with (the customer area's) and not for a
     * sales partner account.
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::isCompanyRequest')]
    public function isCompanyRequest(object $employee): bool
    {
        return isset($employee->request_type) && $employee->request_type === CompanyTypes::DIRECT_CUSTOMER;
    }

    /**
     * Writes down that a person is an approved user of a company (whoever asked, or nobody did). The row says
     * what the person is in: a sales partner's employee, or one of a company that buys for itself. When it was
     * decided first stays.
     */
    public function markApproved(int $companyId, int $personPartyId): void
    {
        $now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
        $company = $this->partners->get($companyId);
        $isBuyer = ($company !== null && ($company->company_type ?? null) !== CompanyTypes::SALES_PARTNER);

        $this->database->run(
            "INSERT INTO `#__cbx_company_user` (`party_id`, `company_id`, `status`, `request_type`, `decided_at`, `created_at`, `updated_at`)
            VALUES (:party, :partner, 'approved', :type, :now, :now2, :now3)
            ON DUPLICATE KEY UPDATE `company_id` = VALUES(`company_id`), `status` = 'approved', `request_type` = VALUES(`request_type`),
                `decided_at` = IF(`status` = 'approved' AND `decided_at` IS NOT NULL, `decided_at`, VALUES(`decided_at`)), `updated_at` = VALUES(`updated_at`)",
            [
                'party' => $personPartyId,
                'partner' => $companyId,
                'type' => $isBuyer ? CompanyTypes::DIRECT_CUSTOMER : CompanyTypes::SALES_PARTNER,
                'now' => $now,
                'now2' => $now,
                'now3' => $now,
            ]
        );

        $this->forget();
    }

    /**
     * Makes the next question read the table again (PartnerMemory::forget() calls this).
     */
    public function forget(): void
    {
        $this->ofPeople = [];
    }

    /**
     * @param string $where A condition on the alias e
     * @param array<string, int|string> $values The condition's values
     * @return list<KenedoObject>
     */
    protected function load(string $where, array $values = []): array
    {
        $rows = $this->database->getRows(
            'SELECT e.*, p.`display_name`, p.`email`, sp.`company_name` AS `partner_name`, sp.`partner_code`
            FROM `#__cbx_company_user` AS e
            JOIN `#__cbx_party` AS p ON p.`id` = e.`party_id`
            LEFT JOIN `#__cbx_company` AS sp ON sp.`id` = e.`company_id`
            WHERE ' . $where . '
            ORDER BY e.`requested_at`, e.`id`',
            $values
        );

        $employees = [];

        foreach ($rows as $row) {
            $info = \is_string($row['company_info'] ?? null) ? json_decode($row['company_info'], true) : null;
            $row['info'] = \is_array($info) ? $info : [];

            // The party does not always carry an address; the person's customer record does
            if (trim(self::toText($row['email'] ?? null)) === '') {
                $customerIds = $this->parties->getCustomerIds(self::toInt($row['party_id'] ?? null));

                if ($customerIds !== []) {
                    $row['email'] = (string) $this->database->getValue(
                        "SELECT `billing_email` FROM `#__cbx_users` WHERE `id` IN (:ids) AND `billing_email` != '' ORDER BY `id` LIMIT 1",
                        ['ids' => $customerIds]
                    );
                }
            }

            $employees[] = new KenedoObject($row);
        }

        return $employees;
    }

    /**
     * @return string The SQL condition on the alias e that leaves a regional sales manager their own requests
     */
    protected function getRequestCondition(): string
    {
        return $this->scopeConditions->getRequestCondition('e');
    }

    protected static function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    protected static function toInt(mixed $value): int
    {
        return \is_scalar($value) ? (int) $value : 0;
    }
}
