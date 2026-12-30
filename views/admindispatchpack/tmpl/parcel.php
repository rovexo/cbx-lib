<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One parcel being packed ($this->packages[$this->key]): its items (part `item`), its size and weight.
 *
 * @var $this ConfigboxViewAdmindispatchpack
 */
$package = $this->packages[$this->key];
$id = 'cb-pack-'.$this->key;
$size = $package->size;
$sides = array(
	'length' => array(KText::_('CBX_SIZE_LENGTH', 'Length'), $size->length),
	'width' => array(KText::_('CBX_SIZE_WIDTH', 'Width'), $size->width),
	'height' => array(KText::_('CBX_SIZE_HEIGHT', 'Height'), $size->height),
);
?>
<div class="cb-pack-parcel" data-cb-pack-parcel="<?php echo $this->key;?>">
	<input type="hidden" name="<?php echo hsc($this->getFieldName('id'));?>" value="<?php echo $package->id;?>">
	<div class="cb-dispatch-head">
		<h3 class="cb-pack-parcel-title"><?php echo hsc($this->getParcelName($this->key));?></h3>
		<?php if (count($this->packages) > 1) { ?>
			<span class="cb-dispatch-actions"><button type="submit" class="btn btn-sm btn-outline-secondary" name="do" value="remove:<?php echo $this->key;?>"><?php echo hsc(KText::_('Remove'));?></button></span>
		<?php } ?>
	</div>
	<table class="table cb-dispatch-table">
		<thead><tr>
			<th scope="col"><?php echo hsc(KText::_('CBX_PACK_ITEM', 'Item'));?></th>
			<th scope="col" class="cb-pack-pieces"><?php echo hsc(KText::_('CBX_PACK_PIECES', 'Pieces'));?></th>
			<th scope="col" class="cb-pack-move"><?php echo hsc(KText::_('CBX_PACK_OTHER_PARCEL', 'Other parcel'));?></th>
		</tr></thead>
		<tbody>
			<?php foreach ($this->order->lines as $line) {
				if (!isset($package->items[$line->id])) {
					continue;
				}
				$this->line = $line;
				$this->renderView('item');
			} ?>
			<?php if (!$package->items) { ?><tr><td colspan="3" class="text-body-secondary"><?php echo hsc(KText::_('CBX_PACK_EMPTY', 'Empty. Move an item here from another parcel.'));?></td></tr><?php } ?>
		</tbody>
	</table>
	<?php if ($this->showMeasures) { ?>
		<div class="cb-dispatch-fields">
			<?php foreach ($sides as $name => $side) { ?>
				<div class="cb-pack-measure"><label class="form-label" for="<?php echo $id.'-'.$name;?>"><?php echo hsc($side[0]);?></label><div class="input-group"><input class="form-control" inputmode="decimal" id="<?php echo $id.'-'.$name;?>" name="<?php echo hsc($this->getFieldName($name));?>" value="<?php echo hsc($this->texts->toField($this->texts->fromCentimetres($side[1])));?>" data-cb-pack-measure><span class="input-group-text"><?php echo hsc($this->texts->getLengthUnit());?></span></div></div>
			<?php } ?>
			<div class="cb-pack-measure"><label class="form-label" for="<?php echo $id;?>-weight"><?php echo hsc(KText::_('Weight'));?></label><div class="input-group"><input class="form-control" inputmode="decimal" id="<?php echo $id;?>-weight" name="<?php echo hsc($this->getFieldName('weight'));?>" value="<?php echo hsc($this->texts->toField($this->texts->fromKilograms($package->weight)));?>" data-cb-pack-measure><span class="input-group-text"><?php echo hsc($this->texts->getWeightUnit());?></span></div></div>
		</div>
	<?php } ?>
</div>
