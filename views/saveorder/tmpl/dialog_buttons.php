<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The dialog's buttons, one group per panel (data-save-cart-panel, shown with its panel). Hook classes:
 * trigger-save-cart (sends the form), trigger-save-cart-back (from the sign-in back to the form); data-bs-dismiss
 * closes the dialog.
 *
 * @var $this ConfigboxViewSaveorder
 */
$firstPanel = $this->saveAtOnce ? 'saving' : 'form';
?>
<div class="modal-footer">

	<div class="cb-save-cart-actions" data-save-cart-panel="form"<?php echo ($firstPanel !== 'form') ? ' hidden' : '';?>>
		<button type="button" class="cb-btn cb-btn-outline" data-bs-dismiss="modal"><?php echo KText::_('SAVE_CART_CANCEL', 'Cancel');?></button>
		<button type="button" class="cb-btn cb-btn-primary trigger-save-cart">
			<span class="cb-btn-label-idle"><?php echo KText::_('SAVE_CART_SUBMIT', 'Save cart');?></span>
			<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('XHRFORM_SAVING', 'Saving...'));?>"></span>
		</button>
	</div>

	<div class="cb-save-cart-actions" data-save-cart-panel="sign-in" hidden>
		<button type="button" class="cb-btn cb-btn-outline trigger-save-cart-back"><?php echo KText::_('SAVE_CART_BACK_TO_FORM', 'Back to the form');?></button>
	</div>

	<div class="cb-save-cart-actions" data-save-cart-panel="saved" hidden>
		<button type="button" class="cb-btn cb-btn-outline" data-bs-dismiss="modal"><?php echo KText::_('SAVE_CART_BACK_TO_CART', 'Back to the cart');?></button>
		<a class="cb-btn cb-btn-primary cb-save-cart-to-account" href="<?php echo hsc($this->urlAccount);?>"><?php echo $this->savedCartsHaveTab ? KText::_('SAVE_CART_TO_SAVED_CARTS', 'Go to your saved carts') : KText::_('SAVE_CART_TO_ACCOUNT', 'Go to your account');?></a>
	</div>

</div>
