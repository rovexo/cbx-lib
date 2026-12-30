<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Store\Places\Countries;

/**
 * Where the store's parcels start: the address in the store's data (Settings, Store information).
 */
class ShipFrom
{
    public function __construct(protected Database $database, protected Countries $countries, protected StateCodes $stateCodes)
    {
    }

    public function getAddress(): ?Address
    {
        $row = Row::of($this->database->getRow('SELECT `shopname`, `shopaddress1`, `shopaddress2`, `shopphonesales`, `shopemailsales`, `shopzipcode`, `shopcity`, `country_id`, `state_id` FROM `#__cbx_shopdata` ORDER BY `id` LIMIT 1'));
        $country = ($row !== null) ? $this->countries->getCode($row->int('country_id')) : null;

        if ($row === null || $country === null || $country === '') {
            return null;
        }

        return new Address(
            $country,
            $row->string('shopzipcode'),
            $row->string('shopcity'),
            $this->stateCodes->getOf($row->int('state_id')),
            $row->string('shopaddress1'),
            false,
            $row->string('shopname'),
            $row->string('shopname'),
            $row->string('shopaddress2'),
            $row->string('shopphonesales'),
            $row->string('shopemailsales')
        );
    }
}
