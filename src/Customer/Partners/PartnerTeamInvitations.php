<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use ConfigboxInvitationHelper;
use KenedoTimeHelper;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Customer\Companies\CompanyTypes;
use Rovexo\CbxCore\Customer\Parties\Parties;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * A supervisor of a sales partner invites a colleague by e-mail, and the invited person joins.
 *
 * Always an invitation link - also for somebody who has a shop account already: they join after accepting it,
 * signed in with that account. Where the store wants to decide (the setting `partner_colleague_approval`),
 * somebody a supervisor invited waits under Account requests after accepting; by default they join at once -
 * the store made the supervisor, so it trusts their choice.
 */
class PartnerTeamInvitations
{
    /** The Commerce setting: `1` when the store approves whom a supervisor invited */
    public const SETTING = 'partner_colleague_approval';

    public function __construct(
        protected Database $database,
        protected CommerceSettings $settings,
        protected Partners $partners,
        protected Parties $parties,
        protected PartnerSupervisors $supervisors,
        protected PartnerTeamRoles $roles,
        protected PartnerTeamChanges $changes,
        protected PartnerEmployees $employees,
        protected PartnerPeople $people,
        protected PartnerMemory $memory,
        protected PartnerRequestMails $requestMails,
        protected WebhookEmitter $webhooks
    ) {
    }

    /**
     * @return bool Whether somebody a supervisor invited waits for the store's approval after accepting
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::invitesNeedApproval')]
    public function needApproval(): bool
    {
        return $this->settings->get(self::SETTING, '0') === '1';
    }

    /**
     * A supervisor invites a colleague by e-mail.
     *
     * @param array<array-key, mixed> $input email, first_name, last_name, role (employee|supervisor), note,
     *                                       language_tag
     * @return array<array-key, mixed> The invitation helper's answer: invitation, outcome, message
     * @throws KenedoValidationException When the actor is no supervisor, or the person works for this or
     *                                   another sales partner already
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::invite')]
    public function invite(int $actorPartyId, array $input): array
    {
        $partner = Row::of($this->supervisors->needPartnerOf($actorPartyId));
        $partnerId = ($partner === null) ? 0 : $partner->int('id');
        $email = trim(self::toText($input['email'] ?? ''));

        // Somebody who works here already needs no invitation
        $existing = $this->findCustomerOfAddress($email);

        if ($existing !== 0) {
            $partyId = (int) $this->parties->getIdOfCustomer($existing, false);
            $other = ($partyId !== 0) ? Row::of($this->partners->getOfParty($partyId)) : null;

            if ($other !== null && $other->int('id') === $partnerId) {
                throw $this->changes->fieldIssue('email', sprintf(KText::_('PARTNER_TEAM_INVITE_ALREADY_HERE', '%s works for your company already.'), $email));
            }

            if ($other !== null) {
                throw $this->changes->fieldIssue('email', KText::_('PARTNER_TEAM_INVITE_ELSEWHERE', 'That person works for another sales partner. The store can move them.'));
            }
        }

        $actorName = (string) $this->database->getValue('SELECT `display_name` FROM `#__cbx_party` WHERE `id` = :id', ['id' => $actorPartyId]);
        $role = self::toText($input['role'] ?? PartnerTeamRoles::EMPLOYEE);

        return $this->sendInvitation([
            'email' => $email,
            'first_name' => self::toText($input['first_name'] ?? ''),
            'last_name' => self::toText($input['last_name'] ?? ''),
            'language_tag' => self::toText($input['language_tag'] ?? KText::getLanguageTag()),
            'kind' => $this->getInvitationKind(),
            'company_id' => $partnerId,
            'role' => $this->roles->isRole($role) ? $role : PartnerTeamRoles::EMPLOYEE,
            'note' => self::toText($input['note'] ?? ''),
        ], $actorName, $actorPartyId);
    }

    /**
     * The invitations a partner sent that are still open - for the Company tab.
     *
     * @return list<object>
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::getOpenInvitations')]
    public function getOpen(int $partnerId): array
    {
        $open = [];

        foreach ($this->getInvitationsOf($partnerId) as $invitation) {
            if ($this->isOpen($invitation)) {
                $open[] = $invitation;
            }
        }

        return $open;
    }

    /**
     * Somebody who was invited to a sales partner joins it - or, where a supervisor invited them and the store
     * wants to decide, waits under Account requests for the partner (a pending employee record naming it; the
     * store is told by e-mail, `account_request.created` fires).
     *
     * Nobody joins, and nobody waits, for a company that is no sales partner (or is not there) or for a sales
     * partner the store has not approved (a paused one): refused before anything is read or written about the
     * person.
     *
     * @param object $invitation The invitation: company_id, invited_by_party_id, invited_by_name, role
     * @return string joined | pending
     * @throws KenedoValidationException When the company is no sales partner, or is one that is not active
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::joinFromInvitation')]
    public function join(object $invitation, int $customerId): string
    {
        $invited = Row::of($invitation);
        $partnerId = ($invited === null) ? 0 : $invited->int('company_id');
        $isSupervisor = ($invited !== null && $invited->string('role') === PartnerTeamRoles::SUPERVISOR);
        $partner = $this->needActivePartner($partnerId);

        if ($invited !== null && !empty($invited->raw('invited_by_party_id')) && $this->needApproval()) {
            $personPartyId = (int) $this->parties->getIdOfCustomer($customerId);
            $partnerName = $partner->string('company_name');
            $now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

            $info = ['application_note' => sprintf(KText::_('PARTNER_TEAM_REQUEST_NOTE', 'Invited by %1$s, supervisor of %2$s.'), $invited->string('invited_by_name'), $partnerName)];

            // The role the supervisor chose - given once the store approves them
            if ($isSupervisor) {
                $info['partner_role'] = PartnerTeamRoles::SUPERVISOR;
            }

            $this->database->run(
                "INSERT INTO `#__cbx_company_user`
                    (`party_id`, `company_id`, `status`, `request_type`, `company_name`, `company_info`, `requested_at`, `created_at`, `updated_at`)
                VALUES (:party, :company, 'pending', 'sales_partner', :name, :info, :now, :now2, :now3)
                ON DUPLICATE KEY UPDATE `status` = 'pending', `request_type` = 'sales_partner', `company_id` = VALUES(`company_id`), `company_name` = VALUES(`company_name`),
                    `company_info` = VALUES(`company_info`), `decision_note` = NULL, `requested_at` = VALUES(`requested_at`), `decided_at` = NULL, `decided_by_user_id` = NULL, `updated_at` = VALUES(`updated_at`)",
                [
                    'party' => $personPartyId,
                    'company' => $partnerId,
                    'name' => $partnerName,
                    'info' => json_encode($info, JSON_UNESCAPED_UNICODE),
                    'now' => $now,
                    'now2' => $now,
                    'now3' => $now,
                ]
            );

            $this->memory->forget();

            $employee = Row::of($this->employees->getOfPerson($personPartyId));

            if ($employee !== null) {
                $this->requestMails->tellStore($employee->int('id'));
                $this->tellOfRequest($employee->int('id'), $now);
            }

            return 'pending';
        }

        $this->people->addCustomer($partnerId, $customerId);

        if ($isSupervisor) {
            $personPartyId = (int) $this->parties->getIdOfCustomer($customerId);
            $this->roles->forget();
            $relation = Row::of($this->roles->getRelation($personPartyId));

            if ($relation !== null && $relation->int('partner_id') === $partnerId) {
                $this->database->run("UPDATE `#__cbx_party_relationship` SET `partner_role` = 'supervisor' WHERE `id` = :id", ['id' => $relation->int('id')]);
                $this->roles->forget();
            }
        }

        return 'joined';
    }

    /**
     * The sales partner an invitation is for - or a refusal. Only an approved sales partner takes people in: not
     * a company that buys for itself, not a company that is not there, and not a partner the store paused.
     *
     * @return Row The partner's company row
     * @throws KenedoValidationException
     */
    protected function needActivePartner(int $partnerId): Row
    {
        $partner = Row::of($this->partners->get($partnerId));

        if ($partner === null || $partner->raw('company_type') !== CompanyTypes::SALES_PARTNER) {
            throw new KenedoValidationException(KText::_('PARTNER_TEAM_NOT_A_PARTNER', 'That company is no sales partner.'));
        }

        if ($partner->raw('status') !== Partners::STATUS_APPROVED) {
            throw new KenedoValidationException(KText::_('PARTNER_TEAM_JOIN_PAUSED', 'The sales partner account of this company is paused, so you cannot join it at the moment. Please get in touch with us.'));
        }

        return $partner;
    }

    /**
     * @return int The customer record of an address: -1 for a website account without one, 0 for nobody
     */
    protected function findCustomerOfAddress(string $email): int
    {
        $found = ConfigboxInvitationHelper::findAccountWithoutLinking($email);

        return \is_scalar($found) ? (int) $found : 0;
    }

    /**
     * @return string What the invitations to a sales partner's team are kept as
     */
    protected function getInvitationKind(): string
    {
        return ConfigboxInvitationHelper::KIND_SALES_PARTNER;
    }

    /**
     * Sends the invitation: the row, the mail with the link, the event.
     *
     * @param array<string, int|string> $invitation
     * @return array<array-key, mixed> invitation (object), outcome, message
     */
    protected function sendInvitation(array $invitation, string $inviterName, int $inviterPartyId): array
    {
        return ConfigboxInvitationHelper::invite($invitation, 0, $inviterName, $inviterPartyId);
    }

    /**
     * @return list<object> Every invitation a company sent
     */
    protected function getInvitationsOf(int $companyId): array
    {
        $invitations = [];

        foreach ((array) ConfigboxInvitationHelper::getInvitationsOfCompany($companyId) as $invitation) {
            if (\is_object($invitation)) {
                $invitations[] = $invitation;
            }
        }

        return $invitations;
    }

    /**
     * @return bool Whether an invitation can still be accepted
     */
    protected function isOpen(object $invitation): bool
    {
        return (bool) ConfigboxInvitationHelper::isOpen($invitation);
    }

    /**
     * Tells the webhooks that a request waits (account_request.created).
     *
     * @param string $key Tells one request from the next for the receivers
     */
    protected function tellOfRequest(int $employeeId, string $key): void
    {
        $this->webhooks->emit(WebhookEvents::ACCOUNT_REQUEST_CREATED, $employeeId, [], [], $key);
    }

    protected static function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
