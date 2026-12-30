<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Shipments that are on their way, or that need attention.
 *
 * @var $this ConfigboxViewAdmindispatch
 */
$badges = array(
	'done' => 'bg-success-subtle text-success-emphasis border border-success-subtle',
	'problem' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
	'moving' => 'bg-body-secondary text-body border',
	'quiet' => 'bg-body-secondary text-body border',
);
?>
<?php if (!$this->shipments) { ?>
	<p class="cb-dispatch-empty" data-cb-dispatch-empty><?php echo hsc(($this->tab === 'attention') ? KText::_('CBX_DISPATCH_NO_PROBLEM', 'No parcel needs you.') : KText::_('CBX_DISPATCH_NOTHING_MOVES', 'No parcel is on its way.'));?></p>
<?php } else { ?>
	<div class="table-responsive">
		<table class="table cb-dispatch-table">
			<thead><tr>
				<th scope="col"><?php echo hsc(KText::_('Order'));?></th>
				<th scope="col"><?php echo hsc(KText::_('CBX_DISPATCH_SHIP_TO', 'Ship to'));?></th>
				<th scope="col"><?php echo hsc(KText::_('CBX_DISPATCH_CARRIER', 'Carrier'));?></th>
				<th scope="col"><?php echo hsc(KText::_('CBX_DISPATCH_NUMBER', 'Tracking number'));?></th>
				<th scope="col"><?php echo hsc(KText::_('CBX_DISPATCH_STATE', 'State'));?></th>
			</tr></thead>
			<tbody>
				<?php foreach ($this->shipments as $row) {
					$shipment = $row['shipment'];
					$url = $this->shipmentTexts->getUrl($shipment);
					$tone = $this->shipmentTexts->getTone($shipment->status);
					$note = ($tone === 'problem') ? $this->shipmentTexts->getProblem($shipment) : $this->shipmentTexts->getDay($shipment);
					?>
					<tr data-cb-dispatch-shipment="<?php echo $shipment->id;?>">
						<th scope="row"><a href="<?php echo hsc($this->getOrderUrl($row['order']->getId()));?>"><?php echo hsc($row['order']->getNumber());?></a><span class="cb-dispatch-sub"><?php echo hsc($row['order']->getCustomer());?></span></th>
						<td><?php echo hsc($this->texts->getPlace($row['order']));?></td>
						<td><?php echo hsc($shipment->carrier);?></td>
						<td><?php if ($url !== '') { ?><a href="<?php echo hsc($url);?>" target="_blank" rel="noopener"><?php echo hsc($shipment->trackingNumber);?></a><?php } else { echo hsc($shipment->trackingNumber); } ?></td>
						<td><span class="badge rounded-pill <?php echo $badges[$tone];?>"><?php echo hsc($this->shipmentTexts->getStatus($shipment->status));?></span><?php if ($note !== '') { ?><span class="cb-dispatch-sub"><?php echo hsc($note);?></span><?php } ?></td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
<?php } ?>
