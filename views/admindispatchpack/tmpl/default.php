<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Packing an order. One form holds everything, so every button keeps what is typed; the address has a form of its own.
 * Parts: `parcels` (`parcel`, `item`), `packed`, `address`, `label` or `own`.
 *
 * @var $this ConfigboxViewAdmindispatchpack
 */
$order = $this->order;
$canPack = $order && array_sum($order->getPiecesToPack()) > 0;
?>
<div <?php echo $this->getViewAttributes();?>>
	<a class="cb-dispatch-back" href="<?php echo hsc($this->getUrl());?>"><?php echo hsc(KText::_('CBX_DISPATCH_BACK', 'All orders to ship'));?></a>
	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo hsc($this->getPageTitle());?></h1>
		<?php if ($order) { $state = $this->texts->getState($order); ?>
			<?php if ($canPack) { ?><span class="badge rounded-pill <?php echo ($state['tone'] === 'attention') ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' : 'bg-body-secondary text-body border';?>"><?php echo hsc($state['text']);?></span><?php } ?>
			<span class="cb-dispatch-actions">
				<a class="btn btn-outline-secondary" href="<?php echo hsc($this->getOrderUrl($order->getId()));?>"><?php echo hsc(KText::_('CBX_PACK_SEE_ORDER', 'See the order'));?></a>
				<?php if ($canPack) { ?><button type="submit" class="btn btn-outline-secondary" form="cb-pack-form" name="do" value="slips" formtarget="_blank"><?php echo hsc(KText::_('CBX_DISPATCH_PRINT_SLIPS', 'Print packing slips'));?></button><?php } ?>
				<?php if ($this->nextId > 0) { ?><a class="btn btn-outline-secondary" href="<?php echo hsc($this->getPackUrl($this->nextId));?>" data-cb-pack-next><?php echo hsc(KText::_('CBX_PACK_NEXT', 'Next order'));?></a><?php } ?>
			</span>
		<?php } ?>
	</div>
	<?php if (!$order) { ?>
		<p class="cb-dispatch-empty"><?php echo hsc(KText::_('CBX_DISPATCH_ORDER_GONE', 'This order is not there any more.'));?></p>
	<?php } else { ?>
		<div class="cb-pack-columns">
			<div class="cb-pack-column">
				<?php $this->renderView('packed');?>
				<?php if ($canPack) { ?>
					<form method="post" id="cb-pack-form" action="<?php echo hsc($this->getUrl('savePacking'));?>" data-cb-pack-form>
						<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
						<input type="hidden" name="id" value="<?php echo $order->getId();?>">
						<?php $this->renderView('parcels');?>
					</form>
				<?php } elseif (!$order->getPackages('packed')) { ?>
					<p class="cb-dispatch-empty"><?php echo hsc(KText::_('CBX_PACK_NOTHING_LEFT', 'Everything in this order has been sent.'));?></p>
				<?php } ?>
			</div>
			<div class="cb-pack-column">
				<?php $this->renderView('address');?>
				<?php if ($canPack) { $this->renderView($this->plan ? 'label' : 'own'); } ?>
			</div>
		</div>
	<?php } ?>
</div>
