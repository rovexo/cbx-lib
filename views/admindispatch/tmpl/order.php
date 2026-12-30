<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One order to ship ($this->order).
 *
 * @var $this ConfigboxViewAdmindispatch
 */
$order = $this->order;
$state = $this->texts->getState($order);
$parcels = $this->getParcels($order);
$open = array_sum($order->getPiecesToPack());
$isPartial = $open < $order->countPieces();
$tones = array('attention' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle', 'neutral' => 'bg-body-secondary text-body border');
?>
<tr data-cb-dispatch-order="<?php echo $order->getId();?>">
	<td class="cb-dispatch-tick"><input type="checkbox" class="form-check-input" name="ids[]" value="<?php echo $order->getId();?>" data-cb-dispatch-one aria-label="<?php echo hsc(sprintf(KText::_('CBX_DISPATCH_SELECT_ORDER', 'Select order %s'), $order->getNumber()));?>"></td>
	<th scope="row"><a href="<?php echo hsc($this->getPackUrl($order->getId()));?>"><?php echo hsc($order->getNumber());?></a><span class="cb-dispatch-sub"><?php echo hsc($order->getCustomer());?></span></th>
	<td><?php echo hsc($this->texts->getWaiting($order));?></td>
	<td><?php echo hsc($order->isPickup() ? KText::_('CBX_DISPATCH_PICKUP_HERE', 'Is picked up') : $this->texts->getPlace($order));?></td>
	<?php if ($this->showDelivery) { ?>
		<td><?php if ($order->delivery !== null) { ?><?php echo hsc($order->delivery->title);?><?php if ($order->delivery->carrier !== '') { ?><span class="cb-dispatch-sub"><?php echo hsc($order->delivery->carrier);?></span><?php } } ?></td>
	<?php } ?>
	<td>
		<?php if ($isPartial) { ?>
			<?php echo hsc(sprintf(KText::_('CBX_DISPATCH_OPEN_PIECES', '%1$s of %2$s pieces open'), $open, $order->countPieces()));?>
		<?php } else { ?>
			<?php echo hsc($this->texts->countParcels($parcels[0]));?>
		<?php } ?>
		<?php if ($parcels[1] > 0) { ?><span class="cb-dispatch-sub"><?php echo hsc($this->texts->getWeight($parcels[1]));?></span><?php } ?>
	</td>
	<td><span class="badge rounded-pill <?php echo $tones[$state['tone']];?>" data-cb-dispatch-state><?php echo hsc($state['text']);?></span></td>
</tr>
