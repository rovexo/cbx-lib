<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The order's parcels that are packed or gone.
 *
 * @var $this ConfigboxViewAdmindispatchpack
 */
$packages = $this->order->getPackages('packed', 'handed_over');
if (!$packages) {
	return;
}
?>
<section class="card cb-dispatch-card" data-cb-pack-ready>
	<div class="card-body">
		<div class="cb-dispatch-head">
			<h2 class="cb-dispatch-heading"><?php echo hsc(KText::_('CBX_PACK_READY', 'Packed parcels'));?></h2>
			<?php if ($this->order->getPackages('packed')) { ?><span class="cb-dispatch-actions"><a class="btn btn-outline-secondary" href="<?php echo hsc($this->getUrl('', array('tab' => 'packed')));?>"><?php echo hsc(KText::_('CBX_PACK_TO_HANDOVER', 'Hand over'));?></a></span><?php } ?>
		</div>
		<?php foreach ($packages as $index => $package) { $isGone = $package->state === 'handed_over'; ?>
			<div class="cb-pack-parcel" data-cb-pack-package="<?php echo $package->id;?>">
				<div class="cb-dispatch-head">
					<h3 class="cb-pack-parcel-title"><?php echo hsc(sprintf(KText::_('CBX_PACK_PARCEL_N', 'Parcel %s'), $index + 1));?></h3>
					<span class="badge rounded-pill bg-body-secondary text-body border"><?php echo hsc($isGone ? KText::_('CBX_DISPATCH_HANDED', 'Handed over') : ($package->hasLabel() ? KText::_('CBX_LABEL_READY', 'Label ready') : KText::_('CBX_DISPATCH_TAB_PACKED', 'Packed')));?></span>
					<span class="text-body-secondary"><?php echo hsc(implode(', ', array_filter(array($this->texts->getService($package), $package->trackingNumber, $this->texts->getSize($package->size), $this->texts->getWeight($package->weight)), 'strlen')));?></span>
				</div>
				<p><?php echo hsc($this->texts->getContents($this->order, $package->items));?></p>
				<div class="cb-dispatch-actions cb-dispatch-actions-start">
					<?php if ($package->hasLabel() && !$isGone) { ?>
						<a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?php echo hsc($this->getUrl('printLabels', array('packages' => $package->id)));?>"><?php echo hsc(KText::_('CBX_LABEL_PRINT', 'Print label'));?></a>
						<?php if ($package->customsFile !== '') { ?><a class="btn btn-sm btn-outline-secondary" target="_blank" href="<?php echo hsc($this->getUrl('customsPapers', array('package' => $package->id)));?>"><?php echo hsc(KText::_('CBX_CUSTOMS_PRINT', 'Print customs papers'));?></a><?php } ?>
						<form method="post" action="<?php echo hsc($this->getUrl('cancelLabel'));?>" data-cb-dispatch-confirm="<?php echo hsc(KText::_('CBX_LABEL_CANCEL_ASK', 'Cancel this label? The parcel has to be packed again.'));?>">
							<?php echo ConfigboxFormTokenHelper::getHiddenField();?><input type="hidden" name="package" value="<?php echo $package->id;?>">
							<button type="submit" class="btn btn-sm btn-outline-secondary" data-cb-dispatch-busy><span class="cb-idle"><?php echo hsc(KText::_('CBX_LABEL_CANCEL', 'Cancel label'));?></span><span class="cb-busy-label"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('CBX_LABELS_ASKING', 'Asking the carriers…'));?></span></button>
						</form>
					<?php } elseif (!$isGone) { ?>
						<form method="post" action="<?php echo hsc($this->getUrl('unpack'));?>">
							<?php echo ConfigboxFormTokenHelper::getHiddenField();?><input type="hidden" name="package" value="<?php echo $package->id;?>">
							<button type="submit" class="btn btn-sm btn-outline-secondary"><?php echo hsc(KText::_('CBX_PACK_UNPACK', 'Pack it differently'));?></button>
						</form>
					<?php } else { ?>
						<form method="post" action="<?php echo hsc($this->getUrl('takeBack'));?>" data-cb-dispatch-confirm="<?php echo hsc(KText::_('CBX_DISPATCH_TAKE_BACK_ASK', 'Has the parcel not left yet? It waits for the carrier again. An e-mail that went out cannot be taken back.'));?>">
							<?php echo ConfigboxFormTokenHelper::getHiddenField();?><input type="hidden" name="package" value="<?php echo $package->id;?>">
							<button type="submit" class="btn btn-sm btn-outline-secondary"><?php echo hsc(KText::_('CBX_DISPATCH_TAKE_BACK', 'Not handed over yet'));?></button>
						</form>
					<?php } ?>
				</div>
			</div>
		<?php } ?>
	</div>
</section>
