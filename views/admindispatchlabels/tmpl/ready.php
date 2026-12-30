<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Labels that are ready: print them, or cancel one.
 *
 * @var $this ConfigboxViewAdmindispatchlabels
 */
$ids = implode(',', array_map(function($parcel) { return $parcel['package']->id; }, $this->ready));
$count = count($this->ready);
?>
<div class="alert alert-success"><strong><?php echo hsc(($count === 1) ? KText::_('CBX_LABELS_ONE_READY', '1 label is ready.') : sprintf(KText::_('CBX_LABELS_READY', '%s labels are ready.'), $count));?></strong> <?php echo hsc(KText::_('CBX_LABELS_NUMBERS', 'The tracking numbers are with the parcels.'));?></div>
<div class="cb-dispatch-actions cb-dispatch-actions-start">
	<a class="btn btn-primary" target="_blank" href="<?php echo hsc($this->getUrl('printLabels', array('packages' => $ids)));?>"><?php echo hsc(($count === 1) ? KText::_('CBX_LABEL_PRINT', 'Print label') : sprintf(KText::_('CBX_LABELS_PRINT', 'Print %s labels'), $count));?></a>
	<a class="btn btn-outline-secondary" target="_blank" href="<?php echo hsc($this->getUrl('printLabels', array('packages' => $ids, 'slips' => 1)));?>"><?php echo hsc(KText::_('CBX_LABELS_PRINT_SLIPS', 'Print labels with packing slips'));?></a>
	<a class="btn btn-outline-secondary" href="<?php echo hsc($this->getUrl('', array('tab' => 'packed')));?>"><?php echo hsc(KText::_('CBX_PACK_TO_HANDOVER', 'Hand over'));?></a>
	<span class="form-text"><?php echo hsc(KText::_('CBX_LABELS_PAPER_HINT', 'The size of the paper is set in the account of the carrier.'));?></span>
</div>
<div class="table-responsive">
	<table class="table cb-dispatch-table">
		<thead><tr>
			<th scope="col"><?php echo hsc(KText::_('Order'));?></th>
			<th scope="col"><?php echo hsc(KText::_('CBX_SHIPMENT_PARCEL', 'Parcel'));?></th>
			<th scope="col"><?php echo hsc(KText::_('CBX_DISPATCH_NUMBER', 'Tracking number'));?></th>
			<th scope="col"><?php echo hsc(KText::_('CBX_LABELS_PRICE', 'Price of the carrier'));?></th>
			<th scope="col"><span class="visually-hidden"><?php echo hsc(KText::_('CBX_LABEL_CANCEL', 'Cancel label'));?></span></th>
		</tr></thead>
		<tbody>
			<?php foreach ($this->ready as $parcel) { $package = $parcel['package']; ?>
				<tr data-cb-label="<?php echo $package->id;?>">
					<th scope="row"><a href="<?php echo hsc($this->getPackUrl($package->orderId));?>"><?php echo hsc($parcel['order']->getNumber());?></a><span class="cb-dispatch-sub"><?php echo hsc($parcel['order']->getCustomer());?></span></th>
					<td><?php echo hsc(sprintf(KText::_('CBX_DISPATCH_N_OF_M', '%1$s of %2$s'), $parcel['position'], $parcel['of']));?><span class="cb-dispatch-sub"><?php echo hsc($this->texts->getService($package));?></span></td>
					<td><?php echo hsc($package->trackingNumber);?></td>
					<td><?php echo hsc(($package->labelPrice !== null) ? $this->texts->getMoney($package->labelPrice, $package->labelCurrency) : '');?></td>
					<td class="cb-dispatch-row-actions">
						<?php if ($package->customsFile !== '') { ?><a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?php echo hsc($this->getUrl('customsPapers', array('package' => $package->id)));?>"><?php echo hsc(KText::_('CBX_CUSTOMS_PRINT', 'Print customs papers'));?></a><?php } ?>
						<?php if ($package->state !== 'handed_over') { ?>
							<form method="post" action="<?php echo hsc($this->getUrl('cancelLabel'));?>" data-cb-dispatch-confirm="<?php echo hsc(KText::_('CBX_LABEL_CANCEL_ASK', 'Cancel this label? The parcel has to be packed again.'));?>">
								<?php echo ConfigboxFormTokenHelper::getHiddenField();?><input type="hidden" name="package" value="<?php echo $package->id;?>">
								<button type="submit" class="btn btn-sm btn-outline-secondary" data-cb-dispatch-busy><span class="cb-idle"><?php echo hsc(KText::_('CBX_LABEL_CANCEL', 'Cancel label'));?></span><span class="cb-busy-label"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('CBX_LABELS_ASKING', 'Asking the carriers…'));?></span></button>
							</form>
						<?php } ?>
					</td>
				</tr>
			<?php } ?>
		</tbody>
	</table>
</div>
