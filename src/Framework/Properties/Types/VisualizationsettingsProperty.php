<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxVisualizationRenderer;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Types\PartsourcesettingsProperty as KenedoPropertyPartsourcesettings;

use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * The settings of a visualization renderer - the one writer of `visualization_settings` (of a product and of the
 * Settings), built from the `providersetting` rows with `settingsRegistry => 'visualization'` like a part source's blob.
 *
 * @see KenedoPropertyPartsourcesettings for the writing; only the registry differs
 * @see ConfigboxVisualizationRenderer
 */
#[LegacyName('KenedoPropertyVisualizationsettings')]
class VisualizationsettingsProperty extends KenedoPropertyPartsourcesettings
{
    protected function getRegistryName()
    {
        return 'visualization';
    }
}
