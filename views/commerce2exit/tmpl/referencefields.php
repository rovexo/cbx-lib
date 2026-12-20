<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Exit
 *
 * The reference and the note of a quote or order. $this->formPrefix keeps the ids apart: both paths have the fields.
 * data-keep-typed: configbox/commerce2exit keeps what was typed while the buyer adds an address in the customer area.
 */
?>
<div class="commerce2-field">
	<label class="cb-label" for="<?php echo $this->formPrefix;?>-reference"><?php echo KText::_('COMMERCE2_STORE_YOUR_REFERENCE', 'Your reference');?> <span class="cb-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
	<input class="cb-field" type="text" id="<?php echo $this->formPrefix;?>-reference" name="customer_reference" maxlength="255" autocomplete="off" data-keep-typed="1" />
</div>
<div class="commerce2-field">
	<label class="cb-label" for="<?php echo $this->formPrefix;?>-note"><?php echo KText::_('COMMERCE2_STORE_NOTE', 'Note');?> <span class="cb-optional"><?php echo KText::_('COMMERCE2_PARTNER_OPTIONAL', 'optional');?></span></label>
	<textarea class="cb-field" id="<?php echo $this->formPrefix;?>-note" name="buyer_note" rows="3" data-keep-typed="1"></textarea>
</div>
