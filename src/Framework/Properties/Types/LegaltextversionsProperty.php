<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\HoldsNoValue;
use Rovexo\CbxCore\Framework\Properties\Types\LegaltextversionsProperty as KenedoPropertyLegaltextversions;

use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyLegaltextversions - the version history of one legal text (ConfigboxLegalTextVersions) as a row of a
 * record form, under the text's editor: "Version of 3 Dec 2026 · 2 earlier versions", folded open into a read-only
 * list (language, date, who, view). Form chrome only: it stores nothing and appears on no record.
 *
 * Settings:
 *   'textKey' => terms | privacy | withdrawal | withdrawalform | deliveryinfo | withdrawalafter | accessibility | imprint
 *
 * The list itself is ConfigboxViewAdminlegaltextversions (parts default, list) - override its templates in the
 * customization folder, or put this property on a form of your own the same way.
 */
#[LegacyName('KenedoPropertyLegaltextversions')]
class LegaltextversionsProperty extends KenedoProperty
{
    use HoldsNoValue;

    /** Assembles no value. */
    public function getUnwritableReason()
    {
        return 'is the version history of a legal text in the back office, not a value';
    }
}
