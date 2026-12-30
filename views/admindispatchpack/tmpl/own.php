<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Sending without a label from CBX: the carrier and number of each parcel where there are any, then "packed" or
 * "shipped". The whole card in a store without carrier accounts; below the label in the others.
 *
 * @var $this ConfigboxViewAdmindispatchpack
 */
$isPickup = $this->order->isPickup();
$isMain = !$this->plan;
?>
<section class="card cb-dispatch-card" data-cb-pack-own>
	<div class="card-body">
		<?php if ($isMain) { ?>
			<h2 class="cb-dispatch-heading"><?php echo hsc($isPickup ? KText::_('CBX_PACK_PICKUP', 'Pick-up') : KText::_('CBX_PACK_SHIPPING', 'Shipping'));?></h2>
			<?php if (!$isPickup && $this->order->delivery !== null) { ?><p><?php echo hsc(implode(', ', array_filter(array($this->order->delivery->title, $this->order->delivery->carrier), 'strlen')));?></p><?php } ?>
		<?php } else { ?>
			<button type="button" class="cb-disclosure" aria-expanded="<?php echo $this->plan->offers ? 'false' : 'true';?>" aria-controls="cb-pack-own-fields"><?php echo hsc(KText::_('CBX_PACK_ELSEWHERE', 'Label made elsewhere?'));?></button>
		<?php } ?>
		<div id="cb-pack-own-fields" class="cb-pack-own-fields"<?php echo (!$isMain && $this->plan->offers) ? ' hidden' : '';?>>
			<?php if (!$isPickup) { ?>
				<datalist id="cb-pack-carriers"><?php foreach ($this->carrierNames as $name) { ?><option value="<?php echo hsc($name);?>"><?php } ?></datalist>
				<?php foreach ($this->packages as $key => $package) {
					$this->key = $key;
					$carrier = ($package->carrier !== '') ? $package->carrier : ($this->order->delivery ? $this->order->delivery->carrier : '');
					?>
					<fieldset class="cb-pack-own-parcel">
						<?php if (count($this->packages) > 1) { ?><legend><?php echo hsc($this->getParcelName($key));?></legend><?php } ?>
						<div><label class="form-label" for="cb-pack-carrier-<?php echo $key;?>"><?php echo hsc(KText::_('CBX_DISPATCH_CARRIER', 'Carrier'));?></label><input class="form-control" form="cb-pack-form" list="cb-pack-carriers" maxlength="64" id="cb-pack-carrier-<?php echo $key;?>" name="<?php echo hsc($this->getFieldName('carrier'));?>" value="<?php echo hsc($carrier);?>"></div>
						<div><label class="form-label" for="cb-pack-number-<?php echo $key;?>"><?php echo hsc(KText::_('CBX_DISPATCH_NUMBER', 'Tracking number'));?></label><input class="form-control" form="cb-pack-form" maxlength="128" autocomplete="off" id="cb-pack-number-<?php echo $key;?>" name="<?php echo hsc($this->getFieldName('number'));?>" value="<?php echo hsc($package->trackingNumber);?>"></div>
					</fieldset>
				<?php } ?>
				<p class="form-text"><?php echo hsc(KText::_('CBX_PACK_OWN_HINT', 'Both can stay empty, for example when you deliver yourself.'));?></p>
				<label class="cb-dispatch-notify"><input type="checkbox" class="form-check-input" form="cb-pack-form" name="notify" value="1"<?php echo $this->features->tellsCustomers() ? ' checked' : '';?>> <span><?php echo hsc(KText::_('CBX_PACK_NOTIFY', 'When marked as shipped, tell the customer by e-mail'));?></span></label>
			<?php } ?>
			<div class="cb-dispatch-actions cb-dispatch-actions-start">
				<button type="submit" class="btn <?php echo $isMain ? 'btn-primary' : 'btn-outline-secondary';?>" form="cb-pack-form" name="do" value="ship" data-cb-dispatch-busy>
					<span class="cb-idle"><?php echo hsc($isPickup ? KText::_('CBX_DISPATCH_PICKED_UP', 'Picked up') : KText::_('CBX_DISPATCH_MARK_SHIPPED', 'Mark as shipped'));?></span>
					<span class="cb-busy-label"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('CBX_DISPATCH_WORKING', 'One moment…'));?></span>
				</button>
				<button type="submit" class="btn btn-outline-secondary" form="cb-pack-form" name="do" value="packed"><?php echo hsc(KText::_('CBX_PACK_MARK_PACKED', 'Mark as packed'));?></button>
			</div>
		</div>
	</div>
</section>
