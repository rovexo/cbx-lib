<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The carts a person saved for later, the newest first: when, what is in them, the total of that day where prices are
 * shown, "Open in cart" and "Remove". In the customer area and the partner area.
 *
 * Opening replaces the cart on the page: where that holds something, configbox/savedcarts asks first (the <template> at
 * the end); without JavaScript the page comes back with the question at the saved cart ($this->savedCarts->confirm).
 *
 * Reads $this->savedCarts (ConfigboxSavedCarts::getTabData()) and $this->paging.
 *
 * @var $this ConfigboxViewCommerce2customer|ConfigboxViewCommerce2Partner
 */
$saved = $this->savedCarts;
$replaceText = KText::_('SAVED_CART_REPLACE_TEXT', 'Your cart has products in it. The saved cart takes their place.');
?>
<section class="cb-card c2p-card commerce2-saved-carts">

	<?php if (!$saved->carts) { ?>
		<div class="c2p-empty c2p-empty-next commerce2-saved-carts-empty">
			<p><?php echo KText::_('SAVED_CARTS_EMPTY', 'No saved carts. In the cart, choose "Save cart for later" to keep it here.');?></p>
			<?php if ($this->urlProducts !== '') { ?>
				<a class="cb-btn cb-btn-outline" href="<?php echo hsc($this->urlProducts);?>"><?php echo KText::_('COMMERCE2_PARTNER_NEW_QUOTE', 'Configure a product');?></a>
			<?php } ?>
		</div>
	<?php } else { ?>

		<p class="c2p-muted commerce2-saved-carts-hint"><?php echo KText::_('SAVED_CARTS_HINT', 'Each is kept as you saved it. When you open one, it is priced as of today.');?></p>

		<ul class="commerce2-saved-carts-list">
			<?php foreach ($saved->carts as $cart) {
				$asks = ($saved->confirm === $cart->orderId); ?>
				<li class="commerce2-saved-cart<?php echo $asks ? ' is-asking' : '';?>" id="commerce2-saved-cart-<?php echo (int) $cart->orderId;?>" data-saved-cart-id="<?php echo (int) $cart->orderId;?>">

					<div class="commerce2-saved-cart-what">
						<h2 class="commerce2-saved-cart-date"><?php echo hsc(sprintf(KText::_('SAVED_CART_SAVED_ON', 'Saved on %s'), KenedoTimeHelper::getFormatted($cart->savedAt)));?></h2>
						<ul class="commerce2-saved-cart-lines">
							<?php foreach ($cart->linesShown as $line) { ?>
								<li>
									<span class="commerce2-saved-cart-quantity"><?php echo (int) $line['quantity'];?> ×</span> <?php echo hsc($line['title']);?>
									<?php if ($line['selections'] !== '') { ?>
										<span class="c2p-muted commerce2-saved-cart-selections" title="<?php echo hsc($line['selections']);?>"><?php echo hsc($line['selections']);?></span>
									<?php } ?>
								</li>
							<?php } ?>
							<?php if ($cart->moreLines) { ?>
								<li class="c2p-muted commerce2-saved-cart-more"><?php echo hsc(sprintf(KText::_('SAVED_CART_MORE_LINES', 'and %s more'), $cart->moreLines));?></li>
							<?php } ?>
						</ul>
					</div>

					<?php if ($cart->total !== null) { ?>
						<p class="commerce2-saved-cart-total">
							<span class="c2p-muted"><?php echo KText::_('SAVED_CART_TOTAL', 'Total when saved');?></span>
							<strong><?php echo cbprice($cart->total);?></strong>
						</p>
					<?php } ?>

					<?php if ($asks) { ?>
						<p class="cb-notice commerce2-saved-cart-question" role="alert"><?php echo hsc($replaceText);?></p>
					<?php } ?>

					<div class="commerce2-saved-cart-actions">
						<form method="post" action="<?php echo hsc($cart->urlOpen);?>" class="commerce2-saved-cart-open-form" data-cb-saved-cart-open data-replaces="<?php echo $saved->currentLines ? '1' : '0';?>">
							<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
							<input type="hidden" name="replace" value="<?php echo $asks ? '1' : '0';?>" />
							<button type="submit" class="cb-btn <?php echo $asks ? 'cb-btn-primary' : 'cb-btn-outline';?> button-saved-cart-open">
								<span class="cb-btn-label-idle"><?php echo $asks ? KText::_('SAVED_CART_REPLACE', 'Replace the cart') : KText::_('SAVED_CART_OPEN', 'Open in cart');?></span>
								<span class="cb-btn-label-busy" data-label="<?php echo hsc(KText::_('SAVED_CART_OPENING', 'Opening...'));?>"></span>
							</button>
						</form>
						<?php if ($asks) { ?>
							<a class="cb-link button-saved-cart-cancel" href="<?php echo hsc($saved->urlTab);?>"><?php echo KText::_('SAVE_CART_CANCEL', 'Cancel');?></a>
						<?php } else { ?>
							<form method="post" action="<?php echo hsc($cart->urlRemove);?>" class="c2p-inline-form commerce2-saved-cart-remove-form"<?php echo ConfigboxXhrFormHelper::getActionAttributes('saved-cart-remove-'.(int) $cart->orderId, KText::_('SAVED_CART_REMOVE_CONFIRM', 'Remove this saved cart?'));?>>
								<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
								<button type="submit" class="cb-link button-saved-cart-remove"><span class="c2p-spinner" aria-hidden="true"></span><?php echo KText::_('Remove');?></button>
							</form>
						<?php } ?>
					</div>
				</li>
			<?php } ?>
		</ul>

		<?php $this->renderPartOf('commerce2customer', 'list_paging'); ?>

		<template id="cb-dialog-replace-cart">
			<div class="cb-content cb-dialog-host">
				<div class="modal fade" tabindex="-1" role="alertdialog" aria-labelledby="cb-dialog-replace-cart-title" aria-describedby="cb-dialog-replace-cart-text" aria-hidden="true">
					<div class="modal-dialog modal-dialog-centered">
						<div class="modal-content">
							<div class="modal-header">
								<h2 class="modal-title" id="cb-dialog-replace-cart-title"><?php echo KText::_('SAVED_CART_REPLACE_TITLE', 'Replace the cart?');?></h2>
							</div>
							<div class="modal-body">
								<p class="cb-dialog-text" id="cb-dialog-replace-cart-text" data-text="<?php echo hsc($replaceText);?>"></p>
							</div>
							<div class="modal-footer">
								<button type="button" class="cb-btn cb-btn-outline" data-bs-dismiss="modal"><?php echo KText::_('SAVE_CART_CANCEL', 'Cancel');?></button>
								<button type="button" class="cb-btn cb-btn-primary cb-dialog-confirm"><?php echo KText::_('SAVED_CART_REPLACE', 'Replace the cart');?></button>
							</div>
						</div>
					</div>
				</div>
			</div>
		</template>

	<?php } ?>
</section>
