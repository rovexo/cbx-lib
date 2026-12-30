<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One item ($this->line) in the parcel $this->key. data-cb-pack-codes: what a scanner may read for it.
 *
 * @var $this ConfigboxViewAdmindispatchpack
 */
$line = $this->line;
$pieces = $this->packages[$this->key]->items[$line->id];
$label = sprintf(KText::_('CBX_PACK_PIECES_OF', 'Pieces of %1$s, %2$s'), $line->title, $this->getParcelName($this->key));
$codes = array_values(array_filter(array($line->sku, $line->code), 'strlen'));
?>
<tr data-cb-pack-item="<?php echo $line->id;?>" data-cb-pack-codes="<?php echo hsc(json_encode($codes));?>">
	<th scope="row">
		<?php echo hsc($line->title);?>
		<?php if ($line->getReference() !== '') { ?><span class="cb-dispatch-sub"><?php echo hsc($line->getReference());?></span><?php } ?>
		<?php if ($line->selections) { ?><span class="cb-dispatch-sub"><?php echo hsc(implode(', ', $line->selections));?></span><?php } ?>
	</th>
	<td class="cb-pack-pieces">
		<input class="form-control" type="number" min="0" max="<?php echo $this->order->getPiecesToPack()[$line->id] ?? $pieces;?>" name="<?php echo hsc($this->getFieldName('items').'['.$line->id.']');?>" value="<?php echo $pieces;?>" aria-label="<?php echo hsc($label);?>" data-cb-pack-pieces>
		<span class="badge rounded-pill bg-body-secondary text-body border" data-cb-pack-scanned data-text="<?php echo hsc(KText::_('CBX_PACK_SCANNED', '%1$s of %2$s scanned'));?>" hidden></span>
	</td>
	<td class="cb-pack-move">
		<select class="form-select" name="move[<?php echo $this->key;?>][<?php echo $line->id;?>]" data-cb-pack-move aria-label="<?php echo hsc(sprintf(KText::_('CBX_PACK_MOVE_ITEM', 'Move %s to another parcel'), $line->title));?>">
			<option value=""><?php echo hsc(KText::_('CBX_PACK_MOVE', 'Move to…'));?></option>
			<?php foreach (array_keys($this->packages) as $other) { if ($other !== $this->key) { ?><option value="<?php echo $other;?>"><?php echo hsc($this->getParcelName($other));?></option><?php } } ?>
			<option value="new"><?php echo hsc(KText::_('CBX_PACK_MOVE_NEW', 'A new parcel'));?></option>
		</select>
	</td>
</tr>
