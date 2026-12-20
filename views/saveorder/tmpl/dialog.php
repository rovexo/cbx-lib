<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The dialog "Save your cart" over the cart: rendered on request (ConfigboxControllerSaveorder::getSaveDialog()),
 * driven by assets/javascript/saveorder.js. It goes to the end of the page in a .cb-content of its own
 * (configbox/dialogHost), so it works on a host's page outside ConfigBox's views too.
 *
 * Four panels, one shown at a time (data-save-cart-panel; the footer's buttons go with them):
 *  - form:    the lead (intro.php), "Already have an account? Sign in" for a guest (dialog_sign_in_prompt.php) and the
 *             customer form of Save Order (dialog_form.php);
 *  - sign-in: the store's sign-in card, put in by the script (user/getLoginForm);
 *  - saving:  for somebody signed in whose account has everything the form asks for - the dialog saves at once
 *             (dialog_saving.php);
 *  - saved:   where the saved cart is found again (dialog_saved.php).
 * Each part can be overridden alone (data/customization/templates/saveorder/<part>.php).
 *
 * @var $this ConfigboxViewSaveorder
 */
$firstPanel = $this->saveAtOnce ? 'saving' : 'form';
?>
<div class="cb-content cb-dialog-host" data-stylesheets="<?php echo hsc($this->dialogStylesheetsJson);?>">
	<div class="modal fade cb-save-cart-dialog" tabindex="-1" aria-labelledby="cb-save-cart-title" aria-hidden="true" data-cart-id="<?php echo (int) $this->cartId;?>" data-save-at-once="<?php echo $this->saveAtOnce ? '1' : '0';?>">
		<div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down">
			<div class="modal-content">

				<div class="modal-header">
					<h2 class="modal-title" id="cb-save-cart-title"><?php echo KText::_('SAVE_CART_DIALOG_TITLE', 'Save your cart');?></h2>
					<button type="button" class="cb-icon-btn" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('SAVE_CART_DIALOG_CLOSE', 'Close'));?>"><?php echo ConfigboxStorefrontIconHelper::get('close');?></button>
				</div>

				<div class="modal-body">

					<div class="cb-save-cart-panel cb-save-cart-form-panel" data-save-cart-panel="form" data-cart-id="<?php echo (int) $this->cartId;?>"<?php echo ($firstPanel !== 'form') ? ' hidden' : '';?>>
						<?php $this->renderView('dialog_form'); ?>
					</div>

					<div class="cb-save-cart-panel cb-save-cart-sign-in-panel" data-save-cart-panel="sign-in" hidden>
						<?php // Shown where the address typed into the form has an account already ?>
						<p class="cb-notice cb-save-cart-account-exists" role="status" hidden><?php echo hsc(ConfigboxGuestAccount::getAccountExistsMessage());?></p>
						<div class="cb-save-cart-sign-in-card"></div>
					</div>

					<div class="cb-save-cart-panel cb-save-cart-saving-panel" data-save-cart-panel="saving"<?php echo ($firstPanel !== 'saving') ? ' hidden' : '';?>>
						<?php $this->renderView('dialog_saving'); ?>
					</div>

					<div class="cb-save-cart-panel cb-save-cart-saved-panel" data-save-cart-panel="saved" hidden>
						<?php $this->renderView('dialog_saved'); ?>
					</div>

				</div>

				<?php $this->renderView('dialog_buttons'); ?>

			</div>
		</div>
	</div>
</div>
