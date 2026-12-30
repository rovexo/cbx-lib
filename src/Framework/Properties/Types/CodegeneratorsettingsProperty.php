<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxConfigurationCodeGenerator;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Types\PartsourcesettingsProperty as KenedoPropertyPartsourcesettings;

use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * The settings of a product's configuration code generator - the one writer of `configuration_code_settings`, built
 * from the `providersetting` rows with `settingsRegistry => 'codegenerators'` exactly as a part source's blob is built
 * from its adapter's rows.
 *
 * @see KenedoPropertyPartsourcesettings for the writing; only the registry differs
 * @see ConfigboxConfigurationCodeGenerator
 */
#[LegacyName('KenedoPropertyCodegeneratorsettings')]
class CodegeneratorsettingsProperty extends KenedoPropertyPartsourcesettings
{
    protected function getRegistryName()
    {
        return 'codegenerators';
    }
}
