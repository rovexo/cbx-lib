<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\BuyingCompanies;

use KenedoTimeHelper;
use KenedoValidationException;
use KLog;
use KText;
use Rovexo\CbxCore\Agents\Access\AgentAccessMemory;
use Rovexo\CbxCore\Customer\Companies\Companies;
use Rovexo\CbxCore\Customer\Companies\CompanyUsers;
use Rovexo\CbxCore\Customer\Parties\Parties;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * Takes a member out of a buying company - their quotes and orders STAY WITH THE COMPANY.
 *
 * The documents of a member carry the member as author and (for what they bought themselves) as customer; the
 * company sees them only through the membership. Deleting the membership alone would make every one of them
 * vanish from the company's lists - approvals that wait and running orders included - while the leaver kept
 * seeing them. So in one transaction:
 *
 *   - the member's quotes and orders go to an administrator: author, and customer where it was the member
 *     (not a sales partner's documents for them). `handed_over_from_party_id` / `handed_over_at` keep who
 *     made them; `created_by_party_id` stays, so what was ordered in a month is still counted as it was;
 *   - the company's systems (machine access) the member had set up get the administrator as owner;
 *   - the membership is deleted.
 *
 * Then the member's access to the shop through machines ends (MachineAccessEnd). Their shop login itself stays
 * theirs: they registered it, the company did not.
 *
 * The store's observers and webhooks are told (member.removed, with the member as they were).
 */
class MemberRemoval
{
    public function __construct(
        protected Database $database,
        protected SchemaReader $schema,
        protected Memberships $memberships,
        protected CompanyAdmins $admins,
        protected MemberHandover $handover,
        protected MachineAccessEnd $machineAccess,
        protected MemberEvents $events,
        protected AgentAccessMemory $agentMemory,
        protected Companies $companies,
        protected CompanyUsers $companyUsers,
        protected Parties $parties
    ) {
    }

    /**
     * An administrator takes a colleague out of their company and gets their quotes and orders.
     *
     * @param int $actorPartyId Who does this: has to be an active administrator of the company
     * @return array{quotes: int, orders: int} How many quotes and orders went to the administrator
     * @throws KenedoValidationException When the actor is no active administrator, when the person is no
     *                                   member of the actor's company, when it is the actor themselves, and
     *                                   when the person is the company's only active administrator
     */
    #[LegacyName('ConfigboxCommerce2Mandate::removeMember')]
    public function remove(int $actorPartyId, int $memberPartyId): array
    {
        $company = Row::of($this->admins->need($actorPartyId)) ?? new Row([]);
        $member = Row::of($this->memberships->getOf($memberPartyId));

        if ($member === null || $member->int('to_party_id') !== $company->int('to_party_id')) {
            throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NOT_A_MEMBER', 'That person does not belong to your company account.'));
        }

        if ($memberPartyId === $actorPartyId) {
            throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NOT_YOURSELF', 'You cannot do this to your own account.'));
        }

        if ($this->admins->isLastActive($member)) {
            throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_LAST_ADMIN', 'A company account needs at least one administrator.'));
        }

        return $this->handOverAndRemove($member, $actorPartyId, $actorPartyId);
    }

    /**
     * The back office takes a buying company's member out (the list of employees): the same hand-over as
     * remove(), to an active administrator of the company - never into nowhere.
     *
     * @param int $companyId The company's record (`#__cbx_company`)
     * @param int $staffUserId The back-office user, for the log
     * @return array{quotes: int, orders: int}|null How many quotes and orders went to the administrator; null
     *                                              when the person is no member of that company with a role
     *                                              (a sales partner's employee, say): nothing happens
     * @throws KenedoValidationException When the company has no other active administrator to take over
     */
    #[LegacyName('ConfigboxCommerce2Mandate::removeMemberByStaff')]
    public function removeByStaff(int $companyId, int $memberPartyId, int $staffUserId): ?array
    {
        $company = Row::of($this->companies->get($companyId));
        $member = Row::of($this->memberships->getOf($memberPartyId));

        if ($company === null || $member === null || $member->int('to_party_id') !== $company->int('party_id')) {
            return null;
        }

        $receiverPartyId = $this->admins->findOther($company->int('party_id'), $memberPartyId);

        if ($receiverPartyId === 0) {
            throw new KenedoValidationException(\sprintf(KText::_('COMMERCE2_COMPANY_REMOVE_NO_ADMIN', 'This person cannot be removed: %s has no other active administrator to take over their quotes and orders. Make somebody else administrator first.'), $company->string('company_name')));
        }

        $counts = $this->handOverAndRemove($member, $receiverPartyId, 0);

        KLog::log('Back-office user ' . $staffUserId . ' removed party ' . $memberPartyId . ' from company ' . $company->int('id') . ' ("' . $company->string('company_name') . '"); their quotes and orders went to party ' . $receiverPartyId . '.', 'info');

        return $counts;
    }

    /**
     * The hand-over itself (see the class).
     *
     * @param Row $member The membership of the person who leaves
     * @param int $receiverPartyId The administrator who takes their quotes and orders
     * @param int $actorPartyId Who does it, for the event; 0: the store
     * @return array{quotes: int, orders: int}
     */
    protected function handOverAndRemove(Row $member, int $receiverPartyId, int $actorPartyId): array
    {
        $memberPartyId = $member->int('from_party_id');
        $companyPartyId = $member->int('to_party_id');
        $relationshipId = $member->int('id');

        $before = $this->events->getPicture($relationshipId);
        $counts = $this->handover->getCounts($memberPartyId);

        $now = $this->getNow();
        $receiverCustomerIds = $this->parties->getCustomerIds($receiverPartyId);
        $memberCustomerIds = $this->parties->getCustomerIds($memberPartyId);

        $this->database->transaction(function () use ($memberPartyId, $companyPartyId, $relationshipId, $receiverPartyId, $receiverCustomerIds, $memberCustomerIds, $now): void {
            foreach (['#__cbx_quote', '#__cbx_order'] as $table) {
                // Who made it - written once, so a document handed over twice still names its maker
                $this->database->run(
                    'UPDATE `' . $table . '` SET `handed_over_from_party_id` = :member, `handed_over_at` = :now
                    WHERE `handed_over_from_party_id` IS NULL AND ' . MemberHandover::MOVES,
                    ['member' => $memberPartyId, 'now' => $now, 'author' => $memberPartyId, 'customer' => $memberPartyId]
                );

                $this->database->run(
                    'UPDATE `' . $table . '` SET `customer_party_id` = :admin WHERE `customer_party_id` = :member AND `sales_partner_id` IS NULL',
                    ['admin' => $receiverPartyId, 'member' => $memberPartyId]
                );

                $this->database->run(
                    'UPDATE `' . $table . '` SET `author_party_id` = :admin WHERE `author_party_id` = :member',
                    ['admin' => $receiverPartyId, 'member' => $memberPartyId]
                );
            }

            // The company's systems they had set up are the company's: the administrator looks after them now
            if ($memberCustomerIds !== [] && $receiverCustomerIds !== [] && $this->schema->hasTable('#__cbx_machine_access')) {
                $this->database->run(
                    "UPDATE `#__cbx_machine_access` SET `owner_cb_user_id` = :adminUser, `owner_party_id` = :admin, `updated_at` = :now
                    WHERE `company_party_id` = :company AND `kind` != 'personal' AND `owner_cb_user_id` IN (:members)",
                    ['adminUser' => $receiverCustomerIds[0], 'admin' => $receiverPartyId, 'now' => $now, 'company' => $companyPartyId, 'members' => $memberCustomerIds]
                );
            }

            $this->database->run('DELETE FROM `#__cbx_party_relationship` WHERE `id` = :id', ['id' => $relationshipId]);
        });

        $this->companyUsers->unmark($memberPartyId, $companyPartyId);

        $this->memberships->forget();
        $this->agentMemory->forget();

        $this->machineAccess->endAccessOf($memberCustomerIds);

        KLog::log('Party ' . $memberPartyId . ' left company party ' . $companyPartyId . ': ' . $counts['quotes'] . ' quote(s) and ' . $counts['orders'] . ' order(s) went to administrator party ' . $receiverPartyId . '; the person\'s API keys and agent connections were revoked.', 'info');

        $this->events->tellRemoved($relationshipId, $before, $actorPartyId);

        return $counts;
    }

    /**
     * @return string The time of the request, as the tables store it
     */
    protected function getNow(): string
    {
        return (string) KenedoTimeHelper::getFormattedOnly('now', 'datetime');
    }
}
