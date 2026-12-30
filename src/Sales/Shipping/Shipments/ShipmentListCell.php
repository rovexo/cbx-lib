<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Shipments;

use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * The cell "Delivery" in a storefront list of orders (customer area, sales portal).
 */
class ShipmentListCell
{
    /** Orders in these states wait for no parcel any more */
    protected const NOTHING_TO_COME = ['shipped', 'completed', 'cancelled'];

    public function __construct(protected ShipmentTexts $texts)
    {
    }

    /**
     * @param list<Shipment> $shipments The order's, none for an order without
     *
     * @return string HTML
     */
    public function getHtml(array $shipments, string $orderStatus): string
    {
        if ($shipments === []) {
            return \in_array($orderStatus, self::NOTHING_TO_COME, true)
                ? ''
                : '<span class="c2p-muted">' . \hsc(KText::_('CBX_SHIPMENTS_NOT_YET', 'Not shipped yet')) . '</span>';
        }
        $status = $this->texts->getOverallStatus($shipments);
        $summary = $this->texts->getSummary($shipments);

        return '<span class="cb-badge ' . $this->texts->getBadgeClass($status) . ' c2p-badge">' . \hsc($this->texts->getStatus($status)) . '</span>'
            . (($summary !== '') ? '<div class="c2p-muted">' . \hsc($summary) . '</div>' : '');
    }
}
