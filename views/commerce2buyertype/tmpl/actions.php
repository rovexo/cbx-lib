<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Buyertype
 *
 * The customer area's "Save" and "Cancel" under the open options, and what a change applies to: the next orders and
 * quotes - orders already placed keep theirs. "Save" is busy ("Saving…") while the form is sent (configbox/xhrforms);
 * "Cancel" ([data-cb-buyer-cancel]) folds the options again.
 */
?>
<p class="cb-hint cb-buyer-type-applies"><?php echo KText::_('BUYER_TYPE_APPLIES', 'Applies to your next orders and quotes. Orders you already placed keep what they were placed with.');?></p>
<div class="c2p-form-actions cb-buyer-type-actions">
	<button type="submit" class="cb-btn cb-btn-primary cb-buyer-type-save"><?php echo KText::_('BUYER_TYPE_SAVE', 'Save');?></button>
	<?php if ($this->asksChoice) { ?>
		<button type="button" class="cb-btn cb-btn-outline cb-buyer-type-cancel" data-cb-buyer-cancel aria-controls="<?php echo hsc($this->getId('edit'));?>"><?php echo KText::_('BUYER_TYPE_CANCEL', 'Cancel');?></button>
	<?php } ?>
</div>
