<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

/**
 * Where a shipment starts or ends, as carriers ask for it.
 */
class Address
{
    /**
     * @param string $countryCode ISO 3166-1 alpha-2
     * @param string $state       The state's or province's code where the country has them
     * @param bool   $residential Whether it is a private address: some carriers charge more for one
     * @param string $name        Who gets or sends the parcel; this and the rest are for labels, prices need none of it
     */
    public function __construct(
        public readonly string $countryCode,
        public readonly string $postalCode = '',
        public readonly string $city = '',
        public readonly string $state = '',
        public readonly string $street = '',
        public readonly bool $residential = true,
        public readonly string $name = '',
        public readonly string $company = '',
        public readonly string $street2 = '',
        public readonly string $phone = '',
        public readonly string $email = ''
    ) {
    }

    /** @return string The postal code without spaces and in capitals */
    public function plainPostalCode(): string
    {
        return \strtoupper((string) \preg_replace('/\s+/', '', $this->postalCode));
    }
}
