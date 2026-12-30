<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Where the order's parcels are ($this->shipments), whichever carriers they go with; one part 'trackingparcel' each.
 *
 * @var $this ConfigboxViewCommerce2Order
 */
$texts = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Shipments\ShipmentTexts::class);
$arrived = $texts->getArrivedText($this->shipments);
$lastAsked = $texts->getLastAsked(...$this->shipments);
$hasEvents = (bool) array_filter($this->shipments, function($shipment) { return (bool) $shipment->events; });
?>
<section class="cb-card commerce2-card cbx-tracking">
	<h2 class="cb-eyebrow commerce2-card-title"><?php echo hsc(KText::_('CBX_TRACKING_TITLE', 'Where your order is'));?></h2>
	<?php if ($arrived !== '') { ?>
		<p class="cbx-tracking-summary"><?php echo hsc($arrived);?></p>
	<?php } ?>
	<?php foreach (array_values($this->shipments) as $index => $shipment) {
		$this->shipment = $shipment;
		$this->shipmentPosition = $index + 1;
		$this->renderView('trackingparcel');
	} ?>
	<?php if ($lastAsked !== '') { ?>
		<p class="cb-hint cbx-tracking-asked"><?php if ($hasEvents) { echo hsc(KText::_('CBX_TRACKING_LANGUAGE', 'The carrier writes the events in its own language.')).' '; } ?><?php echo hsc(sprintf(KText::_('CBX_TRACKING_LAST_ASKED', 'Last asked: %s'), $lastAsked));?></p>
	<?php } ?>
</section>
