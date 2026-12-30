<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\BackOffice\Screens;

use ConfigboxBuilderAssistant;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Whether the assistant of this request works on a screen of the back office. In the builder on the storefront it
 * does not: the page there is the shop, and the builder has its own way of pointing at things.
 *
 * A store replaces this class with `CbxCustom\Assistant\BackOffice\Screens\ScreenAvailability`.
 */
class ScreenAvailability
{
    /**
     * @return bool Whether the screen tools are offered in this turn: in the back office, not in the builder
     */
    #[LegacyName('ConfigboxAdminAssistantScreen::isOn')]
    public function isOn(): bool
    {
        return !$this->isInBuilder();
    }

    /**
     * Whether this request's assistant works in the builder on the storefront: asked from the builder's class from
     * before the namespaces.
     */
    protected function isInBuilder(): bool
    {
        return (bool) ConfigboxBuilderAssistant::isOn();
    }
}
