<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Commerce\CommerceMode;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;
use Rovexo\CbxCore\Store\Licence\Addons;

/**
 * Whether this store works with sales partners at all.
 *
 * On by default; switched off in the sales partner settings (`partners_enabled`). Off, nobody is a sales
 * partner: the application page, the agent tools, the map and the partner screens are gone, and existing
 * records are left alone.
 */
class PartnerProgram
{
    /** The Commerce setting of the store's switch: '0' is off, anything else on */
    public const SETTING = 'partners_enabled';

    public function __construct(protected CommerceMode $mode, protected CommerceSettings $settings, protected Addons $addons)
    {
    }

    /**
     * Licensed AND switched on: without the `portal` add-on every caller behaves as if sales partners were
     * switched off. isSwitchedOn() is the store's choice alone.
     */
    #[LegacyName('ConfigboxCommerce2Partner::isEnabled')]
    public function isEnabled(): bool
    {
        return $this->isLicensed() && $this->isSwitchedOn();
    }

    /**
     * The store's own switch, whatever the licence says - for the screens that must tell "switched off" from
     * "not in your licence", and for what stays base (the deal pipeline).
     */
    #[LegacyName('ConfigboxCommerce2Partner::isSwitchedOn')]
    public function isSwitchedOn(): bool
    {
        return $this->mode->isEnabled() && $this->settings->get(self::SETTING, '1') !== '0';
    }

    /**
     * @return string What the back office says where a sales partner screen was asked for while sales partners
     *                are switched off
     */
    #[LegacyName('ConfigboxCommerce2Partner::getDisabledNotice')]
    public function getDisabledNotice(): string
    {
        return KText::_('COMMERCE2_PARTNERS_OFF_REDIRECT', 'Sales partners are switched off. Switch them on here to use that page.');
    }

    /**
     * Whether the licence has the add-on for sales partners (`portal`).
     */
    protected function isLicensed(): bool
    {
        return $this->addons->has(Addons::PORTAL);
    }
}
