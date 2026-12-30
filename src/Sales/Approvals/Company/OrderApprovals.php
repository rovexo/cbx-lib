<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Company;

use ConfigboxApiRepresentation;
use KenedoObject;
use KenedoTimeHelper;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Commerce\ChangeTimes\DocumentChangeTimes;

/**
 * An order above the mandate of whoever places it waits for an approval: the quote stays a quote, with
 * `approval_status` pending, until somebody who may decide approves it (which is what turns it into the
 * order) or declines it.
 *
 * Who is asked: in a buying company its approvers and administrators; for an AI agent's own ceiling the
 * customer themselves; for a sales partner's system the partner's people (ApprovalMails::tellApprovers()).
 * Who may decide is DecisionRights', the decision OrderDecisions'.
 *
 * The store's observers and webhooks are told (quote.approval_requested).
 */
class OrderApprovals
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const DECLINED = 'declined';

    public function __construct(
        protected Database $database,
        protected ApprovalMails $mails,
        protected DocumentChangeTimes $changeTimes,
        protected WebhookEmitter $webhooks
    ) {
    }

    /**
     * Parks a quote until somebody with the mandate decides, and tells them. A request after an earlier
     * decision starts clean: who decided, when and their note are taken off.
     *
     * Whether the quote is the requester's, and whether it needs an approval at all, is the caller's to
     * check (the acceptance of a quote).
     *
     * @param array<array-key, mixed> $excess What Customer\Mandates\MandateExcess::of() answered: reason
     *                                        (which ceiling), limit (the ceiling, net) and text (the
     *                                        sentence for people)
     * @param string $note What the requester wants the approvers to know
     * @return KenedoObject|null The `#__cbx_quote` row as it is now; null for a quote that is not there
     */
    #[LegacyName('ConfigboxCommerce2Mandate::requestApproval')]
    public function request(int $quoteId, int $requesterPartyId, array $excess, string $note = ''): ?KenedoObject
    {
        $reason = $excess['reason'] ?? null;
        $limit = $excess['limit'] ?? null;
        $text = $excess['text'] ?? null;
        $now = $this->getNow();
        $note = \trim($note);

        $this->database->run(
            'UPDATE `#__cbx_quote` SET
                `approval_status` = :status,
                `approval_reason` = :reason,
                `approval_limit_net` = :limitNet,
                `approval_requested_by_party_id` = :requester,
                `approval_requested_at` = :now,
                `approval_decided_by_party_id` = NULL,
                `approval_decided_at` = NULL,
                `approval_decision_note` = NULL,
                `approval_note` = :note
            WHERE `id` = :id',
            [
                'status' => self::PENDING,
                'reason' => \is_scalar($reason) ? (string) $reason : '',
                'limitNet' => \round(\is_scalar($limit) ? (float) $limit : 0.0, 4),
                'requester' => $requesterPartyId,
                'now' => $now,
                'note' => ($note !== '') ? \mb_substr($note, 0, 2000) : null,
                'id' => $quoteId,
            ]
        );

        $this->touchQuote($quoteId);

        $row = $this->database->getRow('SELECT * FROM `#__cbx_quote` WHERE `id` = :id', ['id' => $quoteId]);
        $quote = ($row !== null) ? new KenedoObject($row) : null;

        if ($quote !== null) {
            $this->mails->tellApprovers($quote, \is_scalar($text) ? (string) $text : '');
        }

        $this->emit($quoteId, ['reason' => $reason, 'limitNet' => $this->formatAmount($limit)], $now);

        return $quote;
    }

    /**
     * @return string The time of the request, as the tables store it
     */
    protected function getNow(): string
    {
        return (string) KenedoTimeHelper::getFormattedOnly('now', 'datetime');
    }

    protected function touchQuote(int $quoteId): void
    {
        $this->changeTimes->touchQuotes($quoteId);
    }

    /**
     * @return mixed The amount as the API writes amounts ("15000.00"); null for none
     */
    protected function formatAmount(mixed $amount): mixed
    {
        return ConfigboxApiRepresentation::decimal($amount);
    }

    /**
     * Tells the store's observers (onConfigboxCommerceEvent) and its webhooks that a quote waits.
     *
     * @param array<string, mixed> $context
     * @param string $keyPart Makes the delivery's key: one per request of the quote
     */
    protected function emit(int $quoteId, array $context, string $keyPart): void
    {
        $this->webhooks->emit(WebhookEvents::QUOTE_APPROVAL_REQUESTED, $quoteId, [], $context, $keyPart);
    }
}
