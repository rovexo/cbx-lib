<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The packing slip of one parcel ($this->parcel). Without prices: the parcel may go to somebody else than the buyer.
 *
 * @var $this ConfigboxViewAdmindispatchpapers
 */
$order = $this->parcel['order'];
$package = $this->parcel['package'];
$others = $this->getOtherPieces();
$later = $order->getLoosePieces();
$reference = trim($order->row->string('customer_reference') ?: $order->row->string('buyer_reference'));
$service = ($package->carrier !== '') ? $this->texts->getService($package) : ($order->delivery ? implode(', ', array_filter(array($order->delivery->carrier, $order->delivery->title), 'strlen')) : '');
?>
<div class="slip">
	<?php if (!$this->isSmall) { echo $this->pdfDocument->getViewOutput('letterhead'); } ?>
	<table class="title-row"><tr>
		<td><h1><?php echo hsc(KText::_('CBX_PACKING_SLIP', 'Packing slip'));?></h1><?php if ($this->isSmall) { echo hsc($this->pdfDocument->shopData->shopname); } ?></td>
		<td class="right"><?php echo $this->barcode->getHtml($order->getNumber(), $this->isSmall ? 0.2 : 0.3, $this->isSmall ? 8 : 11);?><?php echo hsc($order->getNumber());?></td>
	</tr></table>
	<table class="parties"><tr>
		<td class="parties-col">
			<div class="block-label"><?php echo hsc($order->isPickup() ? KText::_('Customer') : KText::_('CBX_DISPATCH_SHIP_TO', 'Ship to'));?></div>
			<div class="party-block"><?php echo $order->isPickup() ? hsc($order->getCustomer()) : implode('<br>', array_map('hsc', $this->texts->getAddressLines($order->shipTo, $order->countryName)));?></div>
		</td>
		<td class="parties-gap"></td>
		<td class="parties-col">
			<div class="block-label"><?php echo hsc(sprintf(KText::_('CBX_PACKING_SLIP_ORDER', 'Order of %s'), $this->texts->getDate($order->row->string('created_at'))));?></div>
			<div class="party-block">
				<?php if ($reference !== '') { echo hsc(sprintf(KText::_('CBX_PACKING_SLIP_REFERENCE', 'Your reference: %s'), $reference));?><br><?php } ?>
				<?php if ($service !== '') { echo hsc($service);?><br><?php } ?>
				<strong><?php echo hsc(sprintf(KText::_('CBX_PACKING_SLIP_PARCEL', 'Parcel %1$s of %2$s'), $this->parcel['position'], $this->parcel['of']));?></strong>
			</div>
		</td>
	</tr></table>
	<table class="items">
		<thead><tr>
			<th><?php echo hsc(KText::_('CBX_PACK_ITEM', 'Item'));?></th>
			<th style="width: <?php echo $this->isSmall ? 28 : 45;?>mm"><?php echo hsc(KText::_('SKU'));?></th>
			<th class="num" style="width: 14mm"><?php echo hsc(KText::_('CBX_PACK_PIECES', 'Pieces'));?></th>
		</tr></thead>
		<tbody>
			<?php foreach ($package->items as $lineId => $pieces) { if (!isset($order->lines[$lineId])) { continue; } $line = $order->lines[$lineId]; ?>
				<tr>
					<td><strong><?php echo hsc($line->title);?></strong><?php if ($line->selections) { ?><br><span class="muted"><?php echo hsc(implode(', ', $line->selections));?></span><?php } ?></td>
					<td><?php echo hsc($line->sku);?><?php if ($line->code !== '' && $line->code !== $line->sku) { ?><br><span class="muted"><?php echo hsc($line->code);?></span><?php } ?></td>
					<td class="num"><?php echo $pieces;?></td>
				</tr>
			<?php } ?>
		</tbody>
	</table>
	<?php if ($others) { ?><div class="others"><strong><?php echo hsc(($this->parcel['of'] > 2) ? KText::_('CBX_PACKING_SLIP_OTHERS', 'In the other parcels:') : KText::_('CBX_PACKING_SLIP_OTHER', 'In the other parcel:'));?></strong> <?php echo hsc($this->texts->getContents($order, $others));?></div><?php } ?>
	<?php if ($later) { ?><div class="others"><strong><?php echo hsc(KText::_('CBX_PACKING_SLIP_LATER', 'Comes later:'));?></strong> <?php echo hsc($this->texts->getContents($order, $later));?></div><?php } ?>
	<?php if ($this->slipText !== '') { ?><div class="store-text"><?php echo nl2br(hsc($this->slipText));?></div><?php } ?>
</div>
