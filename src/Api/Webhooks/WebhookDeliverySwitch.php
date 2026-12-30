<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Webhooks;

/**
 * Whether deliveries are sent at all in this request. Off, an attempt is recorded as "delivery disabled" and
 * nothing goes to the receiver: a test or a comparison never reaches a real address by accident.
 *
 * Two ways to switch it off: off() here, and the public static property of the class from before the namespaces
 * (`ConfigboxWebhookHelper::$deliveryDisabled = true`), which test code sets directly and which is asked here too -
 * an attempt started by a service (the dispatch after a commit) must not miss it.
 *
 * A store replaces this class with `CbxCustom\Api\Webhooks\WebhookDeliverySwitch`.
 */
class WebhookDeliverySwitch
{
    protected bool $off = false;

    public function off(): void
    {
        $this->off = true;
    }

    public function on(): void
    {
        $this->off = false;
    }

    /**
     * @return bool Whether nothing is sent
     */
    public function isOff(): bool
    {
        return $this->off || $this->isOffByOldName();
    }

    /**
     * @return bool What the property of the class from before the namespaces says
     */
    protected function isOffByOldName(): bool
    {
        return class_exists('ConfigboxWebhookHelper') && \ConfigboxWebhookHelper::$deliveryDisabled;
    }
}
