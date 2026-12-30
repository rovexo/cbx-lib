<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Delivery;

use Commerce2FreezeService;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Pricing\LinePrices\LinePriceTotals;

/**
 * The delivery of a quote. A buyer who asks for a quote chooses no delivery method; the person who prices the quote
 * adds one: a method the store offers for the quote's delivery address and weight (DeliveryMethods), or a line of
 * its own words and price. It is a line of the quote (DeliveryLines), so the quote's totals, its document and the
 * order made from it carry it; the quote's checkout shows it fixed, "As quoted".
 *
 * Works whether or not the store offers delivery methods in the checkout: the methods come from the same rules.
 */
class QuoteDelivery
{
    public function __construct(
        protected Database $database,
        protected DeliveryMethods $methods,
        protected DeliveryLines $lines,
        protected DeliveryTaxes $taxes,
        protected LinePriceTotals $totals,
        protected DeliveryParcels $parcels
    ) {
    }

    /**
     * The context of a quote: its delivery address (else the billing address), the weight of its goods and how its
     * customer is taxed.
     */
    public function getContext(int $quoteId): DeliveryContext
    {
        $quote = $this->database->getRow('SELECT * FROM `#__cbx_quote` WHERE `id` = :id', ['id' => $quoteId]) ?? [];
        $row = new Row($quote);

        $address = \json_decode($row->string('shipping_address_snapshot'), true);
        if (!\is_array($address) || empty($address['country_code'])) {
            $address = \json_decode($row->string('billing_address_snapshot'), true);
        }

        $weight = 0.0;
        $lines = $this->database->getRows('SELECT `id`, `product_snapshot`, `line_kind`, `quantity` FROM `#__cbx_quote_line` WHERE `quote_id` = :id', ['id' => $quoteId]);
        foreach ($lines as $line) {
            $snapshot = ($line['line_kind'] ?? null) === DeliveryOption::LINE_KIND ? null : \json_decode((string) ($line['product_snapshot'] ?? ''), true);
            // The snapshot has the weight of one piece
            $quantity = \is_numeric($line['quantity'] ?? null) ? \max(1, (int) $line['quantity']) : 1;
            $weight += (\is_array($snapshot) && \is_numeric($snapshot['weight'] ?? null)) ? (float) $snapshot['weight'] * $quantity : 0.0;
        }

        $treatment = ($quote !== []) ? Commerce2FreezeService::documentTreatment((object) ['id' => 0, 'userInfo' => null, 'user_id' => null], (object) $quote) : null;

        $context = $this->methods->getCartContext((object) ['id' => 0, 'weight' => $weight], \is_array($address) ? $address : [], \is_object($treatment) ? $treatment : null);
        $context->parcels = $this->parcels->getOfLines($lines);
        $context->documentType = 'quote';
        $context->documentId = $quoteId;

        return $context;
    }

    /**
     * The methods the store offers for the quote, whether or not the checkout offers them to buyers.
     *
     * @return array<string, DeliveryOption> By key, cheapest first
     */
    public function getOptions(int $quoteId): array
    {
        return $this->methods->getOptionsFor($this->getContext($quoteId));
    }

    /**
     * The quote's delivery as it stands, null for none.
     */
    public function find(int $quoteId): ?DeliveryOption
    {
        return $this->lines->find('quote', $quoteId);
    }

    /**
     * Puts one of the store's methods onto the quote, in the place of the delivery it has.
     *
     * @return DeliveryOption|null Null when the method is not offered for the quote's address and weight
     */
    public function setMethod(int $quoteId, string $key): ?DeliveryOption
    {
        $context = $this->getContext($quoteId);
        $option = $this->methods->getOptionsFor($context)[$key] ?? null;

        if ($option === null) {
            return null;
        }

        $this->write($quoteId, $option, $context);

        return $option;
    }

    /**
     * Puts a delivery of the store's own words and net price onto the quote, taxed with the store's tax class for
     * deliveries as the quote's lines are taxed.
     *
     * @param int $taxClassId The tax class; 0 for a delivery without tax
     */
    public function setCustom(int $quoteId, string $title, float $net, int $taxClassId): DeliveryOption
    {
        $context = $this->getContext($quoteId);

        $option = new DeliveryOption();
        $option->kind = DeliveryOption::KIND_CUSTOM;
        $option->key = DeliveryOption::KIND_CUSTOM;
        $option->title = \trim($title);
        $option->taxClassId = $taxClassId;
        $option->weight = $context->weight;
        $option->setPrice(\max(0.0, \round($net, 4)), 0.0);
        $this->taxes->apply($option, $context->treatment);

        $this->write($quoteId, $option, $context);

        return $option;
    }

    /**
     * The tax class of a delivery of the store's own words: that of the store's first shipping method, else the
     * store's first tax class; 0 for a store without tax classes.
     */
    public function getDefaultTaxClassId(): int
    {
        $ofMethod = $this->database->getValue("SELECT `taxclass_id` FROM `#__cbx_shipping_methods` WHERE `published` = '1' AND `taxclass_id` > 0 ORDER BY `ordering`, `id` LIMIT 1");
        if ($ofMethod !== null && (int) $ofMethod > 0) {
            return (int) $ofMethod;
        }

        return (int) $this->database->getValue('SELECT `id` FROM `#__cbx_tax_classes` ORDER BY `id` LIMIT 1');
    }

    /**
     * Takes the delivery off the quote.
     *
     * @return bool Whether it had one
     */
    public function remove(int $quoteId): bool
    {
        $removed = $this->lines->remove('quote', $quoteId);
        if ($removed) {
            $this->totals->refresh('quote', $quoteId);
        }

        return $removed;
    }

    protected function write(int $quoteId, DeliveryOption $option, DeliveryContext $context): void
    {
        $treatment = ($context->treatment !== null) ? new Row(\get_object_vars($context->treatment)) : new Row([]);

        $this->lines->write(
            'quote',
            $quoteId,
            $option,
            ($context->countryId > 0) ? (string) $context->countryId : '',
            $treatment->bool('exempt') ? 'exempt' : 'taxable',
            $treatment->string('kind')
        );
        // The quote's totals, taxes by rate and discount from its lines
        $this->totals->refresh('quote', $quoteId);
    }
}
