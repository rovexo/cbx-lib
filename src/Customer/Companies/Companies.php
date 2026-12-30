<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Companies;

use KenedoObject;
use Rovexo\CbxCore\Customer\Parties\Parties;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The companies people buy for and sell for.
 *
 * Whoever signs in is a person; the store deals with their company. A company is one row of `#__cbx_company`
 * (plus the organization party that stands for it on documents), and its people are the person parties that
 * work at that party. A person belongs to one company.
 *
 * The company of a person is remembered for the request. Whoever changes who belongs where, or a company's
 * record, with a plain statement calls CompanyMemory::forget().
 */
class Companies
{
    /** @var array<int, KenedoObject|null> Party id of a person => the company's record; null for a person without one */
    protected array $ofPeople = [];

    public function __construct(protected Database $database, protected Parties $parties)
    {
    }

    /**
     * @return KenedoObject|null The row of #__cbx_company, by column; null for a company that is not there
     */
    #[LegacyName('ConfigboxCommerce2Company::getCompany')]
    public function get(int $companyId): ?KenedoObject
    {
        $row = $this->database->getRow('SELECT * FROM `#__cbx_company` WHERE `id` = :id', ['id' => $companyId]);

        return ($row !== null) ? new KenedoObject($row) : null;
    }

    /**
     * The company a person belongs to - of either type, whatever its status.
     *
     * @param int $personPartyId The party of the person
     * @return KenedoObject|null The row of #__cbx_company; the same object for everybody who asks in this request
     */
    #[LegacyName('ConfigboxCommerce2Company::getCompanyForParty')]
    public function getOfPerson(int $personPartyId): ?KenedoObject
    {
        if ($personPartyId === 0) {
            return null;
        }

        if (!\array_key_exists($personPartyId, $this->ofPeople)) {
            $row = $this->database->getRow(
                "SELECT c.*
                FROM `#__cbx_party_relationship` AS r
                JOIN `#__cbx_company` AS c ON c.`party_id` = r.`to_party_id`
                WHERE r.`from_party_id` = :person AND r.`relation` = 'works_at'
                    AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
                ORDER BY r.`is_primary` DESC, r.`id`
                LIMIT 1",
                ['person' => $personPartyId]
            );

            $this->ofPeople[$personPartyId] = ($row !== null) ? new KenedoObject($row) : null;
        }

        return $this->ofPeople[$personPartyId];
    }

    /**
     * The company behind a customer record. No party is made for a customer who has none yet.
     *
     * @param int $customerId The id of the customer record (#__cbx_users)
     */
    #[LegacyName('ConfigboxCommerce2Company::getCompanyForCbUser')]
    public function getOfCustomer(int $customerId): ?KenedoObject
    {
        $partyId = $this->parties->getIdOfCustomer($customerId, false);

        return $partyId ? $this->getOfPerson($partyId) : null;
    }

    /**
     * Makes the next question read the tables again. CompanyMemory::forget() calls this, and forgets what
     * follows from a company elsewhere as well: call that one.
     */
    public function forget(): void
    {
        $this->ofPeople = [];
    }
}
