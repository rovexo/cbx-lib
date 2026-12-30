<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Where the order goes, correcting it, and the buyer's note.
 *
 * @var $this ConfigboxViewAdmindispatchpack
 */
$order = $this->order;
$to = $order->shipTo;
$note = trim($order->row->string('buyer_note'));
$fields = array(
	'organization' => array(KText::_('Company'), $to->company, 'organization'),
	'recipient_name' => array(KText::_('Name'), $to->name, 'name'),
	'line1' => array(KText::_('CBX_PACK_STREET', 'Street and number'), $to->street, 'address-line1'),
	'line2' => array(KText::_('CBX_PACK_STREET2', 'Address line 2'), $to->street2, 'address-line2'),
	'postal_code' => array(KText::_('CBX_PACK_POSTAL_CODE', 'Postal code'), $to->postalCode, 'postal-code'),
	'city' => array(KText::_('City'), $to->city, 'address-level2'),
	'phone' => array(KText::_('Phone'), $to->phone, 'tel'),
);
?>
<section class="card cb-dispatch-card" id="cb-pack-address">
	<div class="card-body">
		<?php if ($order->isPickup()) { ?>
			<h2 class="cb-dispatch-heading"><?php echo hsc(KText::_('CBX_DISPATCH_STATE_PICKUP', 'To be picked up'));?></h2>
			<p><?php echo hsc($order->getCustomer());?></p>
		<?php } else { ?>
			<h2 class="cb-dispatch-heading"><?php echo hsc(KText::_('CBX_DISPATCH_SHIP_TO', 'Ship to'));?></h2>
			<address class="cb-pack-address"><?php echo implode('<br>', array_map('hsc', $this->texts->getAddressLines($to, $order->countryName)));?></address>
			<button type="button" class="cb-disclosure" aria-expanded="false" aria-controls="cb-pack-address-form"><?php echo hsc(KText::_('CBX_PACK_CORRECT', 'Correct the address'));?></button>
			<form method="post" id="cb-pack-address-form" action="<?php echo hsc($this->getUrl('correctAddress'));?>" class="cb-pack-address-form" hidden>
				<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
				<input type="hidden" name="id" value="<?php echo $order->getId();?>">
				<?php foreach ($fields as $name => $field) { ?>
					<div><label class="form-label" for="cb-pack-<?php echo $name;?>"><?php echo hsc($field[0]);?></label><input class="form-control" id="cb-pack-<?php echo $name;?>" name="address[<?php echo $name;?>]" value="<?php echo hsc($field[1]);?>" autocomplete="off"></div>
				<?php } ?>
				<p class="form-text"><?php echo hsc(KText::_('CBX_PACK_COUNTRY_STAYS', 'The country stays, because the tax was worked out with it.'));?></p>
				<button type="submit" class="btn btn-primary"><?php echo hsc(KText::_('CBX_PACK_SAVE_ADDRESS', 'Save the address'));?></button>
			</form>
		<?php } ?>
		<?php if ($note !== '') { ?><div class="cb-pack-note"><strong><?php echo hsc(KText::_('CBX_PACK_NOTE', 'Note of the buyer'));?></strong><br><?php echo nl2br(hsc($note));?></div><?php } ?>
	</div>
</section>
