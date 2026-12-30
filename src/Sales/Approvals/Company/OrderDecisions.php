<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Company;

use Commerce2QuoteService;
use ConfigboxCommerce2ApprovalRequired;
use Exception;
use KenedoNotFoundException;
use KenedoObject;
use KenedoTimeHelper;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Commerce\ChangeTimes\DocumentChangeTimes;

/**
 * The decision about an order that waits for an approval above somebody's mandate (OrderApprovals).
 *
 * Approving is what turns the quote into the order - where the requester orders on account. For a requester
 * who pays first (ApprovalRequesters::checksOut()) no order is made before the payment: the quote is
 * approved, and the requester checks it out and pays like any quote. Declining leaves the quote as it is.
 *
 * Only one decision gets through: two approvers who decide at once make one order. An approval that cannot
 * be carried out (the quote ran out meanwhile, say) is taken back: the quote waits again.
 *
 * Whoever asked is told by e-mail (ApprovalMails), the store's observers and webhooks by
 * quote.approval_decided.
 */
class OrderDecisions
{
    /** Puts a quote back among those that wait, after an approval that could not be carried out */
    protected const WAIT_AGAIN = "UPDATE `#__cbx_quote` SET `approval_status` = 'pending', `approval_decided_by_party_id` = NULL, `approval_decided_at` = NULL WHERE `id` = :id";

    public function __construct(
        protected Database $database,
        protected DecisionRights $rights,
        protected ApprovalRequesters $requesters,
        protected ApprovalMails $mails,
        protected DocumentChangeTimes $changeTimes,
        protected WebhookEmitter $webhooks
    ) {
    }

    /**
     * @param int $partyId Who decides
     * @param string $note What the decider wants the requester to know
     * @param bool $viaConnection Whether an AI agent decides for the person
     * @return int The order's id when it was approved and ordered; 0 when it was declined, or approved for a
     *             requester who pays first
     * @throws KenedoNotFoundException When there is no such quote among those the person may see
     * @throws KenedoValidationException When the person may not decide it (DecisionRights), when it does not
     *                                   wait any more, and when the approved quote cannot be ordered: it
     *                                   waits again then. A ConfigboxCommerce2ApprovalRequired with the
     *                                   reason store_approval is no refusal: the approval stands, and the
     *                                   store looks at the order now
     */
    #[LegacyName('ConfigboxCommerce2Mandate::decide')]
    public function decide(int $quoteId, int $partyId, bool $approve, string $note = '', bool $viaConnection = false): int
    {
        $quote = $this->findVisible($quoteId, $partyId);

        if ($quote === null) {
            throw new KenedoNotFoundException('There is no quote with ID ' . $quoteId . '.');
        }

        $blocker = $this->rights->getBlocker($quote, $partyId, $viaConnection);

        if ($blocker !== '') {
            throw new KenedoValidationException($blocker);
        }

        $now = $this->getNow();

        // Conditional, so two approvers who decide at once make one order
        $decided = $this->database->run(
            "UPDATE `#__cbx_quote` SET
                `approval_status` = :status,
                `approval_decided_by_party_id` = :decider,
                `approval_decided_at` = :now,
                `approval_decision_note` = :note
            WHERE `id` = :id AND `approval_status` = 'pending'",
            [
                'status' => $approve ? OrderApprovals::APPROVED : OrderApprovals::DECLINED,
                'decider' => $partyId,
                'now' => $now,
                'note' => (\trim($note) !== '') ? \mb_substr(\trim($note), 0, 2000) : null,
                'id' => $quoteId,
            ]
        );

        if ($decided !== 1) {
            throw new KenedoValidationException(KText::_('COMMERCE2_APPROVAL_NOT_PENDING', 'This quote is not waiting for an approval.'));
        }

        $this->touchQuote($quoteId);

        $orderId = 0;

        // Who asked pays first (not on account): no order before the payment. The approval makes the quote
        // approved, and the requester checks it out and pays like any quote - the amount is the quote's, so the
        // checkout asks for no second approval
        if ($approve && $this->requesters->checksOut($quote)) {
            $blocker = $this->getAcceptBlocker($quote);

            if ($blocker !== '') {
                // It cannot be ordered (it ran out meanwhile, say): it waits again and does not claim an approval
                // that leads nowhere
                $this->waitAgain($quoteId);

                throw new KenedoValidationException($blocker);
            }
        } elseif ($approve) {
            try {
                // The approver's own mandate was just checked; the conversion itself is the ordinary one
                $orderId = $this->accept($quoteId, $partyId);
            } catch (Exception $e) {
                // The person approved, and now the store looks at it (it holds AI agents' orders): the approval
                // stands, the order is not there yet. Said like any other order that waits
                if ($e instanceof ConfigboxCommerce2ApprovalRequired && ($e->excess['reason'] ?? null) === 'store_approval') {
                    throw $e;
                }

                // Could not become an order (it ran out meanwhile, say): it waits again and does not claim an
                // approval that produced nothing
                $this->waitAgain($quoteId);

                throw $e;
            }
        }

        $this->mails->tellRequester($quote, $approve, $partyId, $note, $orderId);

        $this->emit($quoteId, ['approved' => $approve, 'note' => ($note !== '') ? $note : null, 'orderId' => ($orderId !== 0) ? $orderId : null], $now);

        return $orderId;
    }

    protected function waitAgain(int $quoteId): void
    {
        $this->database->run(self::WAIT_AGAIN, ['id' => $quoteId]);
        $this->touchQuote($quoteId);
    }

    /**
     * @return KenedoObject|null The `#__cbx_quote` row; null when there is none the person may see
     */
    protected function findVisible(int $quoteId, int $partyId): ?KenedoObject
    {
        $row = $this->database->getRow('SELECT * FROM `#__cbx_quote` WHERE `id` = ' . $quoteId . ' AND ' . $this->getVisibilityCondition($partyId));

        return ($row !== null) ? new KenedoObject($row) : null;
    }

    /**
     * @return string The condition for "a quote this person may see", with its values in it
     */
    protected function getVisibilityCondition(int $partyId): string
    {
        return (string) Commerce2QuoteService::visibilityCondition($partyId, '', 'quote');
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
     * @return string Why the approved quote cannot go to its checkout; '' when it can
     */
    protected function getAcceptBlocker(object $quote): string
    {
        return (string) Commerce2QuoteService::getAcceptBlocker($quote);
    }

    /**
     * Turns the approved quote into the order, for the approver.
     *
     * @return int The order
     * @throws Exception When the quote cannot become an order
     */
    protected function accept(int $quoteId, int $partyId): int
    {
        return (int) Commerce2QuoteService::accept($quoteId, $partyId, null, true);
    }

    /**
     * Tells the store's observers (onConfigboxCommerceEvent) and its webhooks what was decided.
     *
     * @param array<string, mixed> $context
     * @param string $keyPart Makes the delivery's key: one per decision of the quote
     */
    protected function emit(int $quoteId, array $context, string $keyPart): void
    {
        $this->webhooks->emit(WebhookEvents::QUOTE_APPROVAL_DECIDED, $quoteId, [], $context, $keyPart);
    }
}
