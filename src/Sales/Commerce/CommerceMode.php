<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce;

use KenedoTimeHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Whether the store uses Commerce - quotes, sales partners, companies and the checkout that goes with them - and
 * how far it has gone with it:
 *
 *   off   the classic cart and checkout only; nothing of Commerce is offered or reachable
 *   eval  Commerce is on for evaluation: its screens and pages are there, the store tries it out
 *   live  the store has switched over: Commerce's checkout is the checkout
 *
 * Every screen, page and task of Commerce asks isEnabled() before it shows or does anything. The mode is one of
 * the Commerce settings (`mode`); a new store has 'off'. A value that is none of the three counts as 'off', so
 * that a damaged row never opens Commerce by accident.
 *
 * @see docs/cb4-specs/com_configbox_commerce2_spec.md, 7 (from evaluation to the switch)
 */
class CommerceMode
{
    public const OFF = 'off';
    public const EVALUATION = 'eval';
    public const LIVE = 'live';

    /** The Commerce setting that holds the mode */
    public const SETTING = 'mode';

    /** The Commerce setting that says when the store went live (UTC) */
    public const SETTING_SWITCHED_AT = 'switched_at';

    public function __construct(protected CommerceSettings $settings)
    {
    }

    /**
     * @return string off | eval | live
     */
    #[LegacyName('ConfigboxCommerce2Settings::getMode')]
    public function get(): string
    {
        $mode = $this->settings->get(self::SETTING, self::OFF);

        return ($mode !== null && $this->isMode($mode)) ? $mode : self::OFF;
    }

    /**
     * Whether Commerce is on at all: for evaluation or live.
     */
    #[LegacyName('ConfigboxCommerce2Settings::isEnabled')]
    public function isEnabled(): bool
    {
        return $this->get() !== self::OFF;
    }

    /**
     * Whether the store has switched over. During evaluation Commerce is reachable, and the classic checkout is
     * still the one customers pay in.
     */
    #[LegacyName('ConfigboxCommerce2Settings::isLive')]
    public function isLive(): bool
    {
        return $this->get() === self::LIVE;
    }

    /**
     * Whether the cart offers the classic buttons (Save cart, Request quote, Checkout). Only with Commerce off:
     * once it is on, for evaluation or live, the cart offers Commerce's checkout and quote request in their place.
     * A customer sees one way to check out, never the classic one beside a preview of the new one (decided 23
     * December 2026, after a fresh store showed four buttons).
     */
    #[LegacyName('ConfigboxCommerce2Settings::showsClassicCartButtons')]
    public function showsClassicCartButtons(): bool
    {
        return $this->get() === self::OFF;
    }

    /**
     * Changes the mode: what the back office's switch does. Going live notes the moment (`switched_at`), once per
     * switch: saving 'live' again leaves the first moment.
     *
     * @param string $mode off | eval | live
     * @return bool False for anything else; nothing is written then
     */
    #[LegacyName('ConfigboxCommerce2Settings::setMode')]
    public function set(string $mode): bool
    {
        if (!$this->isMode($mode)) {
            return false;
        }

        $previous = $this->get();
        $this->settings->set(self::SETTING, $mode);

        if ($mode === self::LIVE && $previous !== self::LIVE) {
            $this->settings->set(self::SETTING_SWITCHED_AT, (string) KenedoTimeHelper::getFormattedOnly('now', 'Y-m-d H:i:s'));
        }

        return true;
    }

    /**
     * Whether a text is one of the modes. The whole component tests for 'off' and 'live' by name, so there is no
     * list to add to: a store that needs another answer changes this class's questions.
     */
    protected function isMode(string $mode): bool
    {
        return $mode === self::OFF || $mode === self::EVALUATION || $mode === self::LIVE;
    }
}
