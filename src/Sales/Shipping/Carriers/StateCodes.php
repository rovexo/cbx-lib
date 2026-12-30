<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Store\Places\States;

/**
 * States and provinces as carriers want them: "NY", not "US-NY".
 */
class StateCodes
{
    public function __construct(protected States $states)
    {
    }

    public function getOf(int $stateId): string
    {
        $state = ($stateId > 0) ? $this->states->get($stateId) : null;

        return ($state !== null) ? $this->shorten((new Row(\get_object_vars($state)))->string('iso_code')) : '';
    }

    public function shorten(string $code): string
    {
        return \strtoupper((string) \preg_replace('/^[A-Za-z]{2}-/', '', \trim($code)));
    }
}
