<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Delivery;

use KenedoObserver;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Store\Places\Countries;

/**
 * Delivery methods in the Commerce checkout: the ONE place that says which methods an order can have, which one is
 * chosen at first, whether a posted choice holds, and what it costs. The checkout page, its summary, placing the
 * order, the freeze, quote pricing in the back office and the API all ask here.
 *
 * Which methods fit is the classic checkout's rule (the delivery country's zone, the cart's weight -
 * ClassicDeliveryMethods); a store adds kinds of its own (DeliverySources). The tax follows the delivery country as
 * the order's lines do, a pick-up the store's (DeliveryTaxes). Customer-group and partner discounts are taken from
 * the goods only: the delivery is charged at its price.
 *
 * Events (KenedoObserver):
 *  - onCbxDeliveryBeforeOffer(array &$options, DeliveryContext $context): before the options are offered - add,
 *    remove or reprice (DeliveryOption::setPrice()); the options are taxed and sorted afterwards.
 *  - onCbxDeliveryChosen(DeliveryOption $option, DeliveryContext $context): an order is about to be placed with
 *    this option (the buyer's choice, checked). Throw a KenedoValidationException to refuse it.
 *  - onCbxDeliveryBeforeFreeze(DeliveryOption &$option, string $documentType, int $documentId): before the
 *    delivery line is written onto a quote or an order (DeliveryLines).
 *
 * With the store's switch off (DeliverySettings::isEnabled()) every answer is "off" and nothing here touches a
 * checkout or a document.
 */
class DeliveryMethods
{
    public function __construct(
        protected DeliverySettings $settings,
        protected DeliverySources $sources,
        protected DeliveryTaxes $taxes,
        protected Countries $countries,
        protected DeliveryParcels $parcels
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->settings->isEnabled();
    }

    /**
     * The context of a cart's checkout.
     *
     * @param object|null             $cart      ConfigboxModelCart::getCartDetails(): id, weight, userInfo
     * @param array<array-key, mixed> $address   The delivery address: country_code, city, postal_code (a typed address
     *                                           or an address snapshot); empty for none
     * @param object|null             $treatment ConfigboxTaxTreatment's answer for the order's addresses
     */
    public function getCartContext(?object $cart, array $address, ?object $treatment, string $buyerType = '', bool $showPrices = true): DeliveryContext
    {
        $context = new DeliveryContext();
        $cartRow = ($cart !== null) ? new Row(\get_object_vars($cart)) : new Row([]);
        $context->cartId = $cartRow->int('id');
        $context->weight = $cartRow->float('weight');
        $context->parcels = $this->parcels->getOfCart($cart);
        $customer = $cartRow->raw('userInfo');
        $context->customer = \is_object($customer) ? $customer : null;
        $context->treatment = $treatment;
        $context->buyerType = $buyerType;
        $context->showPrices = $showPrices;
        $this->setAddress($context, $address);

        return $context;
    }

    /**
     * Puts the delivery address into a context. A typed address counts once it names a country and a postal code
     * or a city: before that the checkout shows its hint, not options for the country the form starts with.
     *
     * @param array<array-key, mixed> $address country_code, city, postal_code, optionally state_id,
     *                                         subdivision_code, line1
     */
    public function setAddress(DeliveryContext $context, array $address): void
    {
        $row = new Row($address);
        $code = \strtoupper(\trim($row->string('country_code')));
        $context->city = \trim($row->string('city'));
        $context->postalCode = \trim($row->string('postal_code'));
        $context->countryCode = '';
        $context->countryId = 0;
        $context->countryName = '';
        $context->stateId = $row->int('state_id');
        $context->stateCode = \trim($row->string('subdivision_code'));
        $context->street = \trim($row->string('line1'));

        if ($code === '' || ($context->city === '' && $context->postalCode === '')) {
            return;
        }

        $countryId = $this->countries->getIdByCode($code);
        if ($countryId === null) {
            return;
        }

        $context->countryCode = $code;
        $context->countryId = $countryId;
        $context->countryName = $this->countries->getName($countryId);
    }

    /**
     * The options for a context, priced and in the order they are shown: cheapest first, a pick-up after the
     * deliveries, equal prices in the store's order.
     *
     * @return array<string, DeliveryOption> By key
     */
    public function getOptions(DeliveryContext $context): array
    {
        return $this->isEnabled() ? $this->getOptionsFor($context) : [];
    }

    /**
     * The options for a context whatever the store's switch says: for the person who prices a quote, who adds the
     * delivery where the buyer chose none (QuoteDelivery).
     *
     * @return array<string, DeliveryOption> By key
     */
    public function getOptionsFor(DeliveryContext $context): array
    {
        if (!$context->hasAddress()) {
            return [];
        }

        $options = [];
        foreach ($this->sources->getSources() as $source) {
            foreach ($source->getOptions($context) as $option) {
                $options[] = $option;
            }
        }

        // A store steps in: add, remove, reprice
        KenedoObserver::triggerEvent('onCbxDeliveryBeforeOffer', [&$options, $context]);

        $byKey = [];
        foreach ($options as $option) {
            if (!$option instanceof DeliveryOption || $option->key === '') {
                continue;
            }
            $this->taxes->apply($option, $context->treatment);
            $option->weight = $context->weight;
            $byKey[$option->key] = $option;
        }

        \uasort($byKey, static function (DeliveryOption $a, DeliveryOption $b): int {
            return [$a->isPickup, \round($a->gross, 2), $a->ordering, $a->key] <=> [$b->isPickup, \round($b->gross, 2), $b->ordering, $b->key];
        });

        return $byKey;
    }

    /**
     * The option chosen at first, by the store's rule: the cheapest delivery, the first in the store's list, or none
     * (the buyer must choose). A pick-up is never chosen for the buyer - unless it is the only option, where there
     * is nothing to choose.
     *
     * @param array<string, DeliveryOption> $options
     */
    public function pickDefault(array $options): ?DeliveryOption
    {
        if (\count($options) === 1) {
            return \reset($options);
        }

        $deliveries = \array_filter($options, static fn (DeliveryOption $option): bool => !$option->isPickup);
        $rule = $this->settings->getPreselectRule();

        if ($rule === DeliverySettings::RULE_NONE || $deliveries === []) {
            return null;
        }

        if ($rule === DeliverySettings::RULE_FIRST) {
            \uasort($deliveries, static fn (DeliveryOption $a, DeliveryOption $b): int => [$a->ordering, $a->key] <=> [$b->ordering, $b->key]);
        }

        // getOptions() sorted them cheapest first
        return \reset($deliveries);
    }

    /**
     * What the checkout's Delivery section shows for a context and the choice the form holds.
     *
     * @param string $postedKey The option the buyer chose ('' for none yet)
     * @param string $postedTitle The title of that option as the page showed it: named when it is gone
     */
    public function getOffer(DeliveryContext $context, string $postedKey = '', string $postedTitle = ''): DeliveryOffer
    {
        $offer = new DeliveryOffer($context);

        if (!$this->isEnabled()) {
            return $offer;
        }

        if (!$context->hasAddress()) {
            $offer->state = DeliveryOffer::STATE_NO_ADDRESS;

            return $offer;
        }

        $offer->options = $this->getOptions($context);

        if ($offer->options === []) {
            // No method fits: no order online (a quote request, the contact link), or the order is taken and the
            // cost told later - the store's choice
            $offer->state = ($this->settings->getNoMethodRule() === DeliverySettings::NO_METHOD_LATER)
                ? DeliveryOffer::STATE_LATER
                : DeliveryOffer::STATE_NONE;

            return $offer;
        }

        $offer->state = DeliveryOffer::STATE_OFFERED;

        if ($postedKey !== '' && isset($offer->options[$postedKey])) {
            $offer->chosen = $offer->options[$postedKey];
        } else {
            $offer->chosen = $this->pickDefault($offer->options);
            // What the buyer had chosen is not offered for this address: said at the section, never a silent change
            if ($postedKey !== '') {
                $offer->goneTitle = ($postedTitle !== '') ? $postedTitle : $postedKey;
                $offer->goneKey = $postedKey;
            }
        }

        $offer->choiceMissing = ($offer->chosen === null);

        return $offer;
    }

    /**
     * The option an order is placed with. Never trusts the page: the options are asked again, and the posted choice
     * has to be one of them. A buyer who posted none gets the default where there is one (one method only, or the
     * store's rule chose it and the page showed it chosen).
     *
     * @return DeliveryOption|null Null with the switch off, and where no method fits the address and the store takes
     *                             the order all the same (isCostToldLater()): the order carries no delivery line
     * @throws DeliveryChoiceRefused Where the order cannot be placed: no address, no method for it (unless the store
     *                               tells the cost later), a choice that is not offered (any more), or none made where
     *                               the buyer must choose
     */
    public function choose(DeliveryContext $context, string $postedKey): ?DeliveryOption
    {
        $offer = $this->getOffer($context, $postedKey);

        if ($offer->state === DeliveryOffer::STATE_OFF) {
            return null;
        }

        if ($offer->state === DeliveryOffer::STATE_NO_ADDRESS) {
            throw new DeliveryChoiceRefused(DeliveryChoiceRefused::NO_ADDRESS, $offer);
        }

        // No method, and the store takes the order: nothing to choose and nothing to refuse. A choice that came
        // with the form (a method of the address before) is dropped; the page said so (STATE_LATER)
        if ($offer->state === DeliveryOffer::STATE_LATER) {
            return null;
        }

        if ($offer->state === DeliveryOffer::STATE_NONE) {
            throw new DeliveryChoiceRefused(DeliveryChoiceRefused::NO_METHOD, $offer);
        }

        if ($offer->goneTitle !== '') {
            throw new DeliveryChoiceRefused(DeliveryChoiceRefused::GONE, $offer);
        }

        if ($offer->chosen === null) {
            throw new DeliveryChoiceRefused(DeliveryChoiceRefused::NOT_CHOSEN, $offer);
        }

        // A store's own check; a KenedoValidationException refuses the order with its message
        KenedoObserver::triggerEvent('onCbxDeliveryChosen', [$offer->chosen, $context]);

        return $offer->chosen;
    }

    /**
     * Whether an order for this context is taken without a delivery line and the buyer is told the delivery cost
     * later: the switch is on, the address is known, no method fits it, and the store chose "Take the order and
     * tell the cost later" (Settings, Shipping). The freeze marks such an order (DeliveryLines::markCostToldLater()).
     */
    public function isCostToldLater(DeliveryContext $context): bool
    {
        return $this->getOffer($context)->isCostToldLater();
    }

    /**
     * An option as others may see it (the API, a page's data): without amounts for somebody who may not see prices.
     *
     * @return array<string, mixed>
     */
    public function toPublicRecord(DeliveryOption $option, DeliveryContext $context): array
    {
        $record = [
            'key' => $option->key,
            'kind' => $option->kind,
            'title' => $option->title,
            'carrier' => $option->carrier,
            'note' => $option->note,
            'deliveryDays' => $option->deliveryDays,
            'isPickup' => $option->isPickup,
            'pickupAddress' => $option->pickupAddress,
            'pickupNote' => $option->pickupNote,
        ];

        if ($context->showPrices) {
            $record['net'] = $option->net;
            $record['taxRate'] = $option->taxRate;
            $record['tax'] = $option->tax;
            $record['gross'] = $option->gross;
        }

        return $record;
    }
}
