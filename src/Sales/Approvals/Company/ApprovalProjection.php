<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Company;

use Commerce2QuoteService;
use KenedoTimeHelper;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * How a quote's approval reads: the part of the quote's projection that the API, the tools and the pages
 * show, and the sentence that says when it was asked for.
 */
class ApprovalProjection
{
    /**
     * @param object $quote The `#__cbx_quote` row
     * @return array<string, mixed>|null null when the quote never needed an approval. status (pending |
     *               approved | declined), reason (which ceiling), limitNet (the ceiling, as the API writes
     *               amounts), requestedAt (UTC, as stored), requestedBy (the party as a quote names it); note
     *               when the requester wrote one; decidedAt and decidedBy once it is decided, decisionNote
     *               when the decider wrote one
     */
    #[LegacyName('ConfigboxCommerce2Mandate::projectApproval')]
    public function project(object $quote): ?array
    {
        $values = new Row(\get_object_vars($quote));

        if (empty($values->raw('approval_status'))) {
            return null;
        }

        $approval = [
            'status' => $values->string('approval_status'),
            'reason' => $values->string('approval_reason'),
            'limitNet' => $this->formatAmount($values->raw('approval_limit_net')),
            'requestedAt' => $values->raw('approval_requested_at'),
            'requestedBy' => $this->getParty($values->int('approval_requested_by_party_id')),
        ];

        if (!empty($values->raw('approval_note'))) {
            $approval['note'] = $values->string('approval_note');
        }

        if (!empty($values->raw('approval_decided_at'))) {
            $approval['decidedAt'] = $values->raw('approval_decided_at');
            $approval['decidedBy'] = $this->getParty($values->int('approval_decided_by_party_id'));

            if (!empty($values->raw('approval_decision_note'))) {
                $approval['decisionNote'] = $values->string('approval_decision_note');
            }
        }

        return $approval;
    }

    /**
     * "Requested on 13.12.2026 14:05 by Nina Hofer" - when an approval was asked for, in the reader's date
     * format and time zone. For the company's approval and the store's approval of an AI agent's order alike.
     *
     * @param string|null $requestedAt UTC, as stored
     * @param string $byName Left out of the sentence when empty
     * @return string '' when the time is not known
     */
    #[LegacyName('ConfigboxCommerce2Mandate::describeRequest')]
    public function describeRequest(?string $requestedAt, string $byName = ''): string
    {
        if ($requestedAt === null || $requestedAt === '' || $requestedAt === '0' || \str_starts_with($requestedAt, '0000')) {
            return '';
        }

        $when = $this->formatTime($requestedAt);
        $byName = \trim($byName);

        if ($byName === '') {
            return \sprintf(KText::_('COMMERCE2_APPROVAL_REQUESTED_ON', 'Requested on %s'), $when);
        }

        return \sprintf(KText::_('COMMERCE2_APPROVAL_REQUESTED_ON_BY', 'Requested on %s by %s'), $when, $byName);
    }

    /**
     * @return mixed The amount as the API writes amounts ("15000.00"); null for none
     */
    protected function formatAmount(mixed $amount): mixed
    {
        return Commerce2QuoteService::decimal($amount);
    }

    /**
     * @return mixed A party as a quote names it (partyId, kind, name, email ...); null for one that is not there
     */
    protected function getParty(int $partyId): mixed
    {
        return Commerce2QuoteService::projectParty($partyId);
    }

    /**
     * @param string $time UTC, as stored
     * @return string The time in the reader's date format and time zone
     */
    protected function formatTime(string $time): string
    {
        return (string) KenedoTimeHelper::getFormatted($time);
    }
}
