<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Webhooks;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Store\Licence\Addons;

/**
 * Whether the licence lets an event be sent. Store and customer webhooks are the `ai` add-on, and some events need
 * a second one. Without it the event is not dispatched at all - no delivery row. Subscriptions are kept;
 * deliveries queued earlier still go out.
 *
 * A store replaces this class with `CbxCustom\Api\Webhooks\WebhookLicence`.
 */
class WebhookLicence
{
    /**
     * Events that need a second add-on on top of `ai`: territories are the sales partner portal, materials the
     * bill of materials. `quote.deal_*` needs `ai` only (the pipeline is base).
     */
    /** The add-on every webhook needs (Addons::AI) */
    public const BASE_ADDON = 'ai';

    public const EVENT_PREFIX_ADDONS = [
        'territory.' => 'portal',
        'materials.' => 'bom',
    ];

    public function __construct(protected Addons $addons)
    {
    }

    /**
     * @return bool Whether the licence lets the event be sent: `ai`, and the add-on its prefix needs
     */
    #[LegacyName('ConfigboxWebhookHelper::isEventLicensed')]
    public function isEventLicensed(string $event): bool
    {
        if (!$this->hasAddon(static::BASE_ADDON)) {
            return false;
        }

        $addon = $this->getEventAddon($event);

        return $addon === '' || $this->hasAddon($addon);
    }

    /**
     * @return string The add-on the event needs besides `ai`, or ''
     */
    #[LegacyName('ConfigboxWebhookHelper::getEventAddon')]
    public function getEventAddon(string $event): string
    {
        foreach (static::EVENT_PREFIX_ADDONS as $prefix => $addon) {
            if (\strpos($event, $prefix) === 0) {
                return $addon;
            }
        }

        return '';
    }

    /**
     * @param string $addon portal, ai or bom
     */
    protected function hasAddon(string $addon): bool
    {
        return $this->addons->has($addon);
    }
}
