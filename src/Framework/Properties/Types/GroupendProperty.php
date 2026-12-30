<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\HoldsNoValue;

use function defined;

defined('CB_VALID_ENTRY') or die();

#[LegacyName('KenedoPropertyGroupend')]
class GroupendProperty extends KenedoProperty
{
    use HoldsNoValue;

    /**
     * @return bool
     */
    public function usesWrapper()
    {
        return false;
    }
}
