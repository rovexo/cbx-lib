<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The hand-over list: the parcels a driver takes, to be signed.
 *
 * @var $this ConfigboxViewAdmindispatchpapers
 */
$weight = $this->texts->getWeight(array_sum(array_map(function($parcel) { return $parcel['package']->weight; }, $this->parcels)));
echo $this->pdfDocument->getViewOutput('letterhead');
?>
<table class="title-row"><tr>
	<td><h1><?php echo hsc(KText::_('CBX_HANDOVER_LIST', 'Hand-over list'));?></h1></td>
	<td class="right"><?php echo hsc(KenedoTimeHelper::getFormatted(gmdate('Y-m-d H:i:s'), 'date'));?><br><?php echo hsc(implode(', ', array_filter(array($this->texts->countParcels(count($this->parcels)), $weight), 'strlen')));?></td>
</tr></table>
<table class="items">
	<thead><tr>
		<th style="width: 34mm"><?php echo hsc(KText::_('Order'));?></th>
		<th><?php echo hsc(KText::_('CBX_DISPATCH_SHIP_TO', 'Ship to'));?></th>
		<th style="width: 16mm"><?php echo hsc(KText::_('CBX_SHIPMENT_PARCEL', 'Parcel'));?></th>
		<th style="width: 50mm"><?php echo hsc(KText::_('CBX_DISPATCH_NUMBER', 'Tracking number'));?></th>
	</tr></thead>
	<tbody>
		<?php foreach ($this->parcels as $parcel) { ?>
			<tr>
				<td><?php echo hsc($parcel['order']->getNumber());?></td>
				<td><?php echo hsc($parcel['order']->getCustomer());?><br><span class="muted"><?php echo hsc($this->texts->getPlace($parcel['order']));?></span></td>
				<td><?php echo hsc(sprintf(KText::_('CBX_DISPATCH_N_OF_M', '%1$s of %2$s'), $parcel['position'], $parcel['of']));?></td>
				<td><?php echo hsc($parcel['package']->trackingNumber);?><?php if ($parcel['package']->carrier !== '') { ?><br><span class="muted"><?php echo hsc($parcel['package']->carrier);?></span><?php } ?></td>
			</tr>
		<?php } ?>
	</tbody>
</table>
<table class="title-row sign"><tr>
	<td><div class="line"><?php echo hsc(KText::_('CBX_HANDOVER_WHEN', 'Date and time'));?></div></td>
	<td><div class="line"><?php echo hsc(KText::_('CBX_HANDOVER_SIGNATURE', 'Signature of the driver'));?></div></td>
</tr></table>
