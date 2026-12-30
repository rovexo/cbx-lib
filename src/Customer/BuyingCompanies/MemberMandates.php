<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\BuyingCompanies;

use ConfigboxGuestAccount;
use KenedoObject;
use KenedoTimeHelper;
use KenedoValidationException;
use KLog;
use KText;
use Rovexo\CbxCore\Agents\Access\AgentAccessMemory;
use Rovexo\CbxCore\Customer\Companies\Companies;
use Rovexo\CbxCore\Customer\Companies\CompanyTypes;
use Rovexo\CbxCore\Customer\Mandates\OrderLimitAmounts;
use Rovexo\CbxCore\Customer\Parties\Parties;
use Rovexo\CbxCore\Customer\Partners\Partners;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Who belongs to a buying company and what each member may do: the role, what they may order per order and
 * per calendar month, and whether they may set up AI agents.
 *
 * THE RULE is store(), which the storefront's company tab (save()), the back office's company record
 * (setByStaff()) and set() all store through:
 *
 *   - the role is buyer, approver or administrator;
 *   - each limit is an amount above zero, or empty for none - anything else is refused, not read as "no limit";
 *   - the company keeps at least one active administrator, so nobody locks it out of its own account;
 *   - "may set up AI agents" is allowed (1) or not (0).
 *
 * Every problem is named at once, under its field (member_role, order_limit_net, order_limit_month_net,
 * agents_allowed). That an approver's limit also caps what they approve is the decision's rule
 * (Sales\Approvals\Company\DecisionRights), not the save's.
 *
 * Who may JOIN a company is asked in one place only, save(): a new colleague comes in by the address of their
 * own confirmed shop account, and belongs to no other company and to no sales partner. set() and setByStaff()
 * change members and add nobody: a person who is no member of the company they name is refused.
 *
 * The store's observers and webhooks are told: member.added, member.changed with what changed.
 */
class MemberMandates
{
    public function __construct(
        protected Database $database,
        protected Memberships $memberships,
        protected MemberRoles $roles,
        protected OrderLimitAmounts $amounts,
        protected CompanyAdmins $admins,
        protected NewMemberships $newMemberships,
        protected MemberEvents $events,
        protected AgentAccessMemory $agentMemory,
        protected Companies $companies,
        protected Parties $parties,
        protected Partners $partners
    ) {
    }

    /**
     * An administrator adds a colleague to their company, or changes what one may do - the storefront's
     * company tab. A new colleague is named by the e-mail address of their EXISTING shop account (nobody gets
     * a login made behind their back); a member who is changed, by their party.
     *
     * @param int $actorPartyId Who does this: has to be an active administrator of the company
     * @param string $email The colleague's account address; not read when $memberPartyId names a member
     * @param string $role buyer | approver | admin
     * @param string|int|float|null $orderLimitNet Per order; null or empty for none
     * @param string|int|float|null $orderLimitMonthNet Per calendar month; null or empty for none
     * @param string|null $agentsAllowed '1' | '0' - whether the member may set up AI agents; null keeps what is
     *                                   stored (allowed for a new member)
     * @param int $memberPartyId The member to change; 0: find the colleague by $email
     * @return KenedoObject|null The member's membership (Memberships::getOf())
     * @throws KenedoValidationException When the actor is no active administrator; when the member belongs to
     *                                   another company or to none; when the address has no confirmed shop
     *                                   account, or its person belongs elsewhere or to a sales partner; and
     *                                   for everything the rule refuses
     */
    #[LegacyName('ConfigboxCommerce2Mandate::saveMember')]
    public function save(int $actorPartyId, string $email, string $role, string|int|float|null $orderLimitNet = null, string|int|float|null $orderLimitMonthNet = null, ?string $agentsAllowed = null, int $memberPartyId = 0): ?KenedoObject
    {
        $companyPartyId = Row::of($this->admins->need($actorPartyId))?->int('to_party_id') ?? 0;

        if ($memberPartyId !== 0) {
            if ($this->memberships->getCompanyPartyId($memberPartyId) !== $companyPartyId) {
                throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NOT_A_MEMBER', 'That person does not belong to your company account.'));
            }
        } else {
            $memberPartyId = $this->findNewMember(\trim($email), $companyPartyId);
        }

        return $this->store($companyPartyId, $memberPartyId, $role, $orderLimitNet, $orderLimitMonthNet, $agentsAllowed, $actorPartyId);
    }

    /**
     * Changes what a member of a company may do - by the rule (see the class). The person has to be a member of
     * that company: nobody is added here (a new colleague comes in through save(), which asks who may join).
     *
     * @param int $companyPartyId The company's organization party
     * @param string|int|float|null $orderLimitNet Per order; null or empty for none
     * @param string|int|float|null $orderLimitMonthNet Per calendar month; null or empty for none
     * @param string|null $agentsAllowed '1' | '0'; null keeps what is stored. Anything else is refused
     * @param int $actorPartyId Who made the change, for the event's byPartyId; 0: the back office
     * @return KenedoObject|null The member's membership (Memberships::getOf())
     * @throws KenedoValidationException When the person is no member of that company (asked first, before any
     *                                   field is looked at); otherwise with one issue per field that is wrong
     */
    #[LegacyName('ConfigboxCommerce2Mandate::setMemberMandate')]
    public function set(int $companyPartyId, int $memberPartyId, string $role, string|int|float|null $orderLimitNet = null, string|int|float|null $orderLimitMonthNet = null, ?string $agentsAllowed = null, int $actorPartyId = 0): ?KenedoObject
    {
        if ($this->memberships->getCompanyPartyId($memberPartyId) !== $companyPartyId) {
            throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NOT_A_MEMBER_STAFF', 'That person does not belong to this company.'));
        }

        return $this->store($companyPartyId, $memberPartyId, $role, $orderLimitNet, $orderLimitMonthNet, $agentsAllowed, $actorPartyId);
    }

    /**
     * Stores what a member may do - the rule (see the class). Adds the member when they do not belong to the
     * company yet: whether they may join it has been asked by whoever calls this (save()).
     *
     * @param int $companyPartyId The company's organization party
     * @param string|int|float|null $orderLimitNet Per order; null or empty for none
     * @param string|int|float|null $orderLimitMonthNet Per calendar month; null or empty for none
     * @param string|null $agentsAllowed '1' | '0'; null keeps what is stored (allowed for a new member).
     *                                   Anything else is refused
     * @param int $actorPartyId Who made the change, for the event's byPartyId; 0: the back office
     * @return KenedoObject|null The member's membership (Memberships::getOf())
     * @throws KenedoValidationException With one issue per field that is wrong
     */
    protected function store(int $companyPartyId, int $memberPartyId, string $role, string|int|float|null $orderLimitNet = null, string|int|float|null $orderLimitMonthNet = null, ?string $agentsAllowed = null, int $actorPartyId = 0): ?KenedoObject
    {
        $issues = [];
        $keepsAgents = ($agentsAllowed === null);

        if (!$this->roles->isRole($role)) {
            $issues[] = self::issue('member_role', KText::_('COMMERCE2_COMPANY_ROLE_INVALID', 'Please choose a role: buyer, approver or administrator.'));
        }

        if ($this->amounts->isInvalid($orderLimitNet)) {
            $issues[] = self::issue('order_limit_net', KText::_('COMMERCE2_COMPANY_LIMIT_ORDER_INVALID', 'Please enter the limit per order as an amount above zero, or leave the field empty for no limit.'));
        }

        if ($this->amounts->isInvalid($orderLimitMonthNet)) {
            $issues[] = self::issue('order_limit_month_net', KText::_('COMMERCE2_COMPANY_LIMIT_MONTH_INVALID', 'Please enter the limit per month as an amount above zero, or leave the field empty for no limit.'));
        }

        if (!$keepsAgents && $agentsAllowed !== '0' && $agentsAllowed !== '1') {
            $issues[] = self::issue('agents_allowed', KText::_('COMMERCE2_COMPANY_AGENTS_INVALID', 'Please choose whether this person may set up AI agents.'));
        }

        // A membership in another company is none in this one: the person is added here
        $existing = Row::of($this->memberships->getOf($memberPartyId));

        if ($existing !== null && $existing->int('to_party_id') !== $companyPartyId) {
            $existing = null;
        }

        // The company keeps at least one administrator - otherwise nobody could ever change it again
        if ($existing !== null && $role !== MemberRoles::ADMIN && $this->roles->isRole($role) && $this->admins->isLastActive($existing)) {
            $issues[] = self::issue('member_role', KText::_('COMMERCE2_COMPANY_LAST_ADMIN', 'A company account needs at least one administrator.'));
        }

        if ($issues !== []) {
            throw new KenedoValidationException($issues[0]['message'], $issues);
        }

        $limit = $this->amounts->normalise($orderLimitNet);
        $monthLimit = $this->amounts->normalise($orderLimitMonthNet);
        $before = ($existing !== null) ? $this->events->getPicture($existing->int('id')) : null;

        if ($existing !== null) {
            $allowed = $keepsAgents ? $existing->int('agents_allowed', 1) : (int) $agentsAllowed;

            // Taking a limit off writes NULL
            $this->database->run(
                'UPDATE `#__cbx_party_relationship` SET
                    `role` = :role,
                    `order_limit_net` = :limitNet,
                    `order_limit_month_net` = :monthNet,
                    `agents_allowed` = :allowed,
                    `updated_at` = :now
                WHERE `id` = :id',
                [
                    'role' => $role,
                    'limitNet' => $limit,
                    'monthNet' => $monthLimit,
                    'allowed' => ($allowed !== 0) ? 1 : 0,
                    'now' => $this->getNow(),
                    'id' => $existing->int('id'),
                ]
            );
        } else {
            $this->newMemberships->add($memberPartyId, $companyPartyId, $role, $limit, $monthLimit, $keepsAgents || (int) $agentsAllowed !== 0);
        }

        $this->memberships->forget();
        $this->agentMemory->forget();

        $membership = $this->memberships->getOf($memberPartyId);
        $relationshipId = Row::of($membership)?->int('id') ?? 0;

        if ($before !== null && $before !== []) {
            $this->events->tellChanged($before, $relationshipId, $actorPartyId);
        } else {
            $this->events->tellAdded($relationshipId, $actorPartyId);
        }

        return $membership;
    }

    /**
     * The back office changes what a member of a buying company may do (the company record's list of
     * employees). The same rule as on the storefront (set()); written to the log with the user who did it.
     *
     * A sales partner's employees have no role and no limits: nothing here applies to them.
     *
     * @param int $companyId The company's record (`#__cbx_company`)
     * @param string|int|float|null $orderLimitNet Per order; null or empty for none
     * @param string|int|float|null $orderLimitMonthNet Per calendar month; null or empty for none
     * @param string|null $agentsAllowed '1' | '0'; null keeps what is stored
     * @param int $staffUserId The back-office user, for the log
     * @return KenedoObject|null The member's membership (Memberships::getOf())
     * @throws KenedoValidationException When the company is not there or is a sales partner, when the person
     *                                   is no member of it, and for everything set() refuses
     */
    #[LegacyName('ConfigboxCommerce2Mandate::setMemberMandateByStaff')]
    public function setByStaff(int $companyId, int $memberPartyId, string $role, string|int|float|null $orderLimitNet, string|int|float|null $orderLimitMonthNet, ?string $agentsAllowed, int $staffUserId): ?KenedoObject
    {
        $company = Row::of($this->companies->get($companyId));

        if ($company === null) {
            throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NOT_FOUND', 'That company could not be found.'));
        }

        if ($company->raw('company_type') === CompanyTypes::SALES_PARTNER) {
            throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_PARTNER_NO_ROLES', 'The employees of a sales partner have no roles or order limits.'));
        }

        $before = Row::of($this->memberships->getOf($memberPartyId));

        if ($before === null || $before->int('to_party_id') !== $company->int('party_id')) {
            throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NOT_A_MEMBER_STAFF', 'That person does not belong to this company.'));
        }

        $after = $this->set($company->int('party_id'), $memberPartyId, $role, $orderLimitNet, $orderLimitMonthNet, $agentsAllowed);

        KLog::log('Back-office user ' . $staffUserId . ' changed what party ' . $memberPartyId . ' may do at company ' . $company->int('id') . ' ("' . $company->string('company_name') . '"): ' . self::describe($before) . ' -> ' . self::describe(Row::of($after) ?? new Row([])) . '.', 'info');

        return $after;
    }

    /**
     * The party of the colleague an administrator adds by their account's address.
     *
     * @param string $email Without spaces around it
     * @param int $companyPartyId The administrator's company
     * @throws KenedoValidationException Under the field member_email: when no shop account has the address,
     *                                   its address is not confirmed, or its person belongs to another
     *                                   company or to a sales partner
     */
    protected function findNewMember(string $email, int $companyPartyId): int
    {
        // By the ACCOUNT's address - the party of somebody with a login is made on demand
        $customerId = (int) $this->database->getValue(
            'SELECT `id` FROM `#__cbx_users`
            WHERE `billing_email` = :email AND `platform_user_id` IS NOT NULL AND `platform_user_id` != 0 AND `is_temporary` = 0
            ORDER BY `id` LIMIT 1',
            ['email' => $email]
        );

        if ($email !== '' && $customerId !== 0 && !$this->isConfirmed($customerId)) {
            throw new KenedoValidationException($this->getNotConfirmedMessage(), [self::issue('member_email', $this->getNotConfirmedMessage())]);
        }

        $memberPartyId = ($email !== '' && $customerId !== 0) ? (int) $this->parties->getIdOfCustomer($customerId) : 0;

        if ($email === '' || $memberPartyId === 0) {
            $message = \sprintf(KText::_('COMMERCE2_COMPANY_NO_ACCOUNT', 'There is no shop account with the address %s. Your colleague registers in the shop first; then you can add them here.'), $email);

            throw new KenedoValidationException($message, [self::issue('member_email', $message)]);
        }

        $elsewhere = $this->memberships->getCompanyPartyId($memberPartyId);

        if ($elsewhere !== null && $elsewhere !== $companyPartyId) {
            $message = KText::_('COMMERCE2_COMPANY_MEMBER_ELSEWHERE', 'That person already belongs to another company account.');

            throw new KenedoValidationException($message, [self::issue('member_email', $message)]);
        }

        if ($this->partners->getOfParty($memberPartyId) !== null) {
            $message = KText::_('COMMERCE2_COMPANY_MEMBER_IS_PARTNER', 'That person belongs to a sales partner and cannot join a company account.');

            throw new KenedoValidationException($message, [self::issue('member_email', $message)]);
        }

        return $memberPartyId;
    }

    /**
     * A problem with the field it is about: the company tab's forms mark it under that field, a tool gets the
     * same sentence.
     *
     * @param string $field The form's field name (member_email, member_role, order_limit_net ...)
     * @return array{field: string, label: string, message: string}
     */
    protected static function issue(string $field, string $message): array
    {
        return ['field' => $field, 'label' => $field, 'message' => $message];
    }

    /**
     * @return string What a member may do, for the log
     */
    protected static function describe(Row $membership): string
    {
        return 'role ' . $membership->string('role')
            . ', per order ' . (($membership->raw('order_limit_net') === null) ? 'none' : \number_format($membership->float('order_limit_net'), 2, '.', ''))
            . ', per month ' . (($membership->raw('order_limit_month_net') === null) ? 'none' : \number_format($membership->float('order_limit_month_net'), 2, '.', ''))
            . ', AI agents ' . (($membership->int('agents_allowed', 1) === 1) ? 'allowed' : 'not allowed');
    }

    /**
     * @return bool Whether the account's address is confirmed: an unconfirmed one may be anybody's
     */
    protected function isConfirmed(int $customerId): bool
    {
        return (bool) ConfigboxGuestAccount::isConfirmed($customerId);
    }

    protected function getNotConfirmedMessage(): string
    {
        return (string) ConfigboxGuestAccount::getNotConfirmedMessage();
    }

    /**
     * @return string The time of the request, as the tables store it
     */
    protected function getNow(): string
    {
        return (string) KenedoTimeHelper::getFormattedOnly('now', 'datetime');
    }
}
