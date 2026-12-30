<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What the store's people call an add-on, in the reader's language.
 */
class AddonNames
{
    /**
     * @return string The add-on's name; what is no add-on comes back as it is
     */
    #[LegacyName('ConfigboxLicense::getAddonName')]
    public function getName(string $addon): string
    {
        switch ($addon) {
            case Addons::PORTAL:
                return KText::_('LICENCE_ADDON_PORTAL', 'Sales partner portal');
            case Addons::AI:
                return KText::_('LICENCE_ADDON_AI', 'AI agents, procurement and API');
            case Addons::BOM:
                return KText::_('LICENCE_ADDON_BOM', 'Bill of materials');
        }

        return $addon;
    }
}
