<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Webhooks;

use Closure;
use ConfigboxAgentCommerceWebhooks;
use ConfigboxCustomerWebhooks;
use KenedoPlatform;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Throwable;

/**
 * An event happened: one delivery per subscription that wants it, sent at once for immediate subscriptions (after
 * the commit, inside a transaction) and left to the queue for the others.
 *
 * It asks the classes from before the namespaces for a customer's own webhook (ConfigboxCustomerWebhooks) and for
 * the envelope of an agent commerce protocol (ConfigboxAgentCommerceWebhooks), and the database class from before
 * the interfaces for "after the commit".
 *
 * A store replaces this class with `CbxCustom\Api\Webhooks\WebhookDispatcher`.
 */
class WebhookDispatcher
{
    public function __construct(
        protected WebhookLicence $licence,
        protected WebhookSubscriptions $subscriptions,
        protected WebhookEnvelopes $envelopes,
        protected WebhookDeliveries $deliveries,
        protected WebhookAttempts $attempts
    ) {
    }

    /**
     * Never throws - a webhook is never a reason for the store's own work to fail - and returns the deliveries it
     * made.
     *
     * @param string                  $event         An event key of WebhookEvents
     * @param array<array-key, mixed> $data          The event's data, as WebhookEmitter builds it
     * @param string                  $key           The idempotency key - the same for every retry, different for a new event
     * @param int|null                $onlyWebhookId Restrict to one subscription
     * @return list<array<string, mixed>> The delivery rows made
     */
    #[LegacyName('ConfigboxWebhookHelper::dispatch')]
    public function dispatch(string $event, array $data, string $key, ?int $onlyWebhookId = null): array
    {
        try {
            // Without the licence the event is not dispatched at all - no delivery row. Subscriptions are kept;
            // deliveries queued earlier still go out.
            if (!$this->licence->isEventLicensed($event)) {
                return [];
            }

            $deliveries = [];

            foreach ($this->subscriptions->getFor($event, $onlyWebhookId) as $subscription) {
                $webhook = new Row(get_object_vars($subscription));

                // A customer's or sales partner's own webhook: the event as its owner may see it - rebuilt from
                // the resource's type and id, filtered like GET /my/... - or nothing. Never the store's data.
                // Always queued: a customer's slow receiver must not slow down the request that fired the event.
                if ($this->isCustomersOwn($subscription)) {
                    // One customer's webhook failing to build must not cost the others (and the store's) theirs
                    try {
                        $scoped = $this->scopeForOwner($subscription, $event, $data);
                        if ($scoped !== null) {
                            $deliveries[] = $this->deliveries->create($subscription, $event, $key, $this->envelopes->make($event, $scoped, $key, $subscription));
                        }
                    } catch (Throwable $e) {
                        KLog::log('Webhooks: building ' . $event . ' for customer webhook ' . $webhook->int('id') . ' failed: ' . $e->getMessage(), WebhookEvents::LOG_CHANNEL);
                    }

                    continue;
                }

                $payload = $this->envelopes->make($event, $data, $key, $subscription);

                // An agent commerce protocol's own order webhook (ACP, UCP): its envelope, or nothing for an
                // event or an order that is not that protocol's
                $format = $webhook->has('payload_format') ? $webhook->string('payload_format') : '';

                if (\in_array($format, ['acp', 'ucp'], true)) {
                    $payload = $this->getAgentCommerceEnvelope($format, $event, $data);

                    if ($payload === null) {
                        continue;
                    }
                }

                $delivery = $this->deliveries->create($subscription, $event, $key, $payload);
                $deliveries[] = $delivery;

                if ($webhook->string('delivery_mode') !== WebhookSubscriptions::MODE_QUEUED) {
                    // Inside a transaction the attempt waits for the commit: a receiver must not hear of a
                    // change before it is stored (it may GET the resource at once), and must not hear of one
                    // that is rolled back - the delivery row goes with the rollback, and so does the queued
                    // attempt. Without a transaction it runs right away.
                    $deliveryId = (int) $delivery['id'];
                    $attempts = $this->attempts;

                    $this->afterCommit(static function () use ($attempts, $deliveryId): void {
                        $attempts->attempt($deliveryId);
                    });
                }
            }

            return $deliveries;
        } catch (Throwable $e) {
            KLog::log('Webhooks: dispatching ' . $event . ' failed: ' . $e->getMessage(), WebhookEvents::LOG_CHANNEL);

            return [];
        }
    }

    /**
     * @return bool Whether the webhook is a customer's or a sales partner's own, not the store's
     */
    protected function isCustomersOwn(object $subscription): bool
    {
        return (bool) ConfigboxCustomerWebhooks::isOwned($subscription);
    }

    /**
     * The event's data as the owner of a webhook may see it.
     *
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>|null Null: nothing of this event is the owner's to see
     */
    protected function scopeForOwner(object $subscription, string $event, array $data): ?array
    {
        $scoped = ConfigboxCustomerWebhooks::scopeData($subscription, $event, $data);

        return \is_array($scoped) ? $scoped : null;
    }

    /**
     * @param string                  $format acp or ucp
     * @param array<array-key, mixed> $data
     * @return array<string, mixed>|null The body of that protocol's order webhook; null: not for this webhook
     */
    protected function getAgentCommerceEnvelope(string $format, string $event, array $data): ?array
    {
        $envelope = ConfigboxAgentCommerceWebhooks::envelope($format, $event, $data);

        return \is_array($envelope) ? $envelope : null;
    }

    /**
     * Runs the work when the outermost transaction of the request commits, drops it when that is rolled back,
     * and runs it at once when there is none.
     *
     * @param Closure(): void $work
     */
    protected function afterCommit(Closure $work): void
    {
        KenedoPlatform::getDb()->deferUntilCommit($work);
    }
}
