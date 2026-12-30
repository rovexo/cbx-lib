<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Delivery;

use Rovexo\CbxCore\Sales\Shipping\Parcels\Parcel;

/**
 * What the delivery options are asked for: the cart (or the document), where it goes, and who buys.
 */
class DeliveryContext
{
    /** @var int The cart, 0 for a quote priced in the back office */
    public int $cartId = 0;

    /** @var string quote | order | '' while it is a cart */
    public string $documentType = '';

    public int $documentId = 0;

    /** @var float In the store's weight unit */
    public float $weight = 0.0;

    /** @var list<Parcel> Kilograms and centimetres; a side of 0 where the store entered no size */
    public array $parcels = [];

    /** @var int The delivery country, 0 while none is known */
    public int $countryId = 0;

    /** @var string ISO 3166-1 alpha-2 */
    public string $countryCode = '';

    public string $countryName = '';

    public int $stateId = 0;

    /** @var string The state's code as the address has it ("NY", "US-NY"), '' for none */
    public string $stateCode = '';

    public string $street = '';

    public string $city = '';

    public string $postalCode = '';

    /** @var object|null How the order is taxed for its addresses (ConfigboxTaxTreatment's answer), null where not decided */
    public ?object $treatment = null;

    /** @var object|null The customer as the classic checkout knows them (the cart's userInfo), for the classic methods' own rules */
    public ?object $customer = null;

    /** @var string private | company | '' */
    public string $buyerType = '';

    /** @var bool False for somebody who may not see prices: the options carry none then */
    public bool $showPrices = true;

    public function hasAddress(): bool
    {
        return $this->countryId > 0;
    }
}
