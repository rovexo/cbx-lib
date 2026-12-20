<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The part of the dialog "Add to a quote" where a customer who asks for themselves can give a new quote a
 * reference and a note, as on the cart exit screen. Both may stay empty; the dialog works without this part.
 *
 * @var $this ConfigboxViewCommerce2Partner
 */
?>
<div class="commerce2-quote-dialog-field">
	<label class="cb-label" for="commerce2-quote-dialog-reference"><?php echo KText::_('COMMERCE2_STORE_YOUR_REFERENCE', 'Your reference');?> <span class="cb-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
	<input class="cb-field" type="text" name="customer_reference" id="commerce2-quote-dialog-reference" maxlength="255" autocomplete="off">
</div>

<div class="commerce2-quote-dialog-field">
	<label class="cb-label" for="commerce2-quote-dialog-note"><?php echo KText::_('COMMERCE2_STORE_NOTE', 'Note');?> <span class="cb-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
	<textarea class="cb-field" name="buyer_note" id="commerce2-quote-dialog-note" rows="3"></textarea>
</div>
