<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What is in the order's parcels ($this->dispatchOrder): those without a shipment above, and what is not packed yet.
 *
 * @var $this ConfigboxViewSalesOrder
 */
$texts = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchTexts::class);
$order = $this->dispatchOrder;
$followed = array_map(function($shipment) { return $shipment->id; }, $this->shipments);
$rows = array();
foreach ($order->getPackages('packed', 'handed_over') as $package) {
	if (!in_array($package->shipmentId, $followed, true)) {
		$rows[] = array(
			implode(', ', array_filter(array($package->carrier, $package->trackingNumber), 'strlen')) ?: KText::_('CBX_SHIPMENT_PARCEL', 'Parcel'),
			$texts->getContents($order, $package->items),
			($package->state === 'packed') ? KText::_('CBX_DISPATCH_TAB_PACKED', 'Packed') : KText::_('CBX_DISPATCH_HANDED', 'Handed over'),
		);
	}
}
$open = $order->getPiecesToPack();
if ($open && $order->packages && $this->canPack) {
	$rows[] = array(KText::_('CBX_ORDER_NOT_PACKED', 'Not packed yet'), $texts->getContents($order, $open), KText::_('CBX_DISPATCH_TAB_TO_SHIP', 'To ship'));
}
foreach ($rows as $row) { ?>
	<div class="cb-shipment">
		<div class="cb-shipment-head">
			<strong class="cb-shipment-carrier"><?php echo hsc($row[0]);?></strong>
			<span class="badge rounded-pill bg-body-secondary text-body border"><?php echo hsc($row[2]);?></span>
			<span class="text-body-secondary cb-shipment-note"><?php echo hsc($row[1]);?></span>
		</div>
	</div>
<?php } ?>
