<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Delivery;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Store\Places\Countries;

/**
 * The delivery of a document that is being made from a cart (Commerce2FreezeService::freeze() calls freeze() once
 * the goods' lines are written): which delivery the new document gets, its line, and the order's own note of it.
 *
 *  - the store's switch is off: none, the document is as it always was;
 *  - the spec names a DeliveryOption (->delivery): that one - the buyer's choice, checked by the checkout;
 *  - the spec says false: none, on purpose;
 *  - an order placed another way (the API, an AI agent - no choice came with it): the store's default for the
 *    order's delivery address, none where no method fits or the store's rule leaves the choice to the buyer;
 *  - a quote: none. The person pricing the quote adds the delivery;
 *  - an import carries none.
 *
 * An order without a method whose address no method fits, in a store that takes such orders (Settings, Shipping:
 * "When no method fits the address" - "Take the order and tell the cost later"), gets no line and is marked
 * (DeliveryLines::markCostToldLater()).
 */
class DeliveryFreeze
{
    public function __construct(
        protected DeliveryMethods $methods,
        protected DeliveryLines $lines,
        protected Countries $countries
    ) {
    }

    /**
     * Writes the delivery of a new document.
     *
     * @param object      $spec      What the document is made from (Commerce2FreezeService::freeze()): ->delivery
     *                               (a DeliveryOption, false, or not set), ->source ('native' unless it is an import)
     * @param object|null $cart      ConfigboxModelCart::getCartDetails(): id, weight, userInfo
     * @param object      $document  The new document's record: id and its address snapshots
     * @param object|null $treatment How the document's customer is taxed (ConfigboxTaxTreatment)
     * @return DeliveryOption|null The delivery as it was written (a store's observer may have changed it:
     *                             onCbxDeliveryBeforeFreeze) - its net and tax go into the document's totals. Null
     *                             for a document without a delivery line
     */
    public function freeze(object $spec, ?object $cart, object $document, ?object $treatment, bool $isQuote): ?DeliveryOption
    {
        $documentType = $isQuote ? 'quote' : 'order';
        $documentId = (new Row(\get_object_vars($document)))->int('id');
        $delivery = $this->getDeliveryFor($spec, $cart, $document, $treatment, $isQuote);

        if ($delivery !== null) {
            $treatmentRow = Row::of($treatment);
            $isExempt = ($treatmentRow !== null && $treatmentRow->bool('exempt'));
            $this->lines->write(
                $documentType,
                $documentId,
                $delivery,
                $this->getJurisdiction($treatment, $cart),
                $isExempt ? 'exempt' : 'taxable',
                ($treatmentRow !== null) ? $treatmentRow->string('kind') : ''
            );

            return $this->lines->find($documentType, $documentId);
        }

        if ($this->isCostToldLater($spec, $cart, $document, $treatment, $isQuote)) {
            $this->lines->markCostToldLater($documentId);
        }

        return null;
    }

    /**
     * The delivery a new document gets, see the class.
     */
    public function getDeliveryFor(object $spec, ?object $cart, object $document, ?object $treatment, bool $isQuote): ?DeliveryOption
    {
        if (!$this->methods->isEnabled()) {
            return null;
        }

        $specRow = new Row(\get_object_vars($spec));

        if ($specRow->raw('delivery') !== null) {
            $named = $specRow->raw('delivery');

            return ($named instanceof DeliveryOption) ? $named : null;
        }

        if ($isQuote || $this->isImport($specRow)) {
            return null;
        }

        return $this->methods->pickDefault($this->methods->getOptions($this->getContext($cart, $document, $treatment)));
    }

    /**
     * Whether a new order is one the store takes without a delivery method and tells the delivery cost later: the
     * store offers delivery methods in the checkout, none fits the order's delivery address, and the store chose
     * "Take the order and tell the cost later" - asked for the order's own address, never taken from the page.
     * Never a quote or an import, and never an order whose spec names a method.
     */
    public function isCostToldLater(object $spec, ?object $cart, object $document, ?object $treatment, bool $isQuote): bool
    {
        $specRow = new Row(\get_object_vars($spec));

        if ($isQuote || $this->isImport($specRow) || $specRow->raw('delivery') instanceof DeliveryOption) {
            return false;
        }

        if (!$this->methods->isEnabled()) {
            return false;
        }

        return $this->methods->isCostToldLater($this->getContext($cart, $document, $treatment));
    }

    protected function isImport(Row $spec): bool
    {
        return $spec->has('source') && $spec->string('source') !== 'native';
    }

    /**
     * The context of the document's own delivery address: its shipping address snapshot, else the billing one.
     */
    protected function getContext(?object $cart, object $document, ?object $treatment): DeliveryContext
    {
        $documentRow = new Row(\get_object_vars($document));
        $snapshot = $documentRow->string('shipping_address_snapshot');
        if ($snapshot === '') {
            $snapshot = $documentRow->string('billing_address_snapshot');
        }
        $address = \json_decode($snapshot, true);

        return $this->methods->getCartContext($cart, \is_array($address) ? $address : [], $treatment);
    }

    /**
     * What the document's tax rows say for the delivery line, as for the goods' lines: the id of the country the
     * document is taxed for, else the cart's delivery country, '' if unknown.
     */
    protected function getJurisdiction(?object $treatment, ?object $cart): string
    {
        $treatmentRow = Row::of($treatment);
        $code = ($treatmentRow !== null) ? $treatmentRow->string('deliveryCountryCode') : '';

        if ($code !== '') {
            // Northern Ireland is taxed by the EU's rules and is a part of the United Kingdom in the store's countries
            $countryId = $this->countries->getIdByCode(($code === 'XI') ? 'GB' : $code);
            if ($countryId !== null && $countryId !== 0) {
                return (string) $countryId;
            }
        }

        $cartRow = Row::of($cart);
        $customer = ($cartRow !== null) ? Row::of(\is_object($cartRow->raw('userInfo')) ? $cartRow->raw('userInfo') : null) : null;
        $countryId = ($customer !== null) ? $customer->int('shipping_country_id') : 0;

        return ($countryId !== 0) ? (string) $countryId : '';
    }
}
