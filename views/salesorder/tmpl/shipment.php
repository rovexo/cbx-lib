<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One shipment of the order ($this->shipment): carrier, number, status; what the carrier reported opens below.
 *
 * @var $this ConfigboxViewSalesOrder
 */
$texts = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Shipments\ShipmentTexts::class);
$shipment = $this->shipment;
$tone = $texts->getTone($shipment->status);
$badges = array(
	'done' => 'bg-success-subtle text-success-emphasis border border-success-subtle',
	'problem' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
	'moving' => 'bg-body-secondary text-body border',
	'quiet' => 'bg-body-secondary text-body border',
);
$url = $texts->getUrl($shipment);
$panelId = 'cb-shipment-events-'.$shipment->id;
$carrier = ($shipment->carrier !== '') ? $shipment->carrier : KText::_('CBX_SHIPMENT_PARCEL', 'Parcel');
$note = $texts->getDay($shipment);
if ($shipment->accountId === 0) {
	$note = KText::_('CBX_SHIPMENT_NO_ACCOUNT', 'You have no account with this carrier, so there is no status.');
}
elseif ($tone === 'problem') {
	$note = $texts->getProblem($shipment);
}
// What is in it, where the parcel was packed in CBX
$contents = '';
foreach ($this->dispatchOrder ? $this->dispatchOrder->packages : array() as $package) {
	if ($package->shipmentId === $shipment->id) {
		$contents = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchTexts::class)->getContents($this->dispatchOrder, $package->items);
	}
}
?>
<div class="cb-shipment" data-shipment="<?php echo (int) $shipment->id;?>" data-status="<?php echo hsc($shipment->status->value);?>">
	<div class="cb-shipment-head">
		<?php if ($shipment->events) { ?>
			<button type="button" class="cb-disclosure cb-shipment-toggle" aria-expanded="<?php echo ($tone === 'problem') ? 'true' : 'false';?>" aria-controls="<?php echo hsc($panelId);?>"><?php echo hsc($carrier);?></button>
		<?php } else { ?>
			<strong class="cb-shipment-carrier"><?php echo hsc($carrier);?></strong>
		<?php } ?>
		<span class="cb-shipment-number"><?php if ($url !== '') { ?><a href="<?php echo hsc($url);?>" target="_blank" rel="noopener"><?php echo hsc($shipment->trackingNumber);?></a><?php } else { echo hsc($shipment->trackingNumber); } ?></span>
		<span class="badge rounded-pill <?php echo $badges[$tone];?>"><?php echo hsc(($shipment->accountId !== 0) ? $texts->getStatus($shipment->status) : KText::_('CBX_SHIPMENT_NO_STATUS', 'No status'));?></span>
		<span class="text-body-secondary cb-shipment-note"><?php echo hsc(implode(' · ', array_filter(array($note, $contents), 'strlen')));?></span>
		<?php if ($this->mayChangeShipments) { ?>
			<form method="post" action="<?php echo hsc($this->shipmentUrls['remove']);?>" data-cb-confirm="<?php echo hsc(KText::_('CBX_SHIPMENT_REMOVE_ASK', 'Remove this shipment from the order?'));?>">
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<input type="hidden" name="id" value="<?php echo (int) $this->orderRow->id;?>" />
				<input type="hidden" name="shipment_id" value="<?php echo (int) $shipment->id;?>" />
				<button type="submit" class="btn btn-sm btn-outline-secondary"><?php echo hsc(KText::_('Remove'));?></button>
			</form>
		<?php } ?>
	</div>
	<?php if ($shipment->events) { ?>
		<ul class="cb-shipment-events" id="<?php echo hsc($panelId);?>"<?php echo ($tone === 'problem') ? '' : ' hidden';?>>
			<?php foreach ($shipment->events as $event) { ?>
				<li><span class="text-body-secondary"><?php echo hsc($texts->formatTime($event->at));?></span> <span><?php echo hsc(implode(', ', array_filter(array($event->text, $event->place))));?></span></li>
			<?php } ?>
		</ul>
	<?php } ?>
</div>
