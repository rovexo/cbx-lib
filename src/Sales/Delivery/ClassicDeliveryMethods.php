<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Delivery;

use KenedoObserver;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Texts\RecordTexts;

/**
 * The store's shipping methods as the classic checkout finds them: by the delivery country's zone and the cart's
 * weight (ConfigboxModelDelivery::getDeliveryOptions(), asked through its event onConfigboxGetDeliveryOptions, so a
 * store's `manipulateDeliveryOption()` and observers apply here as there). The rules live there, not here.
 */
class ClassicDeliveryMethods
{
    /** The string types of a shipping method's note for the buyer and of its opening note */
    public const TEXT_NOTE = 48;
    public const TEXT_PICKUP_NOTE = 49;

    /** @var array<string, list<Row>> What getForAddress() found, by what it was asked for */
    protected array $found = [];

    public function __construct(protected RecordTexts $texts)
    {
    }

    /**
     * @param object $address A customer record as the classic checkout has it, with the delivery country in
     *                        shipping_country_id
     * @return list<Row> The methods on offer, cheapest first
     */
    public function getForAddress(int $cartId, object $address, float $weight): array
    {
        // Asked once per request for a cart, an address and a weight: the classic rule prices the records it reads
        // from the cache in place, so a second pass over them would find their price gone
        $key = \md5($cartId . '|' . $weight . '|' . \serialize($address));
        if (isset($this->found[$key])) {
            return $this->found[$key];
        }

        $methods = KenedoObserver::triggerEvent('onConfigboxGetDeliveryOptions', [$cartId, $address, $weight, []], true);

        $rows = [];
        if (\is_array($methods)) {
            foreach ($methods as $method) {
                $row = \is_object($method) ? Row::of($method) : null;
                if ($row !== null) {
                    $rows[] = $row;
                }
            }
        }

        return $this->found[$key] = $rows;
    }

    public function getNote(int $methodId): string
    {
        return $this->texts->get(self::TEXT_NOTE, $methodId);
    }

    public function getPickupNote(int $methodId): string
    {
        return $this->texts->get(self::TEXT_PICKUP_NOTE, $methodId);
    }
}
