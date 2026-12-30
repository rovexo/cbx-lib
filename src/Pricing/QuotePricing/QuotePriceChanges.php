<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\QuotePricing;

use ConfigboxApprovalDecidedException;
use KenedoNotFoundException;
use KenedoValidationException;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Pricing\LinePrices\BelowListPrices;
use Rovexo\CbxCore\Pricing\LinePrices\LinePricePermissions;
use Rovexo\CbxCore\Pricing\LinePrices\StoreLinePrices;
use Rovexo\CbxCore\Sales\Approvals\ActingAccount;
use Rovexo\CbxCore\Sales\Approvals\ApprovalDecisions;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;

/**
 * Saving and releasing the prices of a quote - the one way the back-office quote, the storefront pricing page and
 * the approvals page do it.
 *
 * save() keeps the store's own line prices and the quote's discount and tells nobody. release() releases the
 * prices of a quote that waits for them, through the approvals model (ApprovalDecisions::decide(ApprovalTypes::PRICE_RELEASE):
 * first decision wins) and that through the same release service the back office and the API use
 * (Commerce2QuoteService::release()), which tells the person who asked.
 *
 * @see docs/technical/com_configbox_quote_pricing.md
 */
class QuotePriceChanges
{
    /**
     * Why a line's stored reason for its price is not worth showing: the places it was set from, which
     * the page says otherwise ("Own price · who"). Any other reason (an assistant's, an import's) is shown.
     */
    public const SILENT_PRICE_REASONS = ['pricing_page', 'approvals_page', 'approvals', 'admin', 'api'];

    public function __construct(
        protected QuotePricingDetails $details,
        protected LinePricePermissions $permissions,
        protected StoreLinePrices $storePrices,
        protected BelowListPrices $belowList,
        protected ActingAccount $acting,
        protected ApprovalDecisions $decisions
    ) {
    }

    /**
     * The unit prices a form posted (`unit_price[<line id>]`), as the release takes them: a decimal comma
     * read as a point, an empty field left out (the line keeps what it has).
     *
     * @param mixed $posted KRequest::getVar('unit_price')
     * @return array<int, string> line id => unit net
     */
    #[LegacyName('ConfigboxQuotePricing::postedUnitPrices')]
    public function readPostedUnitPrices(mixed $posted): array
    {
        $prices = [];

        foreach ((array) $posted as $lineId => $price) {
            $price = \str_replace(',', '.', \trim(\is_scalar($price) ? (string) $price : (\is_array($price) ? 'Array' : '')));

            if ($price !== '') {
                $prices[(int) $lineId] = $price;
            }
        }

        return $prices;
    }

    /**
     * Saves the store's own line prices and the quote's discount - from the back-office quote, the
     * storefront pricing page and the approvals page alike: who may (LinePricePermissions::getStaffBlocker()),
     * then StoreLinePrices::set(), which checks the store's setting and the quote's state
     * again and records who set which price.
     *
     * @param mixed $postedUnitPrices KRequest::getVar('unit_price') - line id => unit net; '' or the list
     *                                price = back to the list price
     * @param string|false|null $discountPct false: unchanged; '' or null: none; a percentage
     * @param bool $backOffice Whose rules: the back office's (true) or the storefront's
     * @param string $reason pricing_page | approvals_page | admin
     * @return string The warning to show when a price is now below the list price, '' otherwise
     * @throws KenedoValidationException|KenedoNotFoundException
     */
    #[LegacyName('ConfigboxQuotePricing::savePrices')]
    public function save(int $quoteId, mixed $postedUnitPrices, string|false|null $discountPct, bool $backOffice, string $reason): string
    {
        $blocker = $this->permissions->getStaffBlocker($this->details->getQuoteRow($quoteId), $backOffice);

        if ($blocker !== '') {
            throw new KenedoValidationException($blocker);
        }

        $this->storePrices->set($quoteId, (array) $postedUnitPrices, (int) $this->acting->getId(), $discountPct, $reason);

        // Below the list price is the store's call - saved, and said.
        return $this->belowList->getWarning($quoteId);
    }

    /**
     * Releases the prices of a quote that waits for them - from the back-office quote, the storefront
     * pricing page and the approvals page alike. A discount sent along is saved first (where the person may
     * set prices); the release then takes the posted unit prices and the validity, through the approvals
     * model (ApprovalDecisions::decide(ApprovalTypes::PRICE_RELEASE): first decision wins).
     *
     * @param mixed $postedUnitPrices KRequest::getVar('unit_price')
     * @param string|null $discountPct null: not sent
     * @param string $validUntil Y-m-d, '' for the store's default validity
     * @return string The below-list warning, '' for none
     * @throws ConfigboxApprovalDecidedException|KenedoValidationException
     */
    #[LegacyName('ConfigboxQuotePricing::releasePrices')]
    public function release(int $quoteId, mixed $postedUnitPrices, ?string $discountPct, string $validUntil, bool $backOffice, string $reason): string
    {
        if ($discountPct !== null && $this->permissions->getStaffBlocker($this->details->getQuoteRow($quoteId), $backOffice) === '') {
            $this->storePrices->set($quoteId, [], (int) $this->acting->getId(), $discountPct, $reason);
        }

        $this->decisions->decide(ApprovalTypes::PRICE_RELEASE, $quoteId, true, '', [
            'unit_prices' => $this->readPostedUnitPrices($postedUnitPrices),
            'valid_until' => \trim($validUntil),
            'reason' => $reason,
        ]);

        return $this->belowList->getWarning($quoteId);
    }
}
