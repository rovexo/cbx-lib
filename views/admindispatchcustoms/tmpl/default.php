<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What customs wants to know about an order.
 *
 * @var $this ConfigboxViewAdmindispatchcustoms
 */
$order = $this->order;
if (!$order) { ?>
	<div <?php echo $this->getViewAttributes();?>><p class="cb-dispatch-empty"><?php echo hsc(KText::_('CBX_DISPATCH_ORDER_GONE', 'This order is not there any more.'));?></p></div>
	<?php return;
}
$currency = $order->row->string('currency');
?>
<div <?php echo $this->getViewAttributes();?>>
	<a class="cb-dispatch-back" href="<?php echo hsc($this->getPackUrl($order->getId()));?>"><?php echo hsc(sprintf(KText::_('CBX_PACK_TITLE', 'Pack order %s'), $order->getNumber()));?></a>
	<div class="cb-toolbar"><h1 class="cb-title"><?php echo hsc($this->getPageTitle());?></h1></div>
	<p class="cb-dispatch-intro"><?php echo hsc(sprintf(KText::_('CBX_CUSTOMS_INTRO', 'The parcel to %s crosses a customs border. The carrier prints the customs papers from these details.'), $order->countryName));?></p>
	<form method="post" action="<?php echo hsc($this->getUrl('saveCustoms'));?>" class="cb-customs-form" data-cb-customs-form>
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<input type="hidden" name="id" value="<?php echo $order->getId();?>">
		<div class="cb-dispatch-fields cb-customs-fields">
			<div><label class="form-label" for="cb-customs-contents"><?php echo hsc(KText::_('CBX_CUSTOMS_CONTENTS', 'Contents'));?></label>
				<select class="form-select" id="cb-customs-contents" name="contents"><?php foreach ($this->getContentsChoices() as $value => $label) { ?><option value="<?php echo hsc($value);?>"<?php echo ($value === $this->details->contents) ? ' selected' : '';?>><?php echo hsc($label);?></option><?php } ?></select></div>
			<div><label class="form-label" for="cb-customs-return"><?php echo hsc(KText::_('CBX_CUSTOMS_NON_DELIVERY', 'If it cannot be delivered'));?></label>
				<select class="form-select" id="cb-customs-return" name="non_delivery"><?php foreach ($this->getNonDeliveryChoices() as $value => $label) { ?><option value="<?php echo hsc($value);?>"<?php echo ($value === $this->details->nonDelivery) ? ' selected' : '';?>><?php echo hsc($label);?></option><?php } ?></select></div>
		</div>
		<div class="table-responsive">
			<table class="table cb-dispatch-table">
				<thead><tr>
					<th scope="col"><?php echo hsc(KText::_('CBX_PACK_ITEM', 'Item'));?></th>
					<th scope="col"><?php echo hsc(KText::_('CBX_PACK_PIECES', 'Pieces'));?></th>
					<th scope="col"><?php echo hsc(KText::_('CBX_CUSTOMS_VALUE', 'Value'));?></th>
					<th scope="col"><?php echo hsc(KText::_('CBX_CUSTOMS_TARIFF_SHORT', 'Tariff number'));?></th>
					<th scope="col"><?php echo hsc(KText::_('CBX_CUSTOMS_ORIGIN', 'Made in'));?></th>
				</tr></thead>
				<tbody>
					<?php foreach ($order->getPiecesToSend() as $lineId => $pieces) { $line = $order->lines[$lineId]; $item = $this->details->items[$lineId]; ?>
						<tr>
							<th scope="row"><?php echo hsc($line->title);?><?php if ($line->selections) { ?><span class="cb-dispatch-sub"><?php echo hsc(implode(', ', $line->selections));?></span><?php } ?></th>
							<td><?php echo $pieces;?></td>
							<td><?php echo hsc($this->texts->getMoney($line->value * $pieces, $currency));?></td>
							<td><input class="form-control" inputmode="numeric" name="item[<?php echo $lineId;?>][tariff]" value="<?php echo hsc($item['tariff']);?>" maxlength="20" placeholder="<?php echo hsc(KText::_('CBX_CUSTOMS_DIGITS', '6 to 10 digits'));?>" aria-label="<?php echo hsc(KText::_('CBX_CUSTOMS_TARIFF_SHORT', 'Tariff number').', '.$line->title);?>"></td>
							<td><select class="form-select" name="item[<?php echo $lineId;?>][origin]" data-cb-dispatch-search aria-label="<?php echo hsc(KText::_('CBX_CUSTOMS_ORIGIN', 'Made in').', '.$line->title);?>"><option value=""><?php echo hsc(KText::_('CBX_CUSTOMS_ORIGIN_CHOOSE', 'Choose a country'));?></option><?php foreach ($this->countries as $code => $name) { ?><option value="<?php echo hsc($code);?>"<?php echo ($code === $item['origin']) ? ' selected' : '';?>><?php echo hsc($name);?></option><?php } ?></select></td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
		<label class="cb-dispatch-notify"><input type="checkbox" class="form-check-input" name="remember" value="1" checked> <span><?php echo hsc(KText::_('CBX_CUSTOMS_REMEMBER', 'Remember tariff number and country for these products'));?></span></label>
		<div class="cb-dispatch-actions cb-dispatch-actions-start">
			<button type="submit" class="btn btn-primary"><?php echo hsc(KText::_('Save'));?></button>
			<a class="btn btn-outline-secondary" href="<?php echo hsc($this->getPackUrl($order->getId()));?>"><?php echo hsc(KText::_('Cancel'));?></a>
		</div>
		<p class="form-text"><?php echo hsc(KText::_('CBX_CUSTOMS_ADVICE', 'Ask your customs adviser which tariff number is right for your goods.'));?></p>
	</form>
</div>
