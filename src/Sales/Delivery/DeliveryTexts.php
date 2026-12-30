<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Delivery;

use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * The words about a delivery option that the checkout, the order's pages, its e-mails and the back office share.
 */
class DeliveryTexts
{
    /**
     * The line under an option's title: the carrier and how long it takes ("Freight forwarder · about 4 working days
     * after dispatch"); for a pick-up the carrier and where ("Collection · Hafenstraße 12, 4020 Linz").
     *
     * @return list<string> The facts, for the caller to join
     */
    public function getFacts(DeliveryOption $option): array
    {
        $facts = [];

        if ($option->carrier !== '') {
            $facts[] = $option->carrier;
        }

        if ($option->isPickup) {
            if ($option->pickupAddress !== '') {
                $facts[] = $option->pickupAddress;
            }
        } elseif ($option->deliveryDays !== null && $option->deliveryDays > 0) {
            $facts[] = ($option->deliveryDays === 1)
                ? KText::_('CBX_DELIVERY_DAY', 'about one working day after dispatch')
                : \sprintf(KText::_('CBX_DELIVERY_DAYS', 'about %s working days after dispatch'), (string) $option->deliveryDays);
        }

        if ($option->asQuoted) {
            $facts[] = KText::_('CBX_DELIVERY_AS_QUOTED', 'As quoted');
        }

        return $facts;
    }

    /**
     * @return string The facts as one line, joined by a middle dot
     */
    public function getFactsLine(DeliveryOption $option): string
    {
        return \implode("\u{00A0}· ", $this->getFacts($option));
    }

    /**
     * @return string "Pick-up at" for a pick-up, else "Delivery address": the heading of where the order goes
     */
    public function getPlaceLabel(?DeliveryOption $option, string $default): string
    {
        return ($option !== null && $option->isPickup) ? KText::_('CBX_DELIVERY_PICKUP_AT', 'Pick-up at') : $default;
    }
}
