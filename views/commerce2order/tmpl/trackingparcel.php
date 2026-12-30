<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One parcel ($this->shipment, number $this->shipmentPosition): carrier, status, its way in four steps, the carrier's events.
 *
 * @var $this ConfigboxViewCommerce2Order
 */
$texts = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Shipments\ShipmentTexts::class);
$shipment = $this->shipment;
$isTracked = ($shipment->accountId !== 0);
$isProblem = ($texts->getTone($shipment->status) === 'problem');
$day = $texts->getDay($shipment);
$steps = $isTracked ? $texts->getSteps($shipment) : array();
$url = $texts->getUrl($shipment);
$panelId = 'cbx-tracking-events-'.$shipment->id;
?>
<article class="cbx-tracking-parcel" data-status="<?php echo hsc($shipment->status->value);?>">
	<div class="cbx-tracking-head">
		<h3 class="cbx-tracking-title"><?php echo hsc((count($this->shipments) > 1) ? sprintf(KText::_('CBX_TRACKING_PARCEL_OF', 'Parcel %1$s of %2$s'), $this->shipmentPosition, count($this->shipments)) : KText::_('CBX_SHIPMENT_PARCEL', 'Parcel'));?></h3>
		<span class="cb-hint cbx-tracking-number"><?php echo hsc(implode(' · ', array_filter(array($shipment->carrier, $shipment->trackingNumber))));?></span>
		<?php if ($isTracked) { ?>
			<span class="cb-badge <?php echo $texts->getBadgeClass($shipment->status);?> cbx-tracking-status"><?php echo hsc($texts->getStatus($shipment->status));?></span>
		<?php } ?>
	</div>

	<?php if ($isProblem) { ?>
		<p class="cbx-tracking-problem"><?php echo hsc(($shipment->status->value === 'returned') ? KText::_('CBX_TRACKING_RETURNED', 'The parcel is on its way back to us. Please contact us.') : KText::_('CBX_TRACKING_PROBLEM', 'The carrier could not deliver this parcel. Please contact us.'));?></p>
	<?php } elseif (!$isTracked) { ?>
		<p><?php echo hsc(sprintf(KText::_('CBX_TRACKING_ASK_CARRIER', 'Shipped on %s. Ask the carrier with this number.'), KenedoTimeHelper::getFormatted($shipment->createdAt, 'date')));?></p>
	<?php } elseif ($day !== '') { ?>
		<p><strong><?php echo hsc($day);?></strong></p>
	<?php } ?>

	<?php if ($steps) { ?>
		<ol class="cbx-tracking-steps">
			<?php foreach ($steps as $step) { ?>
				<li class="<?php echo $step['reached'] ? 'is-reached' : '';?>"<?php echo $step['current'] ? ' aria-current="step"' : '';?>><?php echo hsc($step['text']);?></li>
			<?php } ?>
		</ol>
	<?php } ?>

	<?php if ($shipment->events) { ?>
		<button type="button" class="cb-disclosure cbx-tracking-toggle" aria-expanded="false" aria-controls="<?php echo hsc($panelId);?>"><?php echo hsc(KText::_('CBX_TRACKING_ALL_EVENTS', 'All events'));?></button>
		<ul class="cbx-tracking-events" id="<?php echo hsc($panelId);?>" hidden>
			<?php foreach ($shipment->events as $event) { ?>
				<li><span class="cb-hint"><?php echo hsc($texts->formatTime($event->at));?></span> <span><?php echo hsc(implode(', ', array_filter(array($event->text, $event->place))));?></span></li>
			<?php } ?>
		</ul>
	<?php } ?>

	<?php if ($url !== '') { ?>
		<a class="cb-btn cb-btn-outline cbx-tracking-link" href="<?php echo hsc($url);?>" target="_blank" rel="noopener"><?php echo hsc(sprintf(KText::_('CBX_TRACKING_SEE_AT', 'See it at %s'), $shipment->carrier));?></a>
	<?php } ?>
</article>
