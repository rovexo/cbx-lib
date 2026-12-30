<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What the labels of the chosen orders cost; nothing is bought before the button.
 *
 * @var $this ConfigboxViewAdmindispatchlabels
 */
$buyable = $this->getBuyable();
$left = count($this->plans) - count($buyable);
$labels = array_sum(array_map(function($plan) { return count($plan->packages); }, $buyable));
$total = $this->getTotalText();
$summary = array(
	(count($buyable) === 1) ? KText::_('CBX_LABELS_ONE_ORDER_READY', '1 order is ready.') : sprintf(KText::_('CBX_LABELS_ORDERS_READY', '%s orders are ready.'), count($buyable)),
	($left === 0) ? '' : (($left === 1) ? KText::_('CBX_LABELS_ONE_LEFT_OUT', '1 is left out.') : sprintf(KText::_('CBX_LABELS_LEFT_OUT', '%s are left out.'), $left)),
);
$isTest = (bool) array_filter($buyable, function($plan) { return $plan->chosen->test; });
?>
<p class="cb-dispatch-intro"><?php echo hsc(KText::_('CBX_LABELS_INTRO', 'The carriers charge the labels to your accounts. Most carriers let you cancel a label until the parcel is handed over.'));?></p>
<form method="post" action="<?php echo hsc($this->getUrl('buyLabels'));?>" data-cb-labels-form>
	<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
	<div class="table-responsive">
		<table class="table cb-dispatch-table">
			<thead><tr>
				<th scope="col"><?php echo hsc(KText::_('Order'));?></th>
				<th scope="col"><?php echo hsc(KText::_('CBX_DISPATCH_SHIP_TO', 'Ship to'));?></th>
				<th scope="col"><?php echo hsc(KText::_('CBX_LABEL_SERVICE', 'Service'));?></th>
				<th scope="col"><?php echo hsc(KText::_('CBX_DISPATCH_PARCELS_HEAD', 'Parcels'));?></th>
				<th scope="col"><?php echo hsc(KText::_('CBX_LABELS_PRICE', 'Price of the carrier'));?></th>
			</tr></thead>
			<tbody>
				<?php foreach ($this->plans as $id => $plan) { ?>
					<tr data-cb-labels-order="<?php echo (int) $id;?>">
						<th scope="row"><a href="<?php echo hsc($this->getPackUrl($id));?>"><?php echo hsc($plan->order->getNumber());?></a><span class="cb-dispatch-sub"><?php echo hsc($plan->order->getCustomer());?></span></th>
						<td><?php echo hsc($plan->order->isPickup() ? KText::_('CBX_DISPATCH_PICKUP_HERE', 'Is picked up') : $this->texts->getPlace($plan->order));?></td>
						<td><?php if ($plan->chosen !== null) { echo hsc($plan->chosen->getTitle()); if (!$plan->isBuyersChoice) { ?><span class="cb-dispatch-sub"><?php echo hsc(KText::_('CBX_LABELS_CHEAPEST', 'The cheapest'));?></span><?php } } ?></td>
						<td class="cb-dispatch-short"><?php echo hsc($this->texts->countParcels(count($plan->packages)));?><?php $weight = $this->texts->getWeight(array_sum(array_map(function($package) { return $package->weight; }, $plan->packages))); if ($weight !== '') { ?><span class="cb-dispatch-sub"><?php echo hsc($weight);?></span><?php } ?></td>
						<td>
							<?php if ($plan->chosen !== null) { ?>
								<?php echo hsc($this->texts->getMoney($plan->chosen->rate->net, $plan->chosen->rate->currency));?>
								<input type="hidden" name="ids[]" value="<?php echo (int) $id;?>">
								<input type="hidden" name="service[<?php echo (int) $id;?>]" value="<?php echo hsc($plan->chosen->getKey());?>">
								<input type="hidden" name="price[<?php echo (int) $id;?>]" value="<?php echo $plan->chosen->rate->net;?>">
							<?php } else { ?>
								<?php echo hsc($this->texts->getProblem($plan));?>
								<?php if ($plan->problem === 'no_customs') { ?><br><a href="<?php echo hsc($this->getUrl('customs', array('id' => $id)));?>"><?php echo hsc(KText::_('CBX_CUSTOMS_ENTER', 'Enter them'));?></a>
								<?php } elseif ($plan->problem !== 'pickup') { ?><br><a href="<?php echo hsc($this->getPackUrl($id));?>"><?php echo hsc(KText::_('CBX_LABELS_OPEN', 'Open the order'));?></a><?php } ?>
							<?php } ?>
						</td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
	<?php if ($isTest) { ?><p class="form-text"><?php echo hsc(KText::_('CBX_LABEL_TEST', 'This account is in test mode: the label is only a sample and costs nothing.'));?></p><?php } ?>
	<div class="cb-dispatch-head">
		<span><?php echo hsc(implode(' ', array_filter($summary, 'strlen')));?></span>
		<span class="cb-dispatch-actions">
			<a class="btn btn-outline-secondary" href="<?php echo hsc($this->getUrl());?>"><?php echo hsc(KText::_('Cancel'));?></a>
			<?php if ($buyable) { ?>
				<button type="submit" class="btn btn-primary" data-cb-dispatch-busy>
					<span class="cb-idle"><?php echo hsc(($labels === 1) ? sprintf(KText::_('CBX_LABEL_BUY_ONE', 'Buy the label for %s'), $total) : sprintf(KText::_('CBX_LABEL_BUY_MANY', 'Buy %2$s labels for %1$s'), $total, $labels));?></span>
					<span class="cb-busy-label"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo hsc(KText::_('CBX_LABELS_BUYING', 'Buying the labels…'));?></span>
				</button>
			<?php } ?>
		</span>
	</div>
</form>
