<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use Commerce2QuoteService;

/**
 * What the approvals ask the quotes: how the store prices them, releasing and declining one that waits for
 * prices, a party as quotes show it, and which quotes a person may see.
 *
 * It asks the class from before the namespaces (Commerce2QuoteService). A store replaces this class with
 * `CbxCustom\Sales\Approvals\StoreQuotes`.
 */
class StoreQuotes
{
    /** A declined request for prices that is final */
    public const DECLINE_FINAL = Commerce2QuoteService::DECLINE_FINAL;

    /** A declined request for prices that goes back to the buyer to change and send again */
    public const DECLINE_RETURN = Commerce2QuoteService::DECLINE_RETURN;

    /**
     * @return bool Whether the store prices quotes on request when nothing narrower says otherwise
     */
    public function pricesOnRequest(): bool
    {
        return Commerce2QuoteService::getStorePricingMode() === 'on_request';
    }

    /**
     * @return string The party's name as quotes show it; '' for a party that is not there
     */
    public function getPartyName(int $partyId): string
    {
        $party = Commerce2QuoteService::projectParty($partyId);
        $name = \is_array($party) ? ($party['name'] ?? null) : null;

        return \is_scalar($name) ? (string) $name : '';
    }

    /**
     * Releases a quote with the store's prices.
     *
     * @param array<array-key, mixed> $unitPrices Line id => unit net price
     * @param string                  $validUntil Y-m-d; '' for the store's default validity
     * @return mixed The quote as the store sees it
     */
    public function release(int $quoteId, array $unitPrices, string $validUntil, int $byAccountId, string $reason): mixed
    {
        // The approvals passed NULL for no day; the quotes read NULL and '' alike
        return Commerce2QuoteService::release($quoteId, $unitPrices, $validUntil, $byAccountId, $reason);
    }

    /**
     * Declines a request for prices.
     *
     * @param string $outcome DECLINE_FINAL or DECLINE_RETURN
     * @return mixed The quote as the store sees it
     */
    public function decline(int $quoteId, string $message, string $outcome, int $byAccountId): mixed
    {
        return Commerce2QuoteService::decline($quoteId, $message, $outcome, $byAccountId);
    }

    /**
     * @return string The condition for "a quote this party may see", with its values in it
     */
    public function getVisibilityCondition(int $partyId): string
    {
        $condition = Commerce2QuoteService::visibilityCondition($partyId, '', 'quote');

        return \is_scalar($condition) ? (string) $condition : '';
    }
}
