<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The parcels one carrier takes ($this->groups[$this->group]). Without a carrier, tracking numbers are typed here.
 *
 * @var $this ConfigboxViewAdmindispatch
 */
$parcels = $this->groups[$this->group];
$isPickup = $this->isPickupGroup($this->group);
$first = $parcels[0];
$carrier = ($first['package']->carrier !== '') ? $first['package']->carrier : ($first['order']->delivery ? $first['order']->delivery->carrier : '');
$title = $isPickup ? KText::_('CBX_DISPATCH_GROUP_PICKUP', 'To be picked up here') : (($carrier !== '') ? $carrier : KText::_('CBX_DISPATCH_GROUP_OWN', 'No carrier named'));
$weight = $this->texts->getWeight(array_sum(array_map(function($parcel) { return $parcel['package']->weight; }, $parcels)));
$canType = !$isPickup && (bool) array_filter($parcels, function($parcel) { return !$parcel['package']->hasLabel(); });
$this->canBookPickup = !$isPickup && isset($this->features->getPickupAccounts()[$first['package']->accountId])
	&& (bool) array_filter($parcels, function($parcel) { return $parcel['package']->hasLabel() && $parcel['package']->pickupId === 0; });
?>
<form method="post" action="<?php echo hsc($this->getUrl('handOver'));?>" class="card cb-dispatch-card" data-cb-dispatch-group="<?php echo hsc($this->group);?>">
	<div class="card-body">
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<input type="hidden" name="group" value="<?php echo hsc($this->group);?>">
		<div class="cb-dispatch-head">
			<h2 class="cb-dispatch-heading"><?php echo hsc($title);?></h2>
			<span class="text-body-secondary"><?php echo hsc(implode(', ', array_filter(array($this->texts->countParcels(count($parcels)), $weight))));?></span>
			<span class="cb-dispatch-actions">
				<?php if ($canType) { ?><button type="submit" class="btn btn-outline-secondary" name="do" value="save"><?php echo hsc(KText::_('CBX_DISPATCH_SAVE_NUMBERS', 'Save the numbers'));?></button><?php } ?>
				<?php if (!$isPickup) { ?><button type="submit" class="btn btn-outline-secondary" name="do" value="list" formtarget="_blank"><?php echo hsc(KText::_('CBX_DISPATCH_PRINT_LIST', 'Print hand-over list'));?></button><?php } ?>
				<button type="submit" class="btn btn-primary" name="do" value="handover" data-cb-dispatch-busy>
					<span class="cb-idle"><?php echo hsc($isPickup ? KText::_('CBX_DISPATCH_PICKED_UP', 'Picked up') : KText::_('CBX_DISPATCH_HANDED', 'Handed over'));?></span>
					<span class="cb-busy-label"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('CBX_DISPATCH_WORKING', 'One moment…'));?></span>
				</button>
			</span>
		</div>
		<div class="table-responsive">
			<table class="table cb-dispatch-table">
				<thead>
					<tr>
						<th scope="col" class="cb-dispatch-tick"><input type="checkbox" class="form-check-input" data-cb-dispatch-all checked aria-label="<?php echo hsc(KText::_('CBX_DISPATCH_SELECT_ALL', 'Select all'));?>"></th>
						<th scope="col"><?php echo hsc(KText::_('Order'));?></th>
						<th scope="col"><?php echo hsc($isPickup ? KText::_('Customer') : KText::_('CBX_DISPATCH_SHIP_TO', 'Ship to'));?></th>
						<th scope="col"><?php echo hsc(KText::_('CBX_SHIPMENT_PARCEL', 'Parcel'));?></th>
						<?php if (!$isPickup) { ?>
							<?php if ($canType) { ?><th scope="col"><?php echo hsc(KText::_('CBX_DISPATCH_CARRIER', 'Carrier'));?></th><?php } ?>
							<th scope="col"><?php echo hsc(KText::_('CBX_DISPATCH_NUMBER', 'Tracking number'));?></th>
						<?php } ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($parcels as $parcel) {
						$order = $parcel['order'];
						$package = $parcel['package'];
						$name = sprintf(KText::_('CBX_DISPATCH_PARCEL_OF_ORDER', 'Parcel %1$s of order %2$s'), $parcel['position'], $order->getNumber());
						?>
						<tr data-cb-dispatch-package="<?php echo $package->id;?>">
							<td class="cb-dispatch-tick"><input type="checkbox" class="form-check-input" name="packages[]" value="<?php echo $package->id;?>" checked data-cb-dispatch-one aria-label="<?php echo hsc($name);?>"></td>
							<th scope="row"><a href="<?php echo hsc($this->getPackUrl($order->getId()));?>"><?php echo hsc($order->getNumber());?></a><?php if (!$isPickup) { ?><span class="cb-dispatch-sub"><?php echo hsc($order->getCustomer());?></span><?php } ?></th>
							<td><?php echo hsc($isPickup ? $order->getCustomer() : $this->texts->getPlace($order));?></td>
							<td><?php echo hsc(sprintf(KText::_('CBX_DISPATCH_N_OF_M', '%1$s of %2$s'), $parcel['position'], $parcel['of']));?><span class="cb-dispatch-sub"><?php echo hsc($this->texts->getContents($order, $package->items));?></span></td>
							<?php if (!$isPickup) { ?>
								<?php if ($canType) { ?>
									<td><?php if ($package->hasLabel()) { echo hsc($package->carrier); } else { ?><input class="form-control" name="carrier[<?php echo $package->id;?>]" value="<?php echo hsc($package->carrier);?>" maxlength="64" aria-label="<?php echo hsc(KText::_('CBX_DISPATCH_CARRIER', 'Carrier').', '.$name);?>"><?php } ?></td>
								<?php } ?>
								<td>
									<?php if ($package->hasLabel()) { echo hsc($package->trackingNumber); } else { ?><input class="form-control" name="number[<?php echo $package->id;?>]" value="<?php echo hsc($package->trackingNumber);?>" maxlength="128" aria-label="<?php echo hsc(KText::_('CBX_DISPATCH_NUMBER', 'Tracking number').', '.$name);?>"><?php } ?>
									<?php if (isset($this->pickups[$package->pickupId])) { $pickup = $this->pickups[$package->pickupId]; ?><span class="cb-dispatch-sub"><?php echo hsc(sprintf(KText::_('CBX_PICKUP_COMES', 'Fetched on %1$s between %2$s and %3$s'), KenedoTimeHelper::getFormattedOnly($pickup['day'], 'date'), $pickup['from'], $pickup['until']));?></span><?php } ?>
								</td>
							<?php } ?>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
		<?php if (!$isPickup) { ?>
			<label class="cb-dispatch-notify"><input type="checkbox" class="form-check-input" name="notify" value="1"<?php echo $this->features->tellsCustomers() ? ' checked' : '';?>> <span><?php echo hsc(KText::_('CBX_DISPATCH_NOTIFY', 'Tell the customers by e-mail'));?></span></label>
		<?php } ?>
		<?php if ($this->canBookPickup) { $this->renderView('pickup'); } ?>
	</div>
</form>
