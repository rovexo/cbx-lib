<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\KeepsRecordId;

use function defined;

defined('CB_VALID_ENTRY') or die();

#[LegacyName('KenedoPropertyCountryselect')]
class CountryselectProperty extends KenedoProperty
{
    use KeepsRecordId;

    /**
     * A country reference is nullable unless declared otherwise: "no selection" comes in as 0 and
     * is stored as NULL (see getDataFromRequest()), and the columns carry real FK constraints that
     * refuse a 0.
     *
     * @return bool
     */
    public function getDefaultNullable()
    {
        return true;
    }
}
