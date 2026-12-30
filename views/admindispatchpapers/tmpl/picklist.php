<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The pick list: what to fetch for all chosen orders. Equal things are added up, configurations stay apart.
 *
 * @var $this ConfigboxViewAdmindispatchpapers
 */
$count = count($this->orders);
$many = ($count > 1);
?>
<table class="title-row"><tr>
	<td><h1><?php echo hsc(KText::_('CBX_PICK_LIST', 'Pick list'));?></h1></td>
	<td class="right muted"><?php echo hsc($this->texts->getTime(gmdate('Y-m-d H:i:s')));?><br><?php echo hsc($many ? sprintf(KText::_('CBX_DISPATCH_ORDERS', '%s orders'), $count) : $this->orders[0]->getNumber());?></td>
</tr></table>
<table class="items">
	<thead><tr>
		<th style="width: 7mm"></th>
		<th><?php echo hsc(KText::_('CBX_PACK_ITEM', 'Item'));?></th>
		<th style="width: 45mm"><?php echo hsc(KText::_('SKU'));?></th>
		<th class="num" style="width: 14mm"><?php echo hsc(KText::_('CBX_PACK_PIECES', 'Pieces'));?></th>
		<?php if ($many) { ?><th style="width: 42mm"><?php echo hsc(KText::_('CBX_PICK_LIST_ORDERS', 'For orders'));?></th><?php } ?>
	</tr></thead>
	<tbody>
		<?php foreach ($this->getPickItems() as $item) { $line = $item['line']; ?>
			<tr>
				<td><div class="box"></div></td>
				<td><strong><?php echo hsc($line->title);?></strong><?php if ($line->selections) { ?><br><span class="muted"><?php echo hsc(implode(', ', $line->selections));?></span><?php } ?></td>
				<td><?php echo hsc($line->sku);?><?php if ($line->code !== '' && $line->code !== $line->sku) { ?><br><span class="muted"><?php echo hsc($line->code);?></span><?php } ?></td>
				<td class="num"><?php echo $item['pieces'];?></td>
				<?php if ($many) { ?><td><?php echo implode('<br>', array_map(function($number, $pieces) { return hsc($number.(($pieces > 1) ? ' × '.$pieces : '')); }, array_keys($item['orders']), $item['orders']));?></td><?php } ?>
			</tr>
		<?php } ?>
	</tbody>
</table>
