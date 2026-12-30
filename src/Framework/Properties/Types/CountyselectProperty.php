<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\KeepsRecordId;

use function defined;

defined('CB_VALID_ENTRY') or die();

#[LegacyName('KenedoPropertyCountyselect')]
class CountyselectProperty extends KenedoProperty
{
    use KeepsRecordId;
}
