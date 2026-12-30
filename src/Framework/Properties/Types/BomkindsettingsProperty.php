<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxBomRowKind;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Types\PartsourcesettingsProperty as KenedoPropertyPartsourcesettings;

use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * The settings blob of a materials row's custom kind - the one writer of `kind_settings`, built
 * from the `providersetting` rows with `settingsRegistry => 'bomkinds'` exactly as a part source's
 * blob is built from its adapter's rows.
 *
 * @see KenedoPropertyPartsourcesettings for the writing; only the registry differs
 * @see ConfigboxBomRowKind
 */
#[LegacyName('KenedoPropertyBomkindsettings')]
class BomkindsettingsProperty extends KenedoPropertyPartsourcesettings
{
    protected function getRegistryName()
    {
        return 'bomkinds';
    }
}
