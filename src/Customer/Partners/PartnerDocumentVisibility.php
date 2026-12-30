<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use Commerce2QuoteService;
use ConfigboxMachineAccess;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * Which quotes and orders of a sales partner one of its people sees.
 *
 * A supervisor sees every quote and order of the company - an ACTIVE one: a suspended supervisor sees nothing
 * but their own and works on no quote (the sign-in keeps them out already; this is the second line). An
 * employee sees what the partner's own setting `employee_visibility` says: `own` - what they raised themselves (author) or bought themselves (customer) - or
 * `all`; `inherit` takes the store's setting `partner_employee_visibility` (default `own`). "Their own" also
 * covers what a system of the partner they set up raised, a system's quote waiting for their approval, and what
 * they decided (getOwnCondition()). The customers list stays the company's for everybody.
 */
class PartnerDocumentVisibility
{
    public const OWN = 'own';

    public const ALL = 'all';

    /** The Commerce setting with what employees see where a partner says nothing else */
    public const SETTING = 'partner_employee_visibility';

    public function __construct(
        protected Database $database,
        protected CommerceSettings $settings,
        protected Partners $partners,
        protected PartnerTeamRoles $roles
    ) {
    }

    /**
     * @return array<string, string> visibility => label (the store setting's choices)
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::getVisibilityChoices')]
    public function getChoices(): array
    {
        return [
            self::OWN => KText::_('PARTNER_TEAM_VISIBILITY_OWN', 'Only their own quotes and orders'),
            self::ALL => KText::_('PARTNER_TEAM_VISIBILITY_ALL', 'All quotes and orders of the company'),
        ];
    }

    /**
     * @return array<string, string> The choices of a partner's own record: the store's setting, or one of the two
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::getPartnerVisibilityChoices')]
    public function getPartnerChoices(): array
    {
        $store = $this->getChoices();

        return ['inherit' => sprintf(KText::_('COMMERCE2_GLOBAL_SETTING', 'Global setting (%s)'), $store[$this->getOfStore()])] + $store;
    }

    /**
     * @return string own | all - what the store says employees see, where a partner says nothing else
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::getStoreVisibility')]
    public function getOfStore(): string
    {
        $value = (string) $this->settings->get(self::SETTING, self::OWN);

        return ($value === self::OWN || $value === self::ALL) ? $value : self::OWN;
    }

    /**
     * @param object|null $partner The partner's company row
     * @return string own | all - what this partner's employees see
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::getVisibility')]
    public function getOfPartner(?object $partner): string
    {
        $own = Row::of($partner)?->raw('employee_visibility');

        if (\is_scalar($own) && ((string) $own === self::OWN || (string) $own === self::ALL)) {
            return (string) $own;
        }

        return $this->getOfStore();
    }

    /**
     * Whether this person sees every quote and order of their sales partner - or only their own. True for
     * everybody who is no approved sales partner's person (nothing to narrow). False for a supervisor who is
     * suspended, whatever the partner lets its employees see.
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::seesAllDocuments')]
    public function seesAll(int $personPartyId): bool
    {
        $partner = $this->partners->getApprovedOfParty($personPartyId);

        // The organization party itself (an API caller acting as the company) sees the company's documents
        if ($partner === null || (int) Row::of($partner)?->int('party_id') === $personPartyId) {
            return true;
        }

        if ($this->roles->isSuspendedSupervisor($personPartyId)) {
            return false;
        }

        if ($this->roles->getOfPerson($personPartyId) === PartnerTeamRoles::SUPERVISOR) {
            return true;
        }

        return $this->getOfPartner($partner) === self::ALL;
    }

    /**
     * The SQL condition for "a document of this employee's own", on a quote or order alias - what an employee
     * who does not see everything sees:
     *
     *   - what they raised (author) or bought (customer);
     *   - what a system of the partner they set up raised - the system works for them;
     *   - on quotes: a partner system's quote waiting for an approval they may give - whoever is asked to decide
     *     must see what they decide - and every quote they decided;
     *   - on orders: every order they approved (`approved_by_party_id`).
     *
     * The approval parts need the table: $document says which one the alias stands for. Without it ('') only
     * the parts both tables share are written - safe on either, but blind to approvals.
     *
     * @param string $alias With the dot, or ''
     * @param string $document quote | order | '' (the table is not known)
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::ownDocumentsCondition')]
    public function getOwnCondition(int $personPartyId, string $alias = '', string $document = ''): string
    {
        $parts = [$alias . '`author_party_id` = ' . $personPartyId, $alias . '`customer_party_id` = ' . $personPartyId];

        $owned = $this->getSystemsOwnedBy($personPartyId);

        if ($owned !== []) {
            $parts[] = $alias . '`author_party_id` IN (' . implode(',', $owned) . ')';
        }

        if ($document === 'quote') {
            $decides = $this->getSystemsDecidedBy($personPartyId);

            if ($decides !== []) {
                $parts[] = '(' . $alias . "`approval_status` = 'pending' AND " . $alias . '`approval_requested_by_party_id` IN (' . implode(',', $decides) . '))';
            }

            $parts[] = $alias . '`approval_decided_by_party_id` = ' . $personPartyId;
        } elseif ($document === 'order') {
            $parts[] = $alias . '`approved_by_party_id` = ' . $personPartyId;
        }

        return '(' . implode(' OR ', $parts) . ')';
    }

    /**
     * Whether a person may work on a sales partner's quote - set the prices to the customer, move the deal:
     * they work for the approved partner that raised it, and it is one of theirs in the sense of the quotes'
     * visibility WITHOUT the approval parts (a supervisor: every one; an employee: what they raised or a system
     * of theirs raised). An employee who only sees the quote because they are asked to approve it, or decided
     * it, reads it and decides - nothing more. A supervisor who is suspended works on none, their own included.
     * The quote page asks this to show the editing panels, and the saves ask it to refuse, so both always agree.
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::mayWorkOnPartnerQuote')]
    public function mayWorkOnQuote(int $quoteId, int $personPartyId): bool
    {
        $partner = $this->partners->getApprovedOfParty($personPartyId);

        if ($partner === null || $this->roles->isSuspendedSupervisor($personPartyId)) {
            return false;
        }

        $found = $this->database->getValue(
            'SELECT COUNT(*) FROM `#__cbx_quote` WHERE `id` = ' . $quoteId . ' AND `sales_partner_id` = ' . (int) Row::of($partner)?->int('id')
            . ' AND ' . $this->getQuoteCondition($personPartyId)
        );

        return (int) $found === 1;
    }

    /**
     * @return list<int> The parties of the partner's systems this person set up
     */
    protected function getSystemsOwnedBy(int $personPartyId): array
    {
        return self::toIds(ConfigboxMachineAccess::getSystemPartyIdsOwnedBy($personPartyId));
    }

    /**
     * @return list<int> The parties of the partner's systems whose quotes this person may approve
     */
    protected function getSystemsDecidedBy(int $personPartyId): array
    {
        return self::toIds(ConfigboxMachineAccess::getSystemPartyIdsDecidedBy($personPartyId));
    }

    /**
     * @return string The SQL condition for the quotes a person works with, without the approval parts
     */
    protected function getQuoteCondition(int $personPartyId): string
    {
        $condition = Commerce2QuoteService::visibilityCondition($personPartyId);

        return \is_string($condition) ? $condition : '0';
    }

    /**
     * @return list<int>
     */
    protected static function toIds(mixed $ids): array
    {
        $out = [];

        foreach (\is_array($ids) ? $ids : [] as $id) {
            if (\is_scalar($id)) {
                $out[] = (int) $id;
            }
        }

        return $out;
    }
}
