<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Webhooks;

use ConfigboxBomHelper;
use ConfigboxBomPushHelper;
use ConfigboxCustomerWebhooks;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Throwable;

/**
 * The JSON a receiver gets: {event, id, occurredAt, site, webhook, resourceType, resourceId, resource, changes?,
 * context?, materials?}. `resource` is the resource exactly as its REST GET returns it.
 *
 * It asks the classes from before the namespaces for the materials of an order (ConfigboxBomHelper,
 * ConfigboxBomPushHelper) and for whether a webhook is a customer's own (ConfigboxCustomerWebhooks).
 *
 * A store replaces this class with `CbxCustom\Api\Webhooks\WebhookEnvelopes`.
 */
class WebhookEnvelopes
{
    public function __construct(protected Urls $urls)
    {
    }

    /**
     * @param array<array-key, mixed> $data         The event's data, as WebhookEmitter builds it
     * @param string                  $key          The idempotency key - the same for every retry
     * @param object                  $subscription A #__cbx_webhooks row
     * @return array<string, mixed>
     */
    public function make(string $event, array $data, string $key, object $subscription): array
    {
        $row = new Row(get_object_vars($subscription));

        $envelope = [
            'event' => $event,
            'id' => $key,
            'occurredAt' => isset($data['occurredAt']) ? $this->text($data['occurredAt']) : gmdate('Y-m-d\TH:i:s\Z'),
            'site' => $this->urls->getUrlBase(),
            'webhook' => $row->int('id'),
            'resourceType' => $data['resourceType'] ?? null,
            'resourceId' => $data['resourceId'] ?? null,
            'resource' => $data['resource'] ?? null,
        ];

        foreach (['changes', 'context'] as $part) {
            if (!empty($data[$part])) {
                $envelope[$part] = $data[$part];
            }
        }

        // The order's materials ride along when the subscription asks and the order has any - the document the
        // ERP hand-over sends, so an iPaaS gets the same shape a direct push does. The document is the classic
        // checkout's (the orders materials are frozen with).
        if (!empty($row->raw('include_materials')) && $envelope['resourceType'] === 'checkout-order' && $envelope['resourceId'] && $this->hasMaterials() && !$this->isCustomersOwn($subscription)) {
            try {
                $envelope['materials'] = $this->getOrderMaterials($this->orderId($envelope['resourceId']));
            } catch (Throwable) {
                $envelope['materials'] = null;
            }
        }

        return $envelope;
    }

    /**
     * @return bool Whether the store has the bill of materials
     */
    protected function hasMaterials(): bool
    {
        return (bool) ConfigboxBomHelper::isAvailable();
    }

    /**
     * @return bool Whether the webhook is a customer's or a sales partner's own, not the store's
     */
    protected function isCustomersOwn(object $subscription): bool
    {
        return (bool) ConfigboxCustomerWebhooks::isOwned($subscription);
    }

    /**
     * @return array<array-key, mixed> The materials document of a classic checkout order
     */
    protected function getOrderMaterials(int $orderId): array
    {
        return ConfigboxBomPushHelper::getOrderMaterialsDocument($orderId);
    }

    protected function orderId(mixed $resourceId): int
    {
        return \is_scalar($resourceId) ? (int) $resourceId : 0;
    }

    protected function text(mixed $value): string
    {
        return (\is_scalar($value) || $value instanceof \Stringable) ? (string) $value : '';
    }
}
