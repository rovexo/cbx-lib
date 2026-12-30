<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Webhooks;

use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The test event: sent to one subscription, whatever its mode, its state or what it subscribed to - the button on
 * the webhook.
 *
 * A store replaces this class with `CbxCustom\Api\Webhooks\WebhookTestEvents`.
 */
class WebhookTestEvents
{
    public function __construct(
        protected WebhookSubscriptions $subscriptions,
        protected WebhookEnvelopes $envelopes,
        protected WebhookPayloads $payloads,
        protected WebhookDeliveries $deliveries,
        protected WebhookAttempts $attempts,
        protected WebhookClock $clock
    ) {
    }

    /**
     * @return array<string, mixed> The delivery row after the attempt
     * @throws KenedoValidationException When the webhook does not exist
     */
    #[LegacyName('ConfigboxWebhookHelper::sendTest')]
    public function send(int $webhookId): array
    {
        $subscription = $this->subscriptions->find($webhookId);

        if ($subscription === null) {
            throw new KenedoValidationException(KText::sprintf('There is no webhook with ID %s.', $webhookId));
        }

        $key = 'test-' . $webhookId . '-' . $this->clock->getUnixTime();
        $payload = $this->envelopes->make(WebhookEvents::TEST, $this->payloads->getTestData(), $key, $subscription);
        $delivery = $this->deliveries->create($subscription, WebhookEvents::TEST, $key, $payload);

        return $this->attempts->attempt((int) $delivery['id'], true);
    }
}
