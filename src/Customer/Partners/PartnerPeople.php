<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use ConfigboxApiRepresentation;
use ConfigboxGuestAccount;
use ConfigboxSetupGroups;
use KenedoNotFoundException;
use KenedoObject;
use KenedoTimeHelper;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Customer\BuyingCompanies\MemberRoles;
use Rovexo\CbxCore\Customer\BuyingCompanies\Memberships;
use Rovexo\CbxCore\Customer\Companies\CompanyTypes;
use Rovexo\CbxCore\Customer\Parties\Parties;
use Rovexo\CbxCore\Customer\Parties\PartyMemberships;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The people who sign in for a company - a sales partner, or a company that buys for itself.
 *
 * A person is one of a company's people by a `works_at` relationship from their party to the company's
 * (`#__cbx_party_relationship`), which is what the rest of Commerce reads, and has one record in
 * `#__cbx_company_user` (PartnerEmployees). A person belongs to one company: joining one is leaving the other.
 *
 * Tells the webhooks: member.added, member.removed.
 */
class PartnerPeople
{
    public function __construct(
        protected Database $database,
        protected Partners $partners,
        protected PartyMemberships $memberships,
        protected Parties $parties,
        protected PartnerEmployees $employees,
        protected PartnerMemory $memory,
        protected PartnerCustomers $customers,
        protected Memberships $companyMemberships,
        protected WebhookEmitter $webhooks
    ) {
    }

    /**
     * The people who sign in for a company.
     *
     * @return list<KenedoObject> party_id, display_name, email (a contact without an address of its own is
     *                            reached at the address of its customer record), shop_user_id, employee_id,
     *                            requested_at, decided_at, welcome_sent_at - by name
     */
    #[LegacyName('ConfigboxCommerce2Partner::getPeople')]
    public function getOf(int $companyId): array
    {
        $partner = Row::of($this->partners->get($companyId));

        if ($partner === null) {
            return [];
        }

        $memberIds = $this->memberships->getMemberIds($partner->int('party_id'));

        if ($memberIds === []) {
            return [];
        }

        $rows = $this->database->getRows(
            "SELECT p.`id` AS `party_id`, p.`display_name`,
                COALESCE(NULLIF(p.`email`, ''), (SELECT u.`billing_email` FROM `#__cbx_users` AS u WHERE u.`platform_user_id` = p.`platform_user_id` AND u.`is_temporary` = 0 ORDER BY u.`id` LIMIT 1)) AS `email`,
                (SELECT u.`id` FROM `#__cbx_users` AS u WHERE u.`platform_user_id` = p.`platform_user_id` AND p.`platform_user_id` > 0 AND u.`is_temporary` = 0 ORDER BY u.`id` LIMIT 1) AS `shop_user_id`,
                e.`id` AS `employee_id`, e.`requested_at`, e.`decided_at`, e.`welcome_sent_at`
            FROM `#__cbx_party` AS p
            LEFT JOIN `#__cbx_company_user` AS e ON e.`party_id` = p.`id`
            WHERE p.`id` IN (:ids) ORDER BY p.`display_name`",
            ['ids' => $memberIds]
        );

        return array_map(static fn (array $row): KenedoObject => new KenedoObject($row), $rows);
    }

    /**
     * Makes a person's party one of the company's people - approved, whether or not they asked. For somebody
     * who is one already it only writes down that they are approved.
     *
     * Leaves the company they were with before, hands the customers they kept to the company, and moves a sales
     * partner's person to the customer group for sales partners.
     *
     * @throws KenedoNotFoundException For a company that is not there, and for no person
     */
    #[LegacyName('ConfigboxCommerce2Partner::addPersonParty')]
    public function add(int $companyId, int $personPartyId): void
    {
        $partner = Row::of($this->partners->get($companyId));

        if ($partner === null || $personPartyId === 0) {
            throw new KenedoNotFoundException('There is no sales partner with ID ' . $companyId . '.');
        }

        $companyPartyId = $partner->int('party_id');
        $isPartner = ($partner->raw('company_type') === CompanyTypes::SALES_PARTNER);

        if (\in_array($personPartyId, $this->memberships->getMemberIds($companyPartyId), true)) {
            $this->employees->markApproved($partner->int('id'), $personPartyId);
            // A sales partner's person: out of the "Direct customers" the store gave them by itself, into
            // "Sales partners" now. A company that buys for itself changes no group here.
            if ($isPartner) {
                $this->moveToPartnerGroup($this->parties->getAccountId($personPartyId));
            }

            return;
        }

        $now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

        // A person belongs to one company: joining this one is leaving the other
        $leaving = [];
        $formerIds = $this->database->getColumn(
            "SELECT `id` FROM `#__cbx_party_relationship` WHERE `relation` = 'works_at' AND `from_party_id` = :person AND `to_party_id` != :company",
            ['person' => $personPartyId, 'company' => $companyPartyId]
        );

        foreach ($formerIds as $formerId) {
            $leaving[(int) $formerId] = $this->getMemberPicture((int) $formerId);
        }

        $this->database->run(
            "DELETE FROM `#__cbx_party_relationship` WHERE `relation` = 'works_at' AND `from_party_id` = :person AND `to_party_id` != :company",
            ['person' => $personPartyId, 'company' => $companyPartyId]
        );

        foreach ($leaving as $formerId => $before) {
            $this->emitRemoved($formerId, $before);
        }

        $relation = [
            'from_party_id' => $personPartyId,
            'to_party_id' => $companyPartyId,
            'relation' => 'works_at',
            'is_primary' => 1,
            'valid_from' => $now,
            'valid_to' => null,
        ];

        if (!$isPartner) {
            // In a company that buys for itself everybody has a role; the first one in administers it
            $relation['role'] = $this->getRoleOfNewMember($this->memberships->getMemberIds($companyPartyId) === []);
        }

        $relation['created_at'] = $now;
        $relation['updated_at'] = $now;

        $relationId = $this->database->insert(
            'INSERT INTO `#__cbx_party_relationship` (' . implode(', ', array_map($this->database->quoteName(...), array_keys($relation))) . ')
            VALUES (' . implode(', ', array_fill(0, \count($relation), '?')) . ')',
            array_values($relation)
        );

        $this->employees->markApproved($partner->int('id'), $personPartyId);

        if ($isPartner) {
            $this->moveToPartnerGroup($this->parties->getAccountId($personPartyId));
        }

        $this->emitAdded($relationId);

        $this->memory->forget();
        $this->forgetRoles();
        $this->customers->adopt($companyId);
    }

    /**
     * The store adds one of its customers to a company, by the e-mail address of their account.
     *
     * Only somebody who has an account can sign in for a company - so an address nobody registered with is
     * refused with what to do about it, rather than creating a login behind anybody's back.
     *
     * @return int The person's party id
     * @throws KenedoValidationException
     */
    #[LegacyName('ConfigboxCommerce2Partner::addPersonByEmail')]
    public function addByEmail(int $companyId, string $email): int
    {
        $email = trim($email);

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_EMAIL_INVALID', 'That e-mail address is not valid.'));
        }

        $customerId = (int) $this->database->getValue(
            'SELECT `id` FROM `#__cbx_users`
            WHERE `billing_email` = :email AND `platform_user_id` IS NOT NULL AND `platform_user_id` != 0 AND `is_temporary` = 0
            ORDER BY `id` LIMIT 1',
            ['email' => $email]
        );

        if ($customerId === 0) {
            throw new KenedoValidationException(sprintf(KText::_('COMMERCE2_PARTNER_PERSON_NO_ACCOUNT', 'Nobody has a shop account with the address %s. Ask them to register in the shop first, then add them here.'), $email));
        }

        return $this->addCustomer($companyId, $customerId);
    }

    /**
     * Lets the owner of a customer record with an account sign in for a company.
     *
     * @param int $customerId The customer record (#__cbx_users)
     * @return int The person's party id
     * @throws KenedoValidationException When there is no such account, or they sign in for another sales partner
     */
    #[LegacyName('ConfigboxCommerce2Partner::addPersonByCbUser')]
    public function addCustomer(int $companyId, int $customerId): int
    {
        $this->assertConfirmed($customerId);

        $personPartyId = (int) $this->parties->getIdOfCustomer($customerId);

        if ($personPartyId === 0) {
            throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_PERSON_NO_SUCH_ACCOUNT', 'That is not a registered shop account.'));
        }

        $other = Row::of($this->partners->getOfParty($personPartyId));

        if ($other !== null && $other->int('id') !== $companyId) {
            $name = (string) $this->database->getValue('SELECT `display_name` FROM `#__cbx_party` WHERE `id` = :id', ['id' => $personPartyId]);

            throw new KenedoValidationException(sprintf(KText::_('COMMERCE2_PARTNER_PERSON_ELSEWHERE', '%1$s already signs in for %2$s.'), $name, $other->string('company_name')));
        }

        $this->add($companyId, $personPartyId);
        $this->memory->forgetCustomerGroups();

        return $personPartyId;
    }

    /**
     * Takes a person off a company. Their account stays; they are a regular customer again - and free to ask
     * for an account again.
     */
    #[LegacyName('ConfigboxCommerce2Partner::removePersonParty')]
    public function remove(int $companyId, int $personPartyId): void
    {
        $partner = Row::of($this->partners->get($companyId));

        if ($partner === null) {
            return;
        }

        $this->database->run(
            "DELETE FROM `#__cbx_party_relationship` WHERE `relation` = 'works_at' AND `from_party_id` = :person AND `to_party_id` = :company",
            ['person' => $personPartyId, 'company' => $partner->int('party_id')]
        );

        $this->database->run(
            'DELETE FROM `#__cbx_company_user` WHERE `party_id` = :person AND `company_id` = :company',
            ['person' => $personPartyId, 'company' => $partner->int('id')]
        );

        $this->memory->forget();
    }

    /**
     * @param bool $isFirst Whether nobody is in the company yet
     * @return string The role somebody gets who joins a company that buys for itself
     */
    protected function getRoleOfNewMember(bool $isFirst): string
    {
        return $isFirst ? MemberRoles::ADMIN : MemberRoles::BUYER;
    }

    /**
     * Moves a sales partner's person out of the customer group the store gave them by itself, into the one
     * for sales partners.
     */
    protected function moveToPartnerGroup(int $accountId): void
    {
        ConfigboxSetupGroups::onBecamePartner($accountId);
    }

    /**
     * Refuses a customer who has not confirmed their e-mail address yet.
     *
     * @throws KenedoValidationException
     */
    protected function assertConfirmed(int $customerId): void
    {
        ConfigboxGuestAccount::assertConfirmed($customerId);
    }

    /**
     * @return array<array-key, mixed>|null A membership as the API shows it, for the webhook that says it ended
     */
    protected function getMemberPicture(int $relationshipId): ?array
    {
        $picture = ConfigboxApiRepresentation::get('member', $relationshipId);

        return \is_array($picture) ? $picture : null;
    }

    /**
     * Tells the webhooks that a membership ended (member.removed), with what it was.
     *
     * @param array<array-key, mixed>|null $before
     */
    protected function emitRemoved(int $relationshipId, ?array $before): void
    {
        $this->webhooks->emit(WebhookEvents::MEMBER_REMOVED, $relationshipId, [], [], 'removed', $before);
    }

    /**
     * Tells the webhooks that somebody joined a company (member.added).
     */
    protected function emitAdded(int $relationshipId): void
    {
        $this->webhooks->emit(WebhookEvents::MEMBER_ADDED, $relationshipId, [], [], 'added');
    }

    /**
     * Makes the request forget who has which role in a company that buys for itself.
     */
    protected function forgetRoles(): void
    {
        $this->companyMemberships->forget();
    }
}
