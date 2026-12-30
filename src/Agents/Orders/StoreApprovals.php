<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Orders;

use Commerce2QuoteService;
use ConfigboxAgentAccessMail;
use ConfigboxBuyingOptions;
use Exception;
use KenedoTimeHelper;
use KenedoValidationException;
use KLog;
use KText;
use Rovexo\CbxCore\Agents\Access\AgentActivity;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingDetails;
use Rovexo\CbxCore\Sales\Checkout\HostCheckout;
use Rovexo\CbxCore\Sales\Commerce\ChangeTimes\DocumentChangeTimes;
use stdClass;

/**
 * The store's approval of an order that an AI agent places, where the store holds agents' orders
 * (StoreApprovalSettings): the quote stays a quote and waits; the store approves or declines.
 *
 * Approving turns the quote into the order where the customer orders on account. For a customer who pays
 * first (requesterChecksOut()) the quote stays open, approved, and goes to its checkout: the customer is
 * mailed the link, the agent reads it on the quote.
 *
 * Both steps tell the store's observers and webhooks (quote.store_approval_requested,
 * quote.store_approval_decided), write the agent activity and send the mails of ConfigboxAgentAccessMail.
 */
class StoreApprovals
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const DECLINED = 'declined';

    /** Puts a quote back among those that wait, after an approval that could not be carried out */
    protected const WAIT_AGAIN = "UPDATE `#__cbx_quote` SET `store_approval_status` = 'pending', `store_approval_decided_at` = NULL, `store_approval_decided_by_user_id` = NULL, `store_approval_note` = NULL WHERE `id` = :id";

    public function __construct(
        protected Database $database,
        protected HostCheckout $hostCheckout,
        protected QuotePricingDetails $quotes,
        protected AgentActivity $activity,
        protected WebhookEmitter $emitter,
        protected DocumentChangeTimes $changeTimes
    ) {
    }

    /**
     * Holds an agent's order for the store: the quote waits. Tells the store and the person.
     *
     * @param int $requesterPartyId The person the agent acts for
     * @return array{reason: string, limit: null, text: string} What ConfigboxCommerce2ApprovalRequired
     *                                                          carries
     */
    #[LegacyName('ConfigboxAgentAccess::requestStoreApproval')]
    public function request(int $quoteId, int $requesterPartyId): array
    {
        $now = $this->getNow();

        $this->database->run(
            "UPDATE `#__cbx_quote` SET `store_approval_status` = 'pending', `store_approval_requested_at` = :now, `store_approval_decided_at` = NULL, `store_approval_decided_by_user_id` = NULL, `store_approval_note` = NULL WHERE `id` = :id",
            ['now' => $now, 'id' => $quoteId]
        );
        $this->touchQuote($quoteId);

        $quote = $this->quotes->getQuoteRow($quoteId);

        if ($quote !== null) {
            $this->activity->logOrderEvent('agent_order_held', $quote);
        }

        $this->tellAboutRequest($quote, $requesterPartyId);
        $this->emit(WebhookEvents::QUOTE_STORE_APPROVAL_REQUESTED, $quoteId, [], $now);

        return [
            'reason' => 'store_approval',
            'limit' => null,
            'text' => KText::_('AGENT_ORDER_WAITS_FOR_STORE', 'The store looks at every order an AI agent places before it accepts it.'),
        ];
    }

    /**
     * The store approves or declines an agent's order. Only one decision gets through: two people who decide
     * at once make one order.
     *
     * @param string $note The store's message to the customer
     * @param int $byUserId The back-office user who decides
     * @return int The order's id when it was approved and ordered; 0 when it was declined, or approved for a
     *             customer who pays first
     * @throws KenedoValidationException When the quote does not wait (any more), and when the approved quote
     *                                   cannot become an order: it waits again then, and the message says why
     */
    #[LegacyName('ConfigboxAgentAccess::decideStoreApproval')]
    public function decide(int $quoteId, bool $approve, string $note = '', int $byUserId = 0): int
    {
        $now = $this->getNow();
        $note = \trim($note);
        $storedNote = ($note !== '') ? \mb_substr($note, 0, 2000) : null;

        $decided = $this->database->run(
            "UPDATE `#__cbx_quote` SET `store_approval_status` = :status, `store_approval_decided_at` = :now, `store_approval_decided_by_user_id` = :user, `store_approval_note` = :note
            WHERE `id` = :id AND `store_approval_status` = 'pending'",
            ['status' => $approve ? self::APPROVED : self::DECLINED, 'now' => $now, 'user' => $byUserId, 'note' => $storedNote, 'id' => $quoteId]
        );

        if ($decided !== 1) {
            throw new KenedoValidationException(KText::_('AGENT_ORDER_NOT_WAITING', 'This order is not waiting for your approval any more.'));
        }

        $this->touchQuote($quoteId);

        $quote = $this->quotes->getQuoteRow($quoteId);
        $values = Row::of($quote) ?? new Row([]);
        $requesterId = !empty($values->raw('approval_requested_by_party_id')) ? $values->int('approval_requested_by_party_id') : $values->int('author_party_id');
        $orderId = 0;

        // Who asked pays first (not on account): no order before the payment. Approved, the quote is checked
        // out and paid like any quote, by the customer or their agent. On account the approval makes the order
        if ($approve && $this->requesterChecksOut($requesterId)) {
            $blocker = $this->getAcceptBlocker($quote ?? new stdClass());

            if ($blocker !== '') {
                $this->waitAgain($quoteId);

                throw new KenedoValidationException($blocker);
            }
        } elseif ($approve) {
            try {
                $orderId = $this->accept($quoteId, $requesterId);
            } catch (Exception $e) {
                // Could not become an order (the quote ran out meanwhile, say): it waits again, and the store
                // reads why
                $this->waitAgain($quoteId);

                throw new KenedoValidationException($e->getMessage());
            }

            $this->database->run(
                'UPDATE `#__cbx_order` SET `store_approval_note` = :note, `store_approval_decided_at` = :now, `store_approval_decided_by_user_id` = :user WHERE `id` = :id',
                ['note' => $storedNote, 'now' => $now, 'user' => $byUserId, 'id' => $orderId]
            );
            $this->touchOrder($orderId);
        }

        if ($quote !== null) {
            $this->activity->logOrderEvent($approve ? 'agent_order_approved' : 'agent_order_declined', $quote);
        }

        $this->tellAboutDecision($quote, $requesterId, $approve, $orderId);
        $this->emit(WebhookEvents::QUOTE_STORE_APPROVAL_DECIDED, $quoteId, ['approved' => $approve, 'orderId' => ($orderId !== 0) ? $orderId : null], $now);

        KLog::log('Agent order (quote ' . $quoteId . ') was ' . ($approve ? 'approved -> order ' . $orderId : 'declined') . ' by back-office user ' . $byUserId . '.', 'debug');

        return $orderId;
    }

    /**
     * Whether an agent's order that the store approves goes to its customer's checkout instead of becoming
     * the order at once: the person who asked pays first (ConfigboxBuyingOptions::ordersOnAccount(), whose
     * event a store's observer can answer), and the store runs the checkout - not the host.
     *
     * @param int $requesterId The person who asked, as a party
     */
    #[LegacyName('ConfigboxAgentAccess::requesterChecksOut')]
    public function requesterChecksOut(int $requesterId): bool
    {
        if ($this->hostCheckout->isRunByHost()) {
            return false;
        }

        return !$this->ordersOnAccount($requesterId);
    }

    protected function waitAgain(int $quoteId): void
    {
        $this->database->run(self::WAIT_AGAIN, ['id' => $quoteId]);
        $this->touchQuote($quoteId);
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

    protected function touchOrder(int $orderId): void
    {
        $this->changeTimes->touchOrders($orderId);
    }

    /**
     * @return bool Whether the person orders on account
     */
    protected function ordersOnAccount(int $partyId): bool
    {
        return (bool) ConfigboxBuyingOptions::ordersOnAccount($partyId, null);
    }

    /**
     * @return string Why the approved quote cannot go to its checkout; '' when it can
     */
    protected function getAcceptBlocker(object $quote): string
    {
        return (string) Commerce2QuoteService::getAcceptBlocker($quote, true);
    }

    /**
     * Turns the approved quote into the order.
     *
     * @return int The order
     * @throws Exception When the quote cannot become an order
     */
    protected function accept(int $quoteId, int $requesterId): int
    {
        return (int) Commerce2QuoteService::accept($quoteId, $requesterId, null, true, true);
    }

    /**
     * Tells the store that an agent's order waits, and the person that it does.
     */
    protected function tellAboutRequest(?object $quote, int $requesterPartyId): void
    {
        ConfigboxAgentAccessMail::notifyStoreOfOrder($quote, $requesterPartyId);
        ConfigboxAgentAccessMail::tellPersonOrderWaits($quote, $requesterPartyId);
    }

    /**
     * Tells the person what the store decided.
     */
    protected function tellAboutDecision(?object $quote, int $requesterId, bool $approved, int $orderId): void
    {
        ConfigboxAgentAccessMail::tellPersonOrderDecided($quote, $requesterId, $approved, $orderId);
    }

    /**
     * Tells the store's observers (onConfigboxCommerceEvent) and its webhooks.
     *
     * @param array<string, mixed> $context
     * @param string $keyPart Makes the delivery's key: one per event of the quote
     */
    protected function emit(string $event, int $quoteId, array $context, string $keyPart): void
    {
        $this->emitter->emit($event, $quoteId, [], $context, $keyPart);
    }
}
