<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use ConfigboxApiRepresentation;
use ConfigboxCommerce2Provisional;
use KenedoTimeHelper;
use KenedoValidationException;
use KLog;
use KText;
use Rovexo\CbxCore\Agents\Access\AgentAccessMemory;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Customer\BuyingCompanies\MachineAccessEnd;
use Rovexo\CbxCore\Customer\BuyingCompanies\MemberHandover;
use Rovexo\CbxCore\Customer\Companies\CompanyTypes;
use Rovexo\CbxCore\Customer\Parties\Parties;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Taking a person out of a sales partner's team, with the hand-over of what they made.
 *
 * The person's quotes and orders are the company's and stay: their author becomes whoever receives them
 * (`handed_over_from_party_id` keeps who made them; the customer stays - it is the partner's customer). Then the
 * relationship and the employee record go, and the person's API keys and AI agent connections are switched off.
 * Their shop login stays theirs.
 */
class PartnerTeamRemovals
{
    public function __construct(
        protected Database $database,
        protected Partners $partners,
        protected PartnerTeamRoles $roles,
        protected Parties $parties,
        protected PartnerMemory $memory,
        protected AgentAccessMemory $agentAccessMemory,
        protected MemberHandover $handover,
        protected MachineAccessEnd $machineAccessEnd,
        protected WebhookEmitter $webhooks
    ) {
    }

    /**
     * How many quotes and orders change hands when this colleague is taken out - the condition the hand-over
     * moves by.
     *
     * @return array{quotes: int, orders: int}
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::getHandoverCounts')]
    public function getHandoverCounts(int $memberPartyId): array
    {
        return [
            'quotes' => (int) $this->database->getValue('SELECT COUNT(*) FROM `#__cbx_quote` WHERE `author_party_id` = :member', ['member' => $memberPartyId]),
            'orders' => (int) $this->database->getValue('SELECT COUNT(*) FROM `#__cbx_order` WHERE `author_party_id` = :member AND ' . $this->getVisibleOrdersCondition(), ['member' => $memberPartyId]),
        ];
    }

    /**
     * What the confirmation of "Remove" says.
     *
     * @param array<array-key, mixed> $counts getHandoverCounts()
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::describeRemoval')]
    public function describe(string $name, array $counts): string
    {
        $what = $this->describeCounts($counts);
        $text = sprintf(KText::_('PARTNER_TEAM_REMOVE_CONFIRM_LEAD', 'Take %s out of your company?'), $name);
        $text .= ' ' . (($what !== '')
            ? sprintf(KText::_('PARTNER_TEAM_REMOVE_CONFIRM_MOVE', 'Their %s move to you and stay with the company. They still show who made them.'), $what)
            : KText::_('COMMERCE2_COMPANY_REMOVE_CONFIRM_NOTHING', 'They have no quotes or orders yet.'));

        return $text . ' ' . KText::_('PARTNER_TEAM_REMOVE_CONFIRM_ACCESS', 'Their API keys and AI agent connections are switched off. Their shop login stays theirs, without access to the partner area.');
    }

    /**
     * The store takes a sales partner's person out (the employees list's Remove): their quotes and orders go
     * to an active supervisor of the partner, as when a supervisor removes them - never into nowhere. A partner
     * without another active supervisor keeps a person who has quotes or orders: the removal is refused and says
     * why, so the store makes somebody else supervisor first (the last active supervisor included). Somebody
     * with nothing to hand over leaves all the same: the last person of a partner can be taken out.
     *
     * @param int $staffUserId For the log
     * @return array{quotes: int, orders: int}|null What was handed over; null when the company is no sales
     *                                              partner or the person does not work for it: nothing happens
     * @throws KenedoValidationException When the person has quotes or orders and the partner has no other active
     *                                   supervisor to take them over
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::removeByStaff')]
    public function removeByStaff(int $partnerId, int $memberPartyId, int $staffUserId): ?array
    {
        $partner = $this->partners->get($partnerId);

        if ($partner === null || ($partner->company_type ?? null) !== CompanyTypes::SALES_PARTNER) {
            return null;
        }

        $this->roles->forget();
        $relation = $this->roles->getRelation($memberPartyId);
        $partnerRow = Row::of($partner);

        if ($relation === null || $partnerRow === null || (int) Row::of($relation)?->int('partner_id') !== $partnerRow->int('id')) {
            return null;
        }

        $receiverPartyId = $this->roles->getOtherActiveSupervisor($partnerRow->int('party_id'), $memberPartyId);

        if ($receiverPartyId === 0) {
            if ($this->hasDocuments($memberPartyId)) {
                throw new KenedoValidationException(\sprintf(KText::_('PARTNER_TEAM_REMOVE_NO_SUPERVISOR', 'This person cannot be removed, because %s has no other active supervisor to take over their quotes and orders. Make somebody else supervisor first.'), $partnerRow->string('company_name')));
            }

            // Nothing to hand over: the person leaves as with a hand-over, to nobody
            $counts = $this->handOver($partner, $relation, 0, 0);

            KLog::log('Back-office user ' . $staffUserId . ' removed party ' . $memberPartyId . ' from sales partner ' . $partnerRow->int('id') . '; they had no quotes and orders to hand over.', 'info');

            return $counts;
        }

        $counts = $this->handOver($partner, $relation, $receiverPartyId, 0);

        KLog::log('Back-office user ' . $staffUserId . ' removed party ' . $memberPartyId . ' from sales partner ' . $partnerRow->int('id') . '; their quotes and orders went to supervisor party ' . $receiverPartyId . '.', 'info');

        return $counts;
    }

    /**
     * @return bool Whether the person wrote a quote or an order of any kind - what a hand-over would move
     */
    protected function hasDocuments(int $memberPartyId): bool
    {
        foreach (['#__cbx_quote', '#__cbx_order'] as $table) {
            if ((int) $this->database->getValue('SELECT COUNT(*) FROM `' . $table . '` WHERE `author_party_id` = :member', ['member' => $memberPartyId]) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * The hand-over itself: the person's quotes and orders go to the receiver, the person leaves the team.
     * Tells the webhooks (`member.removed`).
     *
     * @param object $partner The partner's company row
     * @param object $relation The leaver's relationship (PartnerTeamRoles::getRelation())
     * @param int $receiverPartyId Who gets their quotes and orders
     * @param int $actorPartyId For the webhook (0: the store)
     * @return array{quotes: int, orders: int}
     */
    public function handOver(object $partner, object $relation, int $receiverPartyId, int $actorPartyId): array
    {
        $relationId = (int) Row::of($relation)?->int('id');
        $partnerId = (int) Row::of($partner)?->int('id');
        $memberPartyId = (int) Row::of($relation)?->int('from_party_id');
        $counts = $this->getHandoverCounts($memberPartyId);
        $before = $this->describeMember($relationId);
        $memberCustomerIds = $this->parties->getCustomerIds($memberPartyId);
        $now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

        $this->database->transaction(function () use ($memberPartyId, $receiverPartyId, $relationId, $partnerId, $now): void {
            foreach (['#__cbx_quote', '#__cbx_order'] as $table) {
                $this->database->run(
                    'UPDATE `' . $table . '` SET `handed_over_from_party_id` = :member, `handed_over_at` = :now WHERE `handed_over_from_party_id` IS NULL AND `author_party_id` = :member2',
                    ['member' => $memberPartyId, 'now' => $now, 'member2' => $memberPartyId]
                );
                $this->database->run(
                    'UPDATE `' . $table . '` SET `author_party_id` = :receiver WHERE `author_party_id` = :member',
                    ['receiver' => $receiverPartyId, 'member' => $memberPartyId]
                );
            }

            $this->database->run('DELETE FROM `#__cbx_party_relationship` WHERE `id` = :id', ['id' => $relationId]);
            $this->database->run('DELETE FROM `#__cbx_company_user` WHERE `party_id` = :person AND `company_id` = :company', ['person' => $memberPartyId, 'company' => $partnerId]);
        });

        $this->roles->forget();
        $this->memory->forget();
        // Who may use AI agents follows who works where
        $this->agentAccessMemory->forget();

        $this->endMachineAccessOf($memberCustomerIds);

        KLog::log('Party ' . $memberPartyId . ' left sales partner ' . $partnerId . ': ' . $counts['quotes'] . ' quote(s) and ' . $counts['orders'] . ' order(s) went to party ' . $receiverPartyId . '; their API keys and agent connections were revoked.', 'info');

        $this->tellOfRemoval($relationId, $actorPartyId, $before);

        return $counts;
    }

    /**
     * @return string The SQL condition that leaves out the orders that wait for their online payment
     */
    protected function getVisibleOrdersCondition(): string
    {
        $condition = ConfigboxCommerce2Provisional::sqlVisible();

        return \is_string($condition) ? $condition : '1';
    }

    /**
     * @param array<array-key, mixed> $counts quotes, orders
     * @return string "3 quotes and 1 order" in the visitor's language; '' for none
     */
    protected function describeCounts(array $counts): string
    {
        return $this->handover->describeCounts([
            'quotes' => \is_scalar($counts['quotes'] ?? null) ? (int) $counts['quotes'] : 0,
            'orders' => \is_scalar($counts['orders'] ?? null) ? (int) $counts['orders'] : 0,
        ]);
    }

    /**
     * @return array<array-key, mixed>|null A member as the API shows them: the webhook sends what they were
     */
    protected function describeMember(int $relationId): ?array
    {
        $member = ConfigboxApiRepresentation::get('member', $relationId);

        return \is_array($member) ? $member : null;
    }

    /**
     * Switches off the API keys, agent connections and system accesses of a person's customer records.
     *
     * @param list<int> $customerIds
     */
    protected function endMachineAccessOf(array $customerIds): void
    {
        $this->machineAccessEnd->endAccessOf($customerIds);
    }

    /**
     * Tells the webhooks that a member left (member.removed), with what they were.
     *
     * @param array<array-key, mixed>|null $before The member as they were
     */
    protected function tellOfRemoval(int $relationId, int $actorPartyId, ?array $before): void
    {
        $this->webhooks->emit(WebhookEvents::MEMBER_REMOVED, $relationId, [], ['byPartyId' => $actorPartyId], 'removed', $before);
    }
}
