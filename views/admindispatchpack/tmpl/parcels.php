<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The parcels being packed (part `parcel` for each), scanning, and what is in no parcel yet.
 *
 * @var $this ConfigboxViewAdmindispatchpack
 */
$loose = $this->getLoosePieces();
$count = array_sum($loose);
?>
<section class="card cb-dispatch-card">
	<div class="card-body">
		<div class="cb-dispatch-head">
			<h2 class="cb-dispatch-heading"><?php echo hsc(KText::_('CBX_DISPATCH_PARCELS_HEAD', 'Parcels'));?></h2>
			<?php if ($this->isSuggested && !array_filter($this->packages, function($package) { return !$package->size->isComplete(); })) { ?><span class="text-body-secondary"><?php echo hsc(KText::_('CBX_PACK_SUGGESTED', 'Suggested from the sizes of the products. Change what you pack differently.'));?></span><?php } ?>
		</div>
		<div>
			<label class="form-label" for="cb-pack-scan"><?php echo hsc(KText::_('CBX_PACK_SCAN', 'Scan an item'));?></label>
			<input class="form-control" id="cb-pack-scan" autocomplete="off" data-cb-pack-scan placeholder="<?php echo hsc(KText::_('CBX_PACK_SCAN_WHAT', 'SKU or configuration code'));?>" aria-describedby="cb-pack-scan-hint">
			<div class="form-text" id="cb-pack-scan-hint"><?php echo hsc(KText::_('CBX_PACK_SCAN_HINT', 'A scanner that types works here. Each scan ticks one piece.'));?></div>
			<div class="cb-pack-scan-result" data-cb-pack-scan-result role="status" data-unknown="<?php echo hsc(KText::_('CBX_PACK_SCAN_UNKNOWN', '“%s” is not in these parcels.'));?>" data-enough="<?php echo hsc(KText::_('CBX_PACK_SCAN_ENOUGH', '“%s” is complete already.'));?>"></div>
		</div>
		<?php foreach (array_keys($this->packages) as $key) {
			$this->key = $key;
			$this->renderView('parcel');
		} ?>
		<?php if ($count > 0) { ?>
			<div class="alert alert-warning" data-cb-pack-loose>
				<strong><?php echo hsc(($count === 1) ? KText::_('CBX_PACK_ONE_LOOSE', '1 piece is in no parcel yet:') : sprintf(KText::_('CBX_PACK_LOOSE', '%s pieces are in no parcel yet:'), $count));?></strong>
				<?php echo hsc($this->texts->getContents($this->order, $loose));?>.
				<?php echo hsc(KText::_('CBX_PACK_LOOSE_WHAT', 'Leave it out to ship it later, or'));?>
				<button type="submit" class="btn btn-link cb-dispatch-link" name="do" value="rest"><?php echo hsc(KText::_('CBX_PACK_LOOSE_NEW', 'put it into a new parcel'));?></button>.
			</div>
		<?php } ?>
		<div class="cb-dispatch-actions cb-dispatch-actions-start">
			<button type="submit" class="btn btn-outline-secondary" name="do" value="add"><?php echo hsc(KText::_('CBX_PACK_ADD', 'Add a parcel'));?></button>
			<button type="submit" class="btn btn-outline-secondary" name="do" value="save"><?php echo hsc(KText::_('CBX_PACK_SAVE', 'Save for later'));?></button>
		</div>
	</div>
</section>
