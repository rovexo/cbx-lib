<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Webhooks;

use ConfigboxApiRepresentation;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * Data of events that is no resource of the API: the test event's, and a payment of the classic checkout.
 *
 * A store replaces this class with `CbxCustom\Api\Webhooks\WebhookPayloads`.
 */
class WebhookPayloads
{
    /**
     * @return array{resourceType: null, resourceId: null, resource: null, occurredAt: string, context: array{message: string}}
     */
    #[LegacyName('ConfigboxWebhookEvents::testData')]
    public function getTestData(): array
    {
        return [
            'resourceType' => null,
            'resourceId' => null,
            'resource' => null,
            'occurredAt' => gmdate('Y-m-d\TH:i:s\Z'),
            'context' => ['message' => 'This is the test event. Your endpoint is reachable and the signature can be checked against it.'],
        ];
    }

    /**
     * A classic checkout payment, for checkout_payment.* and checkout_order.paid.
     *
     * @param object $payment A #__cbx_classic_payments row
     * @return array{id: int, orderId: int, provider: string, providerRef: string, state: string, amountMinor: int, currency: string, createdAt: ?string, updatedAt: ?string}
     */
    #[LegacyName('ConfigboxWebhookEvents::checkoutPaymentData')]
    public function getCheckoutPayment(object $payment): array
    {
        $row = new Row(get_object_vars($payment));

        return [
            'id' => $row->int('id'),
            'orderId' => $row->int('order_id'),
            'provider' => $row->string('provider'),
            'providerRef' => $row->string('provider_ref'),
            'state' => $row->string('state'),
            'amountMinor' => $row->int('amount_minor'),
            'currency' => $row->string('currency'),
            'createdAt' => $this->toApiTime($row->raw('created')),
            'updatedAt' => $this->toApiTime($row->raw('updated')),
        ];
    }

    /**
     * @param mixed $value A stored UTC time (Y-m-d H:i:s)
     * @return string|null ISO 8601 with Z, as the API writes times
     */
    protected function toApiTime(mixed $value): ?string
    {
        $time = ConfigboxApiRepresentation::dateTime($value);

        return \is_string($time) ? $time : null;
    }
}
