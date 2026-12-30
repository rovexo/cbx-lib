<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Webhooks;

use KenedoObserver;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Throwable;

/**
 * Fires an event about a resource: tells the store's observers (onConfigboxCommerceEvent), and - when a webhook
 * listens - builds the resource exactly as its GET returns it and hands the payload to the dispatcher.
 *
 * A store replaces this class with `CbxCustom\Api\Webhooks\WebhookEmitter`.
 */
class WebhookEmitter
{
    /** @var array<int, true> order id => order.created went out for that order in this request (orderCreated()) */
    protected array $ordersCreated = [];

    public function __construct(
        protected WebhookEvents $events,
        protected WebhookSubscriptions $subscriptions,
        protected WebhookResources $resources,
        protected WebhookDispatcher $dispatcher
    ) {
    }

    /**
     * Never throws, and builds nothing when no webhook listens.
     *
     * @param string                  $event   An event key of WebhookEvents
     * @param int                     $id      The resource's id
     * @param array<array-key, mixed> $changes field => [from, to] - field names as in the resource
     * @param array<array-key, mixed> $context What the event knows beyond the resource
     * @param string                  $keyPart What makes this occurrence unique (default: the time) - the
     *                                         idempotency key is "<event>:<id>:<keyPart>"
     * @param mixed                   $before  For a removal: the resource as it was (the resource itself is null)
     * @param array<array-key, mixed> $settled Resource fields whose write is under way in the same event (the
     *                                         classic order status: observers run in no fixed order) - the
     *                                         resource then reads as its GET will once the event has run
     * @return list<array<string, mixed>> The deliveries made
     */
    #[LegacyName('ConfigboxWebhookEvents::emit')]
    public function emit(string $event, int $id, array $changes = [], array $context = [], string $keyPart = '', mixed $before = null, array $settled = []): array
    {
        try {
            // Whether or not a webhook listens: what happened, for the store's observers and conversion tracking
            KenedoObserver::triggerEvent('onConfigboxCommerceEvent', [$event, $id, $context]);

            if (!$this->subscriptions->anyoneListens($event)) {
                return [];
            }

            $type = $this->events->getResourceType($event);
            $occurredAt = \gmdate('Y-m-d\TH:i:s\Z');

            $resource = ($before === null) ? $this->resources->get($type, $id) : null;

            if (\is_array($resource) && $settled) {
                $resource = \array_merge($resource, \array_intersect_key($settled, $resource));
            }

            if ($before !== null) {
                $context['before'] = $before;
            }

            $payload = [
                'resourceType' => $type,
                'resourceId' => $id,
                'resource' => $resource,
                'occurredAt' => $occurredAt,
            ];

            if ($changes) {
                $payload['changes'] = [];

                foreach ($changes as $field => $change) {
                    // A change that is no pair of from and to has neither
                    $pair = \is_array($change) ? $change : [];
                    $payload['changes'][$field] = ['from' => $pair[0] ?? null, 'to' => $pair[1] ?? null];
                }
            }

            if ($context) {
                $payload['context'] = $context;
            }

            return $this->dispatcher->dispatch($event, $payload, $event . ':' . $id . ':' . (($keyPart !== '') ? $keyPart : $occurredAt));
        } catch (Throwable $e) {
            KLog::log('Webhooks: building ' . $event . ' for ' . $id . ' failed: ' . $e->getMessage(), WebhookEvents::LOG_CHANNEL);

            return [];
        }
    }

    /**
     * order.created for a Commerce order that has just come into being - the one way every path sends it, so each
     * order is announced ONCE: an order straight from the cart (not one that waits for its payment), a quote that
     * became the order, a quote paid online once the money is in, a cart paid online once the money is in.
     * A provisional order (waiting for its online payment) is invisible and not an order yet: it is announced when
     * it is promoted, just before its order.paid. Every path makes its order once; the guard here keeps a second
     * path in the same request from announcing it twice.
     *
     * @param int|null $quoteId The quote the order was made from; null for an order from the cart
     * @return list<array<string, mixed>> The deliveries made
     */
    #[LegacyName('ConfigboxWebhookEvents::orderCreated')]
    public function orderCreated(int $orderId, ?int $quoteId = null): array
    {
        if (!$orderId || isset($this->ordersCreated[$orderId])) {
            return [];
        }

        $this->ordersCreated[$orderId] = true;

        return $this->emit(WebhookEvents::ORDER_CREATED, $orderId, [], ['quoteId' => $quoteId], 'created');
    }

    /**
     * Forgets which orders were announced in this request.
     */
    public function forget(): void
    {
        $this->ordersCreated = [];
    }
}
