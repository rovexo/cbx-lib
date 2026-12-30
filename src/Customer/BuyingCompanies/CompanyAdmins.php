<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\BuyingCompanies;

use KenedoObject;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The administrators of a buying company: the only ones who change who belongs to it.
 *
 * Only an ACTIVE administrator counts - one who is not suspended and whose membership has not ended. A
 * suspended one cannot sign in, so cannot look after the account: they change nothing, and they are not
 * counted when the company has to keep an administrator.
 */
class CompanyAdmins
{
    public function __construct(protected Database $database, protected Memberships $memberships)
    {
    }

    /**
     * The membership of somebody who is about to change who belongs to their company.
     *
     * @return KenedoObject The actor's membership (Memberships::getOf())
     * @throws KenedoValidationException When the actor is no member of a buying company, is not its
     *                                   administrator, or is suspended
     */
    public function need(int $actorPartyId): KenedoObject
    {
        $membership = $this->memberships->getOf($actorPartyId);
        $values = Row::of($membership);

        if ($membership === null || $values === null || $values->raw('role') !== MemberRoles::ADMIN || !empty($values->raw('suspended_at'))) {
            throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_ADMIN_ONLY', 'Only an administrator of the company account can change who belongs to it.'));
        }

        return $membership;
    }

    /**
     * @param int $companyPartyId The company's organization party
     * @return int How many active administrators the company has
     */
    public function countActive(int $companyPartyId): int
    {
        return (int) $this->database->getValue(
            "SELECT COUNT(*) FROM `#__cbx_party_relationship` WHERE `to_party_id` = :company AND `relation` = 'works_at' AND `role` = 'admin'
            AND `suspended_at` IS NULL AND (`valid_to` IS NULL OR `valid_to` > UTC_TIMESTAMP())",
            ['company' => $companyPartyId]
        );
    }

    /**
     * @return bool Whether this member is the company's only active administrator: the one the company cannot
     *              lose
     */
    public function isLastActive(Row $member): bool
    {
        return $member->raw('role') === MemberRoles::ADMIN && empty($member->raw('suspended_at')) && $this->countActive($member->int('to_party_id')) < 2;
    }

    /**
     * An active administrator of the company other than this person - the one who has been it longest.
     *
     * @param int $companyPartyId The company's organization party
     * @return int The administrator's party; 0 when there is no other
     */
    public function findOther(int $companyPartyId, int $exceptPartyId): int
    {
        return (int) $this->database->getValue(
            "SELECT `from_party_id` FROM `#__cbx_party_relationship`
            WHERE `to_party_id` = :company AND `relation` = 'works_at' AND `role` = 'admin' AND `suspended_at` IS NULL
            AND (`valid_to` IS NULL OR `valid_to` > UTC_TIMESTAMP()) AND `from_party_id` != :except
            ORDER BY `id` LIMIT 1",
            ['company' => $companyPartyId, 'except' => $exceptPartyId]
        );
    }
}
