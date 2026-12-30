<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use ConfigboxApiRepresentation;
use ConfigboxCommerceTouch;
use ConfigboxPunchoutDocuments;
use ConfigboxWebhookEvents;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Takes an order's status along with its parcels: partly shipped, shipped, or completed once the customer has fetched
 * it. Whoever listens for orders (webhooks, purchasing systems) hears of it as of a change by hand. The customer's
 * e-mail is not sent here: HandOver sends one for all parcels.
 */
class OrderProgress
{
    public const PARTLY_SHIPPED = 'partly_shipped';

    public function __construct(protected Database $database)
    {
    }

    /**
     * @param DispatchOrder $order With its parcels as they are now
     */
    public function follow(DispatchOrder $order): string
    {
        $status = $this->getStatus($order);
        $before = ConfigboxApiRepresentation::get('order', $order->getId());
        $from = \is_array($before) ? (string) $before['status'] : $order->getStatus();
        if ($status === $from) {
            return $status;
        }

        $now = \gmdate('Y-m-d H:i:s');
        $this->database->run(
            'UPDATE `#__cbx_order` SET `status` = :status, `updated_at` = :now WHERE `id` = :id',
            ['status' => $status, 'now' => $now, 'id' => $order->getId()]
        );
        if ($order->countSent() > 0) {
            $this->database->run('UPDATE `#__cbx_order` SET `shipped_at` = :now WHERE `id` = :id AND `shipped_at` IS NULL', ['now' => $now, 'id' => $order->getId()]);
        }
        $this->tell($order->getId(), $from, $status, \is_array($before) && !empty($before['paid']));

        return $status;
    }

    protected function getStatus(DispatchOrder $order): string
    {
        if ($order->countSent() === 0) {
            return \in_array($order->getStatus(), [self::PARTLY_SHIPPED, 'shipped', 'completed'], true) ? 'confirmed' : $order->getStatus();
        }
        if ($order->getPiecesToSend() !== []) {
            return self::PARTLY_SHIPPED;
        }

        return $order->isPickup() ? 'completed' : 'shipped';
    }

    protected function tell(int $orderId, string $from, string $to, bool $isPaid): void
    {
        ConfigboxCommerceTouch::order($orderId);
        ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::ORDER_STATUS_CHANGED, $orderId, ['status' => [$from, $to]], [], $to . ':' . \time());
        ConfigboxPunchoutDocuments::onOrderChanged($orderId, $from, $to, $isPaid, $isPaid);
    }
}
